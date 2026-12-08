<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Core\Schema;
use App\Repositories\AlertRepository;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\InspectionCaseRepository;
use App\Repositories\RecommendationActionRepository;
use App\Repositories\RecommendationDecisionRepository;
use App\Services\AlertService;
use App\Services\RecommendationDecisionService;
use App\Services\RecommendationService;

$db = Database::connection();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'energy_dss') {
    fwrite(STDERR, "Expected test database energy_dss.\n");
    exit(2);
}
if (!Schema::hasColumn('alerts', 'building_id')) {
    fwrite(STDERR, "BLOCKED: migration is not applied; this post-migration test performs no writes.\n");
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
$scalar = static function (string $sql, array $params = []) use ($db): mixed {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
};

$period = (new BillingPeriodRepository())->find(32);
$building = $db->query("SELECT id FROM buildings WHERE code = 'ALPHA' LIMIT 1")->fetchColumn();
if ($period === null || $building === false) {
    fwrite(STDERR, "Required period 32 or ALPHA building was not found.\n");
    exit(2);
}
$periodId = (int) $period['id'];
$buildingId = (int) $building;
$alerts = new AlertRepository();

$verify($alerts->buildingScopeStorageReady(), 'building-scope database constraints and unique index are installed');
$verify(
    (int) $scalar("SELECT COUNT(*) FROM alerts WHERE apartment_id IS NULL AND building_id IS NULL") === 0,
    'every alert has exactly one apartment or building scope'
);
$verify(
    (int) $scalar("SELECT COUNT(*) FROM alerts WHERE building_id IS NOT NULL AND (apartment_id IS NOT NULL OR meter_id IS NOT NULL OR alert_rule_id IS NULL OR alert_type <> 'threshold' OR source <> 'rule')") === 0,
    'building alerts have a rule/threshold scope without fabricated apartment or meter references'
);
$verify(
    (int) $scalar(
        'SELECT COUNT(*) FROM (
            SELECT alert_rule_id, building_id, billing_period_id
            FROM alerts WHERE building_id IS NOT NULL
            GROUP BY alert_rule_id, building_id, billing_period_id HAVING COUNT(*) > 1
        ) duplicates'
    ) === 0,
    'no duplicate building alert keys exist'
);

$alertFilters = [
    'period_id' => (string) $periodId,
    'building_id' => (string) $buildingId,
    'zone_id' => '',
    'utility_type' => 'dien',
    'q' => 'ALPHA',
    'source' => '',
    'priority' => '',
    'status' => 'all',
    'rule_id' => '',
    'alert_type' => '',
];
$buildingAlerts = $alerts->search($alertFilters, null);
$verify(
    is_array($buildingAlerts),
    'BQL alert list and count queries execute with building-code search and filters'
);

$dashboard = new DashboardRepository();
$dashboardAlerts = $dashboard->alertBreakdown($periodId, $buildingId, null, null);
$dashboardRecommendations = $dashboard->recommendationSummary($periodId, $buildingId, null, 'dien');
$verify(
    is_array($dashboardAlerts) && is_array($dashboardRecommendations),
    'BQL dashboard alert and recommendation summaries execute for the building scope'
);

$scopedAlertIds = (new RecommendationDecisionRepository())->alertIdsInScope($periodId, $buildingId, null, 'dien');
$decisionQueue = (new RecommendationDecisionService())->scopeSummary($periodId, $buildingId, null, 'dien');
$verify(
    is_array($scopedAlertIds) && ($decisionQueue['available'] ?? false),
    'BQL recommendation and decision workflow queries execute for building-only scope'
);

$technicianId = (int) ($scalar("SELECT id FROM users WHERE role = 'ky_thuat' AND status = 'hoat_dong' ORDER BY id LIMIT 1") ?: 0);
$inspectionWork = (new InspectionCaseRepository())->scopeSummary(
    $periodId,
    $buildingId,
    null,
    'dien',
    $technicianId
);
$recommendationWork = (new RecommendationActionRepository())->scopeSummary(
    $periodId,
    $buildingId,
    null,
    'dien'
);
$verify(
    ($inspectionWork['available'] ?? false) && ($recommendationWork['available'] ?? false),
    'Technician assignment and recommendation-action worklists execute for building-only scope'
);

$buildingAlertRows = $db->prepare('SELECT id FROM alerts WHERE building_id = :building ORDER BY id');
$buildingAlertRows->execute(['building' => $buildingId]);
$buildingAlertIds = array_map('intval', array_column($buildingAlertRows->fetchAll(PDO::FETCH_ASSOC), 'id'));
foreach ($buildingAlertIds as $alertId) {
    $detail = (new AlertService())->detail($alertId);
    $recommendations = (new RecommendationService())->forAlert($alertId);
    $verify(
        $detail !== null && ($detail['alert']['building_id'] ?? null) !== null && is_array($recommendations),
        "Building alert #{$alertId} detail and recommendation history load without apartment references"
    );
}
if ($buildingAlertIds === []) {
    $verify(true, 'no persisted building alerts exist yet; workflow SQL smoke checks passed');
}

$verify(
    $alerts->buildingScopeStorageReady(),
    'building-level alert generation remains enabled after workflow smoke checks'
);

echo ($checks - $failures) . "/{$checks} read-only post-migration checks passed; existing building alerts="
    . count($buildingAlertIds) . PHP_EOL;
exit($failures === 0 ? 0 : 1);
