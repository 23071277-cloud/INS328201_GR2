<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$root = dirname(__DIR__);
$checks = [];

$check = static function (string $name, bool $passed) use (&$checks): void {
    $checks[] = [$name, $passed];
};

$read = static function (string $path) use ($root): string {
    $contents = file_get_contents($root . '/' . $path);
    if ($contents === false) {
        throw new RuntimeException("Unable to read {$path}");
    }

    return $contents;
};

$periodPolicy = App\Repositories\BillingPeriodRepository::class;
$check('Only Mở and Mở lại periods accept reading operations',
    $periodPolicy::acceptsReadings(['status' => 'mo'])
    && $periodPolicy::acceptsReadings(['status' => 'mo_lai'])
    && !$periodPolicy::acceptsReadings(['status' => 'da_khoa'])
    && !$periodPolicy::acceptsReadings(['status' => ''])
    && !$periodPolicy::acceptsReadings(['status' => 'unknown']));

$serviceReflection = new ReflectionClass(App\Services\MeterReadingService::class);
$service = $serviceReflection->newInstanceWithoutConstructor();
$workflowState = $serviceReflection->getMethod('workflowState');
$workflowState->setAccessible(true);
$draft = $workflowState->invoke($service, [
    'status' => 'nhap',
    'workflow_action' => 'CREATE_METER_READING',
    'workflow_value' => json_encode(['workflow_state' => 'draft']),
]);
$pending = $workflowState->invoke($service, [
    'status' => 'nhap',
    'workflow_action' => 'SUBMIT_METER_READING',
    'workflow_value' => json_encode(['workflow_state' => 'pending']),
]);
$legacyPending = $workflowState->invoke($service, ['status' => 'nhap', 'workflow_action' => 'UPDATE_METER_READING']);
$returned = $workflowState->invoke($service, [
    'status' => 'nhap',
    'workflow_action' => 'RETURN_METER_READING',
    'workflow_value' => json_encode(['reason' => 'Đề nghị kiểm tra lại số đọc']),
]);
$returnedWorklistRow = $workflowState->invoke($service, [
    'reading_status' => 'nhap',
    'workflow_action' => 'RETURN_METER_READING',
    'workflow_value' => json_encode(['reason' => 'Đề nghị kiểm tra lại số đọc']),
]);
$resubmitted = $workflowState->invoke($service, [
    'reading_status' => 'nhap',
    'workflow_action' => 'RESUBMIT_METER_READING',
    'workflow_value' => json_encode(['workflow_state' => 'pending']),
]);
$confirmed = $workflowState->invoke($service, ['status' => 'da_xac_nhan', 'workflow_action' => 'APPROVE_METER_READING']);
$check('Worklist distinguishes draft, submitted/legacy pending, returned reason, and approved states',
    $draft['state'] === 'draft'
    && $pending['state'] === 'nhap'
    && $legacyPending['state'] === 'nhap'
    && $returned['state'] === 'returned'
    && $returned['return_reason'] === 'Đề nghị kiểm tra lại số đọc'
    && $returnedWorklistRow['state'] === 'returned'
    && $returnedWorklistRow['return_reason'] === 'Đề nghị kiểm tra lại số đọc'
    && $resubmitted['state'] === 'nhap'
    && $confirmed['state'] === 'da_xac_nhan');
$missingWorkflowStatusRejected = false;
try {
    $workflowState->invoke($service, ['workflow_action' => 'CREATE_METER_READING']);
} catch (App\Core\ValidationException $e) {
    $missingWorkflowStatusRejected = isset($e->errors()['status']);
}
$check('Missing or invalid workflow reading status returns a controlled validation error',
    $missingWorkflowStatusRejected);

$readingValidator = new App\Services\MeterReadingValidator();
$missingValueErrors = $readingValidator->validate([
    'period' => ['status' => 'mo'],
    'meter' => ['status' => 'hoat_dong', 'apartment_status' => 'hoat_dong'],
    'current_raw' => null,
    'previous_cents' => 100,
    'previous_blocked' => null,
    'duplicate' => false,
]);
$invalidValueErrors = $readingValidator->validate([
    'period' => ['status' => 'mo'],
    'meter' => ['status' => 'hoat_dong', 'apartment_status' => 'hoat_dong'],
    'current_raw' => 'not-a-number',
    'previous_cents' => 100,
    'previous_blocked' => null,
    'duplicate' => false,
]);
$check('Missing and malformed reading values are validation errors, not runtime failures',
    ($missingValueErrors['errors'][0]['field'] ?? '') === 'current_reading'
    && ($invalidValueErrors['errors'][0]['field'] ?? '') === 'current_reading');

