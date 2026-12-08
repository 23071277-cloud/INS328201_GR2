<?php
/** @var array $d chi tiết từ AlertService::detail @var array $form */
$a = $d['alert'];
$status = $a['status'];
$snap = $d['rule_snapshot'];
$unit = $snap !== null && $snap['measure_type'] === 'chi_phi' ? 'đ' : (config('pricing.utility_unit')[$a['utility_type']] ?? '');
$open = $d['open_case'];
$me = (int) (auth_user()['id'] ?? 0);
$token = $a['version_token'];
$can = fn (string $action) => \App\Services\AlertStateMachine::can($action, $status);
$diff = null;
if ($a['actual_value'] !== null && $a['compare_value'] !== null) {
    $diff = bcsub((string) $a['actual_value'], (string) $a['compare_value'], 4);
}
$modal = function (string $id, string $title, string $action, string $body, string $button, string $btnClass = 'btn--primary', array $errorFields = []) use ($form, $token): string {
    $show = false;
    foreach ($errorFields as $f) {
        $show = $show || has_error($form, $f);
    }

    return '<div class="modal" id="' . $id . '" role="dialog" aria-modal="true" aria-labelledby="' . $id . 'Title"' . ($show ? '' : ' hidden') . '>'
        . '<div class="modal__backdrop" data-modal-close></div><div class="modal__dialog"><h2 class="modal__title" id="' . $id . 'Title">' . e($title) . '</h2>'
        . '<form method="post" action="' . e(base_url($action)) . '" novalidate>' . csrf_field()
        . '<input type="hidden" name="version_token" value="' . e($token) . '">' . $body
        . '<div class="modal__actions"><button type="button" class="btn btn--secondary" data-modal-close>' . e(t('common.cancel')) . '</button><button type="submit" class="btn ' . $btnClass . '">' . e($button) . '</button></div></form></div></div>';
};
$prioritySelect = function (string $current) use ($form): string {
    $sel = form_value($form, null, 'priority', $current);
    $html = '<div class="form-group ' . (has_error($form, 'priority') ? 'has-error' : '') . '"><label>' . e(t('alert_show.priority_label')) . '</label><select name="priority">';
    foreach (config_labels('alerts.priority') as $k => $l) {
        $html .= '<option value="' . e($k) . '"' . ($sel === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    }

    return $html . '</select>' . field_error($form, 'priority') . '</div>';
};
$textarea = fn (string $name, string $label, bool $required, string $default = '') => '<div class="form-group ' . (has_error($form, $name) ? 'has-error' : '') . '"><label for="m_' . $name . '">' . e($label) . ($required ? ' <span class="required">*</span>' : '') . '</label><textarea id="m_' . $name . '" name="' . $name . '" rows="3" maxlength="500">' . e(form_value($form, null, $name, $default)) . '</textarea>' . field_error($form, $name) . '</div>';
$isJ16 = !empty($d['j16']); //
$buildingEvidence = !empty($a['building_id']) ? (json_decode((string) ($a['snapshot_json'] ?? ''), true) ?: []) : [];
$isConfirmed = $status === 'da_xac_nhan';
$isClosed = $status === 'da_dong';
$statusLabel = config_labels('alerts.status')[$status] ?? $status;
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';
$c = $d['comparison_now'];
// Số liệu tóm tắt (chỉ trình bày, lấy từ cảnh báo + comparison_now)
$asdCur = $c !== null && $c['current_value'] !== null ? $c['current_value'] : $a['actual_value'];
$asdPrev = $c['previous_value'] ?? null;
$asdBase = $c['baseline_value'] ?? null;
$asdTrend = $c !== null ? trend_text($c['trend']) : null;
$asdTrendKey = (string) ($c['trend'] ?? '');
$asdBars = [];
if ($asdCur !== null) $asdBars[] = [t('common.fields.current'), (float) $asdCur, 'cur'];
if ($asdPrev !== null) $asdBars[] = [t('alert_show.previous_period'), (float) $asdPrev, 'prev'];
if ($asdBase !== null) $asdBars[] = [t('crumbs.baseline'), (float) $asdBase, 'base'];
if ($asdBars === [] || ($a['source'] !== 'thu_cong' && $a['compare_value'] !== null && $asdPrev === null && $asdBase === null)) {
    if ($a['actual_value'] !== null && $asdBars === []) $asdBars[] = [t('alert_show.actual'), (float) $a['actual_value'], 'cur'];
    if ($a['compare_value'] !== null) $asdBars[] = [$snap !== null && $snap['compare_base'] === 'gia_tri_tuyet_doi' ? t('alert_show.abs_threshold') : 'Baseline', (float) $a['compare_value'], 'base'];
}
$asdHasRecheckForm = !$isJ16 && $open !== null && (
    ($open['status'] === 'da_giao' && can('alerts.update_verification') && (int) $open['assigned_to'] === $me)
    || ($open['status'] === 'da_co_ket_qua' && can('alerts.confirm') && $can('confirm')));
$asdBarChart = static function (array $bars, string $unit): string {
    if ($bars === []) return '';
    $max = max(array_map(static fn ($b) => $b[1], $bars)) ?: 1.0;
    $html = '<div class="asd-bars" role="img" aria-label="' . e(implode(', ', array_map(static fn ($b) => $b[0] . ': ' . format_decimal((string) $b[1]) . ' ' . $unit, $bars))) . '">';
    foreach ($bars as [$label, $value, $tone]) {
        $h = $value <= 0 ? 0 : max(3, (int) round(100 * $value / $max));
        $html .= '<div class="asd-bars__col asd-bars__col--' . e($tone) . '"><b>' . e(format_decimal((string) $value)) . '</b><span style="height:' . $h . '%"></span><small>' . e($label) . '</small></div>';
    }
    return $html . '</div>';
};
?>
<link rel='stylesheet' href='<?= e(asset('css/hybrid-v2-alert-show.css')) ?>'>
<div class='alert-detail-modern<?= $isConfirmed ? ' is-confirmed' : ($isClosed ? ' is-closed' : '') ?>'>
<?php
$detailBackHref = base_url('/alerts');
require BASE_PATH . '/resources/views/partials/detail_back.php';
?>
<div class="page-head">
    <div>
        <h1 class="page-title"><span class="asd-title-ico" aria-hidden="true"><?= dss_ui_icon($a['utility_type'] === 'nuoc' ? 'droplet' : ($a['utility_type'] === 'dien' ? 'bolt' : 'alert-triangle')) ?></span><?= e(t('alert_show.heading', ['id' => (int) $a['id']])) ?> — <?= e($a['building_code'] . ' / ' . ($a['apartment_code'] ?? t('alert_show_v2.whole_building'))) ?><?= $a['meter_code'] ? ' / ' . e($a['meter_code']) : '' ?></h1>
        <?php if (!$isJ16): ?><p class="asd-subtitle"><span class="asd-tag"><?= dss_ui_icon($a['source'] === 'thu_cong' ? 'edit' : 'bolt') ?> <?= e(config_labels('alerts.source')[$a['source']] ?? (string) $a['source']) ?></span><?php if (($a['description'] ?? '') !== ''): ?><span class="asd-subtitle__text"><?= e(mb_strimwidth(preg_replace('/^\[[^\]]*\]\s*/u', '', (string) $a['description']), 0, 160, '…')) ?></span><?php endif; ?></p><?php endif; ?>
        <?php if ($isConfirmed || $isClosed): ?>
            <div class="asd-resolution" role="status">
                <span class="asd-resolution__icon" aria-hidden="true">✓</span>
                <span>
                    <strong><?= e($statusLabel) ?></strong>
                    <small><?= e($isClosed
                        ? (locale() === 'en' ? 'This alert has been completed and closed.' : 'Cảnh báo đã hoàn tất và được đóng.')
                        : (locale() === 'en' ? 'The inspection result was confirmed. Close the alert after the final review.' : 'Kết quả kiểm tra đã được xác nhận. Có thể đóng cảnh báo sau khi rà soát hoàn tất.')) ?></small>
                </span>
            </div>
        <?php endif; ?>
    </div>
    <div class="page-head__actions">
        <button type="button" class="btn asd-print-btn no-print" onclick="window.print()"><?= dss_ui_icon('file') ?> <?= e(t('report_v2.print')) ?></button>
        <?php if ($asdHasRecheckForm): ?><a class="btn btn--primary asd-jump-btn no-print" href="#asd-action-form"><?= dss_ui_icon('check') ?> <?= e($open['status'] === 'da_giao' ? 'Cập nhật kết quả' : 'Xác nhận kết quả') ?></a><?php endif; ?>
        <?php if (can('alerts.review') && $can('review')): ?><button type="button" class="btn btn--primary" data-open-modal="reviewModal">Review</button><?php endif; ?>
        <?php if (can('alerts.review') && in_array($status, \App\Services\AlertStateMachine::PRIORITY_EDITABLE, true)): ?><button type="button" class="btn asd-priority-btn" data-open-modal="priorityModal"><?= e(t('alert_show.change_priority')) ?></button><?php endif; ?>
        <?php if (can('alerts.request_verification') && $can('request_verification')): ?><button type="button" class="btn btn--primary" data-open-modal="requestModal"><?= e(t('alert_show.request_check')) ?></button><?php endif; ?>
        <?php if (can('alerts.close') && $can('close')): ?><button type="button" class="btn btn--danger" data-open-modal="closeModal"><?= e(t('common.actions.close')) ?></button><?php endif; ?>
        <?php if (can('alerts.close') && $can('reopen')): ?><button type="button" class="btn btn--danger" data-open-modal="reopenModal"><?= e(t('common.actions.reopen')) ?></button><?php endif; ?>
    </div>
    <?php if (!$isJ16 && $asdCur !== null): ?>
    <div class="asd-kpis" aria-label="<?= e(t('alert_show.comparison')) ?>">
        <div class="asd-kpi asd-kpi--cur"><span class="asd-kpi__ico"><?= dss_ui_icon('gauge') ?></span><div><small><?= e(t('common.fields.current')) ?></small><strong><?= e(format_decimal((string) $asdCur)) ?> <em><?= e($unit) ?></em></strong></div></div>
        <div class="asd-kpi"><span class="asd-kpi__ico"><?= dss_ui_icon('calendar') ?></span><div><small><?= e(t('alert_show.previous_code', ['code' => $c['previous_period_code'] ?? '—'])) ?></small><strong><?= $asdPrev === null ? '—' : e(format_decimal((string) $asdPrev)) . ' <em>' . e($unit) . '</em>' ?></strong></div></div>
        <div class="asd-kpi"><span class="asd-kpi__ico"><?= dss_ui_icon('target') ?></span><div><small><?= e(t('crumbs.baseline')) ?></small><strong><?= $asdBase === null ? '—' : e(format_decimal((string) $asdBase)) . ' <em>' . e($unit) . '</em>' ?></strong></div></div>
        <?php if ($asdTrend !== null): ?><div class="asd-kpi asd-kpi--trend asd-kpi--<?= e($asdTrendKey) ?>"><span class="asd-kpi__ico"><?= dss_ui_icon('chart') ?></span><div><small><?= e(t('alert_show.trend')) ?></small><strong><?= e($asdTrend) ?></strong></div></div><?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($isJ16): ?>
    <?php require BASE_PATH . '/resources/views/alerts/_j16.php'; ?>
<?php else: ?>
<div class="panel asd-card asd-why-card">
    <div class="asd-card__head">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <h2 class="asd-card__title"><?= e(t('alert_show.why_title')) ?></h2>
    </div>
    <div class="asd-why">
    <?= $asdBarChart($asdBars, $unit) ?>
    <div class="asd-why__info">
    <?php if ($a['source'] === 'thu_cong'): ?>
        <dl class="detail-grid">
            <div style="grid-column:1/-1"><dt><?= e(t('alert_show.tech_description')) ?></dt><dd><?= e($a['description'] ?? '') ?></dd></div>
            <div><dt><?= e(t('common.fields.created_by')) ?></dt><dd><?= e($a['created_by_name'] ?? '—') ?></dd></div>
        </dl>
    <?php else: ?>
        <div class="asd-metrics">
            <div class="asd-metric asd-metric--violet"><span class="asd-metric__ico"><?= dss_ui_icon('bolt') ?></span>
                <div class="asd-metric__label"><?= e(t('alert_show.actual')) ?></div>
                <div class="asd-metric__value"><?= $a['actual_value'] === null ? '—' : e(format_decimal($a['actual_value'])) ?></div>
                <?php if ($a['actual_value'] !== null): ?><div class="asd-metric__unit"><?= e($unit) ?></div><?php endif; ?>
            </div>
            <div class="asd-metric asd-metric--blue"><span class="asd-metric__ico"><?= dss_ui_icon('calendar') ?></span>
                <div class="asd-metric__label"><?= e($snap !== null && $snap['compare_base'] === 'gia_tri_tuyet_doi' ? t('alert_show.abs_threshold') : ($snap !== null && $snap['compare_base'] === 'ky_truoc' ? t('alert_show.previous_period') : 'Baseline')) ?></div>
                <div class="asd-metric__value"><?= $a['compare_value'] === null ? '—' : e(format_decimal($a['compare_value'])) ?></div>
                <?php if ($a['compare_value'] !== null): ?><div class="asd-metric__unit"><?= e($unit) ?></div><?php endif; ?>
            </div>
            <div class="asd-metric asd-metric--amber"><span class="asd-metric__ico"><?= dss_ui_icon('ruler') ?></span>
                <div class="asd-metric__label"><?= e(t('common.fields.difference')) ?></div>
                <div class="asd-metric__value"><?= $diff === null ? '—' : e(format_decimal($diff)) ?></div>
                <?php if ($diff !== null): ?><div class="asd-metric__unit"><?= e($unit) ?></div><?php endif; ?>
            </div>
            <div class="asd-metric asd-metric--<?= $a['percent_change'] !== null && (float) $a['percent_change'] < 0 ? 'green' : 'red' ?>"><span class="asd-metric__ico"><?= dss_ui_icon('alert-triangle') ?></span>
                <div class="asd-metric__label"><?= e(t('common.fields.change_pct')) ?></div>
                <div class="asd-metric__value">
                    <?php if ($a['percent_change'] === null): ?>
                        <span class="asd-metric__na">N/A</span>
                    <?php else: ?>
                        <?php $pv = (float) $a['percent_change']; ?>
                        <span class="asd-pct-badge <?= $pv > 0 ? 'asd-pct-badge--up' : ($pv < 0 ? 'asd-pct-badge--down' : 'asd-pct-badge--eq') ?>">
                            <?= $pv > 0 ? '▲' : ($pv < 0 ? '▼' : '=') ?> <?= e(pct_text($a['percent_change'])) ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <dl class="asd-metrics asd-metrics--rule">
            <div class="asd-metric asd-metric--teal asd-metric--rule"><span class="asd-metric__ico"><?= dss_ui_icon('target') ?></span><dt class="asd-metric__label"><?= e(t('alert_show.threshold_at')) ?></dt><dd class="asd-metric__value asd-metric__value--sm"><?= $snap === null ? '—' : e(config('alerts.operator')[$snap['operator']] . ' ' . \App\Services\RuleConditionEvaluator::plain((string) $snap['threshold_value']) . ($snap['compare_base'] === 'gia_tri_tuyet_doi' ? ' ' . $unit : '%')) ?></dd></div>
            <div class="asd-metric asd-metric--slate asd-metric--rule"><span class="asd-metric__ico"><?= dss_ui_icon('clipboard') ?></span><dt class="asd-metric__label"><?= e(t('common.fields.rule')) ?></dt><dd class="asd-metric__value asd-metric__value--sm"><?php if ($a['alert_rule_id']): ?><?php if (can('alert_rules.view')): ?><a href="<?= e(base_url('/alert-rules/' . $a['alert_rule_id'])) ?>">#<?= (int) $a['alert_rule_id'] ?></a><?php else: ?>#<?= (int) $a['alert_rule_id'] ?><?php endif; ?> <?= e($snap['name'] ?? $a['rule_name'] ?? '') ?><?= $a['rule_status'] === 'tat' ? '' : '' ?><?php else: ?>—<?php endif; ?></dd></div>
        </dl>
    <?php endif; ?>
    <?php if ($a['source'] === 'thu_cong' && $c !== null && $c['message']): ?><p class="form-hint"><?= e(message_t($c['message'])) ?></p><?php endif; ?>
    </div>
    </div>
</div>
<?php if ($a['source'] !== 'thu_cong'): ?>
<div class="panel asd-card asd-explain-card">
    <div class="asd-card__head"><?= dss_ui_icon('lightbulb') ?><h2 class="asd-card__title"><?= e(t('alert_show.explanation')) ?></h2></div>
    <p class="asd-explain"><?= e($a['description'] ?? '') ?></p>
    <?php if ($c !== null && $c['message']): ?><p class="asd-explain-note"><?= dss_ui_icon('info') ?> <?= e(message_t($c['message'])) ?></p><?php endif; ?>
</div>
<?php endif; ?>

<?php /* So sánh hiện tại: hiển thị ở dải chỉ số đầu trang và biểu đồ "Vì sao có cảnh báo?" */ ?>

<?php if (!empty($a['building_id'])): ?>
<div class="panel asd-building-evidence">
    <div class="panel__head"><h2 class="panel__title"><?= e(t('alert_show_v2.bld_evidence')) ?></h2></div>
    <?php $measurement = $buildingEvidence['measurement'] ?? []; $members = $buildingEvidence['eligible_meter_readings'] ?? []; ?>
    <dl class="detail-grid">
        <div><span class="asd-ev-ico"><?= dss_ui_icon('map') ?></span><dt><?= e(t('alert_show_v2.scope')) ?></dt><dd><?= e(t('alert_show_v2.scope_value', ['code' => $a['building_code'], 'n' => count($members)])) ?></dd></div>
        <div><span class="asd-ev-ico"><?= dss_ui_icon('check') ?></span><dt><?= e(t('alert_show_v2.confirmed')) ?></dt><dd><?= (int) ($measurement['confirmed'] ?? 0) ?></dd></div>
        <div><span class="asd-ev-ico"><?= dss_ui_icon('file') ?></span><dt><?= e(t('alert_show_v2.missing_drafts')) ?></dt><dd><?= (int) ($measurement['missing'] ?? 0) ?> / <?= (int) ($measurement['drafts'] ?? 0) ?></dd></div>
        <div><span class="asd-ev-ico"><?= dss_ui_icon('target') ?></span><dt><?= e(t('alert_show_v2.baseline')) ?></dt><dd><?= e(format_decimal($buildingEvidence['comparison']['baseline_value'] ?? $a['compare_value'])) ?> · <?= e(t('alert_show_v2.effective', ['date' => $buildingEvidence['comparison']['baseline_effective_date'] ?? '—'])) ?></dd></div>
        <div><span class="asd-ev-ico"><?= dss_ui_icon('clock') ?></span><dt><?= e(t('alert_show_v2.snapshot')) ?></dt><dd><?= !empty($buildingEvidence['period']['membership']['verified']) ? e(message_t($buildingEvidence['period']['membership']['source'] ?? 'Đã lưu')) : e(t('alert_show_v2.snapshot_current')) ?></dd></div>
    </dl>
    <?php if ($members !== []): ?>
        <details class="fn08-evidence">
            <summary><?= e(t('alert_show_v2.members')) ?></summary>
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th><?= e(t('alert_show_v2.th_meter')) ?></th><th><?= e(t('alert_show_v2.th_reading_id')) ?></th><th><?= e(t('alert_show_v2.th_status')) ?></th><th class="num"><?= e(t('alert_show_v2.th_consumption')) ?></th></tr></thead>
                <tbody><?php foreach ($members as $member): ?>
                    <tr>
                        <td><?= e($member['meter_code']) ?></td>
                        <td><?= $member['reading_id'] === null ? '—' : (int) $member['reading_id'] ?></td>
                        <td><?= e(message_t($member['reading_status'] ?? 'Chưa ghi')) ?></td>
                        <td class="num"><?= $member['consumption'] === null ? '—' : e(format_decimal($member['consumption'])) ?></td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
        </details>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/_recommendations.php'; ?>

<div class="asd-bottom<?= $asdHasRecheckForm ? ' asd-bottom--stack' : '' ?>">
<div class="panel asd-card asd-recheck-card">
    <div class="asd-card__head">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
        <h2 class="asd-card__title"><?= e(t('alert_show.recheck')) ?></h2>
    </div>
    <?php if ($d['cases'] === []): ?>
        <div class="dash-empty-state">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <p><?= e(t('alert_show.no_recheck')) ?></p>
        </div>
    <?php else: ?>
        <div class="table-wrap asd-table-wrap"><table class="data-table asd-table">
            <thead><tr><th>Case</th><th><?= e(t('common.fields.content')) ?></th><th><?= e(t('alert_show.assigned_to')) ?></th><th><?= e(t('common.fields.status')) ?></th><th><?= e(t('calendar.due')) ?></th><th><?= e(t('alert_show.conclusion')) ?></th><th class="num"><?= e(t('alert_show.reread')) ?></th><th><?= e(t('common.fields.note')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($d['cases'] as $k): ?>
                <tr class="asd-tr"><td>#<?= (int) $k['id'] ?></td><td><?= e($k['content']) ?></td><td><?= e($k['assigned_to_name'] ?? '') ?></td><?php $caseTone = in_array($k['status'], ['da_dong', 'hoan_thanh'], true) ? ' is-done' : (in_array($k['status'], ['da_co_ket_qua'], true) ? ' is-result' : ''); ?><td><span class="asd-case-status<?= $caseTone ?>"><?= e(config_labels('alerts.case_status')[$k['status']]) ?></span></td>
                    <td>
                        <?= empty($k['due_at'] ?? null) ? e(t('calendar.unscheduled')) : e(format_datetime($k['due_at'])) ?>
                        <?php if ($k['status'] === 'da_giao' && can('alerts.request_verification')): ?>
                            <form method="post" action="<?= e(base_url('/alerts/' . $a['id'] . '/verification-due')) ?>" class="inspection-due-form">
                                <?= csrf_field() ?>
                                <input type="datetime-local" name="due_at" value="<?= empty($k['due_at'] ?? null) ? '' : e(date('Y-m-d\TH:i', strtotime($k['due_at']))) ?>" aria-label="<?= e(t('calendar.due')) ?>">
                                <button type="submit" class="btn btn--secondary"><?= e(locale() === 'en' ? 'Update due date' : 'Cập nhật hạn') ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td><?= $k['result_conclusion'] ? e(config_labels('alerts.conclusion')[$k['result_conclusion']]) : '—' ?></td><td class="num"><?= $k['rechecked_value'] === null ? '—' : e((string) (float) $k['rechecked_value']) ?></td><td><?= e($k['note'] ?? '') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>

    <?php if ($open !== null && $open['status'] === 'da_giao' && can('alerts.update_verification') && (int) $open['assigned_to'] === $me): ?>
        <h3 class="section-title" id="asd-action-form"><?= e(t('alert_show.update_result', ['id' => (int) $open['id']])) ?></h3>
        <form method="post" action="<?= e(base_url('/alerts/' . $a['id'] . '/verification-result')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="form-grid">
                <div class="form-group <?= has_error($form, 'result_conclusion') ? 'has-error' : '' ?>"><label for="result_conclusion"><?= e(t('alert_show.conclusion')) ?> <span class="required">*</span></label>
                    <select id="result_conclusion" name="result_conclusion"><option value=""><?= e(t('common.options.select')) ?></option><?php foreach (config_labels('alerts.conclusion') as $k => $l): ?><option value="<?= e($k) ?>" <?= form_value($form, null, 'result_conclusion') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= field_error($form, 'result_conclusion') ?></div>
                <div class="form-group <?= has_error($form, 'rechecked_value') ? 'has-error' : '' ?>"><label for="rechecked_value"><?= e(t('alert_show.reread_optional')) ?></label><input id="rechecked_value" name="rechecked_value" inputmode="decimal" value="<?= e(form_value($form, null, 'rechecked_value')) ?>"><?= field_error($form, 'rechecked_value') ?></div>
                <div class="form-group <?= has_error($form, 'note') ? 'has-error' : '' ?>" style="grid-column:1/-1"><label for="result_note"><?= e(t('alert_show.short_note')) ?></label><textarea id="result_note" name="note" rows="2" maxlength="500"><?= e(form_value($form, null, 'note')) ?></textarea><?= field_error($form, 'note') ?></div>
            </div>
            <div class="form-actions"><button type="submit" class="btn btn--primary"><?= e(t('alert_show.send_result')) ?></button></div>
            <p class="form-hint"><?= e(t('alert_show.tech_no_close')) ?></p>
        </form>
    <?php endif; ?>

    <?php if ($open !== null && $open['status'] === 'da_co_ket_qua' && can('alerts.confirm') && $can('confirm')): ?>
        <?php
        // BQL xác nhận / điều chỉnh sau kiểm tra - chỉ trình bày; xử lý ở AlertVerificationService::confirm (tên trường giữ nguyên)
        $r = $d['reading'];
        $locked = $r !== null && $r['period_status'] === 'da_khoa';
        $canAdjust = $r !== null && !$locked;
        $openCase = array_values(array_filter($d['cases'], static fn (array $k): bool => (int) $k['id'] === (int) $open['id']))[0] ?? $open;
        $verdict = (string) ($open['result_conclusion'] ?? '');
        $verdictTone = ['canh_bao_dung' => 'warn', 'do_ghi_sai' => 'danger', 'canh_bao_sai' => 'ok'][$verdict] ?? 'muted';
        $suggest = ['canh_bao_dung' => 'confirm', 'canh_bao_sai' => 'confirm', 'do_ghi_sai' => 'adjust'][$verdict] ?? null;
        $decision = form_value($form, null, 'decision', 'confirm');
        $rechecked = $open['rechecked_value'] ?? null;
        $recheckedDelta = $rechecked !== null && $r !== null ? (float) $rechecked - (float) $r['current_reading'] : null;
        ?>
        <link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-alert-decision.css')) ?>">
        <section class="asd-decide" id="asd-action-form" aria-labelledby="asd-decide-title" data-asd-decide>
            <header class="asd-decide__head">
                <span class="asd-decide__icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></span>
                <div>
                    <span class="asd-decide__eyebrow"><?= e(t('asd_decide.eyebrow')) ?></span>
                    <h3 id="asd-decide-title"><?= e(t('alert_show.confirm_adjust')) ?></h3>
                    <p><?= e(t('asd_decide.subtitle')) ?></p>
                </div>
            </header>

            <div class="asd-decide__body">
                <div class="asd-evidence">
                    <div class="asd-evidence__card">
                        <p class="asd-evidence__title"><?= e(t('asd_decide.tech_result', ['id' => (int) $open['id']])) ?>
                            <?php if ($verdict !== ''): ?><span class="asd-verdict asd-verdict--<?= e($verdictTone) ?>"><?= e(config_labels('alerts.conclusion')[$verdict] ?? $verdict) ?></span><?php endif; ?></p>
                        <dl>
                            <dt><?= e(t('asd_decide.request')) ?></dt><dd><?= e($open['content'] ?? '—') ?></dd>
                            <dt><?= e(t('asd_decide.checked_by')) ?></dt><dd><?= e($openCase['assigned_to_name'] ?? '—') ?></dd>
                            <dt><?= e(t('asd_decide.reread')) ?></dt><dd><?= $rechecked === null ? '—' : e(format_decimal((string) $rechecked) . ' ' . $unit) ?></dd>
                            <?php if (($open['note'] ?? '') !== ''): ?><dd class="asd-evidence__note">“<?= e($open['note']) ?>”</dd><?php endif; ?>
                        </dl>
                    </div>
                    <div class="asd-evidence__card">
                        <?php if ($r !== null): ?>
                            <p class="asd-evidence__title"><?= e(t('asd_decide.stored_reading')) ?> <small><?= e($r['meter_code'] . ' · ' . $r['period_code']) ?></small></p>
                            <dl>
                                <dt><?= e(t('asd_decide.prev')) ?></dt><dd><?= e(format_decimal((string) $r['previous_reading']) . ' ' . $unit) ?></dd>
                                <dt><?= e(t('asd_decide.curr')) ?></dt><dd><?= e(format_decimal((string) $r['current_reading']) . ' ' . $unit) ?></dd>
                                <dt><?= e(t('asd_decide.consumption')) ?></dt><dd><?= e(format_decimal((string) $r['consumption']) . ' ' . $unit) ?></dd>
                                <?php if ($recheckedDelta !== null): ?>
                                    <dt><?= e(t('asd_decide.vs_reread')) ?></dt>
                                    <dd class="<?= abs($recheckedDelta) < 0.005 ? 'asd-delta--same' : 'asd-delta' ?>"><?= abs($recheckedDelta) < 0.005 ? e(t('asd_decide.same')) : e(($recheckedDelta > 0 ? '+' : '−') . format_decimal((string) abs($recheckedDelta)) . ' ' . $unit) ?></dd>
                                <?php endif; ?>
                            </dl>
                        <?php else: ?>
                            <p class="asd-evidence__title"><?= e(t('asd_decide.stored_reading')) ?></p>
                            <p class="form-hint"><?= e(t('alert_show.no_reading')) ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <form method="post" action="<?= e(base_url('/alerts/' . $a['id'] . '/confirm')) ?>" novalidate class="js-confirm" data-confirm-title="<?= e(t('alert_show.conclude_title')) ?>" data-confirm-message="<?= e(t('alert_show.conclude_message')) ?>" data-confirm-button="<?= e(t('common.actions.save')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="version_token" value="<?= e($token) ?>">
                    <?php if ($r !== null): ?><input type="hidden" name="reading_token" value="<?= e($r['version_token']) ?>"><?php endif; ?>

                    <fieldset class="asd-options <?= has_error($form, 'decision') ? 'has-error' : '' ?>">
                        <legend><?= e(t('alert_show.decision')) ?> <span class="required">*</span></legend>
                        <label class="asd-option">
                            <?php if ($suggest === 'confirm'): ?><span class="asd-option__tag"><?= e(t('asd_decide.suggested')) ?></span><?php endif; ?>
                            <input type="radio" name="decision" value="confirm" <?= $decision === 'confirm' ? 'checked' : '' ?> data-asd-decision>
                            <span class="asd-option__body"><strong><?= e(t('asd_decide.opt_confirm')) ?></strong><small><?= e(t('asd_decide.opt_confirm_hint')) ?></small></span>
                        </label>
                        <label class="asd-option<?= $canAdjust ? '' : ' is-disabled' ?>">
                            <?php if ($suggest === 'adjust' && $canAdjust): ?><span class="asd-option__tag"><?= e(t('asd_decide.suggested')) ?></span><?php endif; ?>
                            <input type="radio" name="decision" value="adjust" <?= $decision === 'adjust' && $canAdjust ? 'checked' : '' ?> <?= $canAdjust ? '' : 'disabled' ?> data-asd-decision>
                            <span class="asd-option__body"><strong><?= e(t('asd_decide.opt_adjust')) ?></strong>
                                <small><?= e($r === null ? t('alert_show.no_reading') : ($locked ? t('alert_show.period_locked', ['code' => $a['period_code']]) : t('asd_decide.opt_adjust_hint'))) ?></small></span>
                        </label>
                        <?= field_error($form, 'decision') ?>
                    </fieldset>

                    <?php if ($canAdjust): ?>
                        <div class="asd-adjust" data-asd-adjust data-prev="<?= e((string) (float) $r['previous_reading']) ?>" data-current="<?= e((string) (float) $r['consumption']) ?>" data-unit="<?= e($unit) ?>"
                             data-tpl-preview="<?= e(t('asd_decide.preview')) ?>" data-tpl-invalid="<?= e(t('asd_decide.preview_invalid')) ?>"<?= $decision === 'adjust' ? '' : ' hidden' ?>>
                            <div class="form-group <?= has_error($form, 'current_reading') ? 'has-error' : '' ?>">
                                <label for="current_reading"><?= e(t('asd_decide.new_csc')) ?> <span class="required">*</span></label>
                                <div class="asd-adjust__input"><input id="current_reading" name="current_reading" inputmode="decimal" value="<?= e(form_value($form, null, 'current_reading', format_input($rechecked ?? ''))) ?>" data-asd-csc><span class="asd-adjust__unit"><?= e($unit) ?></span></div>
                                <?= field_error($form, 'current_reading') ?>
                            </div>
                            <p class="asd-adjust__preview" data-asd-preview aria-live="polite"><?= e(t('asd_decide.preview_hint', ['prev' => format_decimal((string) $r['previous_reading']), 'unit' => $unit])) ?></p>
                        </div>
                    <?php endif; ?>

                    <div class="form-group asd-decide__note <?= has_error($form, 'note') ? 'has-error' : '' ?>">
                        <label for="confirm_note"><span data-asd-note-label data-label-confirm="<?= e(t('asd_decide.note_confirm')) ?>" data-label-adjust="<?= e(t('asd_decide.note_adjust')) ?>"><?= e($decision === 'adjust' ? t('asd_decide.note_adjust') : t('asd_decide.note_confirm')) ?></span> <span class="required" data-asd-note-required<?= $decision === 'adjust' ? '' : ' hidden' ?>>*</span></label>
                        <textarea id="confirm_note" name="note" rows="3" maxlength="500" placeholder="<?= e(t('asd_decide.note_placeholder')) ?>"><?= e(form_value($form, null, 'note')) ?></textarea><?= field_error($form, 'note') ?>
                    </div>

                    <div class="asd-decide__foot">
                        <p><?= e(t('asd_decide.footer')) ?></p>
                        <button type="submit" class="btn btn--primary"><?= e(t('alert_show.save_conclusion')) ?></button>
                    </div>
                </form>
            </div>
        </section>
        <script>
        (function () {
            var root = document.querySelector('[data-asd-decide]');
            if (!root) return;
            var adjust = root.querySelector('[data-asd-adjust]');
            var csc = root.querySelector('[data-asd-csc]');
            var preview = root.querySelector('[data-asd-preview]');
            var noteLabel = root.querySelector('[data-asd-note-label]');
            var noteRequired = root.querySelector('[data-asd-note-required]');
            function num(s) { s = String(s || '').replace(/\s/g, '').replace(',', '.'); return s === '' || isNaN(s) ? null : Number(s); }
            function fmt(n) { return n.toLocaleString(document.documentElement.lang === 'en' ? 'en-US' : 'vi-VN', { maximumFractionDigits: 2 }); }
            function renderPreview() {
                if (!adjust || !csc || !preview) return;
                var v = num(csc.value), prev = Number(adjust.dataset.prev), cur = Number(adjust.dataset.current), unit = adjust.dataset.unit;
                if (v === null) return;
                if (v < prev) { preview.textContent = adjust.dataset.tplInvalid.split(':prev').join(fmt(prev) + ' ' + unit); return; }
                var cons = v - prev, delta = cons - cur;
                preview.textContent = adjust.dataset.tplPreview.split(':delta').join((delta > 0 ? '+' : delta < 0 ? '−' : '') + fmt(Math.abs(delta)) + ' ' + unit)
                    .split(':cons').join(fmt(cons) + ' ' + unit);
            }
            function sync() {
                var checked = root.querySelector('[data-asd-decision]:checked');
                var isAdjust = checked && checked.value === 'adjust';
                if (adjust) adjust.hidden = !isAdjust;
                if (noteLabel) noteLabel.textContent = isAdjust ? noteLabel.dataset.labelAdjust : noteLabel.dataset.labelConfirm;
                if (noteRequired) noteRequired.hidden = !isAdjust;
                if (isAdjust) renderPreview();
            }
            root.querySelectorAll('[data-asd-decision]').forEach(function (r) { r.addEventListener('change', sync); });
            if (csc) csc.addEventListener('input', renderPreview);
            sync();
        })();
        </script>
    <?php endif; ?>
</div>

<?php endif; ?>

<div class="panel asd-card">
    <div class="asd-card__head">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="12 8 12 12 14 14"/><path d="M3.05 11a9 9 0 1 1 .5 4"/><polyline points="3 16 3 11 8 11"/></svg>
        <h2 class="asd-card__title"><?= e($isJ16 ? t('alert_show.timeline_j16') : t('alert_show.history')) ?></h2>
    </div>
    <ol class="asd-timeline">
        <?php foreach (array_reverse($d['history']) as $hi => $h): ?>
            <li class="asd-timeline__item<?= $hi === 0 ? ' is-latest' : '' ?>">
                <span class="asd-timeline__dot" aria-hidden="true"></span>
                <div class="asd-timeline__body">
                    <time><?= e($h['changed_at']) ?></time>
                    <span class="asd-timeline__chip"><?= e(($h['old_status'] ? (config_labels('alerts.status')[$h['old_status']] ?? $h['old_status']) . ' → ' : '') . (config_labels('alerts.status')[$h['new_status']] ?? $h['new_status'])) ?></span>
                    <?php if ($h['new_priority']): ?><span class="asd-timeline__chip asd-timeline__chip--prio"><?= e(t('common.fields.priority')) ?>: <?= e(($h['old_priority'] ? config_labels('alerts.priority')[$h['old_priority']] . ' → ' : '') . config_labels('alerts.priority')[$h['new_priority']]) ?></span><?php endif; ?>
                    <small><?= e($h['changed_by_name'] ?? t('alert_show.system')) ?><?= ($h['note'] ?? '') !== '' ? ' · ' . e($h['note']) : '' ?></small>
                </div>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if ($a['close_reason']): ?><p class="form-hint" style="margin-top:10px"><?= e(t('alert_show.close_reason')) ?> <?= e($a['close_reason']) ?></p><?php endif; ?>
    <?php if ($a['reopen_reason']): ?><p class="form-hint"><?= e(t('alert_show.last_reopen_reason')) ?> <?= e($a['reopen_reason']) ?></p><?php endif; ?>
</div>

<?php if (!$isJ16): ?></div><?php endif; ?>
<?php if ($isJ16) { require __DIR__ . '/_recommendations.php'; } ?>
</div>

<?php
if (can('alerts.review') && $can('review')) {
    echo $modal('reviewModal', t('alert_show.review_title', ['id' => $a['id']]), '/alerts/' . $a['id'] . '/review', $prioritySelect($a['priority']) . $textarea('note', t('common.fields.note'), false), t('alert_show.save_review'), 'btn--primary', ['priority', 'note']);
}
if (can('alerts.review') && in_array($status, \App\Services\AlertStateMachine::PRIORITY_EDITABLE, true)) {
    echo $modal('priorityModal', t('alert_show.change_priority_title'), '/alerts/' . $a['id'] . '/priority', $prioritySelect($a['priority']) . $textarea('note', t('common.fields.note'), false), t('common.actions.save'));
}
if (can('alerts.request_verification') && $can('request_verification')) {
    $techs = '<div class="form-group ' . (has_error($form, 'assigned_to') ? 'has-error' : '') . '"><label>' . e(t('alert_show.assign_tech')) . ' <span class="required">*</span></label><select name="assigned_to"><option value="">' . e(t('common.options.select')) . '</option>';
    foreach ($d['technicians'] as $t) {
        $techs .= '<option value="' . (int) $t['id'] . '"' . (form_value($form, null, 'assigned_to') === (string) $t['id'] ? ' selected' : '') . '>' . e($t['full_name']) . '</option>';
    }
    $techs .= '</select>' . field_error($form, 'assigned_to') . '</div>';
    $due = '<div class="form-group ' . (has_error($form, 'due_at') ? 'has-error' : '') . '"><label>' . e(t('reco_decision.due')) . '</label><input type="datetime-local" name="due_at" value="' . e(form_value($form, null, 'due_at')) . '">' . field_error($form, 'due_at') . '<p class="form-hint">Có thể để trống; nhiệm vụ sẽ nằm trong nhóm Chưa có hạn xử lý.</p></div>';
    echo $modal('requestModal', t('alert_show.request_check'), '/alerts/' . $a['id'] . '/request-verification', $textarea('content', t('alert_show.check_content'), true, $isJ16 ? (string) config('j16.tech_reason') : '') . $techs . $due, t('alert_show.send_request'), 'btn--primary', ['content', 'assigned_to', 'due_at']);
}
if (can('alerts.close') && $can('close')) {
    echo $modal('closeModal', t('alert_show.close_title'), '/alerts/' . $a['id'] . '/close', $textarea('close_reason', t('alert_show.close_reason_label'), true), t('common.actions.close'), 'btn--danger', ['close_reason']);
}
if (can('alerts.close') && $can('reopen')) {
    echo $modal('reopenModal', t('alert_show.reopen_title'), '/alerts/' . $a['id'] . '/reopen', $textarea('reopen_reason', t('alert_show.reopen_reason_label'), true), t('common.actions.reopen'), 'btn--danger', ['reopen_reason']);
}
?>
