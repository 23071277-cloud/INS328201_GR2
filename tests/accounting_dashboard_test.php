<?php

declare(strict_types=1);

$testDb = $argv[1] ?? '';
if ($testDb === '' || in_array($testDb, ['energy_dss', 'energy_dss_v2'], true) || !str_contains($testDb, '_test')) {
    fwrite(STDERR, "A disposable database name containing _test is required; this test is read-only.\n");
    exit(2);
}

require dirname(__DIR__) . '/bootstrap.php';
$_ENV['DB_DATABASE'] = $testDb;
restore_error_handler();
restore_exception_handler();

use App\Controllers\DashboardController;
use App\Core\Database;
use App\Repositories\BillingPeriodRepository;
use App\Services\AccountingDashboardService;
use App\Services\PaymentStatusService;

$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $testDb) {
    fwrite(STDERR, "Refusing to run outside the explicitly named test database.\n");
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

function fetchOne(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetch() ?: [];
}

$period = fetchOne($pdo, 'SELECT id FROM billing_periods ORDER BY start_date DESC, id DESC LIMIT 1');
$building = fetchOne($pdo, 'SELECT id FROM buildings ORDER BY id LIMIT 1');
if ($period === [] || $building === []) {
    fwrite(STDERR, "The test database must contain seeded billing periods and buildings.\n");
    exit(2);
}
$zone = fetchOne($pdo, 'SELECT id FROM zones WHERE building_id = ? ORDER BY id LIMIT 1', [(int) $building['id']]);
$periodId = (int) $period['id'];
$buildingId = (int) $building['id'];
$zoneId = $zone === [] ? null : (int) $zone['id'];

$service = new AccountingDashboardService();
$data = $service->build([
    'period_id' => (string) $periodId,
    'building_id' => (string) $buildingId,
    'zone_id' => (string) ($zoneId ?? ''),
]);
$scope = $zoneId === null ? '' : ' AND a.zone_id = :z';
$params = ['p' => $periodId, 'b' => $buildingId];
if ($zoneId !== null) {
    $params['z'] = $zoneId;
}

$expectedAwaiting = (int) (fetchOne(
    $pdo,
    'SELECT COUNT(DISTINCT a.id) AS n
     FROM billing_periods p
     JOIN meters m ON ' . BillingPeriodRepository::METER_ELIGIBILITY_SQL . '
     JOIN apartments a ON a.id = m.apartment_id
     WHERE p.id = :p AND a.building_id = :b' . $scope . '
       AND NOT EXISTS (SELECT 1 FROM apartment_charges c WHERE c.apartment_id = a.id AND c.billing_period_id = p.id)',
    $params
)['n'] ?? 0);
verify('apartment-awaiting-billing KPI matches the selected period/building/zone',
    count($data['awaiting_billing']) === $expectedAwaiting);

$confirmedNames = array_values(config('billing.lockable_statuses'));
$statusParams = [];
$statusIn = [];
foreach ($confirmedNames as $index => $status) {
    $statusIn[] = ':s' . $index;
    $statusParams['s' . $index] = $status;
}
$expectedCharges = fetchOne(
    $pdo,
    'SELECT COUNT(*) AS charge_count,
            COALESCE(SUM(c.status = \'da_tinh\'), 0) AS awaiting_confirmation,
            COALESCE(SUM(CASE WHEN c.status IN (' . implode(', ', $statusIn) . ')
                THEN c.total_due ELSE 0 END), 0) AS billed_total
     FROM apartment_charges c JOIN apartments a ON a.id = c.apartment_id
     WHERE c.billing_period_id = :p AND a.building_id = :b' . $scope,
    $params + $statusParams
);
verify('charge KPIs match independently aggregated selected-scope charges',
    (int) $data['charges']['charge_count'] === (int) ($expectedCharges['charge_count'] ?? 0)
    && (int) $data['charges']['awaiting_confirmation'] === (int) ($expectedCharges['awaiting_confirmation'] ?? 0)
    && abs((float) $data['charges']['billed_total'] - (float) ($expectedCharges['billed_total'] ?? 0)) < 0.01);
verify('recent charge table rows all respect the selected scope',
    count(array_filter($data['recent_charges'], static fn (array $row): bool =>
        (int) $row['building_id'] !== $buildingId || ($zoneId !== null && (int) $row['zone_id'] !== $zoneId)
    )) === 0);

if ($data['payments']['available']) {
    $summary = $data['payments']['summary'];
    $expectedPaymentCount = fetchOne(
        $pdo,
        'SELECT COUNT(*) AS n FROM apartment_charges c JOIN apartments a ON a.id = c.apartment_id
         WHERE c.billing_period_id = :p AND a.building_id = :b' . $scope . '
           AND c.status IN (' . implode(', ', $statusIn) . ')',
        $params + $statusParams
    );
    verify('payment reconciliation charge count uses the selected scope',
        (int) $summary['counts']['charges'] === (int) ($expectedPaymentCount['n'] ?? 0));
    verify('recent payment activity rows all use the selected period/building/zone',
        count(array_filter($data['payments']['recent'], static fn (array $row): bool =>
            (int) $row['billing_period_id'] !== $periodId
            || (int) $row['building_id'] !== $buildingId
            || ($zoneId !== null && (int) $row['zone_id'] !== $zoneId)
        )) === 0);
}

foreach ($data['trend'] as $point) {
    $trendParams = ['p' => (int) $point['id'], 'b' => $buildingId];
    if ($zoneId !== null) {
        $trendParams['z'] = $zoneId;
    }
    $expectedTrend = fetchOne(
        $pdo,
        'SELECT COALESCE(SUM(CASE WHEN c.status IN (' . implode(', ', $statusIn) . ')
                    THEN c.total_due ELSE 0 END), 0) AS billed_total
         FROM apartment_charges c JOIN apartments a ON a.id = c.apartment_id
         WHERE c.billing_period_id = :p AND a.building_id = :b' . $scope,
        $trendParams + $statusParams
    );
    verify('financial trend points use the selected building/zone',
        abs((float) $point['billed_total'] - (float) ($expectedTrend['billed_total'] ?? 0)) < 0.01,
        (string) $point['period_code']);
    if ($data['payments']['available']) {
        $expectedCollected = fetchOne(
            $pdo,
            "SELECT COALESCE(SUM(t.amount), 0) AS collected_total
             FROM payment_transactions t
             JOIN apartment_charges c ON c.id = t.apartment_charge_id
             JOIN billing_periods p ON p.id = c.billing_period_id
             JOIN apartments a ON a.id = c.apartment_id
             WHERE p.id = :p AND a.building_id = :b{$scope}
               AND t.match_status IN ('matched', 'manual_matched')",
            $trendParams
        );
        verify('collected trend is scoped and not multiplied by payment joins',
            abs((float) $point['collected_total'] - (float) ($expectedCollected['collected_total'] ?? 0)) < 0.01,
            (string) $point['period_code']);
    }
}

if ($data['adjustments']['available']) {
    verify('billing adjustment rows use the selected period/building/zone',
        count(array_filter($data['adjustments']['rows'], static fn (array $row): bool =>
            (int) $row['building_id'] !== $buildingId
            || (int) $row['period_id'] !== $periodId
            || ($zoneId !== null && (int) $row['zone_id'] !== $zoneId)
        )) === 0);
}

class DashboardRouteProbe extends DashboardController
{
    public ?string $viewName = null;

    protected function view(string $view, array $data = [], ?string $layout = 'layouts.main'): void
    {
        $this->viewName = $view;
    }
}

function routedDashboard(string $role): ?string
{
    $_SESSION = ['user_id' => 1, 'user_role' => $role, 'username' => $role, 'full_name' => $role];
    $_GET = [];
    $controller = new DashboardRouteProbe();
    $controller->index();

    return $controller->viewName;
}

verify('Accounting role renders its dedicated operational dashboard', routedDashboard('ke_toan') === 'dashboard.accounting');
verify('Technical role renders the operations dashboard', routedDashboard('ky_thuat') === 'dashboard.technical_page');
verify('BQL role retains the DSS decision dashboard', routedDashboard('bql') === 'dashboard.decision');
verify('Technical users retain no invoice approval permission',
    !in_array('ky_thuat', config('permissions.billing.confirm'), true));
verify('BQL decision permission and Accounting billing permission remain unchanged',
    in_array('bql', config('permissions.dashboard.decision'), true)
    && in_array('ke_toan', config('permissions.billing.confirm'), true));

$_SESSION = ['user_id' => 3, 'user_role' => 'ke_toan', 'username' => 'accounting', 'full_name' => 'Accounting'];
$d = $data;
$options = $service->filterOptions($buildingId);
ob_start();
require dirname(__DIR__) . '/resources/views/dashboard/accounting.php';
$accountingHtml = (string) ob_get_clean();
verify('Accounting dashboard renders finance content without BQL decision panels',
    str_contains($accountingHtml, 'Bảng điều khiển kế toán')
    && str_contains($accountingHtml, 'Công nợ chưa thanh toán')
    && str_contains($accountingHtml, 'Hoạt động lập hóa đơn gần đây')
    && !str_contains($accountingHtml, 'Cần BQL quyết định')
    && !str_contains($accountingHtml, 'Trung tâm quyết định'));

exit($failures === [] ? 0 : 1);
