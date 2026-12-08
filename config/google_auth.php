<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Đăng nhập bằng Google (OpenID Connect). Chỉ ghép với tài khoản CÓ SẴN qua cột users.email;
 * không tự tạo tài khoản, vai trò luôn lấy từ CSDL.
 */
return [
    'enabled' => filter_var(Env::get('GOOGLE_LOGIN_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN),
    'client_id' => (string) Env::get('GOOGLE_CLIENT_ID', ''),
    'client_secret' => (string) Env::get('GOOGLE_CLIENT_SECRET', ''),
    // trống = APP_URL + /auth/google/callback (phải khớp 100% với Authorized redirect URI trên Google Cloud)
    'redirect_uri' => (string) Env::get('GOOGLE_REDIRECT_URI', ''),
    // tùy chọn: chỉ chấp nhận email thuộc tên miền Google Workspace này (vd congty.vn); trống = mọi tài khoản Google
    'allowed_domain' => strtolower(trim((string) Env::get('GOOGLE_ALLOWED_DOMAIN', ''))),
    'timeout' => 15,
];
