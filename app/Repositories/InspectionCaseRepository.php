<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

use App\Core\BaseRepository;
use App\Core\Schema;

/** FN-07.07 / 07.08 - inspection_cases (bản Core tối thiểu, A-03 / K-03; lịch, ảnh, hạn: FN-10.01). */
class InspectionCaseRepository extends BaseRepository
{
    protected string $table = 'inspection_cases';

    public function casesOf(int $alertId): array
    {
        return $this->fetchAllQuery(
            'SELECT c.*, ua.full_name AS assigned_to_name, uc.full_name AS created_by_name
             FROM inspection_cases c LEFT JOIN users ua ON ua.id = c.assigned_to LEFT JOIN users uc ON uc.id = c.created_by
             WHERE c.alert_id = :a ORDER BY c.id',
            ['a' => $alertId]
        );
    }

    /** Case chưa đóng của cảnh báo (tối đa 1 - [ĐX] FN-07.07 mục 9). */
    public function openCaseOf(int $alertId, bool $forUpdate = false): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM inspection_cases WHERE alert_id = :a AND status <> 'da_dong' ORDER BY id DESC LIMIT 1" . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $stmt->execute(['a' => $alertId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** Current inspection work, filtered by assignment and dashboard scope before COUNT/LIMIT. */
    public function scopeSummary(int $periodId, ?int $buildingId, ?int $zoneId, string $utility, int $assigneeId, int $limit = 5): array
    {
        $buildingColumn = Schema::hasColumn('alerts', 'building_id') ? 'al.building_id' : 'NULL';
        $buildingExpr = Schema::hasColumn('alerts', 'building_id') ? 'COALESCE(ap.building_id, al.building_id)' : 'ap.building_id';
        $dueColumn = Schema::hasColumn('inspection_cases', 'due_at') ? 'c.due_at' : 'NULL';
        $where = "c.assigned_to=:assignee AND c.status='da_giao'
            AND al.billing_period_id=:p AND " . AlertRepository::mainFlowScope()
            . ($buildingId !== null ? " AND {$buildingExpr}=:b" : '')
            . ($utility !== '' ? ' AND al.utility_type=:u' : '')
            . ($zoneId !== null ? ' AND ap.zone_id=:z' : '');
        $params = ['assignee'=>$assigneeId,'p'=>$periodId]
            + ($buildingId !== null ? ['b'=>$buildingId] : [])
            + ($utility !== '' ? ['u'=>$utility] : [])
            + ($zoneId !== null ? ['z'=>$zoneId] : []);
        $from = "FROM inspection_cases c
            JOIN alerts al ON al.id=c.alert_id
            LEFT JOIN apartments ap ON ap.id=al.apartment_id
            LEFT JOIN buildings b ON b.id=COALESCE(ap.building_id, {$buildingColumn})
            LEFT JOIN meters m ON m.id=al.meter_id
            JOIN users u ON u.id=c.assigned_to
            WHERE {$where}";
        $total = (int) $this->scalarQuery("SELECT COUNT(*) {$from}", $params);
        $stmt = $this->db->prepare("SELECT 'inspection_case' task_type,c.id,c.content,c.assigned_to,c.status,
            c.created_at,c.updated_at,{$dueColumn} due_at,u.full_name assigned_to_name,ap.code apartment_code,b.code building_code,
            {$buildingColumn} building_id,
            m.meter_code,al.id alert_id,al.billing_period_id,al.utility_type
            {$from} ORDER BY c.created_at,c.id LIMIT :lim");
        foreach ($params as $key=>$value) $stmt->bindValue(':'.$key,$value);
        $stmt->bindValue(':lim',$limit,PDO::PARAM_INT);
        $stmt->execute();

        $overdue = $dueColumn === 'NULL' ? 0 : (int) $this->scalarQuery("SELECT COUNT(*) {$from} AND c.due_at IS NOT NULL AND c.due_at < NOW()", $params);
        return ['available'=>true,'total'=>$total,'overdue'=>$overdue,'rows'=>$stmt->fetchAll()];
    }
    /** Kỹ thuật đang hoạt động (người nhận case). */
    public function technicians(): array
    {
        return $this->fetchAllQuery("SELECT id, full_name, username FROM users WHERE role = 'ky_thuat' AND status = 'hoat_dong' ORDER BY full_name");
    }

    public function isActiveTechnician(int $userId): bool
    {
        return (int) $this->scalarQuery("SELECT COUNT(*) FROM users WHERE id = :id AND role = 'ky_thuat' AND status = 'hoat_dong'", ['id' => $userId]) > 0;
    }
}
