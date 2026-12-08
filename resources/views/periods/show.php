<?php
/** @var array $period (kèm stats, pending, active_meters, imports, previous) @var array $chargeCounts @var array $returned @var ?array $blockers @var array $form */
$breadcrumbs = [[t('crumbs.readings'), null], [t('page.periods'), '/periods'], [$period['period_code'], null]];
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';
$readiness = $readiness ?? null;
$stats = $period['stats'];
$periodEditable = \App\Repositories\BillingPeriodRepository::acceptsReadings($period);
$locked = $period['status'] === 'da_khoa';
$unsupportedPeriod = !$periodEditable && !$locked;
$historical = $period['status'] !== 'mo';
$billEmail ??= null;
$billZalo ??= null;
$emailDone = $billEmail !== null && \App\Services\PeriodBillEmailService::isComplete($billEmail);
// UI chi tiết kỳ: danh sách công tơ đang hoạt động (mặc định 5 dòng đầu) + trạng thái chỉ số của kỳ - chỉ hiển thị
$activeMeters = $period['active_meters'] ?? [];
$activeTotal = (int) ($period['meter_total'] ?? count($activeMeters));
$meterStatusFilter = $period['meter_status_filter'] ?? 'all';
$eligibility = $period['eligibility_evidence'] ?? ['verified' => true];
$utilityShort = ['dien' => label_t('alerts.utility_label.dien', 'Điện'), 'nuoc' => label_t('alerts.utility_label.nuoc', 'Nước')];
$readingState = static fn (array $m): array => $m['reading_id'] === null
    ? [t('period_v2.st_unread'), 'badge--warning']
    : (($m['reading_state'] ?? '') === 'returned'
        ? [t('period_v2.st_returned'), 'badge--danger']
        : (($m['reading_state'] ?? '') === 'draft'
            ? [t('period_v2.st_draft'), 'badge--muted']
            : ($m['reading_status'] === 'da_xac_nhan' ? [t('period_v2.st_approved'), 'badge--active'] : [t('period_v2.st_pending'), 'badge--warning'])));
