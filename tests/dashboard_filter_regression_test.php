<?php

declare(strict_types=1);

$testDb = $argv[1] ?? '';
if ($testDb === '' || in_array($testDb, ['energy_dss', 'energy_dss_v2'], true)) {
    fwrite(STDERR, "A temporary database name is required.\n");
    exit(2);
}

require dirname(__DIR__) . '/bootstrap.php';
$_ENV['DB_DATABASE'] = $testDb;
restore_error_handler();
restore_exception_handler();

use App\Core\Database;
use App\Repositories\AlertRepository;
use App\Services\DashboardService;

$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $testDb) {
    fwrite(STDERR, "Refusing to run outside the temporary database.\n");
    exit(2);
}

$failures = [];
function verify(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($detail !== '' ? ' -- ' . $detail : '') . PHP_EOL;
    if (!$ok) {
        $failures[] = $name;
    }
}

function scalar(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

$currentStart = (new DateTimeImmutable('first day of this month'))->modify('-1 month');
$lockedStart = $currentStart->modify('-1 month');
$insertPeriod = $pdo->prepare('INSERT INTO billing_periods (period_code, start_date, end_date, status) VALUES (?, ?, ?, ?)');
$insertPeriod->execute([$currentStart->format('m/Y'), $currentStart->format('Y-m-01'), $currentStart->format('Y-m-t'), 'mo']);
$openPeriodId = (int) $pdo->lastInsertId();
$insertPeriod->execute([$lockedStart->format('m/Y'), $lockedStart->format('Y-m-01'), $lockedStart->format('Y-m-t'), 'da_khoa']);
$lockedPeriodId = (int) $pdo->lastInsertId();
$julyStart = new DateTimeImmutable('2026-07-01');
$insertPeriod->execute(['07/2026', '2026-07-01', '2026-07-31', 'da_khoa']);
$julyPeriodId = (int) $pdo->lastInsertId();
$insertPeriod->execute(['01/2027', '2027-01-01', '2027-01-31', 'mo']);
$january2027PeriodId = (int) $pdo->lastInsertId();

$insertAlert = $pdo->prepare("INSERT INTO alerts (apartment_id, billing_period_id, utility_type, source, description, priority, status, created_by, created_at) VALUES (1, ?, ?, 'thu_cong', ?, ?, 'moi', 2, ?)");
$electricIds = [];
for ($i = 1; $i <= 9; $i++) {
    $insertAlert->execute([$openPeriodId, 'dien', 'filter-electric-' . $i, 'cao', sprintf('%s 08:%02d:00', $currentStart->format('Y-m-01'), $i)]);
    $electricIds[] = (int) $pdo->lastInsertId();
}
$waterIds = [];
for ($i = 1; $i <= 6; $i++) {
    $insertAlert->execute([$openPeriodId, 'nuoc', 'filter-water-' . $i, 'trung_binh', sprintf('%s 09:%02d:00', $currentStart->format('Y-m-01'), $i)]);
    $waterIds[] = (int) $pdo->lastInsertId();
}

$ruleId = scalar($pdo, 'SELECT id FROM recommendation_rules ORDER BY id LIMIT 1');
$insertRecommendation = $pdo->prepare('INSERT INTO recommendations (alert_id, recommendation_rule_id, recommendation_text, created_at) VALUES (?, ?, ?, ?)');
foreach ($waterIds as $i => $alertId) {
    $insertRecommendation->execute([$alertId, $ruleId, 'filter-water-rec-' . ($i + 1), sprintf('%s 10:%02d:00', $currentStart->format('Y-m-01'), $i + 1)]);
}

$filter = static fn (int $periodId, string $utility): array => [
    'period_id' => (string) $periodId,
    'building_id' => '1',
    'zone_id' => '',
    'utility_type' => $utility,
];
$user = ['id' => 1, 'role' => 'bql'];
$_SESSION = ['user_id' => 1, 'user_role' => 'bql', 'username' => 'bql', 'full_name' => 'BQL'];
$dashboard = new DashboardService();
$electric1 = $dashboard->build($filter($openPeriodId, 'dien'), $user);
$water = $dashboard->build($filter($openPeriodId, 'nuoc'), $user);
$electric2 = $dashboard->build($filter($openPeriodId, 'dien'), $user);
$julyElectric = $dashboard->build($filter($julyPeriodId, 'dien'), $user);
$julyWater = $dashboard->build($filter($julyPeriodId, 'nuoc'), $user);
$futureJanuary = $dashboard->build($filter($january2027PeriodId, 'dien'), $user);

$repositoryFilters = [
    'period_id' => (string) $openPeriodId,
    'building_id' => '1',
    'zone_id' => '',
    'utility_type' => '',
    'status' => 'open',
    'q' => '',
    'source' => '',
    'priority' => '',
    'alert_type' => '',
    'rule_id' => '',
];
$legacyMixedTop = (new AlertRepository())->search($repositoryFilters, null, 8);
$independentWaterAlerts = scalar($pdo, "SELECT COUNT(DISTINCT al.id) FROM alerts al JOIN apartments a ON a.id = al.apartment_id WHERE al.billing_period_id = ? AND a.building_id = ? AND al.utility_type = ? AND al.status <> 'da_dong'", [$openPeriodId, 1, 'nuoc']);
$independentWaterRecommendations = scalar($pdo, 'SELECT COUNT(DISTINCT x.id) FROM recommendations x JOIN alerts al ON al.id = x.alert_id JOIN apartments a ON a.id = al.apartment_id WHERE al.billing_period_id = ? AND a.building_id = ? AND al.utility_type = ?', [$openPeriodId, 1, 'nuoc']);
$independentWaterRecommendationAlerts = scalar($pdo, 'SELECT COUNT(DISTINCT x.alert_id) FROM recommendations x JOIN alerts al ON al.id = x.alert_id JOIN apartments a ON a.id = al.apartment_id WHERE al.billing_period_id = ? AND a.building_id = ? AND al.utility_type = ?', [$openPeriodId, 1, 'nuoc']);

verify('water alert excluded by old mixed LIMIT is present after scoped query',
    !in_array($waterIds[0], array_map('intval', array_column($legacyMixedTop, 'id')), true)
    && in_array($waterIds[0], array_map('intval', array_column($water['alerts']['top'], 'id')), true));
verify('queue count matches independent unbounded query',
    $water['alerts']['filtered_total'] === $independentWaterAlerts
    && count($water['alerts']['top']) === min(8, $independentWaterAlerts),
    "dashboard={$water['alerts']['filtered_total']}, sql={$independentWaterAlerts}");
verify('queue rows contain only the applied utility',
    array_unique(array_column($water['alerts']['top'], 'utility_type')) === ['nuoc']
    && array_unique(array_column($electric1['alerts']['top'], 'utility_type')) === ['dien']);
verify('recommendation total is independent from recent five',
    $independentWaterRecommendations === 6
    && $water['recommendations']['total'] === $independentWaterRecommendations
    && count($water['recommendations']['recent']) === 5);
verify('recommendation alert count is distinct and matches independent query',
    $water['recommendations']['alerts'] === $independentWaterRecommendationAlerts
    && count(array_unique(array_column($water['recommendations']['recent'], 'id'))) === 5);
verify('electric-water-electric returns stable electric scope',
    $electric1['alerts']['filtered_total'] === $electric2['alerts']['filtered_total']
    && array_column($electric1['alerts']['top'], 'id') === array_column($electric2['alerts']['top'], 'id')
    && $electric1['recommendations']['total'] === $electric2['recommendations']['total']);
verify('selected September period ends both utility trends at September in chronological order',
    array_key_last($electric1['trend']['dien']) === $currentStart->format('m/Y')
    && array_key_last($water['trend']['nuoc']) === $currentStart->format('m/Y')
    && count($electric1['trend']['dien']) === 6 && count($water['trend']['nuoc']) === 6);
verify('selected July 2026 ends both utility trends at July 2026',
    array_key_last($julyElectric['trend']['dien']) === '07/2026'
    && array_key_last($julyWater['trend']['nuoc']) === '07/2026'
    && array_key_first($julyElectric['trend']['dien']) === '02/2026'
    && array_key_first($julyWater['trend']['nuoc']) === '02/2026');
verify('January 2027 remains unavailable under the existing completed-period window',
    $futureJanuary['defaulted'] === true && ($futureJanuary['period']['period_code'] ?? '') !== '01/2027');

$locked = $dashboard->build($filter($lockedPeriodId, 'nuoc'), $user);
verify('empty locked period remains locked and returns empty scoped lists',
    ($locked['period']['status'] ?? '') === 'da_khoa'
    && $locked['alerts']['filtered_total'] === 0
    && $locked['alerts']['top'] === []
    && $locked['recommendations']['total'] === 0
    && $locked['recommendations']['recent'] === []);

exit($failures === [] ? 0 : 1);
