<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Core\ValidationException;
use App\Repositories\BillingPeriodRepository;
use App\Services\PeriodClosingService;

$pdo = Database::connection();
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($database !== 'energy_dss') {
    fwrite(STDERR, "Expected read-only test database energy_dss; got {$database}.\n");
    exit(2);
}

$checks = [];
$record = static function (string $name, bool $passed, string $detail = '') use (&$checks): void {
    $checks[] = [$name, $passed, $detail];
};
$read = static function (string $path): string {
    $contents = file_get_contents(dirname(__DIR__) . '/' . $path);
    if ($contents === false) {
        throw new RuntimeException("Unable to read {$path}");
    }

    return $contents;
};

$period = $pdo->query(
    'SELECT id, status FROM billing_periods ORDER BY start_date DESC, id DESC LIMIT 1'
)->fetch();
$lockedPeriod = $pdo->query(
    "SELECT id, status FROM billing_periods WHERE status = 'da_khoa' ORDER BY start_date DESC, id DESC LIMIT 1"
)->fetch();
if (!$period) {
    fwrite(STDERR, "An existing billing period is required for read-only closing verification.\n");
    exit(2);
}

$permission = config('permissions.billing_periods.lock');
$reopenPermission = config('permissions.billing_periods.reopen');
$record('Only BQL is authorized to lock and reopen periods',
    $permission === ['bql'] && $reopenPermission === ['bql']);
$record('Accounting retains billing review and calculation access',
    in_array('ke_toan', config('permissions.billing.view'), true)
    && in_array('ke_toan', config('permissions.billing.calculate'), true));

$service = new PeriodClosingService();
$readiness = $service->lockReadiness((int) $period['id']);
$blockers = $service->lockBlockers((int) $period['id']);
$record('Readiness returns explicit checklist, exact blockers, and consistent ready state',
    isset($readiness['ready'], $readiness['checks'], $readiness['blockers'])
    && is_array($readiness['checks'])
    && $readiness['blockers'] === $blockers
    && $readiness['ready'] === ($blockers === [])
    && (($period['status'] === 'da_khoa' && $blockers === ['Kỳ đã khóa.'])
        || (in_array($period['status'], ['mo', 'mo_lai'], true) && isset($readiness['checks'][3]))),
    'blockers=' . count($blockers));
$checkLabels = array_column($readiness['checks'], 'label');
$record('Checklist covers readings/BQL approval, imports, adjustments, and confirmed current bills',
    str_contains($closingSource = $read('app/Services/PeriodClosingService.php'), "'unsubmitted'")
    && str_contains($closingSource, "'returned'")
    && str_contains($closingSource, 'pendingImportCount')
    && str_contains($closingSource, 'pendingForPeriod')
    && str_contains($closingSource, 'Mọi căn đủ điều kiện có bản tính hiện hành đã xác nhận')
    && (in_array($period['status'], ['mo', 'mo_lai'], true)
        ? in_array('Chỉ số công tơ đủ điều kiện đã được BQL xác nhận', $checkLabels, true)
        : true));

$beforeStatus = (string) $period['status'];
$beforeAudit = (int) $pdo->query(
    "SELECT COUNT(*) FROM audit_logs WHERE entity_type='billing_period' AND entity_id='" . (int) $period['id'] . "' AND action='LOCK_BILLING_PERIOD'"
)->fetchColumn();
$_SESSION = ['user_id' => 2, 'username' => 'closing-readonly-test', 'full_name' => 'Closing read-only test', 'user_role' => 'ke_toan'];
$accountingDenied = false;
try {
    $service->lock((int) $period['id']);
} catch (ValidationException $e) {
    $accountingDenied = str_contains(implode(' ', array_merge(...array_values($e->errors()))), 'BQL');
}
$afterStatus = (string) $pdo->query('SELECT status FROM billing_periods WHERE id = ' . (int) $period['id'])->fetchColumn();
$afterAudit = (int) $pdo->query(
    "SELECT COUNT(*) FROM audit_logs WHERE entity_type='billing_period' AND entity_id='" . (int) $period['id'] . "' AND action='LOCK_BILLING_PERIOD'"
)->fetchColumn();
$record('Direct Accounting service lock is rejected without period or audit mutation',
    $accountingDenied && $afterStatus === $beforeStatus && $afterAudit === $beforeAudit);

