<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Core\Env;
use App\Core\Flash;
use App\Core\Session;
use App\Repositories\UserNotificationRepository;
use App\Services\UserNotificationService;

$database = 'energy_dss_user_notifications_test';
if (!str_ends_with($database, '_test')) {
    fwrite(STDERR, "Unsafe test database name.\n");
    exit(2);
}

$host = (string) Env::get('DB_HOST', '127.0.0.1');
$port = (string) Env::get('DB_PORT', '3306');
$username = (string) Env::get('DB_USERNAME', 'root');
$password = (string) Env::get('DB_PASSWORD', '');
$admin = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin->exec("DROP DATABASE IF EXISTS {$database}");
$admin->exec("CREATE DATABASE {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
register_shutdown_function(static function () use ($admin, $database): void {
    try { $admin->exec("DROP DATABASE IF EXISTS {$database}"); } catch (Throwable $e) {}
});

$_ENV['DB_DATABASE'] = $database;
putenv('DB_DATABASE=' . $database);
$db = Database::connection();
$db->exec('CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, full_name VARCHAR(150) NOT NULL) ENGINE=InnoDB');
$migration = file_get_contents(dirname(__DIR__) . '/database/migrations/20261112_user_notifications.sql');
$db->exec((string) $migration);
$db->exec("INSERT INTO users VALUES (1, 'Người dùng A'), (2, 'Người dùng B')");

$failures = 0;
$check = static function (string $name, bool $ok) use (&$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) { $failures++; }
};

Session::put('user_id', 1);
Flash::success('Đã lưu dữ liệu tiếng Việt.');
$repo = new UserNotificationRepository();
$check('flash is persisted once for authenticated user', $repo->unreadCount(1) === 1);
$messages = Flash::get('success');
$check('toast remains available and pulling it does not duplicate history', count($messages) === 1 && $repo->unreadCount(1) === 1);
$check('other user cannot see the first user notification', $repo->unreadCount(2) === 0 && $repo->recentForUser(2) === []);

$row = $repo->recentForUser(1)[0];
$check('other user cannot mark notification as read', !$repo->markReadForUser((int) $row['id'], 2) && $repo->unreadCount(1) === 1);
$check('owner can mark one notification as read', $repo->markReadForUser((int) $row['id'], 1) && $repo->unreadCount(1) === 0);

Flash::warning(str_repeat('Nội dung dài có dấu. ', 80));
Flash::info('Thông tin bổ sung.');
$check('all four supported types include warning and info', $repo->unreadCount(1) === 2);
$beforeRead = $repo->recentForUser(1, 10);
$repo->markAllReadForUser(1);
$check('mark all updates badge count without creating notification', $repo->unreadCount(1) === 0 && count($repo->recentForUser(1, 10)) === count($beforeRead));

Session::remove('user_id');
Flash::error('Lỗi ở trang đăng nhập không thuộc tài khoản.');
$check('unauthenticated flash is not assigned to a user', count($repo->recentForUser(1, 10)) === count($beforeRead));
Session::put('user_id', 1);
$check('history remains after simulated logout and login', count($repo->recentForUser(1, 10)) === count($beforeRead));

$check('external and scheme-relative targets are rejected', UserNotificationService::safeTargetPath('https://example.com') === null && UserNotificationService::safeTargetPath('//example.com') === null);
$check('internal target is accepted', UserNotificationService::safeTargetPath('/alerts/7?period_id=34') === '/alerts/7?period_id=34');

Flash::error('API_KEY=top-secret-value');
$sanitized = $repo->recentForUser(1, 1)[0]['message'] ?? '';
$check('secret-like values are redacted before persistence', !str_contains($sanitized, 'top-secret-value') && str_contains($sanitized, '[REDACTED]'));
$repo->markAllReadForUser(1);

$db->exec('CREATE TABLE business_probe (id INT PRIMARY KEY) ENGINE=InnoDB');
$db->exec("CREATE TRIGGER reject_notification BEFORE INSERT ON user_notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'simulated history failure'");
$db->beginTransaction();
$db->exec('INSERT INTO business_probe VALUES (1)');
Flash::info('Lịch sử sẽ lỗi giả lập.');
$db->commit();
$check('history write failure does not roll back business transaction', (int) $db->query('SELECT COUNT(*) FROM business_probe')->fetchColumn() === 1);

$admin->exec("DROP DATABASE {$database}");
exit($failures === 0 ? 0 : 1);
