<?php
/**
 * Kiểm thử đăng nhập Google qua HTTP thật (php -S), token endpoint của Google được giả lập.
 * Chạy: php tests/google/google_login_test.php <db_ten_ket_thuc_test>   (DB bản sao demo; test có ghi email tạm vào users rồi khôi phục)
 */
declare(strict_types=1);

$db = $argv[1] ?? '';
if (!preg_match('/_test$/', $db)) { fwrite(STDERR, "Cần DB tên kết thúc _test\n"); exit(2); }
putenv('DB_DATABASE=' . $db); $_ENV['DB_DATABASE'] = $db;
$root = dirname(__DIR__, 2);
require $root . '/bootstrap.php';

$port = 8291; $tmp = sys_get_temp_dir() . '/gl_' . getmypid(); @mkdir($tmp);
$fixture = $tmp . '/fx.json'; $cookies = $tmp . '/cookies.txt';
$pass = 0; $fail = 0; $proc = null;
function ok(bool $c, string $n, string $d = ''): void { global $pass, $fail; $c ? $pass++ : $fail++; echo ($c ? '  PASS ' : '  FAIL ') . $n . ($c || $d === '' ? '' : ' :: ' . $d) . "\n"; }
function start(array $env = []): void {
    global $proc, $port, $root, $fixture, $db;
    if ($proc) { proc_terminate($proc); proc_close($proc); }
    $e = ['GOOGLE_FIXTURE' => $fixture, 'DB_DATABASE' => $db, 'PATH' => getenv('PATH'), 'APP_URL' => "http://127.0.0.1:$port"] + $env;
    foreach (['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD'] as $k) if (getenv($k) !== false) $e[$k] = getenv($k);
    $proc = proc_open(['php', '-S', "127.0.0.1:$port", '-t', $root . '/public', __DIR__ . '/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p, null, $e);
    usleep(600000);
}
function get(string $path, bool $fresh = false): array {
    global $port, $cookies;
    if ($fresh) @unlink($cookies);
    $ch = curl_init("http://127.0.0.1:$port$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $cookies, CURLOPT_COOKIEFILE => $cookies, CURLOPT_FOLLOWLOCATION => false]);
    $raw = (string) curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
    preg_match('/^Location:\s*(.+)$/mi', substr($raw, 0, $hs), $m);
    return ['code' => $code, 'location' => trim($m[1] ?? ''), 'body' => substr($raw, $hs)];
}
function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function idToken(array $claims): string { return b64u('{"alg":"RS256","kid":"x"}') . '.' . b64u(json_encode($claims)) . '.' . b64u('sig'); }
function token(int $status, ?array $claims, array $extra = []): void {
    global $fixture;
    file_put_contents($fixture, json_encode(['status' => $status, 'body' => json_encode($claims === null ? ['error' => 'invalid_grant'] + $extra : ['access_token' => 'at', 'id_token' => idToken($claims), 'token_type' => 'Bearer'] + $extra)]));
}
/** Bắt đầu đăng nhập; trả state, nonce, challenge từ URL Google. */
function begin(string $role = 'bql'): array {
    get('/login', true);
    $r = get('/auth/google?role=' . $role);
    parse_str((string) parse_url($r['location'], PHP_URL_QUERY), $q);
    return $q + ['_r' => $r];
}
function claims(array $q, array $over = []): array {
    return $over + ['iss' => 'https://accounts.google.com', 'aud' => 'test-client.apps.googleusercontent.com', 'azp' => 'test-client.apps.googleusercontent.com', 'sub' => '1234567890', 'email' => 'bql.thu@gmail.com', 'email_verified' => true, 'nonce' => $q['nonce'] ?? '', 'iat' => time(), 'exp' => time() + 3600];
}
function finish(array $q, ?string $state = null): array { return get('/auth/google/callback?state=' . urlencode($state ?? $q['state']) . '&code=4%2F0Abc'); }
function loginMessage(): string { $b = get('/login')['body']; return preg_match_all('/<div class="login-alert[^>]*>(.*?)<\/div>/s', $b, $m) ? strip_tags(implode(' ', $m[1])) : strip_tags($b); }

$pdo = App\Core\Database::connection();
$orig = $pdo->query('SELECT id, email, status FROM users WHERE id IN (1,2,3)')->fetchAll(PDO::FETCH_ASSOC);
register_shutdown_function(function () use ($pdo, $orig, $tmp) {
    global $proc;
    $s = $pdo->prepare('UPDATE users SET email=?, status=? WHERE id=?');
    foreach ($orig as $o) $s->execute([$o['email'], $o['status'], $o['id']]);
    if ($proc) { proc_terminate($proc); proc_close($proc); }
    foreach (glob($tmp . '/*') as $f) @unlink($f); @rmdir($tmp);
});
$pdo->exec("UPDATE users SET email='Bql.Thu@Gmail.com' WHERE id=1");
$pdo->exec("UPDATE users SET email='kt.thu@gmail.com' WHERE id=2");
$pdo->exec("UPDATE users SET email='dup@gmail.com' WHERE id=3");
$auditBefore = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs")->fetchColumn();
start();

echo "Luồng chuẩn\n";
ok(str_contains(get('/login', true)['body'], 'Đăng nhập bằng Google'), 'trang đăng nhập có nút Google khi đã cấu hình');
$q = begin('bql');
$loc = $q['_r']['location'];
ok($q['_r']['code'] === 302 && str_starts_with($loc, 'https://accounts.google.com/o/oauth2/v2/auth?'), 'chuyển sang Google');
ok(($q['scope'] ?? '') === 'openid email profile' && ($q['code_challenge_method'] ?? '') === 'S256' && strlen($q['state'] ?? '') >= 30 && strlen($q['nonce'] ?? '') >= 30, 'có state, nonce, PKCE S256, scope openid');
ok(($q['redirect_uri'] ?? '') === "http://127.0.0.1:$port/auth/google/callback", 'redirect_uri = APP_URL/auth/google/callback', $q['redirect_uri'] ?? '');
token(200, claims($q));
$r = finish($q);
ok($r['code'] === 302 && str_ends_with($r['location'], '/dashboard'), 'callback hợp lệ → vào dashboard', $r['location']);
$req = json_decode((string) file_get_contents($fixture . '.req'), true);
ok(b64u(hash('sha256', $req['form']['code_verifier'], true)) === $q['code_challenge'] && $req['form']['grant_type'] === 'authorization_code' && $req['form']['client_secret'] === 'test-secret', 'đổi mã ở máy chủ với code_verifier khớp challenge');
$d = get('/dashboard');
ok($d['code'] === 200 && str_contains($d['body'], 'Ban quản lý'), 'đã đăng nhập, vai trò lấy từ CSDL (BQL), email khớp không phân biệt hoa thường');
$last = $pdo->query("SELECT action, new_value FROM audit_logs ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
ok((bool) array_filter($last, fn ($a) => $a['action'] === 'login_success' && str_contains((string) $a['new_value'], 'google')), 'ghi nhật ký login_success (method google)');
$r2 = finish($q);
ok(str_ends_with($r2['location'], '/login') || str_ends_with($r2['location'], '/dashboard'), 'gọi lại callback cũ không tạo phiên mới (state dùng một lần)');
get('/login', true);
$r3 = finish($q);
ok(str_ends_with($r3['location'], '/login') && str_contains(loginMessage(), 'Không đăng nhập được bằng Google'), 'phát lại state/code ở phiên khác bị từ chối');

echo "Từ chối\n";
$cases = [
    'state sai' => [fn ($q) => claims($q), 'BADSTATE', 'Không đăng nhập được bằng Google'],
    'nonce sai' => [fn ($q) => claims($q, ['nonce' => 'x']), null, 'Không đăng nhập được bằng Google'],
    'aud của app khác' => [fn ($q) => claims($q, ['aud' => 'other.apps.googleusercontent.com']), null, 'Không đăng nhập được bằng Google'],
    'iss giả' => [fn ($q) => claims($q, ['iss' => 'https://evil.example']), null, 'Không đăng nhập được bằng Google'],
    'token hết hạn' => [fn ($q) => claims($q, ['exp' => time() - 600]), null, 'Không đăng nhập được bằng Google'],
    'email chưa xác minh' => [fn ($q) => claims($q, ['email_verified' => false]), null, 'Không đăng nhập được bằng Google'],
    'email chưa gán tài khoản' => [fn ($q) => claims($q, ['email' => 'nguoi.la@gmail.com']), null, 'chưa được gán'],
];
foreach ($cases as $name => [$mk, $state, $msg]) {
    $q = begin('bql'); token(200, $mk($q)); $r = finish($q, $state);
    $m = loginMessage();
    ok(str_ends_with($r['location'], '/login') && str_contains($m, $msg) && get('/dashboard')['code'] !== 200, $name, trim(mb_substr($m, 0, 120)));
}
$q = begin('bql'); token(400, null); $r = finish($q);
ok(str_ends_with($r['location'], '/login') && str_contains(loginMessage(), 'Không đăng nhập được'), 'Google trả lỗi khi đổi mã (400) → báo lỗi chung');
$q = begin('ky_thuat'); token(200, claims($q)); $r = finish($q);
ok(str_ends_with($r['location'], '/login') && str_contains(loginMessage(), 'Vai trò đã chọn không phù hợp'), 'chọn sai vai trò → từ chối như đăng nhập mật khẩu');
$q = begin('ky_thuat'); token(200, claims($q, ['email' => 'kt.thu@gmail.com'])); $r = finish($q);
ok(str_ends_with($r['location'], '/dashboard'), 'Kỹ thuật đăng nhập Google đúng vai trò');
$pdo->exec("UPDATE users SET status='ngung' WHERE id=2");
$q = begin('ky_thuat'); token(200, claims($q, ['email' => 'kt.thu@gmail.com'])); $r = finish($q);
ok(str_ends_with($r['location'], '/login'), 'tài khoản ngừng hoạt động → không vào được');
$pdo->exec("UPDATE users SET status='hoat_dong' WHERE id=2");
$pdo->exec("UPDATE users SET email='dup@gmail.com' WHERE id=2");
$q = begin('ke_toan'); token(200, claims($q, ['email' => 'dup@gmail.com'])); $r = finish($q);
ok(str_ends_with($r['location'], '/login'), 'một email gán cho 2 tài khoản → từ chối (không đoán)');
$q = begin('bql'); get('/auth/google/callback?error=access_denied&state=' . urlencode($q['state']));
ok(str_contains(loginMessage(), 'hủy đăng nhập Google'), 'người dùng bấm Hủy trên Google → thông báo rõ');

echo "Tên miền & bật/tắt\n";
start(['GOOGLE_DOMAIN' => 'congty.vn']);
$q = begin('bql');
ok(($q['hd'] ?? '') === 'congty.vn', 'giới hạn tên miền gửi tham số hd');
token(200, claims($q)); $r = finish($q);
ok(str_ends_with($r['location'], '/login'), 'email @gmail.com bị từ chối khi chỉ cho phép congty.vn');
$noSecret = (new App\Services\GoogleAuthService(['enabled' => true, 'client_id' => 'x', 'client_secret' => '']))->enabled();
ok($noSecret === false, 'thiếu client secret → coi như tắt');
$plain = App\Core\Database::connection()->query("SELECT COUNT(*) FROM audit_logs WHERE new_value LIKE '%bql.thu@gmail.com%' OR new_value LIKE '%nguoi.la@%'")->fetchColumn();
ok((int) $plain === 0, 'nhật ký không lưu địa chỉ email Google');

echo "\nKẾT QUẢ: $pass PASS, $fail FAIL\n";
exit($fail > 0 ? 1 : 0);
