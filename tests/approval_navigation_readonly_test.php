<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Services\BillingPeriodService;

$pdo = Database::connection();
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($database !== 'energy_dss') {
    fwrite(STDERR, "Expected read-only test database energy_dss; got {$database}.\n");
    exit(2);
}

$service = new BillingPeriodService();
$all = $service->approvalPeriodChoices();
$open = $all['open'];
$historical = $all['historical'];
$period31 = $service->find(31);
$period1 = $service->find(1);
$latestOpen = $open[0] ?? null;
$results = [
    'period 31 is open and remains the selected preferred period' => $period31 !== null
        && in_array($period31['status'], ['mo', 'mo_lai'], true)
        && ($service->approvalNavigationPeriod(31)['id'] ?? null) == 31,
    'locked period 1 never overrides an available open period' => $period1 !== null
        && !in_array($period1['status'], ['mo', 'mo_lai'], true)
        && $latestOpen !== null
        && ($service->approvalNavigationPeriod(1)['id'] ?? null) == $latestOpen['id'],
    'default target is the latest open period, not the latest historical period' => $latestOpen !== null
        && ($service->approvalNavigationPeriod()['id'] ?? null) == $latestOpen['id'],
    'period choices separate approval-enabled periods from historical periods' => array_reduce(
        $open,
        static fn (bool $valid, array $period): bool => $valid && in_array($period['status'], ['mo', 'mo_lai'], true),
        true
    ) && array_reduce(
        $historical,
        static fn (bool $valid, array $period): bool => $valid && !in_array($period['status'], ['mo', 'mo_lai'], true),
        true
    ),
];

$failures = 0;
foreach ($results as $name => $passed) {
    echo ($passed ? 'PASS' : 'FAIL') . ' ' . $name . PHP_EOL;
    if (!$passed) {
        $failures++;
    }
}
echo sprintf("%d/%d read-only approval navigation checks passed\n", count($results) - $failures, count($results));
exit($failures === 0 ? 0 : 1);