$allConfirmed = $activeTotal > 0 && count(array_filter($activeMeters, static fn (array $m): bool => $m['reading_status'] === 'da_xac_nhan')) === $activeTotal;
$icon = static fn (string $path): string => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
// Presentation-only metric configuration: counts originate solely from BillingPeriodService.
$hvMeterTotal = $stats['active_meters'] === null ? null : (int) $stats['active_meters'];
$hvMeterMetrics = [
    ['title' => $historical ? t('period_v2.meters_in_period') : t('period_show.stat_active'), 'count' => $stats['active_meters'], 'icon' => 'gauge', 'tone' => 'primary', 'total' => true],
    ['title' => t('period_show.stat_pending'), 'count' => $stats['pending'], 'icon' => 'clock', 'tone' => 'pending'],
    ['title' => t('period_v2.st_draft'), 'count' => (int) ($stats['unsubmitted'] ?? 0), 'icon' => 'file', 'tone' => 'draft'],
    ['title' => t('period_v2.st_pending'), 'count' => (int) $stats['draft'], 'icon' => 'clipboard', 'tone' => 'review'],
    ['title' => t('period_v2.st_returned'), 'count' => (int) ($stats['returned'] ?? 0), 'icon' => 'upload', 'tone' => 'returned'],
    ['title' => t('period_show.stat_confirmed'), 'count' => $stats['confirmed'], 'icon' => 'file-check', 'tone' => 'confirmed'],
];
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-period-detail.css')) ?>">
<div class="hv-period-page">
<?php require BASE_PATH . '/resources/views/partials/breadcrumb.php'; ?>
<?php
$detailBackHref = base_url('/periods');
require BASE_PATH . '/resources/views/partials/detail_back.php';
?>
<section class="page-head hv-period-hero">
    <div class="hv-period-hero__identity">
        <span class="hv-period-hero__icon" aria-hidden="true"><?= dss_ui_icon('calendar') ?></span>
        <div class="hv-period-hero__copy">
        <h1 class="page-title"><?= e(t('period_show.heading', ['code' => $period['period_code']])) ?></h1>
        <div class="hv-period-hero__status"><?= period_badge($period['status']) ?></div>
        <p class="page-subtitle"><?= e(format_date($period['start_date'])) ?> – <?= e(format_date($period['end_date'])) ?><?= $period['reading_due_date'] ? ' · ' . e(t('period_show.reading_due')) . ' ' . e(format_date($period['reading_due_date'])) : '' ?></p>
        </div>
    </div>
    <div class="page-head__actions">
        <?php if (can('billing_periods.create')): ?>
            <a class="btn btn--primary" href="<?= e(base_url('/periods/create')) ?>"><?= dss_ui_icon('calendar') ?><?= e(t('period_show.open_new_period')) ?></a>
        <?php endif; ?>
        <?php if ($periodEditable && can('meter_readings.create')): ?>
            <a class="btn btn--primary" href="<?= e(base_url('/periods/' . $period['id'] . '/readings/create')) ?>"><?= e(t('period_show.enter_readings')) ?></a>
        <?php endif; ?>
        <?php if ($periodEditable && can('meter_readings.import')): ?>
            <a class="btn btn--ghost" href="<?= e(base_url('/periods/' . $period['id'] . '/imports/create')) ?>"><?= e(t('ui.import_excel')) ?></a>
        <?php endif; ?>
        <?php if ($periodEditable && can('meter_readings.approve')): ?>
            <?php if (\App\Repositories\BillingPeriodRepository::acceptsReadings($period) && (int) $stats['draft'] > 0): ?>
                <a class="btn btn--primary" href="<?= e(base_url('/periods/' . $period['id'] . '/approvals')) ?>"><?= dss_ui_icon('check') ?><?= e(t('period_show.approve_readings')) ?> (<?= (int) $stats['draft'] ?>)</a>
            <?php elseif (\App\Repositories\BillingPeriodRepository::acceptsReadings($period)): ?>
                <span class="btn btn--primary" aria-disabled="true" title="<?= e(t('period_show.no_drafts_to_approve')) ?>">
                    <?= e(t('period_show.approve_readings')) ?> (0)
                </span>
                <span class="sr-only"><?= e(t('period_show.no_drafts_to_approve')) ?></span>
            <?php else: ?>
                <span class="btn btn--primary" aria-disabled="true" title="<?= e(t('period_show.approval_not_allowed')) ?>">
                    <?= e(t('period_show.approve_readings')) ?> (<?= (int) $stats['draft'] ?>)
                </span>
                <span class="sr-only"><?= e(t('period_show.approval_not_allowed')) ?></span>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (can('meter_readings.view')): ?>
            <a class="btn btn--ghost" href="<?= e(url_with('/readings', ['period_id' => $period['id']])) ?>"><?= dss_ui_icon('search') ?><?= e(t('period_show.lookup_readings')) ?></a>
        <?php endif; ?>
        <?php if (can('billing.view')): ?>
            <?php if (!$periodEditable): ?>
                <?php /* Kỳ đã khoá: không tính lại phí - nút hiển thị rõ là không khả dụng; xem bản tính ở khối "Tính phí & chốt kỳ" bên dưới */ ?>
                <span class="btn btn--ghost" role="link" aria-disabled="true" tabindex="0" data-billing-disabled
                      title="<?= e(t('period_show.billing_locked_hint')) ?>" aria-describedby="billingDisabledHint"><?= e(t('period_show.billing_button')) ?></span>
                <span id="billingDisabledHint" class="sr-only"><?= e(t('period_show.billing_locked_hint')) ?></span>
            <?php else: ?>
                <a class="btn btn--ghost" href="<?= e(base_url('/periods/' . $period['id'] . '/billing')) ?>"><?= dss_ui_icon('calculator') ?><?= e(t('period_show.billing_button')) ?></a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($billEmail !== null): ?>
            <?php /* FN-10.03: gửi Gmail phiếu thông báo phí THỦ CÔNG theo kỳ - chỉ kỳ đã khoá; hết thư cần gửi -> "Đã gửi Gmail" */ ?>
            <?php if ($emailDone): ?>
                <span class="btn btn--ghost is-done" data-bill-email-done aria-disabled="true"><?= e(t('period_show.gmail_done')) ?></span>
            <?php elseif (can('email_notifications.send')): ?>
                <form method="post" action="<?= e(base_url('/periods/' . $period['id'] . '/bill-emails/send')) ?>" class="inline-form js-confirm" data-bill-email-send
                      data-confirm-title="<?= e(t('period_show.gmail_send')) ?>" data-confirm-message="<?= e(t('period_show.gmail_confirm', ['code' => $period['period_code']])) ?>" data-confirm-button="<?= e(t('period_show.gmail_send_short')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="back" value="period">
                    <button type="submit" class="btn btn--primary"><?= e(t('period_show.gmail_send')) ?></button>
                </form>
            <?php endif; ?>
            <?php if ($billEmail['failed'] > 0 && can('email_notifications.send')): ?>
                <form method="post" action="<?= e(base_url('/periods/' . $period['id'] . '/bill-emails/retry-failed')) ?>" class="inline-form" data-bill-email-retry>
                    <?= csrf_field() ?><input type="hidden" name="back" value="period">
                    <button type="submit" class="btn btn--danger"><?= e(t('period_show.gmail_retry_failed')) ?> (<?= (int) $billEmail['failed'] ?>)</button>
                </form>
            <?php endif; ?>
            <a class="btn btn--ghost" href="<?= e(base_url('/periods/' . $period['id'] . '/bill-emails')) ?>"><?= e(t('period_show.period_outbox')) ?></a>
        <?php endif; ?>
        <?php if ($billZalo !== null): ?>
            <?php /* Gửi phiếu phí qua Zalo (ZNS) THỦ CÔNG theo kỳ - cùng quy tắc với Gmail */ ?>
            <?php if (\App\Services\PeriodBillEmailService::isComplete($billZalo)): ?>
                <span class="btn btn--ghost is-done" aria-disabled="true"><?= e(t('zalo.all_sent')) ?></span>
            <?php elseif (can('zalo_notifications.send')): ?>
                <form method="post" action="<?= e(base_url('/periods/' . $period['id'] . '/bill-zalo/send')) ?>" class="inline-form js-confirm"
                      data-confirm-title="<?= e(t('zalo.send_to_all')) ?>" data-confirm-message="<?= e(t('zalo.confirm_period_msg', ['period' => $period['period_code']])) ?>" data-confirm-button="<?= e(t('zalo.confirm_btn')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="back" value="period">
                    <button type="submit" class="btn btn--zalo"><?= e(t('zalo.send_to_all')) ?></button>
                </form>
            <?php endif; ?>
            <?php if ($billZalo['failed'] > 0 && can('zalo_notifications.send')): ?>
                <form method="post" action="<?= e(base_url('/periods/' . $period['id'] . '/bill-zalo/retry-failed')) ?>" class="inline-form">
                    <?= csrf_field() ?><input type="hidden" name="back" value="period">
                    <button type="submit" class="btn btn--danger"><?= e(t('zalo.resend_failed')) ?> (<?= (int) $billZalo['failed'] ?>)</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!$locked && can('billing_periods.lock')): ?>
            <button type="button" class="btn btn--danger" data-open-modal="lockModal"><?= dss_ui_icon('alert-triangle') ?><?= e(t('common.actions.lock_period')) ?></button>
        <?php endif; ?>
        <?php if ($locked && can('billing_periods.reopen')): ?>
            <button type="button" class="btn btn--danger" data-open-modal="reopenModal"><?= e(t('common.actions.reopen_period')) ?></button>
        <?php endif; ?>
    </div>