$approvalService = $read('app/Services/ReadingApprovalService.php');
$readingService = $read('app/Services/MeterReadingService.php');
$readingRepository = $read('app/Repositories/MeterReadingRepository.php');
$check('Approval and return operations enforce RBAC, period status, eligibility, and version tokens',
    str_contains($approvalService, "if (!can('meter_readings.approve'))")
    && str_contains($approvalService, 'BillingPeriodRepository::acceptsReadings($period)')
    && str_contains($approvalService, '$this->periods->meterEligible(')
    && str_contains($approvalService, 'MeterReadingService::versionToken($reading)')
    && str_contains($approvalService, "workflowValue['workflow_state'] ?? '') === 'draft'")
    && str_contains($readingService, "if (!can('meter_readings.update'))")
    && str_contains($readingService, "auth_user()['role'] ?? '') !== 'bql'"));
$check('Draft submission is explicit, eligibility-checked, period-checked, versioned, and audited',
    str_contains($readingService, 'public function submit(int $id, string $versionToken): void')
    && str_contains($readingService, "workflowState(\$reading)['state'] !== 'draft'")
    && str_contains($readingService, "audit('SUBMIT_METER_READING'")
    && str_contains($readingRepository, "'SUBMIT_METER_READING'"));

$routes = $read('routes/web.php');
$permissions = $read('config/permissions.php');
$readingController = $read('app/Controllers/MeterReadingController.php');
$createView = $read('resources/views/readings/create.php');
$check('Approval, return, reading input, and edit routes retain server-side RBAC and CSRF',
    str_contains($routes, "'/periods/{id}/approvals/{readingId}/return'")
    && str_contains($routes, "'rbac:meter_readings.approve', 'csrf'")
    && str_contains($routes, "'/readings/input'")
    && str_contains($routes, "'/readings/{id}/submit'")
    && str_contains($routes, "'rbac:meter_readings.create', 'csrf'")
    && str_contains($routes, "'rbac:meter_readings.update', 'csrf'"));
$check('Submit-all route is protected by create RBAC and CSRF and keeps individual draft submission',
    str_contains($routes, "'/periods/{id}/readings/submit-all'")
    && str_contains($routes, "'rbac:meter_readings.create', 'csrf'")
    && str_contains($readingController, 'public function submitAll(string $id): void')
    && str_contains($routes, "'/readings/{id}/submit'"));
$check('Submit-all UI is open-period-only, draft-counted, CSRF protected, and asks for confirmation',
    str_contains($createView, '$canEnter && $submitAllDraftCount > 0')
    && str_contains($readingController, '$this->service->draftCountForPeriod')
    && str_contains($createView, 'class="inline-form js-confirm"')
    && str_contains($createView, 'Gửi duyệt tất cả (')
    && str_contains($createView, 'csrf_field()')
    && str_contains($createView, 'name="utility"'));
$check('Submit-all validates period, current draft state, meter eligibility, reading values, and audits each success transactionally',
    str_contains($readingService, 'public function submitAllDrafts(int $periodId): array')
    && str_contains($readingService, '$this->transaction($this->readings')
    && str_contains($readingService, '$this->periods->meterEligible($meterId, $periodId)')
    && str_contains($readingService, '$this->validator->validate([')
    && str_contains($readingService, "audit('SUBMIT_METER_READING'")
    && str_contains($readingService, "if (!can('meter_readings.create'))")
    && str_contains($readingRepository, 'submissionCandidatesForPeriod'));
$periodService = $read('app/Services/BillingPeriodService.php');
$approvalController = $read('app/Controllers/ReadingApprovalController.php');
$sidebar = $read('resources/views/partials/sidebar.php');
$selectorView = $read('resources/views/approvals/select_period.php');
$check('BQL reading-approval navigation prefers selected eligible open period then latest open, never locked',
    str_contains($periodService, 'public function approvalNavigationPeriod(?int $preferredId = null)')
    && str_contains($periodService, 'BillingPeriodRepository::acceptsReadings($preferred)')
    && str_contains($periodService, 'foreach ($this->periods->options() as $period)')
    && str_contains($sidebar, '$periodService->approvalNavigationPeriod($preferredApprovalPeriodId)')
    && str_contains($sidebar, '$approvalPeriod === null ? \'/reading-approvals\'')
    && str_contains($approvalController, 'public function selectPeriod(): void')
    && str_contains($selectorView, 'Kỳ lịch sử (chỉ xem)'));
