<?php

declare(strict_types=1);

namespace App\Services\Agent;

/**
 * Giảm thiểu dữ liệu gửi tới Gemini: bỏ email, số điện thoại, khóa bí mật trong văn bản tự do;
 * cắt độ dài; loại ký tự điều khiển. Tên cư dân / nhân sự không được công cụ trả về ngay từ đầu.
 */
final class AgentRedactor
{
    public static function text(?string $value, int $max = 280): ?string
    {
        if ($value === null) {
            return null;
        }
        $v = (string) $value;
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $v) ?? '';
        $v = self::maskPersonal($v);
        $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');

        return mb_strlen($v) > $max ? mb_substr($v, 0, $max - 1) . '…' : $v;
    }

    /** Làm sạch câu hỏi người dùng (giữ nguyên ý, bỏ ký tự điều khiển, giới hạn độ dài). */
    public static function userMessage(string $message, int $max = 1500): string
    {
        $m = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $message) ?? '';
        $m = self::maskPersonal($m);
        $m = trim($m);

        return mb_strlen($m) > $max ? mb_substr($m, 0, $max) : $m;
    }

    /** Che email, số điện thoại VN, chuỗi bí mật. */
    public static function maskPersonal(string $v): string
    {
        $v = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $v) ?? '';
        $v = preg_replace('/(?<![\d\w\-\/])(?:\+?84|0)(?:[\s.\-]?\d){8,10}(?!\d)/u', '[sđt]', $v) ?? '';

        return preg_replace('/\b(?:api[_-]?key|token|secret|password|mật khẩu)\s*[:=]\s*\S+/iu', '[ẩn]', $v) ?? '';
    }
}
