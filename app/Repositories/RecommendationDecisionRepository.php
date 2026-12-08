<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\BaseRepository;

final class RecommendationDecisionRepository extends BaseRepository
{
    protected string $table = 'recommendation_decisions';

    public function alertIdsInScope(int $periodId,?int $buildingId,?int $zoneId,string $utility): array
    {
        $buildingExpr = \App\Core\Schema::hasColumn('alerts', 'building_id')
            ? 'COALESCE(ap.building_id, al.building_id)'
            : 'ap.building_id';
        $sql='SELECT DISTINCT al.id FROM alerts al LEFT JOIN apartments ap ON ap.id=al.apartment_id WHERE al.billing_period_id=:p AND '.AlertRepository::mainFlowScope();
        $params=['p'=>$periodId];
        if($buildingId!==null){$sql.=" AND {$buildingExpr}=:b";$params['b']=$buildingId;}
        if($utility!==''){$sql.=' AND al.utility_type=:u';$params['u']=$utility;}
        if($zoneId!==null){$sql.=' AND ap.zone_id=:z';$params['z']=$zoneId;}
        return array_map('intval',array_column($this->fetchAllQuery($sql.' ORDER BY al.id',$params),'id'));
    }

    public function findForSource(string $type, int $id): ?array
    {
        $column = $type === 'revision' ? 'recommendation_revision_id' : 'recommendation_id';
        $stmt = $this->db->prepare("SELECT * FROM recommendation_decisions WHERE {$column}=:id LIMIT 1");
        $stmt->execute(['id'=>$id]);
        return $stmt->fetch() ?: null;
    }

    public function sourceForUpdate(string $type, int $id): ?array
    {
        $table = $type === 'revision' ? 'recommendation_revisions' : 'recommendations';
        $stmt = $this->db->prepare("SELECT * FROM {$table} WHERE id=:id LIMIT 1 FOR UPDATE");
        $stmt->execute(['id'=>$id]);
        return $stmt->fetch() ?: null;
    }

    public function detailed(int $id, bool $forUpdate = false): ?array
    {
        $sql = "SELECT d.*, COALESCE(r.alert_id,rr.alert_id) alert_id,
                       COALESCE(r.recommendation_rule_id,rr.recommendation_rule_id) recommendation_rule_id
                FROM recommendation_decisions d
                LEFT JOIN recommendations r ON r.id=d.recommendation_id
                LEFT JOIN recommendation_revisions rr ON rr.id=d.recommendation_revision_id
                WHERE d.id=:id LIMIT 1" . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt=$this->db->prepare($sql); $stmt->execute(['id'=>$id]);
        return $stmt->fetch() ?: null;
    }
}