$check('Locked historical approval URLs remain viewable while all approval writes enforce open period status',
    str_contains($approvalController, '$approvalAllowed = BillingPeriodRepository::acceptsReadings($period)')
    && str_contains($approvalController, '$approvalAllowed ? $this->service->drafts')
    && str_contains($approvalService, 'BillingPeriodRepository::acceptsReadings($period)')
    && str_contains($routes, "'/reading-approvals'")
    && str_contains($routes, "'rbac:meter_readings.approve'"));
$check('Technicians retain view-only access to targets, alert rules, and master data',
    str_contains($permissions, "'targets.view'     => ['bql', 'ky_thuat', 'ke_toan']")
    && str_contains($permissions, "'targets.manage'   => ['bql']")
    && str_contains($permissions, "'alert_rules.view'   => ['bql', 'ky_thuat', 'ke_toan']")
    && str_contains($permissions, "'alert_rules.manage' => ['bql']")
    && str_contains($permissions, "'meters.create'     => ['bql']")
    && str_contains($permissions, "'apartments.create'     => ['bql']")
    && str_contains($routes, "'rbac:targets.manage'")
    && str_contains($routes, "'rbac:alert_rules.manage'"));

$repository = $read('app/Repositories/MeterReadingRepository.php');
$dashboardRepository = $read('app/Repositories/DashboardRepository.php');
$periodRepository = $read('app/Repositories/BillingPeriodRepository.php');
$check('Reading lists and technical dashboard scopes split workflow states consistently',
    str_contains($repository, "r.status = 'nhap' AND wf.action = 'RETURN_METER_READING'")
    && str_contains($repository, "r.status = 'nhap' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(wf.new_value, '$.workflow_state')), '') = 'draft'")
    && str_contains($periodRepository, "AS unsubmitted")
    && str_contains($periodRepository, "AS returned")
    && str_contains($repository, 'RESUBMIT_METER_READING')
    && str_contains($dashboardRepository, 'm.utility_type = :u'));

$periodView = $read('resources/views/periods/show.php');
$pickerView = $read('resources/views/readings/select_period.php');
$check('Period detail uses consistent meter membership labels and safely disables unsupported periods',
    str_contains($periodView, 'Công tơ trong kỳ')
    && str_contains($periodView, "'reading_state'] ?? '') === 'returned'")
    && str_contains($periodView, '$periodEditable && can(\'meter_readings.create\')')
    && str_contains($pickerView, 'selectedPeriod')
    && str_contains($pickerView, 'base_url(\'/periods\')')
    && !preg_match('/period_id\s*=\s*[0-9]+/', $pickerView));

$readingList = $read('resources/views/readings/index.php');
$dashboard = $read('resources/views/dashboard/technical.php');
$dashboardPage = $read('resources/views/dashboard/technical_page.php');
$dashboardService = $read('app/Services/DashboardService.php');
$check('Technician surfaces show return reasons and safe correction links',
    str_contains($readingList, 'Đã trả lại')
    && str_contains($dashboard, 'Lý do trả lại')
    && str_contains($dashboard, 'RETURN_METER_READING')
    && str_contains($dashboard, "'mo','mo_lai'"));
$check('Technician dashboard has exactly four KPIs and excludes pending BQL readings from technician actions',
    preg_match('/\\$kpis\\s*=\\s*\\[(.*?)\\n\\];/s', $dashboard, $kpiMatches) === 1
    && preg_match_all("/^\\s*\\['/m", $kpiMatches[1]) === 4
    && str_contains($dashboard, '$draftTotal + $returnedTotal')
    && str_contains($dashboard, '$readingActionRows = array_values(array_filter')
    && str_contains($dashboard, 'không gồm chờ BQL duyệt')
    && !str_contains($dashboard, '$readingTotals[\'pending\']')
    && str_contains($dashboard, 'data-kpi=')
    && str_contains($dashboardPage, '$periodEditable && can(\'meter_readings.create\')')
    && str_contains($dashboardPage, 'data-period-status=')
    && !str_contains($dashboardPage, "base_url('/readings/input')"));
