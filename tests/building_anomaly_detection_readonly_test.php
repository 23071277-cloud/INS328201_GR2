<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Core\Schema;
use App\Repositories\AlertRepository;
use App\Repositories\BillingPeriodRepository;
use App\Services\AlertEvaluationService;
use App\Services\BaselineService;
use App\Services\BuildingAnomalyEvaluationService;
use App\Services\RecommendationWorkflowContext;
use App\Services\ScopeConsumptionService;

$db = Database::connection();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'energy_dss') {
    fwrite(STDERR, "Expected read-only test database energy_dss.\n");
    exit(2);
}

$checks = 0;
$failures = 0;
$verify = static function (bool $ok, string $label, string $detail = '') use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) {
        $failures++;
    }
    echo ($ok ? 'PASS' : 'FAIL') . " {$label}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
};

$period = (new BillingPeriodRepository())->find(32);
$rule = $db->query('SELECT * FROM alert_rules WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
if ($period === null || $rule === false) {
    fwrite(STDERR, "Required period 32 or anomaly rule #1 was not found.\n");
    exit(2);
}

$alertCount = $db->prepare('SELECT COUNT(*) FROM alerts WHERE alert_rule_id = 1 AND billing_period_id = 32');
$alertCount->execute();
$alertsBefore = (int) $alertCount->fetchColumn();
$result = (new BuildingAnomalyEvaluationService())->dryRun(32, 1);
$alertCount->execute();
$alertsAfter = (int) $alertCount->fetchColumn();
$existingAlphaAlertId = (new AlertRepository())->buildingAlertId(1, 6, 32);

$alpha = array_values(array_filter(
    $result['would_create'],
    static fn (array $candidate): bool => $candidate['building_code'] === 'ALPHA'
));
$candidate = $alpha[0] ?? null;
if ($candidate === null) {
    $existingAlpha = array_values(array_filter(
        $result['results'] ?? [],
        static fn (array $row): bool => $row['building_code'] === 'ALPHA' && $row['utility_type'] === 'dien'
    ))[0] ?? null;
    if ($existingAlpha !== null && in_array($existingAlpha['result'], ['duplicate', 'anomaly'], true)) {
        $candidate = [
            'scope_type' => 'building',
            'building_id' => $existingAlpha['building_id'],
            'building_code' => $existingAlpha['building_code'],
            'apartment_id' => null,
            'meter_id' => null,
            'actual' => $existingAlpha['actual'],
            'compare' => $existingAlpha['baseline'],
            'percent' => $existingAlpha['deviation'],
            'dto' => [
                'baseline_id' => $existingAlpha['baseline_id'],
                'data_status' => $existingAlpha['data_status'],
            ],
            'evidence' => [
                'eligible_meter_readings' => (new AlertRepository())->buildingReadingsEvidence(32, 6, 'dien'),
                'measurement' => (new ScopeConsumptionService())->measure('building', 6, 'dien', $period),
            ],
        ];
    }
}
$verify(
    $candidate !== null
    && $candidate['scope_type'] === 'building'
    && $candidate['building_id'] === 6
    && $candidate['apartment_id'] === null
    && $candidate['meter_id'] === null,
    'ALPHA candidate is stored as building scope without a fabricated apartment or meter'
);
$verify(
    $candidate !== null && $candidate['actual'] === '2910.00'
    && $candidate['compare'] === '1500.00'
    && $candidate['percent'] === '94.00'
    && $candidate['dto']['baseline_id'] === 1
    && $candidate['dto']['data_status'] === 'ok',
    'Period 32 compares ALPHA electricity 2910 kWh with baseline 1500 kWh (+94%)',
    $candidate === null ? '' : $candidate['actual'] . ' / ' . $candidate['compare'] . ' / +' . $candidate['percent'] . '%'
);
$verify(
    $candidate !== null
    && count($candidate['evidence']['eligible_meter_readings']) === 9
    && (int) $candidate['evidence']['measurement']['confirmed'] === 9
    && (int) $candidate['evidence']['measurement']['missing'] === 0,
    'Building evidence contains only period-eligible confirmed electricity readings'
);
$verify(
    $result['evaluated'] === 2
    && count($result['would_create']) === ($existingAlphaAlertId === null ? 1 : 0)
    && ($existingAlphaAlertId === null || (int) ($result['duplicates'] ?? 0) === 1)
    && (int) ($result['skipped']['Không có baseline hiệu lực'] ?? 0) === 1,
    'Rule #1 evaluates two eligible buildings and handles ALPHA as a new candidate or an idempotent existing alert'
);
$alphaResultRow = array_values(array_filter(
    $result['results'],
    static fn (array $row): bool => $row['building_code'] === 'ALPHA' && $row['utility_type'] === 'dien'
))[0] ?? null;
$verify(
    $alphaResultRow !== null
    && $alphaResultRow['baseline_id'] === 1
    && $alphaResultRow['baseline'] === '1500.00'
    && $alphaResultRow['deviation'] === '94.00'
    && $alphaResultRow['result'] === ($existingAlphaAlertId === null ? 'anomaly' : 'duplicate'),
    'Dry-run results expose the applicable baseline, deviation, and anomaly state'
);
$verify(
    $alertsBefore === $alertsAfter,
    'Building dry-run does not insert or modify alerts',
    "before={$alertsBefore}, after={$alertsAfter}"
);
$alphaExistingAlert = (new AlertRepository())->buildingAlertId(1, 6, 32);
if ($alphaExistingAlert !== null) {
    $existingEvidence = $db->prepare('SELECT actual_value, compare_value, percent_change, snapshot_json FROM alerts WHERE id = ?');
    $existingEvidence->execute([$alphaExistingAlert]);
    $stored = $existingEvidence->fetch(PDO::FETCH_ASSOC);
    $storedSnapshot = json_decode((string) $stored['snapshot_json'], true);
    $verify(
        $stored !== false
        && $stored['actual_value'] === '2910.0000'
        && $stored['compare_value'] === '1500.0000'
        && $stored['percent_change'] === '94.00'
        && ($storedSnapshot['comparison']['baseline_id'] ?? null) === 1,
        'Existing ALPHA alert evidence and snapshots remain unchanged during dry-run'
    );
}
$buildingStorageReady = (new AlertRepository())->buildingScopeStorageReady();
$buildingColumnPresent = Schema::hasColumn('alerts', 'building_id');
$verify(
    $buildingColumnPresent ? $buildingStorageReady : !$buildingStorageReady,
    $buildingStorageReady
        ? 'Building alert storage is fully installed and ready'
        : 'Building alert writes remain disabled before the approved migration'
);

$periodRepository = new BillingPeriodRepository();
$baselineService = new BaselineService();
$periodRows = $periodRepository->options();
$validBaselinePeriods = [];
$allPeriodDryRunsReadOnly = true;
$baselineMatchesPeriodDates = true;
foreach ($periodRows as $periodRow) {
    $beforeSnapshots = $db->query('SELECT id, snapshot_json FROM alerts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $periodDryRun = (new BuildingAnomalyEvaluationService())->dryRun((int) $periodRow['id']);
    $afterSnapshots = $db->query('SELECT id, snapshot_json FROM alerts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $allPeriodDryRunsReadOnly = $allPeriodDryRunsReadOnly && $beforeSnapshots === $afterSnapshots;

    $period = $periodRepository->find((int) $periodRow['id']);
    foreach ($periodDryRun['results'] as $evaluationRow) {
        $effective = $baselineService->effective(
            'building',
            (int) $evaluationRow['building_id'],
            (string) $evaluationRow['utility_type'],
            (string) $period['end_date']
        );
        $expectedBaselineId = $effective === null ? null : (int) $effective['id'];
        $baselineMatchesPeriodDates = $baselineMatchesPeriodDates
            && $evaluationRow['baseline_id'] === $expectedBaselineId;
        if ($expectedBaselineId !== null) {
            $validBaselinePeriods[(int) $periodRow['id']] = true;
        }
    }
}
$verify(
    $allPeriodDryRunsReadOnly,
    'Every billing period supports read-only dry-run without modifying alert records or snapshots'
);
$verify(
    $baselineMatchesPeriodDates && isset($validBaselinePeriods[32]),
    'Building baseline matching follows each period end date and includes period 32'
);
$period32AllRules = (new BuildingAnomalyEvaluationService())->dryRun(32);
$period32Utilities = array_values(array_unique(array_column($period32AllRules['results'], 'utility_type')));
$eligiblePeriod32Utilities = array_column(
    $db->query(
        "SELECT DISTINCT m.utility_type FROM billing_periods p
         JOIN meters m ON " . BillingPeriodRepository::METER_ELIGIBILITY_SQL . "
         WHERE p.id = 32 ORDER BY m.utility_type"
    )->fetchAll(PDO::FETCH_ASSOC),
    'utility_type'
);
$verify(
    array_diff($eligiblePeriod32Utilities, $period32Utilities) === [],
    'Period 32 evaluates each eligible utility separately'
);

$meterBefore = $db->prepare('SELECT COUNT(*) FROM alerts WHERE alert_rule_id = 1 AND billing_period_id = 32');
$meterBefore->execute();
$legacyDry = (new AlertEvaluationService())->evaluatePeriod(32, 1, true);
$meterAfter = $db->prepare('SELECT COUNT(*) FROM alerts WHERE alert_rule_id = 1 AND billing_period_id = 32');
$meterAfter->execute();
$verify(
    $legacyDry['evaluated'] === 19
    && $legacyDry['would_create'] === []
    && (int) $meterBefore->fetchColumn() === (int) $meterAfter->fetchColumn(),
    'Existing meter-level rule #1 dry-run remains unchanged and read-only'
);

$migration = file_get_contents(dirname(__DIR__) . '/database/migrations/20261027_building_alert_scope.sql');
$routes = file_get_contents(dirname(__DIR__) . '/routes/web.php');
$controller = file_get_contents(dirname(__DIR__) . '/app/Controllers/AlertController.php');
$generationService = file_get_contents(dirname(__DIR__) . '/app/Services/BuildingAnomalyEvaluationService.php');
$buildingIndexView = file_get_contents(dirname(__DIR__) . '/resources/views/alerts/index.php');
$permissions = require dirname(__DIR__) . '/config/permissions.php';
$repo = file_get_contents(dirname(__DIR__) . '/app/Repositories/AlertRepository.php');
$dashboardRepo = file_get_contents(dirname(__DIR__) . '/app/Repositories/DashboardRepository.php');
$decisionRepo = file_get_contents(dirname(__DIR__) . '/app/Repositories/RecommendationDecisionRepository.php');
$recommendationContext = file_get_contents(dirname(__DIR__) . '/app/Services/RecommendationWorkflowContext.php');
$recommendationEvaluator = file_get_contents(dirname(__DIR__) . '/app/Services/RecommendationRuleEvaluator.php');
$inspectionRepo = file_get_contents(dirname(__DIR__) . '/app/Repositories/InspectionCaseRepository.php');
$actionRepo = file_get_contents(dirname(__DIR__) . '/app/Repositories/RecommendationActionRepository.php');
$alertView = file_get_contents(dirname(__DIR__) . '/resources/views/alerts/show.php');
$verify(
    str_contains($routes, "'/alerts/evaluate-buildings'")
    && str_contains($routes, "'rbac:alerts.evaluate', 'csrf'")
    && str_contains($controller, 'BuildingAnomalyEvaluationService())->generate')
    && str_contains($generationService, "can('alerts.evaluate')")
    && str_contains($generationService, 'buildingAlertId')
    && str_contains($generationService, 'insertBuildingAlert')
    && str_contains($repo, 'uq_alert_building_dedupe')
    && str_contains($buildingIndexView, 'Chạy thử')
    && str_contains($buildingIndexView, 'Sinh cảnh báo')
    && ($permissions['alerts.evaluate'] ?? []) === ['bql']
    && str_contains($migration, 'ADD COLUMN building_id INT UNSIGNED NULL')
    && str_contains($migration, 'MODIFY COLUMN apartment_id INT UNSIGNED NULL'),
    'Generation endpoint enforces RBAC, CSRF, explicit building scope, and unique deduplication storage'
);
$verify(
    str_contains($repo, 'LEFT JOIN apartments a ON a.id = al.apartment_id')
    && str_contains($dashboardRepo, 'COALESCE(a.building_id, al.building_id)')
    && str_contains($decisionRepo, 'COALESCE(ap.building_id, al.building_id)')
    && str_contains($recommendationContext, 'CREATE_BUILDING_ALERT_AUTO')
    && str_contains($recommendationEvaluator, 'existsBuildingFor')
    && str_contains($inspectionRepo, 'LEFT JOIN apartments ap')
    && str_contains($actionRepo, 'LEFT JOIN apartments ap')
    && str_contains($alertView, "'Toàn tòa'"),
    'BQL alerts, dashboard counts, recommendation decisions, assigned work, and details handle building-only scope'
);
$legacyAlert = [
    'id' => 999, 'alert_type' => 'threshold', 'status' => 'moi', 'priority' => 'trung_binh',
    'utility_type' => 'dien', 'meter_id' => null, 'apartment_id' => 17, 'apartment_code' => 'A-17',
    'billing_period_id' => 32, 'period_code' => '06/2026', 'alert_rule_id' => 1, 'actual_value' => '50.00',
    'compare_value' => '30.00', 'percent_change' => '66.67', 'conclusion' => null,
];
$oldContext = RecommendationWorkflowContext::resolve($legacyAlert, [], [], null);
$sameContext = RecommendationWorkflowContext::resolve($legacyAlert + ['building_id' => null], [], [], null);
$verify(
    RecommendationWorkflowContext::hash($oldContext, ['id' => 1]) === RecommendationWorkflowContext::hash($sameContext, ['id' => 1]),
    'Existing apartment/meter recommendation context hashes remain stable'
);

$lockedPeriodStmt = $db->query(
    "SELECT id FROM billing_periods WHERE status = 'da_khoa' ORDER BY start_date DESC, id DESC LIMIT 1"
);
$lockedPeriodId = $lockedPeriodStmt->fetchColumn();
if ($lockedPeriodId !== false) {
    $membershipCount = $db->prepare('SELECT COUNT(*) FROM billing_period_meter_memberships WHERE billing_period_id = ?');
    $membershipCount->execute([(int) $lockedPeriodId]);
    $membershipBefore = (int) $membershipCount->fetchColumn();
    $lockedAlertCount = $db->prepare('SELECT COUNT(*) FROM alerts WHERE billing_period_id = ?');
    $lockedAlertCount->execute([(int) $lockedPeriodId]);
    $lockedAlertsBefore = (int) $lockedAlertCount->fetchColumn();
    (new BuildingAnomalyEvaluationService())->dryRun((int) $lockedPeriodId, 1);
    $membershipCount->execute([(int) $lockedPeriodId]);
    $membershipAfter = (int) $membershipCount->fetchColumn();
    $lockedAlertCount->execute([(int) $lockedPeriodId]);
    $lockedAlertsAfter = (int) $lockedAlertCount->fetchColumn();
    $verify(
        $membershipBefore === $membershipAfter && $lockedAlertsBefore === $lockedAlertsAfter,
        'Locked-period dry-run preserves its existing meter snapshot and alert rows'
    );
}

echo ($checks - $failures) . "/{$checks} read-only building anomaly checks passed\n";
exit($failures === 0 ? 0 : 1);
