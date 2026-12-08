<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

use App\Core\BaseRepository;
use App\Core\Schema;

final class RecommendationActionRepository extends BaseRepository
{
    protected string $table = 'recommendation_actions';

    public function byDecision(int $decisionId): array
    {
        return $this->fetchAllQuery('SELECT a.*,u.full_name assigned_to_name FROM recommendation_actions a JOIN users u ON u.id=a.assigned_to WHERE a.recommendation_decision_id=:d ORDER BY a.id',['d'=>$decisionId]);
    }

    public function byIdempotency(string $key): ?array
    {
        $rows=$this->fetchAllQuery('SELECT * FROM recommendation_actions WHERE idempotency_key=:k LIMIT 1',['k'=>$key]);
        return $rows[0] ?? null;
    }

    public function activeAssignees(): array
    {
        return $this->fetchAllQuery("SELECT id,full_name,role FROM users WHERE status='hoat_dong' AND role IN ('bql','ky_thuat') ORDER BY full_name");
    }

    public function scopeSummary(int $periodId, ?int $buildingId, ?int $zoneId, string $utility, int $limit = 5, ?int $assigneeId = null, bool $activeOnly = false): array
    {
        $buildingColumn = Schema::hasColumn('alerts', 'building_id') ? 'al.building_id' : 'NULL';
        $buildingExpr = Schema::hasColumn('alerts', 'building_id') ? 'COALESCE(ap.building_id, al.building_id)' : 'ap.building_id';
        $where = 'al.billing_period_id=:p AND ' . AlertRepository::mainFlowScope()
            . ($buildingId !== null ? " AND {$buildingExpr}=:b" : '')
            . ($utility !== '' ? ' AND al.utility_type=:u' : '')
            . ($zoneId !== null ? ' AND ap.zone_id=:z' : '')
            . ($assigneeId !== null ? ' AND a.assigned_to=:assignee' : '')
            . ($activeOnly ? " AND a.status IN ('cho_thuc_hien','dang_thuc_hien')" : '');
        $params = ['p'=>$periodId]
            + ($buildingId !== null ? ['b'=>$buildingId] : [])
            + ($utility !== '' ? ['u'=>$utility] : [])
            + ($zoneId !== null ? ['z'=>$zoneId] : [])
            + ($assigneeId !== null ? ['assignee'=>$assigneeId] : []);
        $from = "FROM recommendation_actions a
            JOIN recommendation_decisions d ON d.id=a.recommendation_decision_id
            LEFT JOIN recommendations r ON r.id=d.recommendation_id
            LEFT JOIN recommendation_revisions rr ON rr.id=d.recommendation_revision_id
            JOIN alerts al ON al.id=COALESCE(r.alert_id,rr.alert_id)
            LEFT JOIN apartments ap ON ap.id=al.apartment_id
            LEFT JOIN buildings b ON b.id=COALESCE(ap.building_id, {$buildingColumn})
            LEFT JOIN meters m ON m.id=al.meter_id
            JOIN users u ON u.id=a.assigned_to
            WHERE {$where}";
        $counts = $this->fetchAllQuery("SELECT COUNT(*) total,
            COALESCE(SUM(a.due_at IS NOT NULL AND a.due_at<NOW() AND a.status IN ('cho_thuc_hien','dang_thuc_hien')),0) overdue {$from}", $params)[0];
        $stmt = $this->db->prepare("SELECT 'recommendation_action' task_type,a.*,u.full_name assigned_to_name,
            ap.code apartment_code,b.code building_code,{$buildingColumn} building_id,
            m.meter_code,al.id alert_id,al.billing_period_id,al.utility_type
            {$from}
            ORDER BY FIELD(a.status,'dang_thuc_hien','cho_thuc_hien','hoan_thanh','da_huy'),
                a.due_at IS NULL,a.due_at,a.id LIMIT :lim");
        foreach ($params as $key=>$value) $stmt->bindValue(':'.$key,$value);
        $stmt->bindValue(':lim',$limit,PDO::PARAM_INT);
        $stmt->execute();

        return ['available'=>true,'total'=>(int)$counts['total'],'overdue'=>(int)$counts['overdue'],'rows'=>$stmt->fetchAll()];
    }
}
