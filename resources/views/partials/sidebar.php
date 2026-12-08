<?php
// Badge "việc cần xử lý" theo quyền (IssueCounterService). Luôn render thẻ (ẩn khi 0) để JS cập nhật sau thao tác không tải lại trang.
$issueCounts = \App\Services\IssueCounterService::forCurrentUser();
$issueTitles = [
    'alerts' => can('alerts.review') ? t('issues.alerts_review') : t('issues.alerts_assigned'),
    'periods' => can('meter_readings.approve') ? t('issues.periods_approve') : t('issues.periods_record'),
    'billing' => t('issues.billing'),
    'emails' => t('issues.emails'),
];
$issueBadge = static function (string $key) use ($issueCounts, $issueTitles): string {
    $n = (int) ($issueCounts[$key] ?? 0);

    return '<span class="nav-badge" data-issue-count="' . e($key) . '"' . ($n > 0 ? '' : ' hidden') . ' title="' . e($issueTitles[$key] ?? '') . '">'
        . '<span aria-hidden="true">' . $n . '</span><span class="sr-only"> ' . e(t('issues.count', ['n' => $n, 'title' => $issueTitles[$key] ?? ''])) . '</span></span>';
};
?>
<aside class="app-sidebar" id="appSidebar">
    <div class="app-sidebar__brand"><span class="hybrid-brand-mark"><?= dss_ui_icon('bolt') ?></span><span class="hybrid-brand-copy"><strong><?= e(config('app.name')) ?></strong><small>INTELLIGENCE PLATFORM</small></span></div>

    <nav class="app-sidebar__nav">
        <a href="<?= e(base_url('/dashboard')) ?>" class="app-sidebar__link">
            <span class="app-sidebar__icon"><?= dss_ui_icon('dashboard') ?></span> <?= e(t('menu.dashboard')) ?>
        </a>

        <?php
        // Sidebar riêng theo vai trò: chỉ nhóm lại / đổi nhãn menu theo việc của từng vai trò. CHỈ là hiển thị - route / quyền backend
        // (RbacMiddleware) không đổi, mục vẫn lọc bằng can(); trang không có trong menu vẫn mở được bằng URL nếu role có quyền.
        // Mọi vai trò: nhóm thu gọn / mở rộng (chỉ mở sẵn nhóm chứa trang hiện tại - server render, không nhảy khi tải lại).
        $issueCount = static fn (string $key, bool $shown): int => $shown ? (int) ($issueCounts[$key] ?? 0) : 0;
        $roleKey = auth_user()['role'] ?? '';
        $rolePath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $appBasePath = rtrim((string) parse_url((string) config('app.url', ''), PHP_URL_PATH), '/');
        foreach (array_unique([$appBasePath, (string) preg_replace('#/public$#', '', $appBasePath)]) as $prefix) {
            if ($prefix !== '' && ($rolePath === $prefix || str_starts_with($rolePath, $prefix . '/'))) {
                $rolePath = substr($rolePath, strlen($prefix)) ?: '/';
                break;
            }
        }
        // [quyền, đường dẫn, icon, nhãn, regex trang đang mở, phần đuôi (badge), số việc cần xử lý (cộng vào tổng của nhóm khi thu gọn), title]
        $roleMenu = null;

        // Nguyên tắc sắp xếp (đi từ "việc cần làm / cần quyết định" -> "quy trình hằng ngày" -> "tra cứu, cấu hình" -> "quản trị"):
        //  1) Tổng quan luôn nằm trên cùng, ngoài các nhóm.
        //  2) Nhóm gắn với việc chính của từng vai trò đứng ngay dưới, mục có badge "việc cần xử lý" đứng đầu nhóm.
        //  3) Trong nhóm xếp theo trình tự nghiệp vụ (kỳ -> chỉ số -> tính phí -> đối soát; cảnh báo -> mục tiêu -> so sánh -> baseline -> quy tắc).
        //  4) Danh mục, biểu giá, quy tắc, quản trị là việc làm ít khi -> xuống cuối.
        // Biểu thức chính quy "trang đang mở" tránh trùng nhau giữa các mục cùng nhóm (vd /periods/5/readings/create chỉ sáng "Nhập chỉ số").
        $reEnter = '#/readings/(input|import)|/periods/[0-9]+/(readings/create|imports/create)#';
        $rePeriods = '#/periods(/(?![0-9]+/(readings/create|imports/create))|$)|/imports/#';
        $reLookup = '#(?<![0-9])/readings(?!/(input|import|create))(/|$)#';
        $reAdjust = '#/(billing-adjustments|supplementary-debits)(/|$)|/charges/[0-9]+/adjustments#';
        $billingPeriod = (new \App\Services\DashboardService())->latestNavigationPeriod();
        $periodService = new \App\Services\BillingPeriodService();
        $preferredApprovalPeriodId = null;
        if (preg_match('#/periods/([0-9]+)(?:/|$)#', $rolePath, $periodMatch) === 1) {
            $preferredApprovalPeriodId = (int) $periodMatch[1];
        } else {
            $requestedPeriodId = \App\Core\Request::queryString('period_id');
            if (ctype_digit($requestedPeriodId) && (int) $requestedPeriodId > 0) {
                $preferredApprovalPeriodId = (int) $requestedPeriodId;
            }
        }
        $approvalPeriod = $periodService->approvalNavigationPeriod($preferredApprovalPeriodId);
        $billingPath = $billingPeriod === null ? '/periods' : '/periods/' . (int) $billingPeriod['id'] . '/billing';
        $readingApprovalPath = $approvalPeriod === null ? '/reading-approvals' : '/periods/' . (int) $approvalPeriod['id'] . '/approvals';
        $billApprovalPath = $billingPeriod === null ? '/periods' : '/periods/' . (int) $billingPeriod['id'] . '/billing/approvals';

        if ($roleKey === 'ke_toan') {
            // Kế toán: tính phí & chốt kỳ -> thu tiền -> thông báo cư dân -> báo cáo -> tra cứu -> biểu giá (ít đổi).
            $ktPayments = can('payments.view') && (new \App\Services\PaymentStatusService())->available();
            $ktReview = $ktPayments ? (new \App\Services\PaymentStatusService())->countOpenReview() : 0;
            $roleMenu = [
                t('menu.groups.billing') => [
                    ['billing.view', '/periods', 'calculator', t('menu.billing'), '#^/periods(?:/[0-9]+)?(?:/billing(?:/.*)?)?$#', can('billing.confirm') ? $issueBadge('billing') : '', $issueCount('billing', can('billing.confirm'))],
                    ['billing_adjustments.view', '/billing-adjustments', 'ruler', t('menu.adjustments'), $reAdjust, ''],
                ],
                t('menu.groups.payments') => $ktPayments ? [
                    ['payments.view', '/payments/review', 'alert-triangle', t('menu.payment_review'), '#/payments/review#', $ktReview > 0 ? ' <span class="badge badge--danger" data-payment-review-count>' . $ktReview . '</span>' : '', $ktReview],
                    ['payments.view', '/payments', 'credit-card', t('menu.payments'), '#/payments$#', ''],
                ] : [],
                t('menu.groups.notifications') => [
                    ['email_notifications.view', '/email-notifications', 'mail', t('menu.outbox'), '#/email-notifications(/|$)#', can('email_notifications.send') ? $issueBadge('emails') : '', $issueCount('emails', can('email_notifications.send'))],
                    ['zalo_notifications.view', '/zalo-notifications', 'message', t('zalo.title'), '#/zalo-notifications(/|$)#', ''],
                ],
                t('menu.groups.reports') => [
                    ['reports.view', '/reports/utility', 'file', t('menu.reports'), '#/reports(/|$)#', ''],
                ],
                t('menu.groups.lookup') => [
                    ['apartments.view', '/apartments', 'house', t('menu.apartments'), '#/apartments(/|$)#', ''],
                    ['meter_readings.view', '/readings', 'search', t('menu.readings'), $reLookup, ''],
                ],
                t('menu.groups.pricing') => [
                    ['tariffs.view', '/tariffs', 'credit-card', t('menu.tariffs'), '#/tariffs(/|$)#', ''],
                    ['fees.view', '/fees', 'receipt', t('menu.fees'), '#/fees(/|$)#', ''],
                    ['tariff_proposals.view', '/tariff-proposals', 'edit', t('menu.tariff_proposals'), '#/tariff-proposals(/|$)#', ''],
                ],
            ];
        } elseif ($roleKey === 'ky_thuat') {
            // Kỹ thuật: việc đầu tiên mỗi kỳ là NHẬP CHỈ SỐ (nhập tay hoặc từ Excel - gộp một mục) -> theo dõi kỳ -> tra cứu -> cảnh báo -> danh mục.
            $roleMenu = [
                t('menu.groups.tasks') => [
                    ['work_calendar.view', '/work-calendar', 'calendar', t('menu.work_calendar'), '#/work-calendar(/|$)#', ''],
                ],
                t('menu.groups.readings') => [
                    ['meter_readings.create', '/readings/input', 'bolt', t('period_show.enter_readings'), $reEnter, ''],
                    ['billing_periods.view', '/periods', 'calendar', t('menu.periods'), $rePeriods, can('meter_readings.approve') || can('meter_readings.create') ? $issueBadge('periods') : '', $issueCount('periods', can('meter_readings.approve') || can('meter_readings.create'))],
                    ['meter_readings.view', '/readings', 'search', t('menu.readings'), $reLookup, ''],
                ],
                t('menu.groups.analytics') => [
                    ['alerts.view', '/alerts', 'alert', t('menu.alerts'), '#/alerts(/|$)#', can('alerts.review') || can('alerts.update_verification') ? $issueBadge('alerts') : '', $issueCount('alerts', can('alerts.review') || can('alerts.update_verification'))],
                    ['targets.view', '/targets', 'target', t('menu.targets'), '#/targets(/|$)#', ''],
                    ['alert_rules.view', '/alert-rules', 'settings', t('menu.alert_rules'), '#/alert-rules(/|$)#', ''],
                ],
                t('menu.groups.reports') => [
                    ['reports.view', '/reports/utility', 'file', t('menu.reports'), '#/reports(/|$)#', ''],
                ],
                t('menu.groups.catalog') => [
                    ['buildings.view', '/buildings', 'building', t('menu.buildings'), '#/buildings(/|$)#', ''],
                    ['zones.view', '/zones', 'map', t('menu.zones'), '#/zones(/|$)#', ''],
                    ['apartments.view', '/apartments', 'house', t('menu.apartments'), '#/apartments(/|$)#', ''],
                    ['meters.view', '/meters', 'meter', t('menu.meters'), '#/meters(/|$)#', ''],
                ],
            ];
        } elseif ($roleKey === 'bql') {
            // BQL: việc cần xử lý và công việc hàng tháng theo thứ tự menu mẫu; các mục còn lại được nhóm theo nghiệp vụ.
            $bqlPayments = can('payments.view') && (new \App\Services\PaymentStatusService())->available();
            $bqlReview = $bqlPayments ? (new \App\Services\PaymentStatusService())->countOpenReview() : 0;
            $periodsBadge = can('meter_readings.approve');
            $alertsBadge = can('alerts.review') || can('alerts.update_verification');
            $reBillingPeriodList = '#^/periods(?:/[0-9]+)?$#';
            $taskItems = [
                ['work_calendar.view', '/work-calendar', 'calendar', t('menu.work_calendar'), '#/work-calendar(/|$)#', ''],
                ['alerts.view', '/alerts', 'alert', t('menu.alerts'), '#/alerts(/|$)#', $alertsBadge ? $issueBadge('alerts') : '', $issueCount('alerts', $alertsBadge)],
                ['meter_readings.approve', $readingApprovalPath, 'check', t('menu.approve_readings'), '#/periods/[0-9]+/approvals$#', $periodsBadge ? $issueBadge('periods') : '', $issueCount('periods', $periodsBadge)],
                ['billing.approve', $billApprovalPath, 'receipt', t('menu.approve_bills'), '#/periods/[0-9]+/billing/approvals$#', ''],
            ];
            $monthlyItems = [
                ['billing_periods.view', '/periods', 'calendar', t('menu.periods'), $reBillingPeriodList, ''], // danh sách tất cả các kỳ (không nhảy thẳng vào kỳ mới nhất)
            ];
            if ($bqlPayments) {
                $taskItems[] = ['payments.view', '/payments/review', 'alert-triangle', t('menu.payment_review'), '#/payments/review#', $bqlReview > 0 ? ' <span class="badge badge--danger" data-payment-review-count>' . $bqlReview . '</span>' : '', $bqlReview];
                $monthlyItems[] = ['payments.view', '/payments', 'credit-card', t('menu.payments'), '#/payments$#', ''];
            }
            $monthlyItems[] = ['email_notifications.view', '/email-notifications', 'mail', t('menu.outbox'), '#/email-notifications(/|$)#', can('email_notifications.send') ? $issueBadge('emails') : '', $issueCount('emails', can('email_notifications.send'))];
            $monthlyItems[] = ['zalo_notifications.view', '/zalo-notifications', 'message', t('menu.zalo_outbox'), '#/zalo-notifications(/|$)#', ''];
            $roleMenu = [
                t('menu.groups.tasks') => $taskItems,
                t('menu.groups.monthly_work') => $monthlyItems,
                t('menu.groups.analytics') => [
                    ['targets.view', '/targets', 'target', t('menu.targets'), '#/targets(/|$)#', ''],
                    ['comparisons.view', '/comparisons', 'chart', t('menu.comparisons'), '#/comparisons(/|$)#', ''],
                    ['baselines.view', '/baselines', 'ruler', t('menu.baselines'), '#/baselines(/|$)#', ''],
                    ['alert_rules.view', '', 'settings', t('menu.rule_settings'), '#/(alert-rules|recommendation-rules)(/|$)#', '', 0, '', [
                        ['alert_rules.view', '/alert-rules', 'settings', t('menu.alert_rules'), '#/alert-rules(/|$)#', ''],
                        ['recommendation_rules.view', '/recommendation-rules', 'lightbulb', t('menu.recommendation_rules'), '#/recommendation-rules(/|$)#', ''],
                    ]],
                ],
                t('menu.groups.operations') => [
                    ['meter_readings.view', '/readings', 'search', t('menu.readings'), $reLookup, ''],
                    ['billing.view', $billingPath, 'calculator', t('menu.billing'), '#/periods/[0-9]+/billing(?!/approvals)(/|$)#', can('billing.confirm') ? $issueBadge('billing') : '', $issueCount('billing', can('billing.confirm')), t('menu.billing_hint')],
                    ['billing_adjustments.view', '/billing-adjustments', 'ruler', t('menu.adjustments'), $reAdjust, ''],
                ],
                t('menu.groups.reports') => [
                    ['reports.view', '/reports/utility', 'file', t('menu.reports'), '#/reports(/|$)#', ''],
                ],
                t('menu.groups.pricing') => [
                    ['tariff_proposals.view', '/tariff-proposals', 'edit', t('menu.tariff_proposals'), '#/tariff-proposals(/|$)#', ''],
                    ['tariffs.view', '/tariffs', 'credit-card', t('menu.tariffs'), '#/tariffs(/|$)#', ''],
                    ['fees.view', '/fees', 'receipt', t('menu.fees'), '#/fees(/|$)#', ''],
                ],
                t('menu.groups.catalog') => [
                    ['buildings.view', '/buildings', 'building', t('menu.buildings'), '#/buildings(/|$)#', ''],
                    ['zones.view', '/zones', 'map', t('menu.zones'), '#/zones(/|$)#', ''],
                    ['apartments.view', '/apartments', 'house', t('menu.apartments'), '#/apartments(/|$)#', ''],
                    ['meters.view', '/meters', 'meter', t('menu.meters'), '#/meters(/|$)#', ''],
                ],
                t('menu.groups.admin') => [
                    ['users.view', '/users', 'user', t('menu.users'), '#/users(/|$)#', ''],
                    ['system_parameters.view', '/system-parameters', 'settings', t('menu.system_parameters'), '#/system-parameters(/|$)#', ''],
                    ['audit_logs.view', '/audit-logs', 'receipt', t('menu.audit_logs'), '#/audit-logs(/|$)#', ''],
                ],
            ];
        }
        ?>
        <?php $groupNo = 0; ?>
        <?php foreach ((array) $roleMenu as $ktSection => $ktItems): ?>
            <?php $ktItems = array_values(array_filter($ktItems, static fn (array $item): bool => isset($item[8])
                ? array_filter($item[8], static fn (array $child): bool => can($child[0])) !== []
                : can($item[0]))); ?>
            <?php if ($ktItems !== []): ?>
                <?php
                $groupNo++;
                $groupOpen = array_filter($ktItems, static fn (array $item): bool => (bool) preg_match($item[4], $rolePath)) !== [];
                $groupSum = array_sum(array_map(static fn (array $item): int => (int) ($item[6] ?? 0), $ktItems));
                $firstItem = $ktItems[0];
                $groupPath = (string) ($firstItem[1] ?? '');
                $groupIcon = (string) ($firstItem[2] ?? 'folder');
                if ($groupPath === '' && isset($firstItem[8])) {
                    $children = array_values(array_filter($firstItem[8], static fn (array $child): bool => can($child[0])));
                    $groupPath = (string) ($children[0][1] ?? '/dashboard');
                }
                ?>
                <div class="nav-group<?= $groupOpen ? ' is-open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-group__toggle" aria-expanded="<?= $groupOpen ? 'true' : 'false' ?>" aria-controls="nav-group-<?= $groupNo ?>" data-nav-group-toggle>
                        <span class="nav-group__label"><?= e($ktSection) ?></span>
                        <span class="nav-badge nav-group__sum" data-nav-group-sum title="<?= e(t('menu.group_total')) ?>"<?= $groupSum > 0 ? '' : ' hidden' ?>><?= $groupSum ?></span>
                        <svg class="nav-group__chevron" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                    <?php if (false): // Sub-items are rendered as horizontal subsystem tabs. ?>
                    <div class="nav-group__panel" id="nav-group-<?= $groupNo ?>">
                        <div class="nav-group__inner">
                            <?php foreach ($ktItems as $item): ?>
                                <?php [$permissionKey, $menuPath, $menuIcon, $menuLabel, $activeRe, $tail] = $item; $menuTitle = (string) ($item[7] ?? ''); ?>
                                <?php if (isset($item[8])): ?>
                                    <?php $subItems = array_values(array_filter($item[8], static fn (array $child): bool => can($child[0]))); ?>
                                    <?php $subgroupOpen = array_filter($subItems, static fn (array $child): bool => (bool) preg_match($child[4], $rolePath)) !== []; ?>
                                    <details class="nav-subgroup" data-nav-subgroup<?= $subgroupOpen ? ' open' : '' ?>>
                                        <summary class="nav-subgroup__toggle">
                                            <span class="app-sidebar__icon"><?= dss_ui_icon($menuIcon) ?></span>
                                            <span class="nav-subgroup__label"><?= e($menuLabel) ?></span>
                                            <svg class="nav-subgroup__chevron" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        </summary>
                                        <div class="nav-subgroup__panel">
                                            <?php foreach ($subItems as $child): ?>
                                                <?php [$childPermission, $childPath, $childIcon, $childLabel, $childActiveRe, $childTail] = $child; ?>
                                                <a href="<?= e(base_url($childPath)) ?>" class="app-sidebar__link<?= preg_match($childActiveRe, $rolePath) ? ' is-active' : '' ?>">
                                                    <span class="app-sidebar__icon"><?= dss_ui_icon($childIcon) ?></span> <?= e($childLabel) ?><?= $childTail ?>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                <?php else: ?>
                                    <a href="<?= e(base_url($menuPath)) ?>" class="app-sidebar__link<?= preg_match($activeRe, $rolePath) ? ' is-active' : '' ?>"<?= $menuTitle !== '' ? ' title="' . e($menuTitle) . '"' : '' ?>>
                                        <span class="app-sidebar__icon"><?= dss_ui_icon($menuIcon) ?></span> <?= e($menuLabel) ?><?= $tail ?>
                                    </a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <a hidden href='<?= e(base_url($groupPath)) ?>' data-group-target></a>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
</aside>