</section>

<?php if ($locked): ?>
    <div class="notice-box" style="margin-bottom:16px"><?= e(t('period_show.locked')) ?><?= $period['locked_at'] ? ' ' . e(t('period_show.at')) . ' ' . e($period['locked_at']) : '' ?></div>
    <?php if ($billEmail !== null): ?>
        <div class="notice-box" style="margin-bottom:16px" data-bill-email-status>
            <?= e(t('period_show.gmail_summary')) ?>
            <strong data-count="sent"><?= (int) $billEmail['sent'] ?></strong> <?= e(label_t('email.status.sent', 'Đã gửi')) ?> ·
            <strong data-count="failed"><?= (int) $billEmail['failed'] ?></strong> <?= e(label_t('email.status.failed', 'Lỗi')) ?> ·
            <strong data-count="missing"><?= (int) $billEmail['missing'] ?></strong> <?= e(t('period_show.missing_email')) ?> ·
            <strong data-count="pending"><?= (int) $billEmail['pending'] ?></strong> <?= e(t('period_show.not_sent')) ?>
        </div>
    <?php endif; ?>
    <?php if ($unsupportedPeriod): ?><div class="notice-box" style="margin-bottom:16px"><?= e(t('ui.period_status_does_not_allow_reading_approval')) ?></div><?php endif; ?>
