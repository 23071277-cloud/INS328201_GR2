<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Schema;
use App\Repositories\UserNotificationRepository;

final class UserNotificationService
{
    public const TYPES = ['success', 'warning', 'error', 'info'];

    private UserNotificationRepository $repository;

    public function __construct()
    {
        $this->repository = new UserNotificationRepository();
    }

    public static function tableAvailable(): bool
    {
        try {
            return Schema::hasTable('user_notifications');
        } catch (\Throwable $e) {
            error_log('[USER NOTIFICATION AVAILABILITY] ' . get_class($e) . ' code=' . $e->getCode());
            return false;
        }
    }

    public static function record(int $userId, string $type, string $message, ?string $targetPath = null): void
    {
        if ($userId < 1 || !in_array($type, self::TYPES, true) || !self::tableAvailable()) {
            return;
        }
        $message = trim(strip_tags($message));
        if ($message === '') {
            return;
        }
        if (preg_match('/SQLSTATE|PDOException|Stack trace|\\b(?:SELECT|INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b/i', $message)) {
            $message = 'Đã có lỗi hệ thống. Vui lòng thử lại.';
        }
        $message = preg_replace('/\\b(Bearer)\\s+[A-Za-z0-9._~+\\/=:-]+/i', '$1 [REDACTED]', $message) ?? $message;
        $message = preg_replace('/\\b(password|api[_ -]?key|smtp[_ -]?(?:password|auth))\\s*[:=]\\s*\\S+/iu', '$1=[REDACTED]', $message) ?? $message;
        $message = mb_substr($message, 0, 1000);
        $targetPath = self::safeTargetPath($targetPath);
        try {
            (new UserNotificationRepository())->createForUser(
                $userId,
                bin2hex(random_bytes(16)),
                $type,
                $message,
                $targetPath
            );
        } catch (\Throwable $e) {
            // Lịch sử là best-effort: tuyệt đối không biến một nghiệp vụ thành thất bại.
            error_log('[USER NOTIFICATION WRITE] ' . get_class($e) . ' code=' . $e->getCode());
        }
    }

    public function headerForUser(int $userId): array
    {
        if (!self::tableAvailable()) {
            return ['available' => false, 'unread' => 0, 'items' => []];
        }
        try {
            return [
                'available' => true,
                'unread' => $this->repository->unreadCount($userId),
                'items' => $this->repository->recentForUser($userId),
            ];
        } catch (\Throwable $e) {
            error_log('[USER NOTIFICATION HEADER] ' . get_class($e) . ' code=' . $e->getCode());
            return ['available' => false, 'unread' => 0, 'items' => []];
        }
    }

    public function search(int $userId, array $filters, int $page): array
    {
        if (!self::tableAvailable()) {
            return $this->emptyPager($page);
        }

        $filters['type'] = in_array($filters['type'] ?? '', self::TYPES, true) ? $filters['type'] : '';
        $filters['read'] = in_array($filters['read'] ?? '', ['read', 'unread'], true) ? $filters['read'] : '';

        try {
            return $this->repository->searchForUser($userId, $filters, $page);
        } catch (\Throwable $e) {
            error_log('[USER NOTIFICATION SEARCH] ' . get_class($e) . ' code=' . $e->getCode());
            return $this->emptyPager($page);
        }
    }

    public function markRead(int $id, int $userId): bool
    {
        if (!self::tableAvailable()) {
            return false;
        }
        try {
            return $this->repository->markReadForUser($id, $userId);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function markAllRead(int $userId): int
    {
        if (!self::tableAvailable()) {
            return 0;
        }
        try {
            return $this->repository->markAllReadForUser($userId);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function emptyPager(int $page): array
    {
        return [
            'data' => [],
            'total' => 0,
            'page' => max(1, $page),
            'per_page' => 20,
            'last_page' => 1,
        ];
    }

    public static function safeTargetPath(?string $path): ?string
    {
        if ($path === null || $path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
            return null;
        }
        if (parse_url($path, PHP_URL_SCHEME) !== null || str_contains($path, "\r") || str_contains($path, "\n") || str_contains($path, '\\')) {
            return null;
        }

        return mb_substr($path, 0, 500);
    }
}
