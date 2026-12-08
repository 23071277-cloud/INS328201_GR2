<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\BaseRepository;

final class DssAutomationQueueRepository extends BaseRepository
{
    protected string $table = 'dss_automation_jobs';

    public function isReady(): bool
    {
        return (int) $this->scalarQuery(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dss_automation_jobs'"
        ) > 0;
    }

    public function enqueue(int $periodId, int $actorId, string $source = 'approval'): int
    {
        if (!in_array($source, ['approval', 'recovery'], true)) {
            throw new \InvalidArgumentException('Invalid DSS automation event source.');
        }

        $stmt = $this->db->prepare(
            "INSERT INTO dss_automation_jobs
                (billing_period_id, event_key, requested_by, source, status, available_at)
             VALUES (:period_id, 'readings_confirmed', :actor_id, :source, 'pending', NOW())
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)"
        );
        $stmt->execute(['period_id' => $periodId, 'actor_id' => $actorId, 'source' => $source]);

        return (int) $this->db->lastInsertId();
    }

    public function claimNext(int $maxAttempts = 5, int $leaseMinutes = 10): ?array
    {
        $maxAttempts = max(1, min(20, $maxAttempts));
        $leaseMinutes = max(1, min(60, $leaseMinutes));
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "SELECT * FROM dss_automation_jobs
                 WHERE attempt_count < :max_attempts
                   AND ((status IN ('pending', 'failed') AND available_at <= NOW())
                     OR (status = 'processing' AND locked_at < DATE_SUB(NOW(), INTERVAL {$leaseMinutes} MINUTE)))
                 ORDER BY available_at, id LIMIT 1 FOR UPDATE"
            );
            $stmt->bindValue(':max_attempts', $maxAttempts, \PDO::PARAM_INT);
            $stmt->execute();
            $job = $stmt->fetch();
            if (!$job) {
                $this->db->commit();

                return null;
            }

            $update = $this->db->prepare(
                "UPDATE dss_automation_jobs
                 SET status = 'processing', attempt_count = attempt_count + 1, locked_at = NOW(), last_error = NULL
                 WHERE id = :id"
            );
            $update->execute(['id' => (int) $job['id']]);
            $job['attempt_count'] = (int) $job['attempt_count'] + 1;
            $job['status'] = 'processing';
            $this->db->commit();

            return $job;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function markCompleted(int $jobId, array $result): void
    {
        $stmt = $this->db->prepare(
            "UPDATE dss_automation_jobs
             SET status = 'completed', locked_at = NULL, result_json = :result, last_error = NULL
             WHERE id = :id AND status = 'processing'"
        );
        $stmt->execute([
            'id' => $jobId,
            'result' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('DSS automation job was not in processing state when completing.');
        }
    }

    public function markFailed(int $jobId, int $attempt, string $reason): void
    {
        $delaySeconds = min(3600, 30 * (2 ** min(7, max(0, $attempt - 1))));
        $stmt = $this->db->prepare(
            "UPDATE dss_automation_jobs
             SET status = 'failed', locked_at = NULL, last_error = :error,
                 available_at = DATE_ADD(NOW(), INTERVAL :delay SECOND)
             WHERE id = :id AND status = 'processing'"
        );
        $stmt->execute(['id' => $jobId, 'error' => substr($reason, 0, 4000), 'delay' => $delaySeconds]);
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('DSS automation job was not in processing state when recording failure.');
        }
    }

    public function latestForPeriod(int $periodId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, status, attempt_count, available_at, locked_at, result_json, last_error, updated_at
             FROM dss_automation_jobs WHERE billing_period_id = :period_id ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['period_id' => $periodId]);
        $job = $stmt->fetch();

        return $job ?: null;
    }

    /** Enqueue only fully approved open periods with an identifiable active BQL approval actor. */
    public function recoverableApprovalEvents(string $approvedAfter): array
    {
        return $this->fetchAllQuery(
            "SELECT p.id AS period_id, (
                 SELECT l.user_id
                 FROM meter_readings ar
                 JOIN audit_logs l ON l.entity_type = 'meter_reading'
                    AND l.entity_id = CAST(ar.id AS CHAR) COLLATE utf8mb4_general_ci
                    AND l.action = 'APPROVE_METER_READING'
                    AND l.created_at >= :approved_after
                 JOIN users u ON u.id = l.user_id AND u.role = 'bql' AND u.status = 'hoat_dong'
                 WHERE ar.billing_period_id = p.id
                 ORDER BY l.id DESC LIMIT 1
             ) AS actor_id
             FROM billing_periods p
             WHERE p.status = 'mo'
             ORDER BY p.start_date DESC, p.id DESC",
            ['approved_after' => $approvedAfter]
        );
    }
}
