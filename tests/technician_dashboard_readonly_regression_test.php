<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\MeterReadingRepository;
use App\Services\DashboardService;

$pdo = Database::connection();
$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($database !== 'energy_dss') {
    fwrite(STDERR, "Expected read-only test database energy_dss; got {$database}.\n");
    exit(2);
}

$check = static function (string $name, bool $passed, string $detail = ''): void {
    echo ($passed ? 'PASS' : 'FAIL') . " {$name}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
};
$failures = 0;
$record = static function (string $name, bool $passed, string $detail = '') use (&$failures, $check): void {
    $check($name, $passed, $detail);
    if (!$passed) {
        $failures++;
    }
};

$windowStart = date('Y-m-01', strtotime('-6 months'));
$windowEnd = date('Y-m-01');
$periodQuery = $pdo->prepare(
    'SELECT * FROM billing_periods WHERE start_date >= :start AND start_date < :end ORDER BY start_date DESC, id DESC LIMIT 1'
);
$periodQuery->execute(['start' => $windowStart, 'end' => $windowEnd]);
$period = $periodQuery->fetch();
$buildings = (new DashboardRepository())->buildings();
if (!$period || !$buildings) {
    fwrite(STDERR, "A dashboard period and building in the existing data are required.\n");
    exit(2);
}

$periodId = (int) $period['id'];
$buildingId = (int) $buildings[0]['id'];
$zones = (new DashboardRepository())->zones($buildingId);
$zoneId = isset($zones[0]['id']) ? (int) $zones[0]['id'] : null;
$scopeType = $zoneId === null ? 'building' : 'zone';
$scopeId = $zoneId ?? $buildingId;
$assigneeId = 1;
$filters = [
    'period_id' => (string) $periodId,
    'building_id' => (string) $buildingId,
    'zone_id' => (string) ($zoneId ?? ''),
];
$_SESSION = [
    'user_id' => $assigneeId,
    'username' => 'technician-dashboard-readonly',
    'full_name' => 'Technician dashboard read-only regression',
    'user_role' => 'ky_thuat',
];
$dashboardService = new DashboardService();
$dashboardRepository = new DashboardRepository();
$readingRepository = new MeterReadingRepository();
$eligibility = BillingPeriodRepository::METER_ELIGIBILITY_SQL;