$check('Technician dashboard has two operational lists with one combined alert/task list and compact empty states',
    substr_count($dashboard, '<section class="tech-panel tech-work">') === 1
    && !str_contains($dashboard, 'class="tech-panel tech-alerts"')
    && str_contains($dashboard, '$workItems[]')
    && str_contains($dashboard, "'inspection_case' ? 'Ca kiểm tra'")
    && str_contains($dashboard, 'Không có cảnh báo hoặc công việc được giao')
    && str_contains($dashboard, 'Không có Nháp hoặc chỉ số trả lại cần xử lý')
    && str_contains($dashboard, 'RETURN_METER_READING')
    && str_contains($dashboard, 'assigned_to_name')
    && str_contains($dashboard, 'due_at'));
$check('Technician dashboard chart and operational query preserve selected scope and utility',
    str_contains($dashboardService, '$periodId, $buildingId, $zoneId, $utility, (int) $user[\'id\'], 8')
    && str_contains($dashboardService, '$periodId, $buildingId, $zoneId, $utility)')
    && str_contains($dashboard, "\$d['trend'][\$selectedUtility]")
    && str_contains($dashboard, "url_with('/readings'"));
$check('Technician dashboard supports All Utilities with separate electricity and water charts',
    str_contains($dashboardPage, "Tất cả tiện ích (Điện + Nước)")
    && str_contains($dashboard, "if (\$selectedUtility === '')")
    && str_contains($dashboard, "['dien' => '#1687d9', 'nuoc' => '#12a58c']")
    && str_contains($dashboardService, "array_key_exists(\$f['utility_type'] ?? '', \$utilities)")
    && str_contains($dashboardService, "'type' => 'all_buildings'"));
$taskController = $read('app/Controllers/TechnicianTaskController.php');
$taskPage = $read('resources/views/technical_tasks/index.php');
$check('Technician overdue KPI opens an overdue-filtered worklist while retaining scope filters',
    str_contains($dashboard, "url_with('/technical-tasks', \$q, ['overdue_only' => '1'])")
    && str_contains($taskController, "['period_id','building_id','zone_id','utility_type','overdue_only']")
    && str_contains($taskController, "in_array(\$task['status'], ['cho_thuc_hien', 'dang_thuc_hien'], true)")
    && str_contains($taskPage, 'name="overdue_only" value="1"'));
$readingController = $read('app/Controllers/MeterReadingController.php');
$readingService = $read('app/Services/MeterReadingService.php');
$readingRepository = $read('app/Repositories/MeterReadingRepository.php');
$readingPage = $read('resources/views/readings/index.php');
$check('Technician action KPI links to a combined Draft/Returned reading list with period and building filters',
    str_contains($dashboard, "url_with('/readings', \$readingFilters, ['status' => 'action'])")
    && str_contains($dashboard, "'building_id' => \$f['building_id']")
    && str_contains($readingController, "'building_id', 'zone_id'")
    && str_contains($readingRepository, "if (\$f['status'] === 'action')")
    && str_contains($readingService, "'action', 'draft', 'nhap', 'returned'")
    && str_contains($readingPage, 'Cần kỹ thuật xử lý (Nháp / Trả lại)')
    && str_contains($readingPage, 'name="building_id"'));
$css = $read('public/assets/css/dashboard.css') . $read('public/assets/css/app.css');
$header = $read('resources/views/partials/header.php');
$check('Technician dashboard preserves shared language, user identity, and logout header',
    str_contains($header, 'lang-switch')
    && str_contains($header, 'hdr-user__name')
    && str_contains($header, "base_url('/logout')")
    && str_contains($css, 'body:has(.bql-dashboard--technical) .app-header'));

$check('Technician styles include tablet and mobile breakpoints',
    str_contains($css, '@media(max-width:760px)')
    && str_contains($css, '@media(max-width:420px)')
    && str_contains($css, 'grid-template-columns:repeat(3,minmax(0,1fr))')
    && str_contains($css, '.tech-period-context')
    && str_contains($css, '.tech-task-page'));

$failures = 0;
foreach ($checks as [$name, $passed]) {
    echo ($passed ? 'PASS' : 'FAIL') . " {$name}\n";
    if (!$passed) {
        $failures++;
    }
}
echo sprintf("%d/%d checks passed\n", count($checks) - $failures, count($checks));
exit($failures === 0 ? 0 : 1);
