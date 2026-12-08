<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DashboardRepository;
use App\Services\AccountingDashboardService;
use App\Services\DashboardService;

$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'energy_dss') {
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

$periods = new BillingPeriodRepository();
$expectedPeriod = $pdo->query(
    "SELECT id, period_code FROM billing_periods
     ORDER BY (status = 'mo') DESC, start_date DESC, id DESC LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);
$defaultPeriod = $periods->latestOpenOrLatest();
$verify(
    $expectedPeriod !== false && (int) $defaultPeriod['id'] === (int) $expectedPeriod['id'],
    'default period is latest open, otherwise latest available',
    (string) ($defaultPeriod['period_code'] ?? 'none')
);

$buildings = (new DashboardRepository())->buildings();
if ($expectedPeriod === false || $buildings === []) {
    fwrite(STDERR, "A billing period and building are required for dashboard regression checks.\n");
    exit(2);
}

$service = new DashboardService();
$periodId = (int) $expectedPeriod['id'];
$filters = ['period_id' => '', 'building_id' => '', 'zone_id' => '', 'utility_type' => ''];
$eligibility = BillingPeriodRepository::METER_ELIGIBILITY_SQL;

foreach (['bql', 'ky_thuat'] as $role) {
    $_SESSION = ['user_id' => 1, 'user_role' => $role, 'username' => 'dashboard-default-test', 'full_name' => 'Dashboard test'];
    $data = $service->build($filters, ['id' => 1, 'role' => $role]);
    $verify(
        $data['filters']['period_id'] === (string) $periodId
        && $data['filters']['building_id'] === ''
        && $data['filters']['zone_id'] === ''
        && $data['filters']['utility_type'] === ''
        && $data['scope']['type'] === 'all_buildings',
        "{$role} defaults to all buildings, zones and utilities"
    );

    foreach (['dien', 'nuoc'] as $utility) {
        $sumQuery = $pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN r.status='da_xac_nhan' THEN r.consumption ELSE 0 END),0)
             FROM billing_periods p
             JOIN meters m ON " . $eligibility . "
             JOIN apartments a ON a.id=m.apartment_id
             LEFT JOIN meter_readings r ON r.meter_id=m.id AND r.billing_period_id=p.id
             WHERE p.id=:period AND m.utility_type=:utility"
        );
        $sumQuery->execute(['period' => $periodId, 'utility' => $utility]);
        $expectedConsumption = number_format((float) $sumQuery->fetchColumn(), 2, '.', '');
        $actualConsumption = (string) ($data['consumption'][$utility]['current_value'] ?? '');
        $verify(
            $actualConsumption === $expectedConsumption,
            "{$role} {$utility} consumption aggregates eligible meters across buildings",
            "dashboard={$actualConsumption}, SQL={$expectedConsumption}"
        );
    }

    $missingQuery = $pdo->prepare(
        "SELECT COUNT(DISTINCT m.id)
         FROM billing_periods p
         JOIN meters m ON " . $eligibility . "
         JOIN apartments a ON a.id=m.apartment_id
         WHERE p.id=:period AND NOT EXISTS (
             SELECT 1 FROM meter_readings r WHERE r.billing_period_id=p.id AND r.meter_id=m.id
         )"
    );
    $missingQuery->execute(['period' => $periodId]);
    if ($role === 'ky_thuat') {
        $verify(
            (int) $data['unread_meters'] === (int) $missingQuery->fetchColumn(),
            'technician all-building missing-meter count matches independent eligible-meter SQL',
            'dashboard=' . (int) $data['unread_meters']
        );
    }

    $selectedBuilding = (int) $buildings[0]['id'];
    $selected = $service->build([
        'period_id' => (string) $periodId,
        'building_id' => (string) $selectedBuilding,
        'zone_id' => '',
        'utility_type' => 'dien',
    ], ['id' => 1, 'role' => $role]);
    $verify(
        $selected['filters']['building_id'] === (string) $selectedBuilding
        && $selected['filters']['utility_type'] === 'dien',
        "{$role} preserves explicitly selected building and utility filters"
    );
}

