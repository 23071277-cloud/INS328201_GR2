<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Repositories\AlertRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DssAutomationQueueRepository;

/** Best-effort DSS processing after BQL approvals; never participates in billing transactions. */
final class DssAutomationService
{
    public static function enabled(): bool
    {
        return config('dss_automation.enabled', false) === true;
    }

    /** Called after commit; the unique queue event prevents concurrent approval requests from duplicating work. */
    public function afterReadingsApproved(int $periodId, array $approvedReadingIds): ?array
    {
        if (!self::enabled() || $approvedReadingIds === []) {
            return null;
        }
        if (!can('meter_readings.approve') || !can('alerts.evaluate') || !can('recommendations.generate')) {
            error_log('[dss-automation] Skipped: approval actor lacks required BQL permissions.');
            return ['status' => 'skipped', 'reason' => 'missing_permissions'];
        }

        $periods = new BillingPeriodRepository();
        $period = $periods->find($periodId);
        if (!self::periodCanTrigger($period)) {
            return ['status' => 'skipped', 'reason' => 'period_not_open_or_reopened'];
        }
        $stats = $periods->stats($periodId);
        if (!self::readingsComplete($stats)) {
            return ['status' => 'waiting_readings', 'period_id' => $periodId, 'stats' => $stats];
        }

        $queue = new DssAutomationQueueRepository();
        if (!$queue->isReady()) {
            throw new \RuntimeException('DSS automation queue migration is not installed.');
        }

        return [
            'status' => 'queued',
            'period_id' => $periodId,
            'job_id' => $queue->enqueue($periodId, (int) \App\Core\Session::get('user_id')),
        ];
    }

    /** Execute a claimed queue item. Re-checks the period after queueing before any engine can write. */
    public function processQueuedPeriod(int $periodId): array
    {
        if (!self::enabled()) {
            return ['status' => 'skipped', 'reason' => 'automation_disabled'];
        }
        if (!can('meter_readings.approve') || !can('alerts.evaluate') || !can('recommendations.generate')) {
            throw new \RuntimeException('The automation actor lacks required BQL permissions.');
        }
        $periods = new BillingPeriodRepository();
        $period = $periods->find($periodId);
        if (!self::periodCanTrigger($period)) {
            return ['status' => 'skipped', 'reason' => 'period_not_open'];
        }
        $stats = $periods->stats($periodId);
        if (!self::readingsComplete($stats)) {
            return ['status' => 'waiting_readings', 'period_id' => $periodId, 'stats' => $stats];
        }

        $result = [
            'status' => 'completed',
            'period_id' => $periodId,
            'readings' => $stats,
            'meter_alerts' => null,
            'building_alerts' => null,
            'recommendations' => ['created' => 0, 'duplicates' => 0, 'failed' => 0],
            'errors' => [],
        ];
        $alertIds = [];

        try {
            $meterAlerts = (new AlertEvaluationService())->evaluatePeriod($periodId);
            $result['meter_alerts'] = [
                'created' => count($meterAlerts['created']),
                'duplicates' => $meterAlerts['duplicates'],
                'skipped' => $meterAlerts['skipped'],
            ];
            $alertIds = array_merge($alertIds, $meterAlerts['created']);
        } catch (\Throwable $e) {
            $result['status'] = 'partial';
            $result['errors']['meter_alerts'] = $e->getMessage();
            error_log('[dss-automation] Meter alert evaluation failed for period ' . $periodId . ': ' . $e->getMessage());
        }

        try {
            $buildingAlerts = (new BuildingAnomalyEvaluationService())->generate($periodId);
            $result['building_alerts'] = [
                'created' => count($buildingAlerts['created']),
                'duplicates' => $buildingAlerts['duplicates'],
                'skipped' => $buildingAlerts['skipped'],
            ];
            $alertIds = array_merge($alertIds, $buildingAlerts['created']);
        } catch (\Throwable $e) {
            $result['status'] = 'partial';
            $result['errors']['building_alerts'] = $e->getMessage();
            error_log('[dss-automation] Building alert evaluation failed for period ' . $periodId . ': ' . $e->getMessage());
        }

        $alertIds = array_values(array_unique(array_map('intval', $alertIds)));
        $recommendationCandidates = array_values(array_unique(array_merge(
            $alertIds,
            (new AlertRepository())->ruleAlertsForRecommendationRetry($periodId)
        )));
        foreach ($recommendationCandidates as $alertId) {
            try {
                $generated = (new RecommendationService())->generateForAlert((int) $alertId);
                $result['recommendations']['created'] += count($generated['created']);
                $result['recommendations']['duplicates'] += $generated['duplicates'];
            } catch (\Throwable $e) {
                $result['status'] = 'partial';
                $result['recommendations']['failed']++;
                $result['errors']['recommendation_' . (int) $alertId] = $e->getMessage();
                error_log('[dss-automation] Recommendation generation failed for alert ' . (int) $alertId . ': ' . $e->getMessage());
            }
        }

        try {
            AuditLogger::log('AUTO_DSS_ANALYSIS', 'billing_period', (string) $periodId, null, $result);
        } catch (\Throwable $e) {
            error_log('[dss-automation] Could not record completion audit for period ' . $periodId . ': ' . $e->getMessage());
        }

        return $result;
    }

