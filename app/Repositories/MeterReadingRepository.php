<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

use App\Core\BaseRepository;
use PDOException;

/** FN-04 - bảng meter_readings (UNIQUE meter_id + billing_period_id = BR-08). */
class MeterReadingRepository extends BaseRepository
{
    protected string $table = 'meter_readings';

    private const DETAIL_SELECT = "SELECT r.*, p.period_code, p.status AS period_status, p.start_date, p.end_date,
            wf.action AS workflow_action, wf.new_value AS workflow_value,
            m.meter_code, m.utility_type, m.usage_type, m.display_label, m.status AS meter_status,
            a.id AS apartment_id, a.code AS apartment_code, a.status AS apartment_status,
            b.code AS building_code, z.code AS zone_code,
            ue.full_name AS entered_by_name, uc.full_name AS confirmed_by_name, ib.file_name AS import_file_name
        FROM meter_readings r
        JOIN billing_periods p ON p.id = r.billing_period_id
        JOIN meters m ON m.id = r.meter_id
        JOIN apartments a ON a.id = m.apartment_id
        JOIN buildings b ON b.id = a.building_id
        LEFT JOIN zones z ON z.id = a.zone_id
        LEFT JOIN users ue ON ue.id = r.entered_by
        LEFT JOIN users uc ON uc.id = r.confirmed_by
        LEFT JOIN import_batches ib ON ib.id = r.import_batch_id
        LEFT JOIN audit_logs wf ON wf.id = (
            SELECT l.id FROM audit_logs l
            WHERE l.entity_type = 'meter_reading' AND l.entity_id = CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
              AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING','RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
            ORDER BY l.id DESC LIMIT 1
        )";

