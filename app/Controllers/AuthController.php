<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Flash;
use App\Core\Request;
use App\Services\AuthService;
use App\Services\GoogleAuthService;

class AuthController extends BaseController
{
    private AuthService $authService;

    public function __construct()
    {
        $this->authService = new AuthService();
    }

    public function showLogin(): void
    {
        if (auth_user() !== null) {
            $this->redirect('/dashboard');
        }

        $this->view('auth.login', ['title' => 'Đăng nhập'], 'layouts.auth');
    }

    public function login(): void
    {
        // Request trả '' khi trường thiếu HOẶC bị gửi sai kiểu (vd username[]=x) -> VAL-01.01, không 500.
        $username = $this->input('username');
        $password = Request::postRawString('password'); // không trim mật khẩu (giữ hành vi cũ)
        $selectedRole = Request::postStringOrNull('role') ?? '';

        if ($username === '' || $password === '') {
            // VAL-01.01
            Flash::error(html_entity_decode('Th&#244;ng tin &#273;&#259;ng nh&#7853;p ho&#7863;c vai tr&#242; kh&#244;ng ph&#249; h&#7907;p.', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            Flash::setOldInput(['username' => $username, 'role' => $selectedRole]);
            $this->redirect('/login');
        }

        $result = $this->authService->attemptLogin($username, $password, $selectedRole);

        if (!$result['success']) {
            Flash::error((string) $result['message']);
            Flash::setOldInput(['username' => $username, 'role' => $selectedRole]);
            $this->redirect('/login');
        }

        Flash::success('Đăng nhập thành công.');
        $this->redirect('/dashboard');
    }

    /** GET /auth/google: chuyển sang trang chọn tài khoản Google. */
    public function googleRedirect(): void
    {
        if (auth_user() !== null) {
            $this->redirect('/dashboard');
        }
        $google = new GoogleAuthService();
        if (!$google->enabled()) {
            Flash::error('Đăng nhập bằng Google chưa được bật.');
            $this->redirect('/login');
        }
        $role = Request::queryString('role');
        header('Location: ' . $google->authorizationUrl($role));
        exit;
    }

    /** GET /auth/google/callback: Google trả về mã xác thực. */
    public function googleCallback(): void
    {
        $google = new GoogleAuthService();
        if (!$google->enabled()) {
            $this->redirect('/login');
        }
        $query = [];
        foreach (['state', 'code', 'error'] as $k) {
            $v = Request::queryString($k);
            if ($v !== '') {
                $query[$k] = $v;
            }
        }
        $result = $google->handleCallback($query);
        if (!$result['success']) {
            Flash::error((string) $result['message']);
            $this->redirect('/login');
        }
        Flash::success('Đăng nhập thành công.');
        $this->redirect('/dashboard');
    }

    public function logout(): void
    {
        $this->authService->logout();
        Flash::success('Bạn đã đăng xuất.');
        $this->redirect('/login');
    }
}