<?php elseif ($period['previous'] !== null && $period['previous']['status'] !== 'da_khoa'): ?>
    <div class="notice-box" style="margin-bottom:16px"><?= e(t('period_show.prev_unlocked', ['code' => $period['previous']['period_code']])) ?></div>
<?php endif; ?>
<?php if ($period['status'] === 'mo_lai'): ?>
    <div class="notice-box" style="margin-bottom:16px"><?= e(t('period_show.reopened')) ?><?= $period['reopened_at'] ? ' ' . e(t('period_show.at')) . ' ' . e($period['reopened_at']) : '' ?>. <?= e(t('period_show.reason')) ?> <?= e($period['reopen_reason'] ?? '') ?>. <?= e(t('period_show.reopened_notice')) ?></div>
<?php endif; ?>

<section class="card-grid period-meter-stats hv-period-metrics" aria-label="<?= e(t('period_v2.metrics_aria')) ?>">
    <?php foreach ($hvMeterMetrics as $metric):
        $metricValue = $metric['count'];
        $metricPercent = $hvMeterTotal !== null && $hvMeterTotal > 0 && $metricValue !== null
            ? min(100, max(0, 100 * (int) $metricValue / $hvMeterTotal)) : null;
    ?>
        <article class="hv-period-metric hv-period-metric--<?= e($metric['tone']) ?>">
            <span class="hv-period-metric__icon" aria-hidden="true"><?= dss_ui_icon($metric['icon']) ?></span>
            <div class="hv-period-metric__body">
                <h2><?= e($metric['title']) ?></h2>
                <strong><?= $metricValue === null ? e(t('period_v2.unverified')) : (int) $metricValue ?></strong>
                <div class="hv-period-metric__progress" role="img" aria-label="<?= e($metric['title']) ?>: <?= e($metricValue === null ? t('period_v2.unverified') : t('period_v2.n_of_total', ['n' => (int) $metricValue, 'total' => $hvMeterTotal ?? 0])) ?>">
                    <span style="width:<?= $metricPercent === null ? '0' : e((string) round($metricPercent, 1)) ?>%"></span>
                </div>
            </div>
            <?php if ($metricPercent !== null): ?><small><?= e((string) round($metricPercent)) ?>%</small><?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>