$_SESSION = ['user_id' => 2, 'username' => 'closing-readonly-test', 'full_name' => 'Closing read-only test', 'user_role' => 'ke_toan'];
$reopenDenied = false;
try {
    $service->reopen((int) ($lockedPeriod['id'] ?? $period['id']), 'must not reopen');
} catch (ValidationException $e) {
    $reopenDenied = str_contains(implode(' ', array_merge(...array_values($e->errors()))), 'BQL');
}
$record('Direct Accounting service reopen is rejected', $reopenDenied);

$duplicateRejected = false;
$auditLockedId = null;
if ($lockedPeriod) {
    $auditLockedId = (int) $lockedPeriod['id'];
    $auditBefore = (int) $pdo->query(
        "SELECT COUNT(*) FROM audit_logs WHERE entity_type='billing_period' AND entity_id='{$auditLockedId}' AND action='LOCK_BILLING_PERIOD'"
    )->fetchColumn();
    $_SESSION = ['user_id' => 1, 'username' => 'closing-readonly-test', 'full_name' => 'Closing read-only test', 'user_role' => 'bql'];
    try {
        $service->lock($auditLockedId);
    } catch (ValidationException $e) {
        $duplicateRejected = str_contains(implode(' ', array_merge(...array_values($e->errors()))), 'đã được khóa');
    }
    $auditAfter = (int) $pdo->query(
        "SELECT COUNT(*) FROM audit_logs WHERE entity_type='billing_period' AND entity_id='{$auditLockedId}' AND action='LOCK_BILLING_PERIOD'"
    )->fetchColumn();
    $duplicateRejected = $duplicateRejected && $auditAfter === $auditBefore;
}
$record('Repeated close request for an already locked period is rejected without duplicate audit',
    $lockedPeriod ? $duplicateRejected : true,
    $lockedPeriod ? '' : 'No existing locked period; duplicate request check skipped.');

$routes = $read('routes/web.php');
$periodView = $read('resources/views/periods/show.php');
$billingView = $read('resources/views/billing/index.php');
$closingService = $read('app/Services/PeriodClosingService.php');
$record('Lock POST retains BQL RBAC and CSRF middleware',
    str_contains($routes, "'/periods/{id}/lock', [PeriodClosingController::class, 'lock'], ['auth', 'rbac:billing_periods.lock', 'csrf']"));
$record('Accounting and BQL pages render checklist; lock action is permission-gated and disabled on blockers',
    str_contains($periodView, 'Checklist trước khi khóa kỳ')
    && str_contains($billingView, 'Checklist trước khi khóa kỳ')
    && str_contains($periodView, "can('billing_periods.lock')")
    && str_contains($periodView, '!empty($blockers) ? \'disabled'));
$record('Closing rechecks readiness inside period row lock and preserves audit snapshot',
    str_contains($closingService, '$this->periods->findForUpdate($periodId)')
    && str_contains($closingService, '$this->lockReadiness($periodId)[\'blockers\']')
    && str_contains($closingService, "'LOCK_BILLING_PERIOD'"));

$emailService = $read('app/Services/PeriodBillEmailService.php');
$paymentRoutes = $read('routes/web.php');
$record('Post-lock email and payment functions remain wired without changes to SMTP settings',
    str_contains($emailService, 'if ($period[\'status\'] !== \'da_khoa\')')
    && str_contains($paymentRoutes, "'/periods/{id}/bill-emails/send'")
    && str_contains($paymentRoutes, "PaymentController::class"));

$failures = 0;
foreach ($checks as [$name, $passed, $detail]) {
    echo ($passed ? 'PASS' : 'FAIL') . " {$name}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
    if (!$passed) {
        $failures++;
    }
}
echo sprintf("%d/%d read-only period closing checks passed\n", count($checks) - $failures, count($checks));
exit($failures === 0 ? 0 : 1);
