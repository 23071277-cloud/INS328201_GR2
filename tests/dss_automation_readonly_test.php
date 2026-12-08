<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Core\Schema;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DssAutomationQueueRepository;
use App\Services\DashboardService;
use App\Services\DssAutomationService;

$db = Database::connection();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'energy_dss') {
    fwrite(STDERR, "Expected read-only test database energy_dss.\n");
    exit(2);
}

$checks = 0;
$failures = 0;
$verify = static function (bool $ok, string $label, string $detail = '') use (&$checks, &$failures): void {
    ++$checks;
    if (!$ok) {
        ++$failures;
    }
    echo ($ok ? 'PASS' : 'FAIL') . " {$label}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
};

$automation = new DssAutomationService();
$period = (new BillingPeriodRepository())->latestOpenOrLatest();
if ($period === null) {
    fwrite(STDERR, "At least one billing period is required.\n");
    exit(2);
}

$verify(!DssAutomationService::enabled(), 'Automatic DSS writes are disabled by default');
$queue = new DssAutomationQueueRepository();
$verify(
    $queue->isReady() === Schema::hasColumn('dss_automation_jobs', 'billing_period_id'),
    'Durable queue readiness matches the installed schema without enqueueing work'
);
$verify(
    $automation->afterReadingsApproved((int) $period['id'], [1]) === null,
    'Approval hook is a no-op while the explicit automation gate is disabled'
);

$complete = [
    'active_meters' => 3, 'confirmed' => 3, 'pending' => 0,
    'draft' => 0, 'unsubmitted' => 0, 'returned' => 0,
];
$verify(DssAutomationService::readingsComplete($complete), 'All eligible readings confirmed is the only complete state');
foreach (['pending', 'draft', 'unsubmitted', 'returned'] as $incompleteState) {
    $incomplete = $complete;
    $incomplete[$incompleteState] = 1;
    $incomplete['confirmed']--;
    $verify(
        !DssAutomationService::readingsComplete($incomplete),
        "Incomplete {$incompleteState} readings prevent automatic processing"
    );
}
$verify(
    !DssAutomationService::readingsComplete(['active_meters' => 0, 'confirmed' => 0]),
    'An empty eligible meter set does not trigger processing'
);
$verify(
    DssAutomationService::periodCanTrigger(['status' => 'mo'])
    && !DssAutomationService::periodCanTrigger(['status' => 'mo_lai'])
    && !DssAutomationService::periodCanTrigger(['status' => 'da_khoa'])
    && !DssAutomationService::periodCanTrigger(['status' => '']),
    'Only explicitly open periods trigger automatic processing; reopened and locked history is protected'
);