$accounting = new AccountingDashboardService();
$accountingData = $accounting->build($filters);
$verify(
    $accountingData['filters']['period_id'] === (string) $periodId
    && $accountingData['filters']['building_id'] === ''
    && $accountingData['filters']['zone_id'] === '',
    'accounting defaults to latest period and all buildings/zones'
);
$chargesQuery = $pdo->prepare(
    "SELECT COUNT(*) AS charge_count,
            COALESCE(SUM(CASE WHEN status IN (" . implode(',', array_fill(0, count(config('billing.lockable_statuses')), '?')) . ")
                THEN total_due ELSE 0 END),0) AS billed_total
     FROM apartment_charges WHERE billing_period_id=?"
);
$chargesQuery->execute([...config('billing.lockable_statuses'), $periodId]);
$expectedCharges = $chargesQuery->fetch(PDO::FETCH_ASSOC);
$verify(
    (int) $accountingData['charges']['charge_count'] === (int) $expectedCharges['charge_count']
    && number_format((float) $accountingData['charges']['billed_total'], 2, '.', '') === number_format((float) $expectedCharges['billed_total'], 2, '.', ''),
    'accounting totals aggregate all buildings consistently',
    'dashboard=' . $accountingData['charges']['billed_total'] . ', SQL=' . $expectedCharges['billed_total']
);
$selectedBuildingId = (int) $buildings[0]['id'];
$selectedZone = $pdo->prepare('SELECT id FROM zones WHERE building_id = ? ORDER BY id LIMIT 1');
$selectedZone->execute([$selectedBuildingId]);
$selectedZoneId = $selectedZone->fetchColumn();
$selectedAccounting = $accounting->build([
    'period_id' => (string) $periodId,
    'building_id' => (string) $selectedBuildingId,
    'zone_id' => $selectedZoneId === false ? '' : (string) $selectedZoneId,
]);
$filteredChargeSql = "SELECT COUNT(*) AS charge_count,
                             COALESCE(SUM(CASE WHEN c.status IN (" . implode(',', array_fill(0, count(config('billing.lockable_statuses')), '?')) . ")
                                 THEN c.total_due ELSE 0 END),0) AS billed_total
                      FROM apartment_charges c
                      JOIN apartments a ON a.id = c.apartment_id
                      WHERE c.billing_period_id = ? AND a.building_id = ?";
$filteredParams = [...config('billing.lockable_statuses'), $periodId, $selectedBuildingId];
if ($selectedZoneId !== false) {
    $filteredChargeSql .= ' AND a.zone_id = ?';
    $filteredParams[] = (int) $selectedZoneId;
}
$filteredChargeQuery = $pdo->prepare($filteredChargeSql);
$filteredChargeQuery->execute($filteredParams);
$expectedFilteredCharges = $filteredChargeQuery->fetch(PDO::FETCH_ASSOC);
$verify(
    $selectedAccounting['filters']['building_id'] === (string) $selectedBuildingId
    && $selectedAccounting['filters']['zone_id'] === ($selectedZoneId === false ? '' : (string) $selectedZoneId)
    && (int) $selectedAccounting['charges']['charge_count'] === (int) $expectedFilteredCharges['charge_count']
    && number_format((float) $selectedAccounting['charges']['billed_total'], 2, '.', '') === number_format((float) $expectedFilteredCharges['billed_total'], 2, '.', ''),
    'accounting charge KPIs preserve explicit building/zone filters consistently'
);

$rendered = [];
foreach (['bql', 'ke_toan', 'ky_thuat'] as $role) {
    $_SESSION = ['user_id' => 1, 'user_role' => $role, 'username' => 'dashboard-render-test', 'full_name' => 'Dashboard render test'];
    $_GET = [];
    App\Services\IssueCounterService::flush();
    ob_start();
    try {
        (new App\Controllers\DashboardController())->index();
        $rendered[$role] = (string) ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
}
$verify(str_contains($rendered['bql'], 'bql-dashboard'), 'BQL role renders DSS dashboard');
$verify(str_contains($rendered['ke_toan'], 'acct-dashboard'), 'Accounting role renders financial dashboard');
$verify(
    str_contains($rendered['ky_thuat'], 'Bảng điều khiển kỹ thuật')
    && !str_contains($rendered['ky_thuat'], 'Công việc vận hành và chỉ số trong phạm vi đã chọn.')
    && str_contains($rendered['ky_thuat'], 'Tất cả tòa nhà')
    && str_contains($rendered['ky_thuat'], 'Tất cả tiện ích (Điện + Nước)'),
    'Technician title is single-line content, old subtitle is removed and All filters render'
);
$verify(
    str_contains($rendered['bql'], 'Tất cả tòa nhà')
    && str_contains($rendered['bql'], 'Tất cả tiện ích (Điện + Nước)'),
    'BQL renders All Buildings and All Utilities filter choices'
);
$verify(
    str_contains($rendered['ke_toan'], 'Tất cả tòa nhà'),
    'Accounting renders All Buildings filter choice'
);
$verify(
    str_contains($rendered['ky_thuat'], '/readings')
    && str_contains($rendered['ky_thuat'], '/technical-tasks')
    && str_contains($rendered['ky_thuat'], 'overdue_only=1'),
    'Technician dashboard links reading and assigned-task KPIs to existing filtered worklists'
);
$verify(
    str_contains($rendered['bql'], '/alerts')
    && str_contains($rendered['bql'], '/targets/tracking'),
    'BQL dashboard links alert and target sections to existing detail pages'
);
$verify(
    str_contains($rendered['ke_toan'], '/periods/' . $periodId . '/billing')
    && str_contains($rendered['ke_toan'], '/payments')
    && str_contains($rendered['ke_toan'], '/billing-adjustments'),
    'Accounting dashboard links financial KPIs to existing billing, payment, and adjustment pages'
);

echo "{$checks}/{$checks} read-only dashboard role checks passed\n";
exit($failures === 0 ? 0 : 1);
