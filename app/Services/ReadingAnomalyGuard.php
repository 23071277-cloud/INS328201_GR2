<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Decimal;
use App\Core\ValidationException;

/**
 * H-05 / BA #2 (07/12): cảnh báo chỉ số bất thường khi nhập tay, sửa và import.
 *
 * - Ngưỡng đọc từ config('readings.anomaly'). Mặc định mọi ngưỡng = null (TẮT) cho đến khi BA duyệt,
 *   nên khi chưa cấu hình thì hành vi giữ nguyên như cũ.
 * - Vượt ngưỡng KHÔNG bị chặn cứng: người nhập phải ghi lý do; lý do được nối vào ghi chú chỉ số và ghi audit.
 * - Chỉ áp dụng cho thao tác mới (nhập / sửa / import). Chỉ số đã lưu không bị kiểm tra lại.
 * - Không thêm cột CSDL.
 */
final class ReadingAnomalyGuard
{
    public const REASON_FIELD = 'anomaly_reason';
    public const NOTE_PREFIX = '[Vượt ngưỡng] ';

    /** Có ít nhất một ngưỡng đang bật. */
    public static function enabled(): bool
    {
        $cfg = (array) config('readings.anomaly', []);
        foreach ((array) ($cfg['max_consumption'] ?? []) as $value) {
            if (self::positive($value) !== null) {
                return true;
            }
        }

        return self::positive($cfg['max_ratio_to_previous'] ?? null) !== null;
    }

    /**
     * @param int      $consumptionCents        CL mới (đơn vị xu như Decimal::toCents)
     * @param int|null $previousConsumptionCents CL kỳ liền trước của cùng công tơ (null = không có)
     * @return string|null câu cảnh báo, hoặc null nếu không vượt / ngưỡng tắt
     */
    public static function warning(string $utility, int $consumptionCents, ?int $previousConsumptionCents): ?string
    {
        $cfg = (array) config('readings.anomaly', []);
        $unit = (string) (config('pricing.utility_unit')[$utility] ?? '');
        $max = self::positive(($cfg['max_consumption'] ?? [])[$utility] ?? null);
        if ($max !== null) {
            $maxCents = Decimal::toCents($max);
            if ($maxCents !== null && $consumptionCents > $maxCents) {
                return sprintf('Tiêu thụ %s %s vượt ngưỡng %s %s/kỳ.', Decimal::fromCents($consumptionCents), $unit, $max, $unit);
            }
        }
        $ratio = self::positive($cfg['max_ratio_to_previous'] ?? null);
        if ($ratio !== null && $previousConsumptionCents !== null && $previousConsumptionCents > 0) {
            $limit = bcmul((string) $previousConsumptionCents, $ratio, 0);
            if (bccomp((string) $consumptionCents, $limit, 0) > 0) {
                return sprintf('Tiêu thụ %s %s gấp hơn %s lần kỳ trước (%s %s).', Decimal::fromCents($consumptionCents), $unit, $ratio,
                    Decimal::fromCents($previousConsumptionCents), $unit);
            }
        }

        return null;
    }

    /**
     * Áp dụng quy tắc lý do: vượt ngưỡng mà thiếu lý do → ValidationException (trường anomaly_reason).
     * @return array{note: ?string, audit: ?array} ghi chú cuối cùng để lưu + phần thêm vào audit
     */
    public static function resolve(?string $warning, string $reasonRaw, ?string $note): array
    {
        if ($warning === null) {
            return ['note' => $note, 'audit' => null];
        }
        $reason = trim(preg_replace('/\s+/u', ' ', $reasonRaw) ?? '');
        if ($reason === '') {
            throw ValidationException::withMessage($warning . ' Vui lòng nhập lý do để lưu chỉ số này.', self::REASON_FIELD);
        }
        $base = trim((string) $note);
        $combined = ($base === '' ? '' : $base . ' | ') . self::NOTE_PREFIX . $reason;
        if (mb_strlen($combined) > 500) {
            throw ValidationException::withMessage('Ghi chú và lý do vượt ngưỡng tối đa 500 ký tự.', self::REASON_FIELD);
        }

        return ['note' => $combined, 'audit' => ['warning' => $warning, 'reason' => $reason]];
    }

    private static function positive(mixed $value): ?string
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $s = (string) $value;

        return bccomp($s, '0', 4) > 0 ? $s : null;
    }
}
