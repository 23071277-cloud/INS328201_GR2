<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$root = dirname(__DIR__);
$checks = [];
$check = static function (string $name, bool $passed): void {
    global $checks;
    $checks[] = [$name, $passed];
};

$render = static function (string $role, array $period, ?array $billEmail) use ($root): string {
    $_SESSION = [
        'user_id' => 1,
        'username' => 'email-ui-test',
        'full_name' => 'Email UI test',
        'user_role' => $role,
        'csrf_token' => 'csrf-test-token',
    ];
    $rows = [];
    $blockers = null;
    ob_start();
    require $root . '/resources/views/billing/index.php';

    return (string) ob_get_clean();
};

$locked = ['id' => 1, 'period_code' => '10/2026', 'status' => 'da_khoa', 'end_date' => '2026-10-31'];
$counts = ['total' => 3, 'sent' => 1, 'failed' => 1, 'missing' => 0, 'pending' => 1];
$html = $render('ke_toan', $locked, $counts);
$check('Accounting sees bulk send and retry forms on a locked billing page',
    str_contains($html, 'data-bill-email-send')
    && str_contains($html, '/periods/1/bill-emails/send"')
    && str_contains($html, 'name="csrf_token"')
    && str_contains($html, 'name="back" value="billing"')
    && str_contains($html, 'data-bill-email-retry'));

$html = $render('ke_toan', $locked, ['total' => 1, 'sent' => 0, 'failed' => 0, 'missing' => 1, 'pending' => 0]);
$check('No pending recipients means no bulk send action', !str_contains($html, 'data-bill-email-send'));

$html = $render('ky_thuat', $locked, null);
$check('Technician sees no billing email action', !str_contains($html, 'data-bill-email-send'));

$open = ['id' => 2, 'period_code' => '11/2026', 'status' => 'mo', 'end_date' => '2026-11-30'];
$html = $render('ke_toan', $open, null);
$check('Open billing period does not expose email sending', !str_contains($html, 'data-bill-email-send'));

$routes = file_get_contents($root . '/routes/web.php');
$emailService = file_get_contents($root . '/app/Services/PeriodBillEmailService.php');
$controller = file_get_contents($root . '/app/Controllers/PeriodBillEmailController.php');
$billingController = file_get_contents($root . '/app/Controllers/BillingController.php');
$permissions = file_get_contents($root . '/config/permissions.php');
$check('Bulk email endpoints retain RBAC and CSRF, locked-period guard, eligible-bill validation, and deduplication',
    is_string($routes)
    && str_contains($routes, "'/periods/{id}/bill-emails/send'")
    && str_contains($routes, "'rbac:email_notifications.send', 'csrf'")
    && is_string($emailService)
    && str_contains($emailService, 'if ($period[\'status\'] !== \'da_khoa\')')
    && str_contains($emailService, "BillNoticeService())->forCharge")
    && str_contains($emailService, 'sendBillNotice')
    && str_contains($emailService, 'public function retryFailed(int $periodId)')
    && str_contains($emailService, 'Chỉ gửi lại phiếu theo kỳ sau khi kỳ đã khóa.')
    && str_contains($controller, '\'billing\' => "/periods/{$periodId}/billing"')
    && str_contains($billingController, "new PeriodBillEmailService())->report(\$periodId)['count']")
    && str_contains($permissions, "'email_notifications.send' => ['ke_toan', 'bql']"));

$failures = 0;
foreach ($checks as [$name, $passed]) {
    echo ($passed ? 'PASS' : 'FAIL') . " {$name}\n";
    if (!$passed) {
        $failures++;
    }
}
echo sprintf("%d/%d checks passed\n", count($checks) - $failures, count($checks));
exit($failures === 0 ? 0 : 1);
