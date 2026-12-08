<?php
// Router kiểm thử đăng nhập Google: Google token endpoint được thay bằng dữ liệu giả trong GOOGLE_FIXTURE.
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== '/' && is_file($root . '/public' . $path)) return false;
require $root . '/bootstrap.php';
use App\Core\Config;
Config::set('mail.driver', 'log');
Config::set('app.debug', false);
Config::set('google_auth', ['enabled' => true, 'client_id' => 'test-client.apps.googleusercontent.com', 'client_secret' => 'test-secret', 'redirect_uri' => '', 'allowed_domain' => (string) getenv('GOOGLE_DOMAIN'), 'timeout' => 5]);
App\Services\GoogleAuthService::$httpOverride = static function (string $url, array $form): array {
    $fx = getenv('GOOGLE_FIXTURE');
    file_put_contents($fx . '.req', json_encode(['url' => $url, 'form' => $form]));
    $f = json_decode((string) @file_get_contents($fx), true) ?: ['status' => 500, 'body' => '{}'];
    return ['status' => (int) $f['status'], 'body' => (string) $f['body']];
};
App\Core\Session::start();
$router = new App\Core\Router();
require BASE_PATH . '/routes/web.php';
$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ?? '/');
