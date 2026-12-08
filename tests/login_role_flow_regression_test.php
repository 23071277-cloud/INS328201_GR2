<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$service = file_get_contents($root . '/app/Services/AuthService.php');
$controller = file_get_contents($root . '/app/Controllers/AuthController.php');
$view = file_get_contents($root . '/resources/views/auth/login.php');
$js = file_get_contents($root . '/public/assets/js/app.js');

$checks = [
    'exact role allowlist' => str_contains($service, "LOGIN_ROLES = ['bql', 'ky_thuat', 'ke_toan']"),
    'role compared before session creation' => strpos($service, 'role_mismatch') < strpos($service, 'handleSuccessfulLogin($user)'),
    'session role still comes from database user' => str_contains($service, 'Session::put(\'user_role\', $user[\'role\'])'),
    // BA #1 (07/12): sai vai trò sau khi mật khẩu đúng KHÔNG đi đường đếm lần sai; ghi audit riêng + thông báo rõ (hành vi: fn01 BA #1)
    'role mismatch does not count as failed attempt (BA #1)' => !str_contains($service, 'handleFailedPassword($user, \'role_mismatch\')')
        && str_contains($service, "AuditLogger::log('login_role_mismatch'") && str_contains($service, 'self::ROLE_MISMATCH_MESSAGE')
        && strpos($service, 'password_verify(') < strpos($service, 'login_role_mismatch'),
    'controller rejects array/missing role as empty scalar' => str_contains($controller, "Request::postStringOrNull('role') ?? ''"),
    'old input keeps username and role only' => str_contains($controller, '[\'username\' => $username, \'role\' => $selectedRole]') && !str_contains($controller, "'password' =>"),
    'view has three real role choices and hidden role input' => substr_count($view, 'data-role-choice=') === 1 && str_contains($view, "'bql' =>") && str_contains($view, "'ky_thuat' =>") && str_contains($view, "'ke_toan' =>") && str_contains($view, 'name="role"'),
    'form keeps CSRF and current login endpoint' => str_contains($view, 'csrf_field()') && str_contains($view, "base_url('/login')"),
    'change role clears password' => str_contains($js, "pwd.value = ''; pwd.type = 'password';") && str_contains($js, "roleInput.value = ''"),
];

$failed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $failed += $ok ? 0 : 1;
}
exit($failed === 0 ? 0 : 1);