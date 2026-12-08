<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\BaseRepository;

final class UserNotificationRepository extends BaseRepository
{
    protected string $table = 'user_notifications';

    public function createForUser(int $userId, string $eventKey, string $type, string $message, ?string $targetPath): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO user_notifications (user_id, event_key, type, message, target_path, created_at)
             VALUES (:user_id, :event_key, :type, :message, :target_path, NOW())'
        );
        $stmt->execute([
            'user_id' => $userId,
            'event_key' => $eventKey,
            'type' => $type,
            'message' => $message,
            'target_path' => $targetPath,
        ]);
    }

    public function unreadCount(int $userId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM user_notifications WHERE user_id = :user_id AND read_at IS NULL');
        $stmt->execute(['user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    public function recentForUser(int $userId, int $limit = 6): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, type, message, target_path, read_at, created_at
             FROM user_notifications WHERE user_id = :user_id ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue(':user_id', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(20, $limit)), \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function searchForUser(int $userId, array $filters, int $page, int $perPage = 20): array
    {
        $where = ['user_id = :user_id'];
        $params = ['user_id' => $userId];
        if (($filters['type'] ?? '') !== '') {
            $where[] = 'type = :type';
            $params['type'] = $filters['type'];
        }
        if (($filters['read'] ?? '') === 'unread') {
            $where[] = 'read_at IS NULL';
        } elseif (($filters['read'] ?? '') === 'read') {
            $where[] = 'read_at IS NOT NULL';
        }

        return $this->paginateQuery(
            'id, type, message, target_path, read_at, created_at',
            'FROM user_notifications WHERE ' . implode(' AND ', $where),
            $params,
            'id DESC',
            $page,
            $perPage
        );
    }

    public function markReadForUser(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE user_notifications SET read_at = COALESCE(read_at, NOW()) WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);

        return $stmt->rowCount() > 0;
    }

    public function markAllReadForUser(int $userId): int
    {
        $stmt = $this->db->prepare('UPDATE user_notifications SET read_at = NOW() WHERE user_id = :user_id AND read_at IS NULL');
        $stmt->execute(['user_id' => $userId]);

        return $stmt->rowCount();
    }
}