<section class="panel period-meter-panel hv-period-meter-panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title"><span class="hv-period-meter-heading__icon" aria-hidden="true"><?= dss_ui_icon('meter') ?></span> <?= e(t('period_v2.meters_title')) ?> <span class="hv-period-meter-heading__count"><?= $activeTotal ?></span></h2>
            <?php if ($historical && $eligibility['verified']): ?><p class="panel__subtitle"><?= e(t('period_v2.snapshot_verified', ['at' => $eligibility['captured_at'] ?? ''])) ?></p><?php endif; ?>
        </div>
        <form method="get" class="period-meter-filter">
            <label for="meter_status"><?= e(t('period_v2.status')) ?></label>
            <select id="meter_status" name="meter_status" onchange="this.form.submit()">
                <option value="all"<?= $meterStatusFilter === 'all' ? ' selected' : '' ?>><?= e(t('period_v2.all')) ?></option>
                <option value="missing"<?= $meterStatusFilter === 'missing' ? ' selected' : '' ?>><?= e(t('period_v2.f_missing')) ?></option>
                <option value="draft"<?= $meterStatusFilter === 'draft' ? ' selected' : '' ?>><?= e(t('period_v2.st_draft')) ?></option>
                <option value="pending"<?= $meterStatusFilter === 'pending' ? ' selected' : '' ?>><?= e(t('period_v2.st_pending')) ?></option>
                <option value="returned"<?= $meterStatusFilter === 'returned' ? ' selected' : '' ?>><?= e(t('period_v2.st_returned')) ?></option>
                <option value="confirmed"<?= $meterStatusFilter === 'confirmed' ? ' selected' : '' ?>><?= e(t('period_v2.f_confirmed')) ?></option>
            </select>
            <noscript><button class="btn btn--ghost btn--sm" type="submit"><?= e(t('period_v2.filter')) ?></button></noscript>
        </form>
    </div>
    <?php if (!$eligibility['verified']): ?><div class="notice-box"><?= e(isset($eligibility['reason']) ? message_t($eligibility['reason']) : t('period_v2.unverified_set')) ?></div><?php endif; ?>
    <?php if ($activeMeters === []): ?>
        <div class="empty-state"><p><?= e(t('period_show.no_active')) ?></p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th class="num"><?= e(t('common.fields.no')) ?></th><th><?= e(t('common.fields.meter_code')) ?></th><th><?= e(t('period_v2.th_location')) ?></th><th><?= e(t('period_v2.th_utility_usage')) ?></th><th><?= e(t('period_show.reading_status_col')) ?></th><th><?= e(t('common.fields.note')) ?></th><th class="actions"><?= e(t('period_v2.th_actions')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($activeMeters as $i => $m): [$stateLabel, $stateClass] = $readingState($m); ?>
                    <tr class="hv-period-meter-row">
                        <td class="num"><?= $i + 1 ?></td>
                        <td><strong><?= e($m['meter_code']) ?></strong><?php if (($m['display_label'] ?? '') !== ''): ?><small><?= e($m['display_label']) ?></small><?php endif; ?></td>
                        <td><strong><?= e($m['building_code'] . ' / ' . $m['apartment_code']) ?></strong><small><?= e($m['zone_code'] ?? '—') ?></small></td>
                        <td><span class="hv-period-utility hv-period-utility--<?= e($m['utility_type']) ?>"><?= dss_ui_icon($m['utility_type'] === 'nuoc' ? 'droplet' : 'bolt') ?> <?= e($utilityShort[$m['utility_type']] ?? (string) $m['utility_type']) ?></span><small><?= e(label_of('usage_type', $m['usage_type'])) ?></small></td>
                        <td><span class="badge <?= $stateClass ?>"><?= e($stateLabel) ?></span></td>
                        <td><?= e(($m['reading_note'] ?? '') !== '' ? $m['reading_note'] : '—') ?></td>
                        <td class="actions"><?php if ($m['reading_id'] !== null): ?><a href="<?= e(base_url('/readings/' . $m['reading_id'])) ?>"><?= e(t('period_v2.details')) ?></a><?php elseif ($periodEditable && can('meter_readings.create')): ?><a href="<?= e(url_with('/periods/' . $period['id'] . '/readings/create', ['meter_id' => $m['id']])) ?>"><?= e(t('period_show.enter')) ?></a><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="table-note hv-period-meter-note"><?= e(t('period_v2.showing', ['n' => count($activeMeters), 'total' => $activeTotal])) ?></p>
    <?php endif; ?>
</section>

<div class="panel hv-period-support-panel">
    <div class="panel__head">
        <div>
            <h2 class="panel__title"><?= e(t('period_show.imports')) ?> (<?= count($period['imports']) ?>)</h2>
            <p class="panel__subtitle"><?= e(t('period_show.imports_hint')) ?></p>
        </div>
    </div>
    <?php if ($period['imports'] === []): ?>
        <div class="empty-state"><p><?= e(t('period_show.no_imports')) ?></p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th><?= e(t('period_show.batch')) ?></th><th>File</th><th class="num"><?= e(t('common.fields.row')) ?></th><th class="num"><?= e(t('period_show.valid')) ?></th><th class="num"><?= e(t('common.fields.error')) ?></th><th class="num"><?= e(t('period_show.saved_readings')) ?></th><th><?= e(t('common.fields.status')) ?></th><th><?= e(t('period_show.uploaded_by')) ?></th><th><?= e(t('common.fields.time')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($period['imports'] as $b): ?>
                    <tr>
                        <td><a href="<?= e(base_url('/imports/' . $b['id'])) ?>">#<?= (int) $b['id'] ?></a></td>
                        <td><?= e($b['file_name']) ?></td>
                        <td class="num"><?= (int) $b['total_rows'] ?></td>
                        <td class="num"><?= (int) $b['valid_rows'] ?></td>
                        <td class="num"><?= (int) $b['error_rows'] ?></td>
                        <td class="num"><?= (int) $b['saved_readings'] ?></td>
                        <td><?= import_badge($b['status']) ?></td>
                        <td><?= e($b['uploaded_by_name'] ?? '—') ?></td>
                        <td><?= e($b['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="panel hv-period-support-panel">
    <div class="panel__head">
        <h2 class="panel__title"><?= e(t('period_show.billing_panel')) ?></h2>
        <?php if ($locked && can('billing.view')): ?>
            <a class="btn btn--ghost btn--sm" href="<?= e(base_url('/periods/' . $period['id'] . '/billing')) ?>"><?= e(t('period_show.view_bills')) ?></a>
        <?php endif; ?>
    </div>
    <p>
        <?= e(t('period_show.bills')) ?>
        <?php if ($chargeCounts === []): ?><?= e(t('period_show.none_yet')) ?><?php endif; ?>
        <?php foreach ($chargeCounts as $status => $n): ?><?= charge_badge($status) ?> <?= (int) $n ?> &nbsp;<?php endforeach; ?>
    </p>
    <?php if ($returned !== []): ?>
        <h3 class="section-title"><?= e(t('period_show.returned_title')) ?></h3>
        <ul class="rule-list">
            <?php foreach ($returned as $r): ?><li><?= e($r['building_code'] . ' / ' . $r['apartment_code']) ?> — <?= e($r['rejection_reason'] ?? '') ?></li><?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($blockers !== null): ?>
        <h3 class="section-title"><?= e(t('period_v2.checklist')) ?></h3>
        <?php if (!empty($readiness['checks'])): ?>
            <ul class="closing-checklist">
                <?php foreach ($readiness['checks'] as $check): ?>
                    <li class="<?= $check['ready'] ? 'is-ready' : 'is-blocked' ?>">
                        <strong><?= e($check['ready'] ? t('period_v2.ok') : t('period_v2.not_ok')) ?> — <?= e(message_t($check['label'])) ?></strong>
                        <span><?= e(message_sentences_t($check['detail'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($blockers === []): ?>
            <p class="form-hint"><?= e(t('period_show.lockable')) ?></p>
        <?php else: ?>
            <h3 class="section-title"><?= e(t('period_show.not_lockable')) ?></h3>
            <ul class="rule-list"><?php foreach ($blockers as $reason): ?><li><?= e(message_t($reason)) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($periodEditable && can('billing_periods.lock')): ?>
<div class="modal" id="lockModal" role="dialog" aria-modal="true" aria-labelledby="lockModalTitle" hidden>
    <div class="modal__backdrop" data-modal-close></div>
    <div class="modal__dialog">
        <h2 class="modal__title" id="lockModalTitle"><?= e(t('period_show.lock_title', ['code' => $period['period_code']])) ?></h2>
        <form method="post" action="<?= e(base_url('/periods/' . $period['id'] . '/lock')) ?>">
            <?= csrf_field() ?>
            <p class="modal__message"><?= e(t('period_show.lock_message')) ?></p>
            <?php if (!empty($blockers)): ?>
                <ul class="rule-list"><?php foreach ($blockers as $reason): ?><li><?= e(message_t($reason)) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <p class="form-hint"><?= t('period_show.lock_hint_html') ?></p>
            <div class="modal__actions">
                <button type="button" class="btn btn--secondary" data-modal-close><?= e(t('common.cancel')) ?></button>
                <button type="submit" class="btn btn--danger" <?= !empty($blockers) ? 'disabled title="' . e(t('period_v2.lock_hint')) . '"' : '' ?>><?= e(t('common.actions.lock_period')) ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($locked && can('billing_periods.reopen')): ?>
<div class="modal" id="reopenModal" role="dialog" aria-modal="true" aria-labelledby="reopenModalTitle" <?= has_error($form, 'reopen_reason') || has_error($form, 'confirm_payments') ? '' : 'hidden' ?>>
    <div class="modal__backdrop" data-modal-close></div>
    <div class="modal__dialog">
        <h2 class="modal__title" id="reopenModalTitle"><?= e(t('period_show.reopen_title', ['code' => $period['period_code']])) ?></h2>
        <form method="post" action="<?= e(base_url('/periods/' . $period['id'] . '/reopen')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form-group <?= has_error($form, 'reopen_reason') ? 'has-error' : '' ?>">
                <label for="reopen_reason"><?= e(t('period_show.reopen_reason')) ?> <span class="required">*</span></label>
                <textarea id="reopen_reason" name="reopen_reason" rows="4" maxlength="500" required><?= e(form_value($form, null, 'reopen_reason')) ?></textarea>
                <div class="form-hint"><?= t('period_show.reopen_hint_html') ?></div>
                <?= field_error($form, 'reopen_reason') ?>
            </div>
            <?php $paymentsRecorded ??= null; if ($paymentsRecorded !== null && $paymentsRecorded['charges'] > 0): ?>
                <div class="form-summary" data-reopen-payment-warning>
                    <?= t('period_show.payment_warning_html', ['n' => (int) $paymentsRecorded['charges'], 'amount' => e(money_vnd($paymentsRecorded['amount']))]) ?>
                    <?= t('period_show.payment_warning2_html') ?>
                </div>
                <div class="form-group <?= has_error($form, 'confirm_payments') ? 'has-error' : '' ?>">
                    <label><input type="checkbox" name="confirm_payments" value="1" required> <?= e(t('period_show.payment_confirm')) ?></label>
                    <?= field_error($form, 'confirm_payments') ?>
                </div>
            <?php endif; ?>
            <div class="modal__actions">
                <button type="button" class="btn btn--secondary" data-modal-close><?= e(t('common.cancel')) ?></button>
                <button type="submit" class="btn btn--danger"><?= e(t('common.actions.reopen_period')) ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div><!-- /.hv-period-page -->