foreach (['dien', 'nuoc'] as $utility) {
    $filters['utility_type'] = $utility;
    $params = ['p' => $periodId, 'b' => $buildingId, 'u' => $utility];
    $zoneFilter = '';
    if ($zoneId !== null) {
        $zoneFilter = ' AND a.zone_id = :z';
        $params['z'] = $zoneId;
    }

    $missingQuery = $pdo->prepare(
        "SELECT COUNT(*) FROM billing_periods p
         JOIN meters m ON {$eligibility}
         JOIN apartments a ON a.id = m.apartment_id
         WHERE p.id = :p AND a.building_id = :b AND m.utility_type = :u{$zoneFilter}
           AND NOT EXISTS (SELECT 1 FROM meter_readings r WHERE r.meter_id = m.id AND r.billing_period_id = p.id)"
    );
    $missingQuery->execute($params);
    $sqlMissing = (int) $missingQuery->fetchColumn();
    $repoMissing = $dashboardRepository->unreadMeterCount($periodId, $buildingId, $zoneId, $utility);
    $dashboard = $dashboardService->build($filters, ['id' => $assigneeId, 'role' => 'ky_thuat']);

    $record(
        "{$utility}: unread KPI matches independent eligible-meter SQL and selected filters",
        $repoMissing === $sqlMissing && ($dashboard['unread_meters'] ?? null) === $sqlMissing,
        "dashboard=" . (string) ($dashboard['unread_meters'] ?? 'unavailable') . ", SQL={$sqlMissing}"
    );
    $record(
        "{$utility}: service retains selected period/building/zone/utility",
        $dashboard['filters'] === $filters
        && ($dashboard['period']['id'] ?? null) == $periodId
        && array_key_exists($utility, $dashboard['trend']),
        implode('/', $filters)
    );

    $readingParams = $params;
    $readingsQuery = $pdo->prepare(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')) = 'draft'), 0) AS drafts,
                COALESCE(SUM(wf.action = 'RETURN_METER_READING'), 0) AS returned
         FROM meter_readings r
         JOIN billing_periods p ON p.id = r.billing_period_id
         JOIN meters m ON m.id = r.meter_id
         JOIN apartments a ON a.id = m.apartment_id
         LEFT JOIN audit_logs wf ON wf.id = (
             SELECT l.id FROM audit_logs l
             WHERE l.entity_type = 'meter_reading'
               AND l.entity_id = CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
               AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING',
                   'RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
             ORDER BY l.id DESC LIMIT 1
         )
         WHERE r.billing_period_id = :p AND a.building_id = :b AND m.utility_type = :u
           AND r.status = 'nhap' AND {$eligibility}{$zoneFilter}"
    );
    $readingsQuery->execute($readingParams);
    $sqlReadings = $readingsQuery->fetch();
    $dashboardDrafts = $readingRepository->dashboardDrafts($periodId, $buildingId, $zoneId, $utility);
    $sqlTotal = (int) $sqlReadings['total'];
    $sqlDrafts = (int) $sqlReadings['drafts'];
    $sqlReturned = (int) $sqlReadings['returned'];
    $sqlPending = $sqlTotal - $sqlDrafts - $sqlReturned;
    $record(
        "{$utility}: draft/pending/returned KPIs match workflow audit records",
        $dashboardDrafts['total'] === $sqlTotal
        && $dashboardDrafts['draft_total'] === $sqlDrafts
        && $dashboardDrafts['pending_total'] === $sqlPending
        && $dashboardDrafts['returned_total'] === $sqlReturned
        && $dashboard['technical_tasks']['drafts']['returned_total'] === $sqlReturned,
        "total={$sqlTotal}, draft={$sqlDrafts}, pending={$sqlPending}, returned={$sqlReturned}"
    );

    $inspectionSql = "SELECT COUNT(*) FROM inspection_cases c
        JOIN alerts al ON al.id = c.alert_id
        JOIN apartments ap ON ap.id = al.apartment_id
        WHERE c.assigned_to = :assignee AND c.status = 'da_giao'
          AND al.billing_period_id = :p AND ap.building_id = :b AND al.utility_type = :u"
        . ($zoneId !== null ? ' AND ap.zone_id = :z' : '');
    $inspectionQuery = $pdo->prepare($inspectionSql);
    $inspectionQuery->execute($params + ['assignee' => $assigneeId]);
    $sqlInspectionTotal = (int) $inspectionQuery->fetchColumn();
    $actionSql = "SELECT COUNT(*) AS total,
        COALESCE(SUM(a.due_at IS NOT NULL AND a.due_at < NOW()), 0) AS overdue
        FROM recommendation_actions a
        JOIN recommendation_decisions d ON d.id = a.recommendation_decision_id
        LEFT JOIN recommendations r ON r.id = d.recommendation_id
        LEFT JOIN recommendation_revisions rr ON rr.id = d.recommendation_revision_id
        JOIN alerts al ON al.id = COALESCE(r.alert_id, rr.alert_id)
        JOIN apartments ap ON ap.id = al.apartment_id
        WHERE a.assigned_to = :assignee AND a.status IN ('cho_thuc_hien','dang_thuc_hien')
          AND al.billing_period_id = :p AND ap.building_id = :b AND al.utility_type = :u"
        . ($zoneId !== null ? ' AND ap.zone_id = :z' : '');
    $actionQuery = $pdo->prepare($actionSql);
    $actionQuery->execute($params + ['assignee' => $assigneeId]);
    $sqlActions = $actionQuery->fetch();
    $tasks = $dashboard['technical_tasks'];
    $record(
        "{$utility}: assigned and overdue task KPIs match independent scoped SQL",
        $tasks['available']
        && $tasks['total'] === $sqlInspectionTotal + (int) $sqlActions['total']
        && $tasks['overdue'] === (int) $sqlActions['overdue'],
        "assigned=" . (string) $tasks['total'] . ", SQL=" . ($sqlInspectionTotal + (int) $sqlActions['total'])
        . ", overdue=" . (string) $tasks['overdue'] . ", SQL=" . (int) $sqlActions['overdue']
    );

    $scopeExpression = $scopeType === 'zone' ? 'a.zone_id' : 'a.building_id';
    $sumQuery = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN r.status = 'da_xac_nhan' THEN r.consumption ELSE 0 END), 0) AS confirmed_sum,
                SUM(r.status = 'da_xac_nhan') AS confirmed_count,
                SUM(r.status = 'nhap' AND COALESCE(wf.action, '') <> 'RETURN_METER_READING') AS drafts,
                SUM(r.is_meter_changed = 1) AS changed_count
         FROM meter_readings r
         JOIN billing_periods p ON p.id = r.billing_period_id
         JOIN meters m ON m.id = r.meter_id AND {$eligibility}
         JOIN apartments a ON a.id = m.apartment_id
         LEFT JOIN audit_logs wf ON wf.id = (
             SELECT l.id FROM audit_logs l
             WHERE l.entity_type = 'meter_reading'
               AND l.entity_id = CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
               AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING',
                   'RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
             ORDER BY l.id DESC LIMIT 1
         )
         WHERE r.billing_period_id = :p AND m.utility_type = :u AND {$scopeExpression} = :sid"
    );
    $sumQuery->execute(['p' => $periodId, 'u' => $utility, 'sid' => $scopeId]);
    $sum = $sumQuery->fetch();
    $missingForChart = $pdo->prepare(
        "SELECT COUNT(*) FROM billing_periods p
         JOIN meters m ON {$eligibility}
         JOIN apartments a ON a.id = m.apartment_id
         WHERE p.id = :p AND m.utility_type = :u AND {$scopeExpression} = :sid
           AND NOT EXISTS (SELECT 1 FROM meter_readings r WHERE r.meter_id = m.id AND r.billing_period_id = p.id)"
    );
    $missingForChart->execute(['p' => $periodId, 'u' => $utility, 'sid' => $scopeId]);
    $chartCanShowValue = (int) $sum['confirmed_count'] > 0
        && (int) $sum['drafts'] === 0
        && (int) $sum['changed_count'] === 0
        && (int) $missingForChart->fetchColumn() === 0;
    $lastChartValue = end($dashboard['trend'][$utility]);
    $expectedChartValue = $chartCanShowValue ? (float) $sum['confirmed_sum'] : null;
    $record(
        "{$utility}: selected-scope chart point matches confirmed database consumption",
        $lastChartValue === null
            ? $expectedChartValue === null
            : $expectedChartValue !== null && abs((float) $lastChartValue - $expectedChartValue) < 0.01,
        "chart=" . var_export($lastChartValue, true) . ", SQL=" . var_export($expectedChartValue, true)
    );
}

