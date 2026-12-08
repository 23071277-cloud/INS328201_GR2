<?php

declare(strict_types=1);

/**
 * Cấu hình chung của ứng dụng, đọc từ .env (có giá trị mặc định an toàn).
 *
 * [ASSUMPTION - J-03]: account_lock_duration_minutes = 30 phút CHƯA ĐƯỢC
 * ĐẶC TẢ TRONG TÀI LIỆU (tài liệu chỉ nói "khoá tạm", không nói bao lâu).
 * max_failed_login_attempts = 5 là [TL] BR-02 (đúng theo tài liệu, không phải giả định).
 */
/*
 * Nhiều địa chỉ cho cùng một bản cài (vd localhost / 127.0.0.1 / 127.0.0.2): mỗi địa chỉ có cookie phiên riêng
 * nên có thể đăng nhập 3 vai trò cùng lúc trong một trình duyệt. Chỉ chấp nhận host nằm trong APP_ALT_HOSTS
 * (chống giả mạo Host header); host khác luôn dùng đúng APP_URL.
 */
$appUrl = rtrim((string) \App\Core\Env::get('APP_URL', 'http://localhost/energy-dss/public'), '/');
$altHosts = array_filter(array_map(static fn ($h) => strtolower(trim($h)), explode(',', (string) \App\Core\Env::get('APP_ALT_HOSTS', ''))));
$requestHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
if (PHP_SAPI !== 'cli' && $requestHost !== '' && in_array($requestHost, $altHosts, true)) {
    $parts = parse_url($appUrl);
    $appUrl = ($parts['scheme'] ?? 'http') . '://' . $requestHost . rtrim((string) ($parts['path'] ?? ''), '/');
}

return [
    'name' => \App\Core\Env::get('APP_NAME', 'Energy & Utility DSS'),
    'env' => \App\Core\Env::get('APP_ENV', 'local'),
    'debug' => filter_var(\App\Core\Env::get('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
    'url' => $appUrl,
    'timezone' => \App\Core\Env::get('APP_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    'session_timeout_minutes' => (int) \App\Core\Env::get('SESSION_TIMEOUT_MINUTES', 30),
    'max_failed_login_attempts' => (int) \App\Core\Env::get('MAX_FAILED_LOGIN_ATTEMPTS', 5),
    'account_lock_duration_minutes' => (int) \App\Core\Env::get('ACCOUNT_LOCK_DURATION_MINUTES', 30),
];
