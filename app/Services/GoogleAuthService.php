<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Session;
use App\Repositories\UserRepository;
use RuntimeException;

/**
 * Đăng nhập bằng Google (OAuth 2.0 Authorization Code + PKCE, OpenID Connect).
 * - state + nonce + code_verifier lưu trong phiên, dùng một lần, hết hạn sau 10 phút.
 * - id_token nhận TRỰC TIẾP từ token endpoint của Google qua TLS (có client_secret) nên theo OIDC Core 3.1.3.7
 *   được phép không kiểm chữ ký; vẫn kiểm iss, aud, exp, iat, nonce, email_verified (và hd nếu cấu hình).
 * - Chỉ ghép với tài khoản có sẵn qua users.email; trùng nhiều tài khoản hoặc không có → từ chối.
 */
class GoogleAuthService
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SESSION_KEY = 'google_oauth';
    private const TTL = 600;
    public const GENERIC_ERROR = 'Không đăng nhập được bằng Google. Vui lòng thử lại hoặc dùng tên đăng nhập và mật khẩu.';
    public const NOT_LINKED = 'Tài khoản Google này chưa được gán cho người dùng nào trong hệ thống. Liên hệ Ban quản lý để cập nhật email công việc.';

    /** @var callable|null cho kiểm thử: fn(string $url, array $form): array{status:int, body:string} */
    public static $httpOverride = null;

    public function __construct(private ?array $cfg = null)
    {
        $this->cfg ??= (array) config('google_auth');
    }

    public function enabled(): bool
    {
        return (bool) ($this->cfg['enabled'] ?? false) && $this->clientId() !== '' && (string) ($this->cfg['client_secret'] ?? '') !== '';
    }

    public function redirectUri(): string
    {
        $uri = trim((string) ($this->cfg['redirect_uri'] ?? ''));

        return $uri !== '' ? $uri : base_url('/auth/google/callback');
    }

    /** Tạo URL chuyển sang Google; lưu state/nonce/PKCE vào phiên. */
    public function authorizationUrl(string $selectedRole): string
    {
        $state = self::random();
        $nonce = self::random();
        $verifier = self::random(48);
        Session::put(self::SESSION_KEY, [
            'state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'at' => time(),
            'role' => in_array($selectedRole, AuthService::LOGIN_ROLES, true) ? $selectedRole : '',
        ]);
        $params = [
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::b64url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
            'access_type' => 'online',
        ];
        if (($this->cfg['allowed_domain'] ?? '') !== '') {
            $params['hd'] = $this->cfg['allowed_domain'];
        }

        return self::AUTH_URL . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Xử lý callback. Trả kết quả đăng nhập theo cùng định dạng AuthService.
     * @return array{success: bool, message: ?string}
     */
    public function handleCallback(array $query): array
    {
        $saved = Session::get(self::SESSION_KEY);
        Session::remove(self::SESSION_KEY); // dùng một lần
        try {
            if (isset($query['error'])) {
                $this->audit('google_error', ['error' => mb_substr((string) $query['error'], 0, 40)]);

                return ['success' => false, 'message' => $query['error'] === 'access_denied' ? 'Bạn đã hủy đăng nhập Google.' : self::GENERIC_ERROR];
            }
            if (!is_array($saved) || (time() - (int) ($saved['at'] ?? 0)) > self::TTL) {
                throw new RuntimeException('state_missing_or_expired');
            }
            $state = (string) ($query['state'] ?? '');
            if ($state === '' || !hash_equals((string) $saved['state'], $state)) {
                throw new RuntimeException('state_mismatch');
            }
            $code = (string) ($query['code'] ?? '');
            if ($code === '' || strlen($code) > 2048) {
                throw new RuntimeException('code_missing');
            }
            $claims = $this->exchange($code, (string) $saved['verifier']);
            $this->validateClaims($claims, (string) $saved['nonce']);
        } catch (RuntimeException $e) {
            $this->audit('google_rejected', ['reason' => mb_substr($e->getMessage(), 0, 60)]);

            return ['success' => false, 'message' => self::GENERIC_ERROR];
        }

        $email = strtolower(trim((string) $claims['email']));
        $users = (new UserRepository())->findAllByEmail($email);
        if (count($users) !== 1) {
            // không tiết lộ email; chỉ ghi số lượng và miền
            $this->audit(count($users) === 0 ? 'google_not_linked' : 'google_ambiguous_email', ['domain' => substr(strrchr($email, '@') ?: '', 1), 'matches' => count($users)]);

            return ['success' => false, 'message' => count($users) === 0 ? self::NOT_LINKED : self::GENERIC_ERROR];
        }

        return (new AuthService())->loginVerifiedUser($users[0], (string) ($saved['role'] ?? ''), 'google');
    }

    private function exchange(string $code, string $verifier): array
    {
        $form = [
            'code' => $code,
            'client_id' => $this->clientId(),
            'client_secret' => (string) $this->cfg['client_secret'],
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
            'code_verifier' => $verifier,
        ];
        $res = $this->post(self::TOKEN_URL, $form);
        $data = json_decode($res['body'], true);
        if ($res['status'] !== 200 || !is_array($data) || !is_string($data['id_token'] ?? null)) {
            throw new RuntimeException('token_http_' . $res['status'] . (is_array($data) && isset($data['error']) ? '_' . substr((string) $data['error'], 0, 30) : ''));
        }
        $parts = explode('.', $data['id_token']);
        if (count($parts) !== 3) {
            throw new RuntimeException('id_token_format');
        }
        $claims = json_decode(self::b64urlDecode($parts[1]), true);
        if (!is_array($claims)) {
            throw new RuntimeException('id_token_payload');
        }

        return $claims;
    }

    private function validateClaims(array $c, string $nonce): void
    {
        $now = time();
        if (!in_array($c['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new RuntimeException('iss');
        }
        $aud = $c['aud'] ?? null;
        if (!(is_string($aud) && hash_equals($this->clientId(), $aud)) && !(is_array($aud) && in_array($this->clientId(), $aud, true))) {
            throw new RuntimeException('aud');
        }
        if (is_array($aud) && ($c['azp'] ?? '') !== $this->clientId()) {
            throw new RuntimeException('azp');
        }
        if ((int) ($c['exp'] ?? 0) < $now - 60 || (int) ($c['iat'] ?? 0) > $now + 300) {
            throw new RuntimeException('expired');
        }
        if (!hash_equals($nonce, (string) ($c['nonce'] ?? ''))) {
            throw new RuntimeException('nonce');
        }
        if (!filter_var($c['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('email_missing');
        }
        if (($c['email_verified'] ?? false) !== true && ($c['email_verified'] ?? '') !== 'true') {
            throw new RuntimeException('email_unverified');
        }
        $domain = (string) ($this->cfg['allowed_domain'] ?? '');
        if ($domain !== '' && strtolower((string) ($c['hd'] ?? '')) !== $domain) {
            throw new RuntimeException('domain');
        }
    }

    /** @return array{status:int, body:string} */
    private function post(string $url, array $form): array
    {
        if (self::$httpOverride !== null) {
            return (self::$httpOverride)($url, $form);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($form),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => (int) ($this->cfg['timeout'] ?? 15),
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new RuntimeException('network: ' . mb_substr($err, 0, 60));
        }

        return ['status' => $status, 'body' => (string) $body];
    }

    private function audit(string $reason, array $data): void
    {
        try {
            AuditLogger::log('login_failed', 'users', null, null, ['method' => 'google', 'reason' => $reason] + $data);
        } catch (\Throwable) {
        }
    }

    private function clientId(): string
    {
        return trim((string) ($this->cfg['client_id'] ?? ''));
    }

    private static function random(int $bytes = 24): string
    {
        return self::b64url(random_bytes($bytes));
    }

    private static function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function b64urlDecode(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    }
}
