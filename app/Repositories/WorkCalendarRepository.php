<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\BaseRepository;
use App\Core\Schema;
use PDO;

/** Read-only, range-bounded task feed for the system calendar. */
final class WorkCalendarRepository extends BaseRepository
{
    protected string $table = 'inspection_cases';

    public function tasks(array $filters, string $start, string $endExclusive, ?int $forcedAssignee, int $limit = 200): array
    {
        $rows = [];
        $truncated = false;
        $source = (string) ($filters['task_type'] ?? '');
        if ($source === '' || $source === 'inspection_case') {
            $part = $this->inspectionTasks($filters, $start, $endExclusive, $forcedAssignee, $limit + 1);
            $truncated = count($part) > $limit;
            $rows = array_merge($rows, array_slice($part, 0, $limit));
        }
        if ($source === '' || $source === 'recommendation_action') {
            $remaining = max(0, $limit - count($rows));
            $part = $this->recommendationTasks($filters, $start, $endExclusive, $forcedAssignee, $remaining + 1);
            $truncated = $truncated || count($part) > $remaining;
            $rows = array_merge($rows, array_slice($part, 0, $remaining));
        }

        return ['rows' => $rows, 'truncated' => $truncated];
    }

    public function assignees(): array
    {
        return $this->fetchAllQuery(
            "SELECT DISTINCT u.id,u.full_name FROM users u
             WHERE u.status='hoat_dong' AND (
               EXISTS(SELECT 1 FROM inspection_cases c WHERE c.assigned_to=u.id)
               OR EXISTS(SELECT 1 FROM recommendation_actions a WHERE a.assigned_to=u.id)
             ) ORDER BY u.full_name,u.id"
        );
    }

    public function buildings(): array
    {
        return $this->fetchAllQuery("SELECT id,code,name FROM buildings WHERE status='hoat_dong' ORDER BY code,id");
    }

    private function inspectionTasks(array $filters, string $start, string $endExclusive, ?int $forcedAssignee, int $limit): array
    {
        $buildingColumn = Schema::hasColumn('alerts', 'building_id') ? 'al.building_id' : 'NULL';
        $buildingExpr = Schema::hasColumn('alerts', 'building_id') ? "COALESCE(ap.building_id,al.building_id)" : 'ap.building_id';
        [$where, $params] = $this->commonWhere($filters, $forcedAssignee, $buildingExpr, 'c');
        $caseDue = Schema::hasColumn('inspection_cases', 'due_at') ? 'c.due_at' : 'NULL';
        if ($caseDue !== 'NULL') {
            $where[] = '(c.due_at IS NULL OR (c.due_at>=:range_start AND c.due_at<:range_end))';
            $params['range_start'] = $start;
            $params['range_end'] = $endExclusive;
        }
        $status = (string) ($filters['status'] ?? 'open');
        if ($status === 'open') $where[] = "c.status='da_giao'";
        elseif ($status === 'completed') $where[] = "c.status IN ('da_co_ket_qua','da_dong')";
        elseif ($status === 'cancelled') $where[] = '1=0';
        elseif ($status !== 'all') $where[] = "c.status='da_giao'";

        $sql = "SELECT 'inspection_case' task_type,c.id,c.content,c.assigned_to,c.status,
                c.created_at assigned_at,c.updated_at,{$caseDue} due_at,NULL start_at,NULL end_at,
                u.full_name assigned_to_name,al.id alert_id,al.utility_type,
                {$buildingExpr} building_id,b.code building_code,ap.code apartment_code,m.meter_code
            FROM inspection_cases c
            JOIN alerts al ON al.id=c.alert_id
            LEFT JOIN apartments ap ON ap.id=al.apartment_id
            LEFT JOIN buildings b ON b.id={$buildingExpr}
            LEFT JOIN meters m ON m.id=al.meter_id
            JOIN users u ON u.id=c.assigned_to
            WHERE " . implode(' AND ', $where) . "
            ORDER BY c.created_at DESC,c.id DESC LIMIT :lim";
        return $this->bounded($sql, $params, $limit);
    }

    private function recommendationTasks(array $filters, string $start, string $endExclusive, ?int $forcedAssignee, int $limit): array
    {
        if ($limit < 1) return [];
        $buildingColumn = Schema::hasColumn('alerts', 'building_id') ? 'al.building_id' : 'NULL';
        $buildingExpr = Schema::hasColumn('alerts', 'building_id') ? "COALESCE(ap.building_id,al.building_id)" : 'ap.building_id';
        [$where, $params] = $this->commonWhere($filters, $forcedAssignee, $buildingExpr, 'a');
        $where[] = '(a.due_at IS NULL OR (a.due_at>=:range_start AND a.due_at<:range_end))';
        $params['range_start'] = $start;
        $params['range_end'] = $endExclusive;
        $status = (string) ($filters['status'] ?? 'open');
        if ($status === 'open') $where[] = "a.status IN ('cho_thuc_hien','dang_thuc_hien')";
        elseif ($status === 'completed') $where[] = "a.status='hoan_thanh'";
        elseif ($status === 'cancelled') $where[] = "a.status='da_huy'";
        elseif ($status !== 'all') $where[] = "a.status IN ('cho_thuc_hien','dang_thuc_hien')";

        $sql = "SELECT 'recommendation_action' task_type,a.id,a.content,a.assigned_to,a.status,
                a.created_at assigned_at,a.updated_at,a.due_at,NULL start_at,NULL end_at,
                u.full_name assigned_to_name,al.id alert_id,al.utility_type,
                {$buildingExpr} building_id,b.code building_code,ap.code apartment_code,m.meter_code
            FROM recommendation_actions a
            JOIN recommendation_decisions d ON d.id=a.recommendation_decision_id
            LEFT JOIN recommendations r ON r.id=d.recommendation_id
            LEFT JOIN recommendation_revisions rr ON rr.id=d.recommendation_revision_id
            JOIN alerts al ON al.id=COALESCE(r.alert_id,rr.alert_id)
            LEFT JOIN apartments ap ON ap.id=al.apartment_id
            LEFT JOIN buildings b ON b.id={$buildingExpr}
            LEFT JOIN meters m ON m.id=al.meter_id
            JOIN users u ON u.id=a.assigned_to
            WHERE " . implode(' AND ', $where) . "
            ORDER BY a.due_at IS NULL,a.due_at,a.id LIMIT :lim";
        return $this->bounded($sql, $params, $limit);
    }

    private function commonWhere(array $filters, ?int $forcedAssignee, string $buildingExpr, string $alias): array
    {
        $where = [AlertRepository::mainFlowScope()];
        $params = [];
        $assignee = $forcedAssignee ?? (($filters['assigned_to'] ?? '') !== '' ? (int) $filters['assigned_to'] : null);
        if ($assignee !== null && $assignee > 0) {
            $where[] = "{$alias}.assigned_to=:assignee";
            $params['assignee'] = $assignee;
        }
        if (($filters['building_id'] ?? '') !== '') {
            $where[] = "{$buildingExpr}=:building";
            $params['building'] = (int) $filters['building_id'];
        }
        return [$where, $params];
    }

    private function bounded(string $sql, array $params, int $limit): array
    {
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) $stmt->bindValue(':'.$key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}