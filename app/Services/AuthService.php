<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Session;
use App\Repositories\UserRepository;

/**
 * FN-01.01 Đăng nhập + BR-02 (khoá tạm sau 5 lần sai).
 * Toàn bộ validation nghiệp vụ nằm ở đây (Service), không ở Controller.
 */
class AuthService
{
    public const LOGIN_ROLES = ['bql', 'ky_thuat', 'ke_toan'];
    public const ROLE_MISMATCH_MESSAGE = 'Vai trò đã chọn không phù hợp với tài khoản này. Vui lòng chọn lại vai trò.';
    private UserRepository $userRepository;

    public function __construct()
    {
        $this->userRepository = new UserRepository();
    }

    /** @return array{success: bool, message: ?string} */
    /** $password có #[\SensitiveParameter]: stack trace (app.log / trang lỗi debug) KHÔNG chứa mật khẩu (STEP 14). */
    public function attemptLogin(string $username, #[\SensitiveParameter] string $password, string $selectedRole = ''): array
    {
        $user = $this->userRepository->findByUsername($username);

        if (!$user) {
            // VAL-01.02: không tiết lộ username có tồn tại hay không.
            return $this->failedResult();
        }

        $this->userRepository->unlockIfExpired((int) $user['id']);
        $user = $this->userRepository->find((int) $user['id']);

        if ($user['status'] === 'ngung') {
            // VAL-01.04
            return $this->failedResult();
        }

        if ($user['status'] === 'khoa_tam') {
            // VAL-01.03
            return $this->failedResult();
        }

        if (!password_verify($password, $user['password_hash'])) {
            return $this->handleFailedPassword($user);
        }

        // Request role is comparison-only; authority and session fields always come from the database user.
        // BA #1 (07/12): mật khẩu đúng nhưng chọn sai vai trò → từ chối, KHÔNG tính là lần đăng nhập sai
        // (không tăng failed_login_count, không khóa). Thông báo rõ chỉ hiện SAU khi đã xác thực đúng
        // tên đăng nhập + mật khẩu, và không nói vai trò đúng là gì.
        if (!in_array($selectedRole, self::LOGIN_ROLES, true) || !hash_equals((string) $user['role'], $selectedRole)) {
            AuditLogger::log('login_role_mismatch', 'users', (string) $user['id'], null, ['selected_role' => in_array($selectedRole, self::LOGIN_ROLES, true) ? $selectedRole : '']);

            return ['success' => false, 'message' => self::ROLE_MISMATCH_MESSAGE];
        }

        $this->handleSuccessfulLogin($user);

        return ['success' => true, 'message' => null];
    }

    /**
     * Đăng nhập bằng danh tính bên ngoài ĐÃ XÁC THỰC (Google). Áp dụng cùng quy tắc trạng thái tài khoản
     * và kiểm tra vai trò như đăng nhập mật khẩu; không tính vào số lần sai mật khẩu.
     * @return array{success: bool, message: ?string}
     */
    public function loginVerifiedUser(array $user, string $selectedRole, string $method): array
    {
        $this->userRepository->unlockIfExpired((int) $user['id']);
        $user = $this->userRepository->find((int) $user['id']);
        if (!$user || $user['status'] !== 'hoat_dong') {
            AuditLogger::log('login_failed', 'users', (string) ($user['id'] ?? ''), null, ['reason' => 'inactive_account', 'method' => $method]);

            return $this->failedResult();
        }
        if ($selectedRole !== '' && (!in_array($selectedRole, self::LOGIN_ROLES, true) || !hash_equals((string) $user['role'], $selectedRole))) {
            AuditLogger::log('login_role_mismatch', 'users', (string) $user['id'], null, ['selected_role' => in_array($selectedRole, self::LOGIN_ROLES, true) ? $selectedRole : '', 'method' => $method]);

            return ['success' => false, 'message' => self::ROLE_MISMATCH_MESSAGE];
        }
        $this->handleSuccessfulLogin($user, $method);

        return ['success' => true, 'message' => null];
    }

    private function handleFailedPassword(array $user, string $reason = 'invalid_credentials'): array
    {
        $this->userRepository->incrementFailedLogin((int) $user['id']);

        $maxAttempts = SystemParameterService::int('max_failed_login_attempts'); // [TL] BR-02 - FN-01.07
        $refreshed = $this->userRepository->find((int) $user['id']);

        if ((int) $refreshed['failed_login_count'] >= $maxAttempts) {
            $lockMinutes = SystemParameterService::int('account_lock_duration_minutes'); // [ASSUMPTION - J-03] - FN-01.07
            $lockedUntil = date('Y-m-d H:i:s', time() + $lockMinutes * 60);

            $this->userRepository->lockAccount((int) $user['id'], $lockedUntil);
            AuditLogger::log('account_locked', 'users', (string) $user['id'], null, ['reason' => 'exceeded_failed_login']);

            return $this->failedResult();
        }

        AuditLogger::log('login_failed', 'users', (string) $user['id'], null, ['reason' => $reason]);

        return $this->failedResult();
    }

    /** Generic failure prevents account, status, or role disclosure. */
    private function failedResult(): array
    {
        return ['success' => false, 'message' => html_entity_decode('Th&#244;ng tin &#273;&#259;ng nh&#7853;p ho&#7863;c vai tr&#242; kh&#244;ng ph&#249; h&#7907;p.', ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    }

    private function handleSuccessfulLogin(array $user, string $method = 'password'): void
    {
        $this->userRepository->resetFailedLogin((int) $user['id']);
        $this->userRepository->updateLastLogin((int) $user['id']);

        // Chống session fixation: đổi session ID ngay sau khi xác thực thành công.
        Session::regenerate();
        Session::put('user_id', (int) $user['id']);
        Session::put('username', $user['username']);
        Session::put('full_name', $user['full_name']);
        Session::put('user_role', $user['role']);
        Session::put('auth_fp', \App\Middleware\AuthMiddleware::fingerprint($user['password_hash'])); // V5 thu hồi phiên khi đổi mật khẩu

        AuditLogger::log('login_success', 'users', (string) $user['id'], null, $method === 'password' ? null : ['method' => $method]);
    }

    public function logout(): void
    {
        $userId = Session::get('user_id');
        if ($userId !== null) {
            AuditLogger::log('logout', 'users', (string) $userId);
        }
        Session::destroy();
    }
}
