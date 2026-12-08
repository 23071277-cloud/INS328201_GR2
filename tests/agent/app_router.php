<?php
// Router kiểm thử: đăng nhập giả qua header X-As-User, CSRF cố định, Gemini trỏ tới máy chủ giả lập.
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== '/' && is_file($root . '/public' . $path)) return false;
require $root . '/bootstrap.php';
use App\Core\Config;
Config::set('mail.driver', 'log');
Config::set('payment.mock_bank.enabled', false);
Config::set('app.debug', false);
Config::set('ai.driver', 'gemini');
Config::set('ai.api_key', 'TEST-KEY-NOT-REAL');
Config::set('ai.endpoint', getenv('MOCK_ENDPOINT'));
$agent = config('ai.agent');
$agent['enabled'] = getenv('AGENT_ENABLED') !== '0';
$agent['model'] = 'mock-main';
$agent['fallback_model'] = 'mock-fallback';
$agent['retries'] = 1;
$agent['storage_dir'] = (string) getenv('AGENT_STORE');
$agent['endpoint'] = (string) getenv('MOCK_ENDPOINT');
$agent['rate_limit'] = (int) (getenv('AGENT_RATE') ?: 50);
foreach (['max_steps', 'max_tool_calls'] as $k) if (getenv(strtoupper('AGENT_' . $k))) $agent[$k] = (int) getenv(strtoupper('AGENT_' . $k));
Config::set('ai.agent', $agent);
App\Core\Session::start();
$as = (int) ($_SERVER['HTTP_X_AS_USER'] ?? 0);
if ($as > 0) {
    $u = App\Core\Database::connection()->query('SELECT id,username,full_name,role FROM users WHERE id=' . $as)->fetch();
    $_SESSION['user_id'] = (int) $u['id']; $_SESSION['username'] = $u['username']; $_SESSION['full_name'] = $u['full_name']; $_SESSION['user_role'] = $u['role'];
}
$_SESSION['csrf_token'] = 'CSRF-TEST';
$router = new App\Core\Router();
require BASE_PATH . '/routes/web.php';
$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ?? '/');