$allUtilityFilters = $filters;
$allUtilityFilters['utility_type'] = '';
$allDashboard = $dashboardService->build($allUtilityFilters, ['id' => $assigneeId, 'role' => 'ky_thuat']);
$allScopeParams = ['p' => $periodId, 'b' => $buildingId];
$allZoneFilter = '';
if ($zoneId !== null) {
    $allZoneFilter = ' AND a.zone_id = :z';
    $allScopeParams['z'] = $zoneId;
}
$allMissingQuery = $pdo->prepare(
    "SELECT COUNT(DISTINCT m.id) FROM billing_periods p
     JOIN meters m ON {$eligibility}
     JOIN apartments a ON a.id = m.apartment_id
     WHERE p.id = :p AND a.building_id = :b{$allZoneFilter}
       AND NOT EXISTS (SELECT 1 FROM meter_readings r WHERE r.meter_id = m.id AND r.billing_period_id = p.id)"
);
$allMissingQuery->execute($allScopeParams);
$sqlAllMissing = (int) $allMissingQuery->fetchColumn();
$allUnreadRepository = $dashboardRepository->unreadMeterCount($periodId, $buildingId, $zoneId);
$allDrafts = $readingRepository->dashboardDrafts($periodId, $buildingId, $zoneId, '');
$allReadingQuery = $pdo->prepare(
    "SELECT COUNT(*) AS total,
        COALESCE(SUM(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')) = 'draft'), 0) AS drafts,
        COALESCE(SUM(wf.action = 'RETURN_METER_READING'), 0) AS returned
     FROM meter_readings r
     JOIN billing_periods p ON p.id = r.billing_period_id
     JOIN meters m ON m.id = r.meter_id
     JOIN apartments a ON a.id = m.apartment_id
     LEFT JOIN audit_logs wf ON wf.id = (
         SELECT l.id FROM audit_logs l WHERE l.entity_type = 'meter_reading'
           AND l.entity_id = CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
           AND l.action IN ('CREATE_METER_READING','UPDATE_METER_READING','SUBMIT_METER_READING',
               'RESUBMIT_METER_READING','APPROVE_METER_READING','RETURN_METER_READING')
         ORDER BY l.id DESC LIMIT 1
     )
     WHERE r.billing_period_id = :p AND a.building_id = :b
       AND r.status = 'nhap' AND {$eligibility}{$allZoneFilter}"
);
$allReadingQuery->execute($allScopeParams);
$sqlAllReadings = $allReadingQuery->fetch();
$record(
    'All utilities: missing meter count matches independent eligible-meter SQL with period/building/zone filters',
    ($allDashboard['filters']['utility_type'] ?? null) === ''
    && (int) ($allDashboard['unread_meters'] ?? -1) === $sqlAllMissing
    && $allUnreadRepository === $sqlAllMissing,
    'dashboard=' . (string) ($allDashboard['unread_meters'] ?? 'unavailable') . ', SQL=' . $sqlAllMissing
);
$periodDetail = (new App\Services\BillingPeriodService())->detail($periodId);
$allBuildingsMissing = 0;
foreach ($dashboardRepository->buildings() as $building) {
    $allBuildingsMissing += $dashboardRepository->unreadMeterCount($periodId, (int) $building['id'], null);
}
$record(
    'All-utility missing KPI summed over identical building scopes matches the period-detail missing count',
    $allBuildingsMissing === (int) ($periodDetail['stats']['pending'] ?? -1),
    'dashboard building-scope sum=' . $allBuildingsMissing . ', period detail=' . (string) ($periodDetail['stats']['pending'] ?? 'unavailable')
);
$record(
    'All utilities: draft and returned reading counts aggregate both utilities without pending readings',
    $allDrafts['total'] === (int) $sqlAllReadings['total']
    && $allDrafts['draft_total'] === (int) $sqlAllReadings['drafts']
    && $allDrafts['returned_total'] === (int) $sqlAllReadings['returned']
    && ($allDashboard['technical_tasks']['drafts']['total'] ?? null) === $allDrafts['total'],
    'readings=' . $allDrafts['total'] . ', drafts=' . $allDrafts['draft_total'] . ', returned=' . $allDrafts['returned_total']
);
$allTasks = $allDashboard['technical_tasks'];
$allTaskParams = ['p' => $periodId, 'b' => $buildingId, 'assignee' => $assigneeId];
if ($zoneId !== null) {
    $allTaskParams['z'] = $zoneId;
}
$allInspectionQuery = $pdo->prepare(
    "SELECT COUNT(*) FROM inspection_cases c
     JOIN alerts al ON al.id=c.alert_id JOIN apartments ap ON ap.id=al.apartment_id
     WHERE c.assigned_to=:assignee AND c.status='da_giao' AND al.billing_period_id=:p AND ap.building_id=:b"
    . ($zoneId !== null ? ' AND ap.zone_id=:z' : '')
);
$allInspectionQuery->execute($allTaskParams);
$allActionQuery = $pdo->prepare(
    "SELECT COUNT(*) FROM recommendation_actions a
     JOIN recommendation_decisions d ON d.id=a.recommendation_decision_id
     LEFT JOIN recommendations r ON r.id=d.recommendation_id
     LEFT JOIN recommendation_revisions rr ON rr.id=d.recommendation_revision_id
     JOIN alerts al ON al.id=COALESCE(r.alert_id,rr.alert_id)
     JOIN apartments ap ON ap.id=al.apartment_id
     WHERE a.assigned_to=:assignee AND a.status IN ('cho_thuc_hien','dang_thuc_hien')
       AND al.billing_period_id=:p AND ap.building_id=:b"
    . ($zoneId !== null ? ' AND ap.zone_id=:z' : '')
);
$allActionQuery->execute($allTaskParams);
$allTaskExpected = (int) $allInspectionQuery->fetchColumn() + (int) $allActionQuery->fetchColumn();
$record(
    'All utilities: assigned task count includes both utility types once and preserves scopes',
    $allTasks['available']
    && $allTasks['total'] === $allTaskExpected
    && array_key_exists('dien', $allDashboard['trend'])
    && array_key_exists('nuoc', $allDashboard['trend']),
    'dashboard=' . (string) $allTasks['total'] . ', SQL=' . $allTaskExpected
);
$allAlertFilters = ['period_id' => (string) $periodId, 'utility_type' => '', 'zone_id' => (string) ($zoneId ?? ''),
    'q' => '', 'source' => '', 'priority' => '', 'status' => 'all', 'rule_id' => '', 'building_id' => (string) $buildingId];
$allAlertExpected = (new App\Repositories\AlertRepository())->countSearch($allAlertFilters, $assigneeId);
$record(
    'All utilities: alert count omits utility predicate while retaining technician scope',
    ($allDashboard['alerts']['filtered_total'] ?? null) === $allAlertExpected,
    'dashboard=' . (string) ($allDashboard['alerts']['filtered_total'] ?? 'unavailable') . ', SQL=' . $allAlertExpected
);

foreach (['dien', 'nuoc'] as $utility) {
    $buildingFilters = [
        'period_id' => (string) $periodId,
        'building_id' => (string) $buildingId,
        'zone_id' => '',
        'utility_type' => $utility,
    ];
    $missingQuery = $pdo->prepare(
        "SELECT COUNT(*) FROM billing_periods p
         JOIN meters m ON {$eligibility}
         JOIN apartments a ON a.id = m.apartment_id
         WHERE p.id = :p AND a.building_id = :b AND m.utility_type = :u
           AND NOT EXISTS (SELECT 1 FROM meter_readings r WHERE r.meter_id = m.id AND r.billing_period_id = p.id)"
    );
    $missingQuery->execute(['p' => $periodId, 'b' => $buildingId, 'u' => $utility]);
    $sqlMissing = (int) $missingQuery->fetchColumn();
    $buildingDashboard = $dashboardService->build($buildingFilters, ['id' => $assigneeId, 'role' => 'ky_thuat']);
    $record(
        "{$utility}: building-wide missing KPI matches SQL when zone filter is cleared",
        ($buildingDashboard['filters']['zone_id'] ?? null) === ''
        && ($buildingDashboard['unread_meters'] ?? null) === $sqlMissing,
        "dashboard=" . (string) ($buildingDashboard['unread_meters'] ?? 'unavailable') . ", SQL={$sqlMissing}"
    );
}

$renderedFilters = [
    'period_id' => (string) $periodId,
    'building_id' => (string) $buildingId,
    'zone_id' => (string) ($zoneId ?? ''),
    'utility_type' => '',
];
$_GET = $renderedFilters;
App\Services\IssueCounterService::flush();
ob_start();
try {
    (new App\Controllers\DashboardController())->index();
    $html = (string) ob_get_clean();
} catch (Throwable $e) {
    ob_end_clean();
    throw $e;
}
$expectedEntryLinkCount = BillingPeriodRepository::acceptsReadings($period) && can('meter_readings.create') ? 1 : 0;
$readingActions = preg_match('/<div class="tech-reading-actions">(.*?)<\/div>/s', $html, $actionMatch) === 1
    ? $actionMatch[1]
    : '';
$actualEntryLinkCount = substr_count($readingActions, '/readings/input');
$record(
    'rendered Technician Dashboard shows four KPIs and only enables entry for permitted periods',
    str_contains($html, 'bql-dashboard--technical')
    && substr_count($html, 'data-kpi=') === 4
    && str_contains($html, 'lang-switch')
    && str_contains($html, 'hdr-user__name')
    && str_contains($html, '/logout')
    && str_contains($html, 'data-period-status=')
    && str_contains($html, 'tech-analysis--all')
    && substr_count($html, 'tech-chart') === 2
    && $actualEntryLinkCount === $expectedEntryLinkCount,
    'entry links=' . $actualEntryLinkCount . ', expected=' . $expectedEntryLinkCount
);

$renderReadingAction = static function (string $role, string $status, array $rows = [], int $draftCount = 0, int $pendingCount = 0, int $returnedCount = 0): string {
    $_SESSION = [
        'user_id' => 1,
        'username' => 'technician-dashboard-action-regression',
        'full_name' => 'Dashboard action regression',
        'user_role' => $role,
    ];
    $f = ['period_id' => '1', 'building_id' => '1', 'zone_id' => '', 'utility_type' => 'dien'];
    $period = ['id' => 1, 'period_code' => 'test', 'status' => $status];
    $selectedUtility = 'dien';
    $units = config('pricing.utility_unit');
    $utilityWords = config_labels('alerts.utility_word');
    $unknown = (string) config('alerts.unknown_label', 'Khong xac dinh');
    $utilityText = static fn (?string $key): string => (string) (($key !== null ? $utilityWords[$key] ?? null : null) ?? $unknown);
    $selectedConsumption = null;
    $d = [
        'technical_tasks' => [
            'available' => true, 'total' => 0, 'overdue' => 0, 'rows' => [], 'sources' => [],
            'drafts' => ['available' => true, 'total' => count($rows), 'draft_total' => $draftCount, 'pending_total' => $pendingCount, 'returned_total' => $returnedCount, 'rows' => $rows],
        ],
        'unread_meters' => 0,
        'alerts' => ['top' => [], 'filters' => []],
        'consumption' => ['dien' => ['current_value' => null]],
        'trend' => ['dien' => []],
    ];
    ob_start();
    include dirname(__DIR__) . '/resources/views/dashboard/technical.php';

    return (string) ob_get_clean();
};
$lockedAction = $renderReadingAction('ky_thuat', 'da_khoa');
$unauthorizedAction = $renderReadingAction('ke_toan', 'mo');
$mixedReadingStates = [
    ['id' => 101, 'status' => 'nhap', 'workflow_action' => 'CREATE_METER_READING', 'workflow_value' => '{"workflow_state":"draft"}', 'meter_code' => 'draft-meter', 'apartment_code' => 'A-1', 'period_code' => '2026-04', 'period_status' => 'mo'],
    ['id' => 102, 'status' => 'nhap', 'workflow_action' => 'RETURN_METER_READING', 'workflow_value' => '{"reason":"Cần sửa"}', 'meter_code' => 'returned-meter', 'apartment_code' => 'A-2', 'period_code' => '2026-04', 'period_status' => 'mo'],
    ['id' => 103, 'status' => 'nhap', 'workflow_action' => 'SUBMIT_METER_READING', 'workflow_value' => '{"workflow_state":"pending"}', 'meter_code' => 'pending-meter', 'apartment_code' => 'A-3', 'period_code' => '2026-04', 'period_status' => 'mo'],
];
$mixedReadings = $renderReadingAction('ky_thuat', 'mo', $mixedReadingStates, 1, 1, 1);
preg_match('/data-kpi="action".*?<strong[^>]*>(.*?)<\\/strong>/s', $mixedReadings, $actionKpiMatch);
$record(
    'Technician action list includes drafts and returned readings but excludes pending approvals',
    str_contains($mixedReadings, 'draft-meter')
    && str_contains($mixedReadings, 'returned-meter')
    && !str_contains($mixedReadings, 'pending-meter')
    && ($actionKpiMatch[1] ?? null) === '2',
    'draft + returned = ' . (string) ($actionKpiMatch[1] ?? 'unavailable')
);
$record(
    'locked period and missing create permission both render a disabled reading action',
    str_contains($lockedAction, 'tech-btn--disabled')
    && !str_contains($lockedAction, "base_url('/readings/input')")
    && str_contains($unauthorizedAction, 'tech-btn--disabled')
    && !str_contains($unauthorizedAction, "base_url('/readings/input')")
);

echo sprintf("%d/19 read-only technician dashboard checks passed\n", 19 - $failures);
exit($failures === 0 ? 0 : 1);
