<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Repositories\AlertRepository;
use App\Repositories\BillingPeriodRepository;
use App\Services\AlertEvaluationService;
use App\Services\ConsumptionComparisonService;
use App\Services\ScopeConsumptionService;

$db = Database::connection();
$period = (new BillingPeriodRepository())->find(32);
$rule = $db->query('SELECT * FROM alert_rules WHERE id = 1')->fetch(PDO::FETCH_ASSOC);

if ($period === null || $rule === false) {
    fwrite(STDERR, "FAIL: Required saved period 32 or anomaly rule #1 was not found.\n");
    exit(1);
}

$baselineQuery = $db->prepare(
    "SELECT b.id, b.scope_type, b.scope_id, b.utility_type, b.method, b.manual_value, b.computed_value,
            b.effective_date, b.status, bu.code AS building_code, bu.name AS building_name
     FROM baselines b
     LEFT JOIN buildings bu ON b.scope_type = 'building' AND bu.id = b.scope_id
     WHERE b.utility_type = :utility AND b.status = 'hieu_luc' AND b.effective_date <= :end_date
     ORDER BY b.effective_date DESC, b.id DESC"
);
$baselineQuery->execute(['utility' => $rule['utility_type'], 'end_date' => $period['end_date']]);
$baselines = $baselineQuery->fetchAll(PDO::FETCH_ASSOC);
$effectiveBuildingBaselines = [];
foreach ($baselines as $baseline) {
    if ($baseline['scope_type'] === 'building' && !array_key_exists((int) $baseline['scope_id'], $effectiveBuildingBaselines)) {
        $effectiveBuildingBaselines[(int) $baseline['scope_id']] = $baseline;
    }
}

$objects = (new AlertRepository())->metersForRule(
    $rule['utility_type'],
    $rule['scope_type'],
    $rule['scope_value'],
    (int) $period['id']
);
$comparison = new ConsumptionComparisonService();
$meterDtos = [];
foreach ($objects as $object) {
    $dto = $comparison->compare('meter', (int) $object['meter_id'], $rule['utility_type'], (int) $period['id']);
    $meterDtos[] = ['object' => $object, 'dto' => $dto];
}

$buildingQuery = $db->prepare(
    "SELECT id, code, name FROM buildings WHERE status = 'hoat_dong' ORDER BY id"
);
$buildingQuery->execute();
$buildings = $buildingQuery->fetchAll(PDO::FETCH_ASSOC);
$buildingMeasurements = [];
$consumption = new ScopeConsumptionService();
foreach ($buildings as $building) {
    $measurement = $consumption->measure('building', (int) $building['id'], $rule['utility_type'], $period);
    $dto = $comparison->compare('building', (int) $building['id'], $rule['utility_type'], (int) $period['id']);
    $buildingMeasurements[] = [
        'building_id' => (int) $building['id'],
        'building_code' => $building['code'],
        'measurement' => $measurement,
        'comparison' => $dto,
    ];
}

$alertCountQuery = $db->prepare('SELECT COUNT(*) FROM alerts WHERE alert_rule_id = :rule AND billing_period_id = :period');
$alertCountQuery->execute(['rule' => $rule['id'], 'period' => $period['id']]);
$alertsBefore = (int) $alertCountQuery->fetchColumn();
$dryRun = (new AlertEvaluationService())->evaluatePeriod((int) $period['id'], (int) $rule['id'], true);
$alertCountQuery->execute(['rule' => $rule['id'], 'period' => $period['id']]);
$alertsAfter = (int) $alertCountQuery->fetchColumn();

echo 'PERIOD ' . json_encode([
    'id' => (int) $period['id'],
    'code' => $period['period_code'],
    'start_date' => $period['start_date'],
    'end_date' => $period['end_date'],
    'status' => $period['status'],
], JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo 'RULE ' . json_encode(array_intersect_key($rule, array_flip([
    'id', 'name', 'measure_type', 'utility_type', 'compare_base', 'scope_type',
    'scope_value', 'threshold_value', 'status',
])), JSON_UNESCAPED_UNICODE) . PHP_EOL;
foreach ($baselines as $baseline) {
    echo 'EFFECTIVE_BASELINE ' . json_encode($baseline, JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
echo 'METER_OBJECT_COUNT ' . count($objects) . PHP_EOL;
echo 'METER_DTO_SUMMARY ' . json_encode([
    'count' => count($meterDtos),
    'statuses' => array_count_values(array_column(array_column($meterDtos, 'dto'), 'data_status')),
    'baseline_ids' => array_count_values(array_map(
        static fn (array $candidate): string => (string) ($candidate['dto']['baseline_id'] ?? 'none'),
        $meterDtos
    )),
], JSON_UNESCAPED_UNICODE) . PHP_EOL;
foreach ($meterDtos as $candidate) {
    if (($candidate['dto']['baseline_id'] ?? null) === null) {
        echo 'METER_SCOPE_CHECK ' . json_encode([
            'building_code' => $candidate['object']['building_code'],
            'meter_code' => $candidate['object']['meter_code'],
            'effective_meter_baseline' => null,
            'effective_building_baseline_id' => isset($effectiveBuildingBaselines[(int) $candidate['object']['building_id']])
                ? (int) $effectiveBuildingBaselines[(int) $candidate['object']['building_id']]['id']
                : null,
        ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
}
foreach ($buildingMeasurements as $measurement) {
    echo 'BUILDING_MEASUREMENT ' . json_encode($measurement, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    $expectedBaseline = $effectiveBuildingBaselines[$measurement['building_id']] ?? null;
    if ($expectedBaseline !== null && (int) ($measurement['comparison']['baseline_id'] ?? 0) !== (int) $expectedBaseline['id']) {
        fwrite(STDERR, "FAIL: Building comparison did not select its effective building baseline.\n");
        exit(1);
    }
}
echo 'DRY_RUN_SUMMARY ' . json_encode([
    'evaluated' => $dryRun['evaluated'],
    'would_create' => count($dryRun['would_create']),
    'skipped' => $dryRun['skipped'],
], JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo "ALERT_WRITE_CHECK before={$alertsBefore} after={$alertsAfter}\n";
$buildingBaselineSkips = 0;
foreach ($dryRun['skipped'] as $reason => $count) {
    if (str_contains($reason, 'baseline cấp tòa nhà') && str_contains($reason, 'không áp dụng')) {
        $buildingBaselineSkips += $count;
    }
}
if ($buildingBaselineSkips === 0 || $dryRun['evaluated'] !== count($objects)
    || $dryRun['would_create'] !== [] || $alertsBefore !== $alertsAfter) {
    fwrite(STDERR, "FAIL: Scope-safe meter dry-run did not report the expected building-baseline mismatch.\n");
    exit(1);
}
echo "PASS: Building baseline was not applied to meter candidates; mismatched scope was reported explicitly.\n";