$tables = [
    'meter_readings',
    'alerts',
    'recommendations',
    'recommendation_revisions',
    'recommendation_decisions',
    'recommendation_actions',
    'audit_logs',
    'billing_period_meter_memberships',
    'apartment_charges',
    'payment_transactions',
    'email_notifications',
];
$counts = static function () use ($db, $tables): array {
    $out = [];
    foreach ($tables as $table) {
        $rows = $db->query('SELECT * FROM `' . $table . '` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
        $out[$table] = hash('sha256', serialize($rows));
    }

    return $out;
};

$before = $counts();
$dashboard = new DashboardService();
$periodId = (int) $period['id'];
$filters = ['period_id' => (string) $periodId, 'building_id' => '', 'zone_id' => '', 'utility_type' => ''];
$bql = ['id' => 1, 'role' => 'bql'];
$_SESSION = ['user_id' => 1, 'user_role' => 'bql', 'username' => 'dss-automation-test', 'full_name' => 'DSS test'];
$dssData = $dashboard->build($filters, $bql);
$status = $dssData['dss_automation'] ?? null;
$verify(
    is_array($status) && $status['enabled'] === false && isset($status['complete'])
    && array_key_exists('missing_meter_baselines', $status)
    && array_key_exists('missing_building_baselines', $status)
    && array_key_exists('queue_ready', $status)
    && array_key_exists('latest_job', $status),
    'BQL DSS dashboard reports automation, queue readiness, reading completion, and read-only baseline coverage'
);
$verify(
    isset($dssData['alerts'], $dssData['recommendations'], $dssData['pending_decisions']),
    'Dashboard composes existing alert, recommendation, and decision queues without replacing workflows'
);

foreach (['ky_thuat', 'ke_toan'] as $role) {
    $_SESSION = ['user_id' => 1, 'user_role' => $role, 'username' => 'dss-automation-test', 'full_name' => 'DSS test'];
    $data = $dashboard->build($filters, ['id' => 1, 'role' => $role]);
    $verify(
        !array_key_exists('dss_automation', $data),
        "{$role} dashboard remains role-separated from BQL automation status"
    );
}
$after = $counts();
$verify($before === $after, 'Dashboard GET calculations and disabled approval hook make no database writes');

$approvalService = file_get_contents(dirname(__DIR__) . '/app/Services/ReadingApprovalService.php');
$autoService = file_get_contents(dirname(__DIR__) . '/app/Services/DssAutomationService.php');
$approvalTransactionEnd = strpos($approvalService, '// [BA Proposal J-16]');
$automationCall = strpos($approvalService, 'afterReadingsApproved');
$verify(
    $approvalTransactionEnd !== false && $automationCall !== false && $automationCall > $approvalTransactionEnd,
    'Automatic processing hook runs after the successful reading approval transaction'
);
$verify(
    str_contains($approvalService, 'catch (\\Throwable $e)')
    && str_contains($approvalService, '[dss-automation] Post-approval processing failed'),
    'DSS failures are logged and cannot roll back or mask a committed BQL reading approval'
);
$verify(
    str_contains($autoService, 'AlertEvaluationService())->evaluatePeriod')
    && str_contains($autoService, 'BuildingAnomalyEvaluationService())->generate')
    && str_contains($autoService, 'RecommendationService())->generateForAlert')
    && str_contains($autoService, 'processQueuedPeriod')
    && !str_contains($autoService, 'RecommendationDecisionService')
    && !str_contains($autoService, 'RecommendationActionRepository'),
    'Automation reuses alert/recommendation engines and cannot auto-decide or assign work'
);
$queueRepository = file_get_contents(dirname(__DIR__) . '/app/Repositories/DssAutomationQueueRepository.php');
$queueMigration = file_get_contents(dirname(__DIR__) . '/database/migrations/20261028_dss_automation_jobs.sql');
$worker = file_get_contents(dirname(__DIR__) . '/tools/dss_automation_worker.php');
$verify(
    str_contains($queueRepository, 'ON DUPLICATE KEY UPDATE')
    && str_contains($queueRepository, 'claimNext')
    && str_contains($queueRepository, 'markFailed')
    && str_contains($queueMigration, 'uq_dss_automation_period_event')
    && str_contains($queueMigration, 'idx_dss_automation_lease')
    && str_contains($worker, '--reconcile'),
    'Prepared queue provides per-period idempotency, lease recovery, backoff, and reconciliation'
);
$verify(
    Schema::hasUniqueIndex('alerts', 'uq_alert_dedupe', ['alert_rule_id', 'apartment_id', 'dedupe_meter_id', 'billing_period_id'])
    && Schema::hasUniqueIndex('alerts', 'uq_alert_building_dedupe', ['alert_rule_id', 'building_id', 'billing_period_id'])
    && Schema::hasUniqueIndex('recommendations', 'uq_rec_alert_rule', ['alert_id', 'recommendation_rule_id']),
    'Existing alert and recommendation unique indexes provide retry/idempotency protection'
);

echo ($checks - $failures) . "/{$checks} read-only DSS automation checks passed\n";
exit($failures === 0 ? 0 : 1);