    /** Read-only BQL dashboard status and baseline coverage for the currently selected period. */
    public function dashboardStatus(array $period): array
    {
        $periodId = (int) $period['id'];
        $stats = (new BillingPeriodRepository())->stats($periodId);
        $complete = self::readingsComplete($stats);
        $latest = (new AuditLogRepository())->latestForEntity('billing_period', (string) $periodId, ['AUTO_DSS_ANALYSIS']);
        $missingMeterBaselines = null;
        $missingBuildingBaselines = null;
        $coverageError = null;

        if ($complete) {
            try {
                $meterDryRun = (new AlertEvaluationService())->evaluatePeriod($periodId, null, true);
                $buildingDryRun = (new BuildingAnomalyEvaluationService())->dryRun($periodId);
                $missingMeterBaselines = self::countBaselineSkips($meterDryRun['skipped']);
                $missingBuildingBaselines = self::countBaselineSkips($buildingDryRun['skipped']);
            } catch (\Throwable $e) {
                $coverageError = $e->getMessage();
                error_log('[dss-dashboard] Read-only baseline coverage failed for period ' . $periodId . ': ' . $e->getMessage());
            }
        }

        $lastResult = $latest === null ? null : json_decode((string) ($latest['new_value'] ?? ''), true);
        $queue = new DssAutomationQueueRepository();
        $queueReady = $queue->isReady();
        $latestJob = $queueReady ? $queue->latestForPeriod($periodId) : null;

        return [
            'enabled' => self::enabled(),
            'queue_ready' => $queueReady,
            'latest_job' => $latestJob,
            'complete' => $complete,
            'reading_stats' => $stats,
            'last_run_at' => $latest['created_at'] ?? null,
            'last_run_status' => $lastResult['status'] ?? null,
            'last_run' => $lastResult,
            'missing_meter_baselines' => $missingMeterBaselines,
            'missing_building_baselines' => $missingBuildingBaselines,
            'coverage_error' => $coverageError,
        ];
    }

    private static function countBaselineSkips(array $skipped): int
    {
        $count = 0;
        foreach ($skipped as $reason => $n) {
            if (stripos((string) $reason, 'baseline') !== false) {
                $count += (int) $n;
            }
        }

        return $count;
    }

    /** Shared completeness gate; empty eligibility sets never trigger automatic processing. */
    public static function readingsComplete(array $stats): bool
    {
        return (int) ($stats['active_meters'] ?? 0) > 0
            && (int) ($stats['confirmed'] ?? 0) === (int) $stats['active_meters']
            && (int) ($stats['pending'] ?? 0) === 0
            && (int) ($stats['draft'] ?? 0) === 0
            && (int) ($stats['unsubmitted'] ?? 0) === 0
            && (int) ($stats['returned'] ?? 0) === 0;
    }

    public static function periodCanTrigger(?array $period): bool
    {
        return ($period['status'] ?? null) === 'mo';
    }
}