    public function findDetailed(int $id): ?array
    {
        $stmt = $this->db->prepare(self::DETAIL_SELECT . ' WHERE r.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** FN-04.09 @param array{period_id:string,zone_id:string,q:string,meter_code:string,utility_type:string,status:string,source:string} $f */
    
public function search(
    array $f,
    int $page,
    int $perPage,
    string $sort = 'period_desc'
): array {
    $where = [];
    $params = [];

    foreach ([
        'period_id' => 'r.billing_period_id',
        'building_id' => 'a.building_id',
        'zone_id' => 'a.zone_id'
    ] as $key => $column) {
        if ($f[$key] !== '') {
            $where[] = "{$column} = :{$key}";
            $params[$key] = (int) $f[$key];
        }
    }

    foreach ([
        'utility_type' => 'm.utility_type',
        'source' => 'r.source'
    ] as $key => $column) {
        if ($f[$key] !== '') {
            $where[] = "{$column} = :{$key}";
            $params[$key] = $f[$key];
        }
    }

    if ($f['status'] === 'action') {
        $where[] = "r.status = 'nhap' AND (
            COALESCE(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')), '') = 'draft'
            OR wf.action = 'RETURN_METER_READING')";
    } elseif ($f['status'] === 'returned') {
        $where[] = "r.status = 'nhap' AND wf.action = 'RETURN_METER_READING'";
    } elseif ($f['status'] === 'draft') {
        $where[] = "r.status = 'nhap' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')), '') = 'draft'";
    } elseif ($f['status'] === 'nhap') {
        $where[] = "r.status = 'nhap' AND COALESCE(wf.action, '') <> 'RETURN_METER_READING'
            AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')), '') <> 'draft'";
    } elseif ($f['status'] !== '') {
        $where[] = 'r.status = :status';
        $params['status'] = $f['status'];
    }

    if ($f['q'] !== '') {
        $where[] = 'a.code LIKE :q';
        $params['q'] = $this->likeParam($f['q']);
    }

    if ($f['meter_code'] !== '') {
        $where[] = 'm.meter_code LIKE :meter_code';
        $params['meter_code'] = $this->likeParam($f['meter_code']);
    }

    $from = substr(
        self::DETAIL_SELECT,
        strpos(self::DETAIL_SELECT, 'FROM meter_readings')
    );

    $select = substr(
        self::DETAIL_SELECT,
        7,
        strpos(self::DETAIL_SELECT, 'FROM meter_readings') - 7
    );

    // Các biểu thức ORDER BY cố định, không đưa SQL từ URL vào truy vấn.
    $orderBy = match ($sort) {
        'period_asc' =>
            'p.start_date ASC, b.code, a.code, m.utility_type, m.meter_code, r.id',

        'apartment' =>
            'b.code, a.code, p.start_date DESC, m.utility_type, m.meter_code, r.id DESC',

        'consumption_desc' =>
            'r.consumption DESC, p.start_date DESC, r.id DESC',

        'consumption_asc' =>
            'r.consumption ASC, p.start_date DESC, r.id DESC',

        'entry_desc' =>
            'r.created_at DESC, r.id DESC',

        default =>
            'p.start_date DESC, b.code, a.code, m.utility_type, m.meter_code, r.id DESC',
    };

    return $this->paginateQuery(
        $select,
        $from . ($where ? ' WHERE ' . implode(' AND ', $where) : ''),
        $params,
        $orderBy,
        $page,
        $perPage
    );
}


    /** Draft readings in the selected technical scope; returned metadata is optional across installations. */
    public function dashboardDrafts(int $periodId, ?int $buildingId, ?int $zoneId, string $utility, int $limit = 8): array
    {
        $where = "r.billing_period_id=:p AND r.status='nhap'
            AND " . BillingPeriodRepository::METER_ELIGIBILITY_SQL
            . ($buildingId !== null ? ' AND b.id=:b' : '')
            . ($utility !== '' ? ' AND m.utility_type=:u' : '')
            . ($zoneId !== null ? ' AND a.zone_id=:z' : '');
        $params = ['p'=>$periodId]
            + ($buildingId !== null ? ['b'=>$buildingId] : [])
            + ($utility !== '' ? ['u'=>$utility] : [])
            + ($zoneId !== null ? ['z'=>$zoneId] : []);
        $from = "FROM meter_readings r JOIN billing_periods p ON p.id=r.billing_period_id
            JOIN meters m ON m.id=r.meter_id JOIN apartments a ON a.id=m.apartment_id
            JOIN buildings b ON b.id=a.building_id LEFT JOIN zones z ON z.id=a.zone_id
            LEFT JOIN audit_logs wf ON wf.id = (
                SELECT l.id FROM audit_logs l
                WHERE l.entity_type='meter_reading' AND l.entity_id=CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
                  AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING','RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
                ORDER BY l.id DESC LIMIT 1
            )
            WHERE {$where}";
        $total = (int) $this->scalarQuery("SELECT COUNT(*) {$from}", $params);
        $draftTotal = (int) $this->scalarQuery(
            "SELECT COUNT(*) {$from} AND JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state'))='draft'",
            $params
        );
        $returnedTotal = (int) $this->scalarQuery(
            "SELECT COUNT(*) {$from} AND wf.action='RETURN_METER_READING'",
            $params
        );
        $query = "SELECT r.id,r.status,r.note,r.updated_at,p.period_code,p.status period_status,
            m.meter_code,m.utility_type,a.code apartment_code,b.code building_code,z.code zone_code,
            wf.action AS workflow_action,wf.new_value AS workflow_value,
            r.current_reading,r.consumption {$from}
            AND (wf.action='RETURN_METER_READING'
                OR JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state'))='draft')
            ORDER BY (wf.action='RETURN_METER_READING') DESC,r.updated_at DESC,r.id DESC LIMIT :lim";
        $stmt = $this->db->prepare($query);
        foreach ($params as $key=>$value) $stmt->bindValue(':'.$key,$value);
        $stmt->bindValue(':lim',$limit,PDO::PARAM_INT);
        $stmt->execute();

        return [
            'available' => true,
            'total' => $total,
            'pending_total' => max(0, $total - $returnedTotal - $draftTotal),
            'draft_total' => $draftTotal,
            'returned_total' => $returnedTotal,
            'returned_supported' => true,
            'rows' => $stmt->fetchAll(),
        ];
    }
    public function existsFor(int $meterId, int $periodId, ?int $exceptId = null): bool
    {
        return (int) $this->scalarQuery(
            'SELECT COUNT(*) FROM meter_readings WHERE meter_id = :m AND billing_period_id = :p AND id <> :x',
            ['m' => $meterId, 'p' => $periodId, 'x' => $exceptId ?? 0]
        ) > 0;
    }

    /** Chỉ số của 1 công tơ trong 1 kỳ (kèm thông tin kỳ/công tơ) - FN-07.09. */
    public function findByMeterPeriod(int $meterId, int $periodId): ?array
    {
        $stmt = $this->db->prepare(self::DETAIL_SELECT . ' WHERE r.meter_id = :m AND r.billing_period_id = :p');
        $stmt->execute(['m' => $meterId, 'p' => $periodId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Chỉ số gần nhất của công tơ ở các kỳ KẾT THÚC TRƯỚC ngày $startDate (nguồn CSĐ). */
    public function latestBefore(int $meterId, string $startDate): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.id, r.current_reading, r.status, r.consumption, p.period_code
             FROM meter_readings r JOIN billing_periods p ON p.id = r.billing_period_id
             WHERE r.meter_id = :m AND p.end_date < :s
             ORDER BY p.end_date DESC LIMIT 1'
        );
        $stmt->execute(['m' => $meterId, 's' => $startDate]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Bản nháp của kỳ cho màn hình duyệt (FN-04.08). $zeroOnly: lọc CL = 0 ([ĐX] cờ). */
    public function draftsOfPeriod(int $periodId, bool $zeroOnly = false): array
    {
        $stmt = $this->db->prepare(self::DETAIL_SELECT . " WHERE r.billing_period_id = :p AND r.status = 'nhap'
            AND " . BillingPeriodRepository::METER_ELIGIBILITY_SQL
            . " AND COALESCE(wf.action, '') <> 'RETURN_METER_READING'
              AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')), '') <> 'draft'"
            . ($zeroOnly ? ' AND r.consumption = 0' : '') . ' ORDER BY b.code, a.code, m.utility_type, m.meter_code');
        $stmt->execute(['p' => $periodId]);

        return $stmt->fetchAll();
    }

    /** All period readings with their latest workflow audit for submit-all classification. */
    public function submissionCandidatesForPeriod(int $periodId): array
    {
        $stmt = $this->db->prepare(self::DETAIL_SELECT . ' WHERE r.billing_period_id = :p ORDER BY r.id');
        $stmt->execute(['p' => $periodId]);

        return $stmt->fetchAll();
    }

    /** Atomically confirm only a reading that is still a draft in the requested period. */
    public function approveDraft(int $readingId, int $periodId, ?int $confirmedBy, string $confirmedAt): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE meter_readings
             SET status = 'da_xac_nhan', confirmed_by = :user, confirmed_at = :confirmed_at
             WHERE id = :id AND billing_period_id = :period AND status = 'nhap'"
        );
        $stmt->execute([
            'user' => $confirmedBy,
            'confirmed_at' => $confirmedAt,
            'id' => $readingId,
            'period' => $periodId,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Worklist màn Nhập chỉ số (UX): công tơ đang hoạt động (căn đang hoạt động) + công tơ đã có chỉ số trong kỳ,
     * kèm chỉ số của kỳ (nếu có). Cùng thứ tự với danh sách chờ ghi số.
     */
    public function worklistOfPeriod(int $periodId): array
    {
        return $this->fetchAllQuery(
            "SELECT m.id, m.meter_code, m.utility_type, m.usage_type, m.display_label, m.initial_reading, m.status AS meter_status,
                    a.id AS apartment_id, a.code AS apartment_code, b.code AS building_code,
                    r.id AS reading_id, r.status AS reading_status, r.previous_reading, r.current_reading, r.consumption,
                    r.note AS reading_note, r.source AS reading_source, r.confirmed_at AS reading_confirmed_at,
                    r.updated_at AS reading_updated_at,
                    wf.action AS workflow_action, wf.new_value AS workflow_value
             FROM billing_periods p
             JOIN meters m ON " . BillingPeriodRepository::METER_ELIGIBILITY_SQL . "
             JOIN apartments a ON a.id = m.apartment_id
             JOIN buildings b ON b.id = a.building_id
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

    /** Thêm chỉ số; trả null nếu vi phạm UNIQUE (meter, kỳ) do request đồng thời. */
    public function insertUnlessDuplicate(array $data): ?int
    {
        try {
            return $this->insertRow($data);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return null;
            }
            throw $e;
        }
    }

    public function idsOfBatch(int $batchId): array
    {
        return array_map('intval', array_column($this->fetchAllQuery('SELECT id FROM meter_readings WHERE import_batch_id = :b ORDER BY id', ['b' => $batchId]), 'id'));
    }
}
