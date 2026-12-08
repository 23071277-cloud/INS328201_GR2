<?php

declare(strict_types=1);

/**
 * Phase 2/3 - tiến trình PHP riêng cho kiểm thử "DB cũ thiếu cột" (C-01, C-02).
 * Chạy riêng để bộ nhớ đệm lược đồ trong request (L-03) của tiến trình test chính không ảnh hưởng.
 * CHỈ dùng trên DB TẠM: php tests/support/phase2_worker.php <db_tam> <c01|c02> [alert_id]
 */

$db = $argv[1] ?? '';
if ($db === '' || $db === 'energy_dss') {
    fwrite(STDERR, "Cần DB tạm.\n");
    exit(2);
}
$_ENV['DB_DATABASE'] = $db;
putenv('DB_DATABASE=' . $db);
require dirname(__DIR__, 2) . '/bootstrap.php';
restore_error_handler();
restore_exception_handler();

use App\Core\Database;
use App\Core\ValidationException;

$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $db) {
    fwrite(STDERR, "Sai DB.\n");
    exit(2);
}
$_SESSION = ['user_id' => 1, 'user_role' => 'bql', 'username' => 'bql', 'full_name' => 'bql'];
$out = ['ok' => true, 'checks' => []];
$run = static function (string $name, callable $fn) use (&$out): void {
    try {
        $r = $fn();
        $out['checks'][$name] = $r === false ? 'false' : 'ok';
    } catch (ValidationException $e) {
        $out['checks'][$name] = 'validation: ' . json_encode($e->errors(), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        $out['checks'][$name] = 'error: ' . get_class($e) . ': ' . $e->getMessage();
    }
};

switch ($argv[2] ?? '') {
    case 'c01':
        $pdo->exec('ALTER TABLE users DROP COLUMN email');
        $users = new App\Repositories\UserRepository();
        $run('findPublic', static fn () => array_key_exists('email', (array) $users->findPublic(3)) && $users->findPublic(3)['email'] === null);
        $run('search', static fn () => count($users->search([], 1, 20)['data']) >= 3);
        $svc = new App\Services\UserService();
        $run('update', static function () use ($svc) {
            $u = $svc->find(3);
            $svc->update(3, ['full_name' => 'Kế toán C-01', 'email' => 'x@example.com', 'role' => $u['role']], $u['version_token']);

            return (string) Database::connection()->query('SELECT full_name FROM users WHERE id = 3')->fetchColumn() === 'Kế toán C-01';
        });
        break;
    case 'c02':
        $alertId = (int) ($argv[3] ?? 0);
        $pdo->exec('ALTER TABLE inspection_cases DROP COLUMN due_at');
        $pdo->exec("UPDATE alerts SET status = 'da_review' WHERE id = " . $alertId);
        $svc = new App\Services\AlertVerificationService();
        $alert = (new App\Repositories\AlertRepository())->find($alertId);
        $run('request', static fn () => $svc->request($alertId, 'Kiểm tra C-02', '2', App\Services\AlertService::versionToken($alert), '') > 0);
        $run('updateDueAt', static fn () => $svc->updateDueAt($alertId, '2099-01-01T08:00'));
        break;
    default:
        $out = ['ok' => false, 'message' => 'lệnh không hợp lệ'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
