<?php
/** @var array $filters @var array $rows */
$breadcrumbs = [[t('crumbs.alerts_fn07'), null], [t('page.alert_rules'), null]];
require BASE_PATH . '/resources/views/partials/breadcrumb.php';
require_once BASE_PATH . '/resources/views/partials/ov_kpis.php';
$ruleTotal = count($rows);
$ruleOn = count(array_filter($rows, static fn ($r) => $r['status'] === 'bat'));
$ruleAlerts = array_sum(array_map(static fn ($r) => (int) $r['alert_count'], $rows));
$ruleTop = null;
foreach ($rows as $r) { if ($ruleTop === null || (int) $r['alert_count'] > (int) $ruleTop['alert_count']) $ruleTop = $r; }
$prioTone = ['cao' => 'red', 'trung_binh' => 'amber', 'thap' => 'gray'];
?>
<div class="page-head">
    <div>
        <h1 class="page-title"><?= e(t('page.alert_rules')) ?></h1>
        <p class="page-subtitle"><?= t('guide.alert_rules') ?></p>
    </div>
    <div class="page-head__actions">
        <?php if (can('alert_rules.manage')): ?><a class="btn btn--primary" href="<?= e(base_url('/alert-rules/create')) ?>"><?= e(t('common.actions.add_rule')) ?></a><?php endif; ?>
    </div>
</div>
<?= ov_kpi_strip([
    ['label' => 'Tổng quy tắc', 'value' => $ruleTotal, 'icon' => 'settings', 'tone' => 'blue'],
    ['label' => 'Đang bật', 'value' => $ruleOn, 'sub' => $ruleTotal > 0 ? round(100 * $ruleOn / $ruleTotal) . '% tổng quy tắc' : '', 'icon' => 'check', 'tone' => 'green'],
    ['label' => t('ui.alerts_generated'), 'value' => $ruleAlerts, 'sub' => 'Từ các quy tắc trong danh sách', 'icon' => 'alert-triangle', 'tone' => 'red'],
    ['label' => 'Quy tắc sinh nhiều cảnh báo nhất', 'value' => $ruleTop === null || (int) $ruleTop['alert_count'] === 0 ? '—' : (string) $ruleTop['name'], 'value_html' => $ruleTop === null || (int) $ruleTop['alert_count'] === 0 ? '—' : '<span class="is-text">' . e((string) $ruleTop['name']) . '</span>', 'sub' => $ruleTop === null || (int) $ruleTop['alert_count'] === 0 ? '' : (int) $ruleTop['alert_count'] . ' cảnh báo (' . ($ruleAlerts > 0 ? round(100 * (int) $ruleTop['alert_count'] / $ruleAlerts, 1) : 0) . '% tổng số)', 'icon' => 'target', 'tone' => 'amber'],
]) ?>
<div class="panel ovp-panel">
    <form method="get" action="<?= e(base_url('/alert-rules')) ?>" class="toolbar">
        <div class="form-group"><label for="status"><?= e(t('common.fields.status')) ?></label><select id="status" name="status"><option value=""><?= e(t('common.options.all')) ?></option><?php foreach (config_labels('alerts.rule_status') as $v => $l): ?><option value="<?= e($v) ?>" <?= $filters['status'] === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label for="utility_type"><?= e(t('common.fields.utility')) ?></label><select id="utility_type" name="utility_type"><option value=""><?= e(t('common.options.all')) ?></option><?php foreach (master_labels('utility_type') as $v => $l): ?><option value="<?= e($v) ?>" <?= $filters['utility_type'] === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label for="measure_type"><?= e(t('common.fields.measure_type')) ?></label><select id="measure_type" name="measure_type"><option value=""><?= e(t('common.options.all')) ?></option><?php foreach (config_labels('alerts.measure_type') as $v => $l): ?><option value="<?= e($v) ?>" <?= $filters['measure_type'] === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="btn btn--primary btn--sm"><?= e(t('common.actions.filter')) ?></button>
    </form>
    <div class="ovp-head"><h2><?= dss_ui_icon('clipboard') ?> Danh sách quy tắc <span class="ovp-count"><?= $ruleTotal ?></span></h2></div>
    <?php if ($rows === []): ?>
        <div class="empty-state"><p><?= e(t('landing.alert_rules.empty')) ?></p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>#</th><th><?= e(t('common.fields.name')) ?></th><th><?= e(t('common.fields.condition')) ?></th><th><?= e(t('common.fields.scope')) ?></th><th><?= t('ui.assigned_priority') ?></th><th><?= e(t('common.fields.status')) ?></th><th class="num"><?= t('ui.alerts_generated') ?></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr class="<?= $r['status'] === 'tat' ? 'row-muted' : '' ?>">
                        <td><a href="<?= e(base_url('/alert-rules/' . $r['id'])) ?>">#<?= (int) $r['id'] ?></a></td>
                        <td><span class="ovk-util ovk-util--<?= e((string) ($r['utility_type'] ?? '')) ?>"><?= dss_ui_icon(($r['utility_type'] ?? '') === 'nuoc' ? 'droplet' : 'bolt') ?></span> <strong><?= e($r['name']) ?></strong></td>
                        <td><?= e(rule_condition_t('alert', $r)) ?></td>
                        <td><?= e(config_labels('alerts.rule_scope_type')[$r['scope_type']] ?? $r['scope_type']) ?><?= $r['scope_value'] !== null ? ': ' . e($r['scope_value']) : '' ?></td>
                        <td><span class="ovk-pill ovk-pill--<?= e($prioTone[$r['priority_level']] ?? 'gray') ?>"><?= e(config_labels('alerts.priority')[$r['priority_level']]) ?></span></td>
                        <td><?= $r['status'] === 'bat' ? '<span class="ovk-toggle is-on"><i></i>' . e(config_label('alerts.rule_status', 'bat')) . '</span>' : '<span class="ovk-toggle is-off"><i></i>' . e(config_label('alerts.rule_status', 'tat')) . '</span>' ?></td>
                        <td class="num"><span class="ovk-bar is-blue"><a href="<?= e(url_with('/alerts', ['rule_id' => $r['id'], 'status' => 'all'])) ?>"><?= (int) $r['alert_count'] ?></a><i><em style="width:<?= $ruleAlerts > 0 ? round(100 * (int) $r['alert_count'] / $ruleAlerts, 1) : 0 ?>%"></em></i><b><?= $ruleAlerts > 0 ? e(number_format(100 * (int) $r['alert_count'] / $ruleAlerts, 1, ',', '.')) . '%' : '—' ?></b></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
