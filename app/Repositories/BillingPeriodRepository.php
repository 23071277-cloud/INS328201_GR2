<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\BaseRepository;

/**
 * Bảng billing_periods (FN-04.01). STEP 7 dùng lastLockedEndDate() cho VAL-03.04;
 * STEP 8 thêm tạo/tra cứu kỳ. Khoá / mở lại kỳ thuộc FN-05.07/05.08 - KHÔNG có ở đây.
 */
class BillingPeriodRepository extends BaseRepository
{
    protected string $table = 'billing_periods';

    public const METER_ELIGIBILITY_SQL = "(
        (p.status = 'mo'
            AND (m.effective_from IS NULL OR m.effective_from <= p.start_date)
            AND m.status = 'hoat_dong'
            AND EXISTS (
                SELECT 1 FROM apartments pa
                WHERE pa.id = m.apartment_id AND pa.status = 'hoat_dong'
            ))
        OR (p.status <> 'mo' AND EXISTS (
            SELECT 1 FROM billing_period_meter_memberships pm
            WHERE pm.billing_period_id = p.id AND pm.meter_id = m.id
        ))
    )";

    public static function acceptsReadings(array $period): bool
    {
        return in_array($period['status'] ?? null, ['mo', 'mo_lai'], true);
    }

    /** Dashboard default: latest open period, otherwise latest available period. */
    public function latestOpenOrLatest(): ?array
    {
        $row = $this->fetchAllQuery(
            "SELECT * FROM billing_periods ORDER BY (status = 'mo') DESC, start_date DESC, id DESC LIMIT 1"
        )[0] ?? null;

        return $row ?: null;
    }

    /** Ngày kết thúc của kỳ đã khoá muộn nhất (null nếu chưa có kỳ khoá). Kỳ 'mo_lai' không tính. */
    public function lastLockedEndDate(): ?string
    {
        $value = $this->scalarQuery("SELECT MAX(end_date) FROM billing_periods WHERE status = 'da_khoa'");

        return $value === null || $value === false ? null : (string) $value;
    }

    /** @param array{status:string,year:string} $filters */
    public function search(array $filters, int $page, int $perPage): array
    {
        $where = [];
        $params = [];
        if ($filters['status'] !== '') {
            $where[] = 'p.status = :status';
            $params['status'] = $filters['status'];
        }
        if ($filters['year'] !== '') {
            $where[] = 'YEAR(p.start_date) = :year';
            $params['year'] = (int) $filters['year'];
        }

        $fromWhere = 'FROM billing_periods p LEFT JOIN users u ON u.id = p.created_by' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $select = "p.*, u.full_name AS created_by_name,
            (SELECT COUNT(*) FROM meter_readings r WHERE r.billing_period_id = p.id) AS reading_count,
            (SELECT COUNT(*) FROM meter_readings r WHERE r.billing_period_id = p.id AND r.status = 'nhap'
                AND COALESCE((SELECT l.action FROM audit_logs l
                    WHERE l.entity_type = 'meter_reading' AND l.entity_id = CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
                      AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING','RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
                    ORDER BY l.id DESC LIMIT 1), '') <> 'RETURN_METER_READING'
                AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT((SELECT l.new_value FROM audit_logs l
                    WHERE l.entity_type = 'meter_reading' AND l.entity_id = CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
                      AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING','RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
                    ORDER BY l.id DESC LIMIT 1), '$.workflow_state')), '') <> 'draft') AS draft_count";

        return $this->paginateQuery($select, $fromWhere, $params, 'p.start_date DESC, p.id DESC', $page, $perPage);
    }

    public function findDetailed(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT p.*, u.full_name AS created_by_name FROM billing_periods p LEFT JOIN users u ON u.id = p.created_by WHERE p.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function codeExists(string $code): bool
    {
        return (int) $this->scalarQuery('SELECT COUNT(*) FROM billing_periods WHERE period_code = :c', ['c' => $code]) > 0;
    }

    /** Kỳ có khoảng ngày giao với [start, end] (không cho 2 kỳ chồng ngày - [TECHNICAL ASSUMPTION]). */
    public function overlapping(string $start, string $end): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM billing_periods WHERE start_date <= :e AND end_date >= :s LIMIT 1');
        $stmt->execute(['s' => $start, 'e' => $end]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Kỳ liền trước (kết thúc trước ngày bắt đầu). */
    public function previousOf(string $startDate): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM billing_periods WHERE end_date < :s ORDER BY end_date DESC LIMIT 1');
        $stmt->execute(['s' => $startDate]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function years(): array
    {
        return array_map('intval', array_column($this->fetchAllQuery('SELECT DISTINCT YEAR(start_date) AS y FROM billing_periods ORDER BY y DESC'), 'y'));
    }

    /** Thống kê theo tập công tơ đủ điều kiện hoặc snapshot lịch sử của kỳ. */
    public function stats(int $periodId): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                COUNT(DISTINCT m.id) AS active_meters,
                COUNT(DISTINCT CASE WHEN r.id IS NOT NULL THEN r.id END) AS entered,
                COUNT(DISTINCT CASE WHEN r.status = 'nhap' AND COALESCE(wf.action, '') <> 'RETURN_METER_READING'
                    AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')), '') <> 'draft' THEN r.id END) AS draft,
                COUNT(DISTINCT CASE WHEN r.status = 'nhap' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')), '') = 'draft' THEN r.id END) AS unsubmitted,
                COUNT(DISTINCT CASE WHEN r.status = 'nhap' AND wf.action = 'RETURN_METER_READING' THEN r.id END) AS returned,
                COUNT(DISTINCT CASE WHEN r.status = 'da_xac_nhan' THEN r.id END) AS confirmed,
                COUNT(DISTINCT CASE WHEN m.id IS NOT NULL AND r.id IS NULL THEN m.id END) AS pending
             FROM billing_periods p
             LEFT JOIN meters m ON " . self::METER_ELIGIBILITY_SQL . "
             LEFT JOIN apartments a ON a.id = m.apartment_id
             LEFT JOIN meter_readings r ON r.meter_id = m.id AND r.billing_period_id = p.id
             LEFT JOIN audit_logs wf ON wf.id = (
                 SELECT l.id FROM audit_logs l
                 WHERE l.entity_type='meter_reading' AND l.entity_id=CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
                   AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING','RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
                 ORDER BY l.id DESC LIMIT 1
             )
             WHERE p.id = :p"
        );
        $stmt->execute(['p' => $periodId]);

        return array_map('intval', $stmt->fetch());
    }

    /**
     * Danh sách chờ: kỳ mở dùng effective_from; kỳ lịch sử dùng snapshot bất biến.
     */
    public function pendingMeters(int $periodId): array
    {
        return $this->fetchAllQuery(
            "SELECT m.id, m.meter_code, m.utility_type, m.usage_type, m.display_label, m.initial_reading,
                    a.id AS apartment_id, a.code AS apartment_code, b.code AS building_code, z.code AS zone_code
             FROM billing_periods p
             JOIN meters m ON " . self::METER_ELIGIBILITY_SQL . "
             JOIN apartments a ON a.id = m.apartment_id
             JOIN buildings b ON b.id = a.building_id
             LEFT JOIN zones z ON z.id = a.zone_id
             WHERE p.id = :p
               AND NOT EXISTS (SELECT 1 FROM meter_readings r WHERE r.meter_id = m.id AND r.billing_period_id = p.id)
             ORDER BY b.code, a.code, m.utility_type, m.meter_code",
            ['p' => $periodId]
        );
    }

    /**
     * UI chi tiết kỳ (chỉ đọc), cùng điều kiện dân số với stats() và danh sách chờ.
     */
    public function activeMeters(int $periodId): array
    {
        return $this->fetchAllQuery(
            "SELECT m.id, m.meter_code, m.utility_type, m.usage_type, m.display_label,
                    a.code AS apartment_code, b.code AS building_code, z.code AS zone_code,
                    r.id AS reading_id, r.status AS reading_status, r.note AS reading_note,
                    wf.action AS workflow_action, wf.new_value AS workflow_value
             FROM billing_periods p
             JOIN meters m ON " . self::METER_ELIGIBILITY_SQL . "
             JOIN apartments a ON a.id = m.apartment_id
             JOIN buildings b ON b.id = a.building_id
             LEFT JOIN zones z ON z.id = a.zone_id
             LEFT JOIN meter_readings r ON r.meter_id = m.id AND r.billing_period_id = p.id
             LEFT JOIN audit_logs wf ON wf.id = (
                 SELECT l.id FROM audit_logs l
                 WHERE l.entity_type='meter_reading' AND l.entity_id=CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
                   AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING','RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
                 ORDER BY l.id DESC LIMIT 1
             )
             WHERE p.id = :p
             ORDER BY b.code, a.code, m.utility_type, m.meter_code",
            ['p' => $periodId]
        );
    }

    /** Meter set frozen for a locked, reopened, or otherwise non-open period. */
    public function historicalMeters(int $periodId): array
    {
        return $this->fetchAllQuery(
            "SELECT m.id, m.meter_code, m.utility_type, m.usage_type, m.display_label,
                    a.code AS apartment_code, b.code AS building_code, z.code AS zone_code,
                    r.id AS reading_id, r.status AS reading_status, r.note AS reading_note,
                    wf.action AS workflow_action, wf.new_value AS workflow_value
             FROM billing_period_meter_snapshots s
             JOIN billing_period_meter_memberships pm ON pm.billing_period_id = s.billing_period_id
             JOIN meters m ON m.id = pm.meter_id
             JOIN apartments a ON a.id = m.apartment_id
             JOIN buildings b ON b.id = a.building_id
             LEFT JOIN zones z ON z.id = a.zone_id
             LEFT JOIN meter_readings r ON r.meter_id = m.id AND r.billing_period_id = s.billing_period_id
             LEFT JOIN audit_logs wf ON wf.id = (
                 SELECT l.id FROM audit_logs l
                 WHERE l.entity_type='meter_reading' AND l.entity_id=CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
                   AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING','RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
                 ORDER BY l.id DESC LIMIT 1
             )
             WHERE s.billing_period_id = :p
             ORDER BY b.code, a.code, m.utility_type, m.meter_code",
            ['p' => $periodId]
        );
    }

    public function meterIds(int $periodId): array
    {
        return array_map('intval', array_column($this->fetchAllQuery(
            "SELECT m.id
             FROM billing_periods p
             JOIN meters m ON " . self::METER_ELIGIBILITY_SQL . "
             JOIN apartments a ON a.id = m.apartment_id
             WHERE p.id = :p",
            ['p' => $periodId]
        ), 'id'));
    }

    public function meterEligible(int $meterId, int $periodId): bool
    {
        return (int) $this->scalarQuery(
            "SELECT COUNT(*)
             FROM billing_periods p
             JOIN meters m ON m.id = :m
             JOIN apartments a ON a.id = m.apartment_id
             WHERE p.id = :p AND " . self::METER_ELIGIBILITY_SQL,
            ['m' => $meterId, 'p' => $periodId]
        ) > 0;
    }

    public function hasMeterSnapshot(int $periodId): bool
    {
        return (int) $this->scalarQuery(
            'SELECT COUNT(*) FROM billing_period_meter_snapshots WHERE billing_period_id = :p',
            ['p' => $periodId]
        ) > 0;
    }

    /** Capture once; reopening and later locks never replace the original population. */
    public function captureMeterSnapshot(int $periodId): void
    {
        $stmt = $this->db->prepare(
            "INSERT IGNORE INTO billing_period_meter_snapshots (billing_period_id, source)
             VALUES (:p, 'locked')"
        );
        $stmt->execute(['p' => $periodId]);
        if ($stmt->rowCount() === 0) {
            return;
        }

        $this->db->prepare(
            "INSERT INTO billing_period_meter_memberships (billing_period_id, meter_id)
             SELECT p.id, m.id
             FROM billing_periods p
             JOIN meters m ON (m.effective_from IS NULL OR m.effective_from <= p.start_date)
             JOIN apartments a ON a.id = m.apartment_id
             WHERE p.id = :p AND m.status = 'hoat_dong' AND a.status = 'hoat_dong'"
        )->execute(['p' => $periodId]);
    }

    /** A durable period snapshot, rather than a later audit event, proves the population is frozen. */
    public function lockedEligibilityEvidence(int $periodId): array
    {
        $stmt = $this->db->prepare(
            'SELECT source, captured_at FROM billing_period_meter_snapshots WHERE billing_period_id = :p'
        );
        $stmt->execute(['p' => $periodId]);
        $snapshot = $stmt->fetch();

        return [
            'verified' => (bool) $snapshot,
            'source' => $snapshot['source'] ?? null,
            'captured_at' => $snapshot['captured_at'] ?? null,
            'reason' => $snapshot ? null : 'Chưa có snapshot tập công tơ lịch sử cho kỳ này.',
        ];
    }

    /** FN-05.07: lô import chưa xác nhận/huỷ của kỳ. */
    public function pendingImportCount(int $periodId): int
    {
        return (int) $this->scalarQuery(
            "SELECT COUNT(*) FROM import_batches WHERE billing_period_id = :p AND status IN ('da_tai_len', 'da_kiem_tra')",
            ['p' => $periodId]
        );
    }

    /** FN-05.08 (J-19): mã các kỳ bắt đầu sau ngày cho trước đã có chỉ số (CSĐ có thể phụ thuộc kỳ đang mở lại). */
    public function laterPeriodsWithReadings(string $afterDate): array
    {
        return array_column($this->fetchAllQuery(
            'SELECT p.period_code FROM billing_periods p
             WHERE p.start_date > :d AND EXISTS (SELECT 1 FROM meter_readings r WHERE r.billing_period_id = p.id)
             ORDER BY p.start_date',
            ['d' => $afterDate]
        ), 'period_code');
    }

    public function options(?string $startBefore = null): array
    {
        $sql = 'SELECT id, period_code, status, start_date, end_date FROM billing_periods';
        $params = [];
        if ($startBefore !== null) {
            $sql .= ' WHERE start_date < :start_before';
            $params['start_before'] = $startBefore;
        }

        return $this->fetchAllQuery($sql . ' ORDER BY start_date DESC', $params);
    }

    /** Dashboard: kỳ bắt đầu trong cửa sổ và đã kết thúc trước kỳ hiện tại. */
    public function optionsInRange(string $startOnOrAfter, string $endBefore): array
    {
        return $this->fetchAllQuery(
            'SELECT id, period_code, status, start_date, end_date FROM billing_periods
             WHERE start_date >= :start_on_or_after AND start_date < :start_before AND end_date < :end_before
             ORDER BY start_date DESC',
            ['start_on_or_after' => $startOnOrAfter, 'start_before' => $endBefore, 'end_before' => $endBefore]
        );
    }

    /** Kỳ bắt đầu trước một ngày giới hạn, kể cả khi chưa có chỉ số. */
    public function latestPeriodBefore(string $startBefore): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM billing_periods WHERE start_date < :start_before ORDER BY start_date DESC LIMIT 1');
        $stmt->execute(['start_before' => $startBefore]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Tìm kỳ trong cửa sổ Dashboard; loại kỳ hiện tại, kỳ tương lai và dữ liệu lịch sử cũ. */
    public function findInRange(int $id, string $startOnOrAfter, string $endBefore): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM billing_periods
             WHERE id = :id AND start_date >= :start_on_or_after AND start_date < :start_before AND end_date < :end_before'
        );
        $stmt->execute(['id' => $id, 'start_on_or_after' => $startOnOrAfter, 'start_before' => $endBefore, 'end_before' => $endBefore]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findBefore(int $id, string $startBefore): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM billing_periods WHERE id = :id AND start_date < :start_before');
        $stmt->execute(['id' => $id, 'start_before' => $startBefore]);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}
