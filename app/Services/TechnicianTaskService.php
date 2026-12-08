<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\InspectionCaseRepository;
use App\Repositories\RecommendationActionRepository;
use App\Repositories\MeterReadingRepository;

/** Read-only aggregation. Each source reports availability independently. */
final class TechnicianTaskService
{
    public function scope(int $periodId, ?int $buildingId, ?int $zoneId, string $utility, int $assigneeId, int $limit = 8): array
    {
        $sources = [];
        try {
            $sources['inspection_cases'] = (new InspectionCaseRepository())->scopeSummary($periodId, $buildingId, $zoneId, $utility, $assigneeId, $limit);
        } catch (\Throwable $e) {
            error_log('[technician-tasks:inspection] ' . $e->getMessage());
            $sources['inspection_cases'] = ['available'=>false,'total'=>null,'overdue'=>null,'rows'=>[]];
        }
        try {
            $sources['recommendation_actions'] = (new RecommendationActionRepository())->scopeSummary($periodId, $buildingId, $zoneId, $utility, $limit, $assigneeId, true);
        } catch (\Throwable $e) {
            error_log('[technician-tasks:action] ' . $e->getMessage());
            $sources['recommendation_actions'] = ['available'=>false,'total'=>null,'overdue'=>null,'rows'=>[]];
        }
        try {
            $drafts = (new MeterReadingRepository())->dashboardDrafts($periodId, $buildingId, $zoneId, $utility, $limit);
        } catch (\Throwable $e) {
            error_log('[technician-tasks:readings] ' . $e->getMessage());
            $drafts = ['available'=>false,'total'=>null,'draft_total'=>null,'pending_total'=>null,'returned_supported'=>false,'rows'=>[]];
        }
        $complete = $sources['inspection_cases']['available'] && $sources['recommendation_actions']['available'];
        $rows = array_merge($sources['inspection_cases']['rows'], $sources['recommendation_actions']['rows']);
        usort($rows, static function (array $a, array $b): int {
            $rank = ['dang_thuc_hien'=>0,'da_giao'=>1,'cho_thuc_hien'=>2];
            $byStatus = ($rank[$a['status']] ?? 9) <=> ($rank[$b['status']] ?? 9);
            if ($byStatus !== 0) return $byStatus;
            if ($a['due_at'] === null && $b['due_at'] !== null) return 1;
            if ($a['due_at'] !== null && $b['due_at'] === null) return -1;
            return strcmp((string)($a['due_at'] ?? $a['created_at']), (string)($b['due_at'] ?? $b['created_at']));
        });
        return [
            'available'=>$complete,
            'total'=>$complete ? (int)$sources['inspection_cases']['total'] + (int)$sources['recommendation_actions']['total'] : null,
            'overdue'=>$complete ? (int)$sources['inspection_cases']['overdue'] + (int)$sources['recommendation_actions']['overdue'] : null,
            'partial_total'=>array_sum(array_map(static fn($s)=>(int)($s['total'] ?? 0),$sources)),
            'rows'=>array_slice($rows,0,$limit),
            'sources'=>$sources,
            'drafts'=>$drafts,
        ];
    }
}