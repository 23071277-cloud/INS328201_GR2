<?php

declare(strict_types=1);

/**
 * Read-only, repeatable preflight for the requested demo periods.
 * `--apply` intentionally refuses while protected deletion, retroactive-baseline,
 * or approved-reading consistency blockers exist. It never changes data itself.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';

use App\Core\Database;

$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'energy_dss') {
    fwrite(STDERR, "Refusing: connected database is not energy_dss.\n");
    exit(2);
}

$periods = $pdo->query("SELECT id,period_code,status,locked_at,reopened_at FROM billing_periods WHERE period_code BETWEEN '04/2026' AND '12/2026' ORDER BY start_date")->fetchAll();
$targetIds = $pdo->query("SELECT id FROM billing_periods WHERE period_code IN ('10/2026','11/2026','12/2026')")->fetchAll(PDO::FETCH_COLUMN);
$in = $targetIds === [] ? '0' : implode(',', array_map('intval', $targetIds));
$protected = [
    'locked_periods' => (int) $pdo->query("SELECT COUNT(*) FROM billing_periods WHERE id IN ({$in}) AND (status='da_khoa' OR locked_at IS NOT NULL)")->fetchColumn(),
    'charges' => (int) $pdo->query("SELECT COUNT(*) FROM apartment_charges WHERE billing_period_id IN ({$in})")->fetchColumn(),
    'payments' => (int) $pdo->query("SELECT COUNT(*) FROM payment_transactions pt JOIN apartment_charges c ON c.id=pt.apartment_charge_id WHERE c.billing_period_id IN ({$in})")->fetchColumn(),
    'immutable_adjustments' => (int) $pdo->query("SELECT COUNT(*) FROM billing_adjustment_requests x JOIN apartment_charges c ON c.id=x.charge_id WHERE c.billing_period_id IN ({$in})")->fetchColumn(),
    'immutable_reconciliations' => (int) $pdo->query("SELECT COUNT(*) FROM billing_reconciliations x JOIN apartment_charges c ON c.id=x.charge_id WHERE c.billing_period_id IN ({$in})")->fetchColumn(),
    'immutable_debits' => (int) $pdo->query("SELECT COUNT(*) FROM supplementary_debits x JOIN apartment_charges c ON c.id=x.charge_id WHERE c.billing_period_id IN ({$in})")->fetchColumn(),
    'immutable_revisions' => (int) $pdo->query("SELECT COUNT(*) FROM recommendation_revisions rr JOIN alerts a ON a.id=rr.alert_id WHERE a.billing_period_id IN ({$in})")->fetchColumn(),
];
$inconsistent = $pdo->query("SELECT p.period_code,COUNT(*) n FROM meter_readings r JOIN billing_periods p ON p.id=r.billing_period_id JOIN meters m ON m.id=r.meter_id JOIN apartments a ON a.id=m.apartment_id WHERE a.building_id=5 AND a.zone_id=8 AND p.period_code IN ('07/2026','08/2026') AND ABS(r.consumption-(r.current_reading-r.previous_reading))>0.005 GROUP BY p.id")->fetchAll();
$latestLocked = $pdo->query("SELECT MAX(end_date) FROM billing_periods WHERE status='da_khoa'")->fetchColumn();
$meterCount = (int) $pdo->query("SELECT COUNT(*) FROM meters m JOIN apartments a ON a.id=m.apartment_id WHERE a.building_id=5 AND a.zone_id=8 AND m.status='hoat_dong' AND a.status='hoat_dong'")->fetchColumn();

$plan = [
    'mode' => in_array('--apply', $argv, true) ? 'apply-requested-but-blocked' : 'preview',
    'periods' => $periods,
    'delete_preview' => $protected,
    'create_if_missing' => ['04/2026','05/2026','06/2026'],
    'preserve' => ['07/2026','08/2026','09/2026'],
    'proposed_new_readings' => 3 * $meterCount,
    'continuity' => 'To meet existing 07 previous_reading values, all 04-06 current readings must remain at each meter initial_reading.',
    'approved_reading_conflicts' => $inconsistent,
    'baseline_cutoff' => $latestLocked,
    'baseline_blocker' => 'BaselineService rejects effective dates on or before the latest locked-period end date.',
    'proposed_targets_after_approval' => [
        '07/2026' => ['dien' => '1350.00', 'nuoc' => '100.00'],
        '08/2026' => ['dien' => '1400.00', 'nuoc' => '125.00'],
    ],
];
echo json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;

if (in_array('--apply', $argv, true)) {
    fwrite(STDERR, "BLOCKED: no business data written. Resolve/approve protected-period retention, retroactive baseline limits, and approved 07-08 reading inconsistencies first.\n");
    exit(3);
}
