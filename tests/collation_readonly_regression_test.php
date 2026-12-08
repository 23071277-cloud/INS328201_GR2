<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$pdo = App\Core\Database::connection();
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($database !== 'energy_dss') {
    fwrite(STDERR, "Expected read-only test database energy_dss; got {$database}.\n");
    exit(2);
}

$checks = [];
$check = static function (string $name, callable $run) use (&$checks): void {
    try {
        $run();
        $checks[] = [$name, true, ''];
    } catch (Throwable $e) {
        $checks[] = [$name, false, $e->getMessage()];
    }
};

$metadata = $pdo->prepare(
    "SELECT COLLATION_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'audit_logs' AND COLUMN_NAME = 'entity_id'"
);
$metadata->execute();
$entityIdCollation = $metadata->fetchColumn();
$check('audit_logs.entity_id collation is known', static function () use ($entityIdCollation): void {
    if ($entityIdCollation !== 'utf8mb4_general_ci') {
        throw new RuntimeException('Expected utf8mb4_general_ci, got ' . (string) $entityIdCollation . '.');
    }
});

$periodId = (int) $pdo->query('SELECT id FROM billing_periods ORDER BY id LIMIT 1')->fetchColumn();
if ($periodId < 1) {
    fwrite(STDERR, "No existing billing period is available for read-only SQL tests.\n");
    exit(2);
}

$check('audit reading ID comparison uses explicit column-compatible collation', static function () use ($pdo): void {
    $pdo->query(
        "SELECT COUNT(*) FROM meter_readings r
         WHERE EXISTS (
             SELECT 1 FROM audit_logs l
             WHERE l.entity_type = 'meter_reading'
               AND l.entity_id = CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
               AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING',
                   'RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
         )"
    )->fetchColumn();
});

$check('consumption totals for electricity and water execute', static function () use ($periodId): void {
    $repository = new App\Repositories\ConsumptionAnalyticsRepository();
    $repository->consumptionByScope('building', 'dien', $periodId);
    $repository->consumptionByScope('building', 'nuoc', $periodId);
});

$check('period statistics and meter lists execute', static function () use ($periodId): void {
    $repository = new App\Repositories\BillingPeriodRepository();
    $repository->stats($periodId);
    $repository->activeMeters($periodId);
    $repository->pendingMeters($periodId);
});

$check('reading worklist and approval counts execute', static function () use ($periodId): void {
    (new App\Repositories\MeterReadingRepository())->worklistOfPeriod($periodId);
    (new App\Repositories\IssueCounterRepository())->draftReadings();
});

$dashboardCases = [
    'bql' => ['BQL decision dashboard', 'bql-dashboard'],
    'ke_toan' => ['Accounting dashboard', 'acct-dashboard'],
    'ky_thuat' => ['Technician dashboard', 'bql-dashboard--technical'],
];
foreach ($dashboardCases as $role => [$label, $marker]) {
    $check('/dashboard renders ' . $label, static function () use ($role, $marker): void {
        $_SESSION = [
            'user_id' => 1,
            'username' => 'readonly-regression',
            'full_name' => 'Read-only regression',
            'user_role' => $role,
        ];
        $_GET = [];
        App\Services\IssueCounterService::flush();
        ob_start();
        try {
            (new App\Controllers\DashboardController())->index();
            $html = (string) ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        if (!str_contains($html, $marker)) {
            throw new RuntimeException('Role-specific dashboard marker was not rendered.');
        }
    });
}

$failures = 0;
foreach ($checks as [$name, $passed, $message]) {
    echo ($passed ? 'PASS' : 'FAIL') . " {$name}";
    if (!$passed) {
        echo " — {$message}";
        $failures++;
    }
    echo PHP_EOL;
}
echo sprintf("%d/%d read-only SQL checks passed\n", count($checks) - $failures, count($checks));
exit($failures === 0 ? 0 : 1);
