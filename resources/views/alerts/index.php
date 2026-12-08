<?php
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';

/** @var array $filters @var array $rows @var array $periods @var array $zones @var array $rules */
// Breadcrumb is visually omitted on the Alerts landing page as approved for Hybrid v2.
// The shared header, navigation and routes remain unchanged.

$opt = function (string $name, array $options, string $current, ?string $all = null): string {
    $all ??= t('common.options.all');
    $html = '<select id="' . e($name) . '" name="' . e($name) . '"><option value="">' . e($all) . '</option>';
    foreach ($options as $v => $l) {
        $html .= '<option value="' . e((string) $v) . '"'
               . ((string) $v === $current ? ' selected' : '') . '>'
               . e($l) . '</option>';
    }
    return $html . '</select>';
};

/* % change badge */
$pctBadge = static function (?string $pct): string {
    if ($pct === null) return '<span class="alt-dash">—</span>';
    $val = (float) $pct;
    $text = pct_text($pct);
    if ($val > 0) return '<span class="alt-badge alt-badge--up">' . e($text) . '</span>';
    if ($val < 0) return '<span class="alt-badge alt-badge--down">' . e($text) . '</span>';
    return '<span class="alt-badge alt-badge--neutral">' . e($text) . '</span>';
};

// Summary exclusively of rows already returned by AlertService::list for these filters.
// It is NOT a claim about system-wide counts or a completed threshold evaluation.
$alertVisibleCount = count($rows);
$alertVisiblePriority = ['cao' => 0, 'trung_binh' => 0, 'thap' => 0];
foreach ($rows as $visibleAlert) {
    if (isset($alertVisiblePriority[$visibleAlert['priority'] ?? ''])) {
        $alertVisiblePriority[$visibleAlert['priority']]++;
    }
}
$alertVisibleMax = max(1, ...array_values($alertVisiblePriority));
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-alerts.css')) ?>">
<div class="alerts-page hybrid-alerts">
    <section class="hv-alert-hero" aria-labelledby="hv-alert-title">
        <div class="hv-alert-hero__main">
            <span class="hv-alert-hero__icon" aria-hidden="true"><?= dss_ui_icon('alert') ?></span>
            <div>
                <h1 id="hv-alert-title"><?= e(t('page.alerts')) ?></h1>
                <p><?= e(t('alerts_v2.subtitle')) ?></p>
            </div>
        </div>
        <svg class="hv-alert-hero__art" viewBox="0 0 520 128" fill="none" role="presentation" aria-hidden="true" focusable="false">
            <path d="M0 108 C45 86 61 102 95 75 S172 85 209 55 S287 71 335 34 S425 39 520 10" stroke="#B7D5F7" stroke-width="2"/>
            <path d="M0 124 Q70 105 140 117 T280 102 T520 100 V128 H0Z" fill="#ECF5FF"/>
            <path d="M282 126V68h32v58m14 0V43h40v83m13 0V58h34v68m13 0V73h27v53m13 0V32h32v94" stroke="#C9E0F7" stroke-width="3" fill="#E9F4FF"/>
            <path d="M349 43V27m97 46V57M328 64h36m18-6h32" stroke="#C9E0F7" stroke-width="2"/>
            <circle cx="95" cy="75" r="4" fill="#8FBDEA"/><circle cx="209" cy="55" r="4" fill="#8FBDEA"/><circle cx="335" cy="34" r="4" fill="#8FBDEA"/>
        </svg>
        <div class="hv-alert-hero__actions no-print">
            <?php if (can('alerts.create_manual')): ?>
                <a class="btn btn--primary" href="<?= e(base_url('/alerts/create')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    <?= e(t('ui.manual_alert')) ?>
                </a>
            <?php endif; ?>
            <?php if (can('alert_rules.view')): ?>
                <a class="btn btn--ghost" href="<?= e(base_url('/alert-rules')) ?>">
                    <?= dss_ui_icon('settings') ?><?= e(t('menu.alert_rules')) ?>
                </a>
            <?php endif; ?>
        </div>
    </section>

<?php require_once BASE_PATH . '/resources/views/partials/ov_kpis.php'; ?>
<?= ov_kpi_strip([
    ['label' => t('alerts_v2.visible'), 'value' => $alertVisibleCount, 'sub' => 'Theo bộ lọc đang chọn', 'icon' => 'alert', 'tone' => 'blue'],
    ['label' => t('alerts_v2.high'), 'value' => $alertVisiblePriority['cao'], 'icon' => 'alert-triangle', 'tone' => 'red'],
    ['label' => t('alerts_v2.medium'), 'value' => $alertVisiblePriority['trung_binh'], 'icon' => 'info', 'tone' => 'amber'],
    ['label' => t('alerts_v2.low'), 'value' => $alertVisiblePriority['thap'], 'icon' => 'check', 'tone' => 'green'],
], t('alerts_v2.summary_aria')) ?>
<!-- Meter-level rule evaluation -->
<?php if (can('alerts.evaluate')): ?>
<div class="hv-alert-workflows no-print">
<div class="alt-eval-card hv-threshold-card">
    <form method="post" action="<?= e(base_url('/alerts/evaluate')) ?>"
          class="alt-eval-form js-confirm"
          data-confirm-title="<?= e(t('ui.evaluate_thresholds')) ?>"
          data-confirm-message="<?= e(t('ui.evaluate_every_rule_that_is_on')) ?>"
          data-confirm-button="<?= e(t('ui.evaluate')) ?>">
        <?= csrf_field() ?>
        <div class="alt-eval-form__left">
            <div class="alt-eval-form__icon" aria-hidden="true"><?= dss_ui_icon('target') ?></div>
            <div>
                <div class="alt-eval-form__title"><?= e(t('ui.evaluate_thresholds')) ?></div>
                <div class="alt-eval-form__sub"><?= e(t('ui.evaluate_thresholds_for_period')) ?></div>
            </div>
        </div>
        <div class="alt-eval-form__right">
            <select id="eval_period" name="period_id" class="alt-eval-select">
                <?php foreach ($periods as $p): ?>
                    <option value="<?= (int) $p['id'] ?>" <?= $filters['period_id'] === (string) $p['id'] ? 'selected' : '' ?>>
                        <?= e($p['period_code']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn--primary alt-eval-btn">
                <?= dss_ui_icon('chart-bars') ?>
                <?= e(t('ui.evaluate_thresholds')) ?>
            </button>
        </div>
    </form>
    <div class="hv-threshold-summary" aria-label="<?= e(t('alerts_v2.summary_aria')) ?>">
        <div class="hv-threshold-bars" aria-hidden="true">
            <?php foreach (['cao','trung_binh','thap'] as $priorityValue): ?>
                <div class="hv-threshold-bars__column">
                    <span style="height: <?= ($alertVisiblePriority[$priorityValue] === 0 ? 0 : (int) round(18 + 72 * $alertVisiblePriority[$priorityValue] / $alertVisibleMax)) ?>%"></span>
                </div>
            <?php endforeach; ?>
            <div class="hv-threshold-bars__labels"><span><?= e(t('alerts_v2.pr_high')) ?></span><span><?= e(t('alerts_v2.pr_medium')) ?></span><span><?= e(t('alerts_v2.pr_low')) ?></span></div>
        </div>
        <dl class="hv-threshold-stats">
            <div><dt><?= e(t('alerts_v2.visible')) ?></dt><dd><?= $alertVisibleCount ?></dd></div>
            <div><dt><?= e(t('alerts_v2.high')) ?></dt><dd class="is-critical"><?= $alertVisiblePriority['cao'] ?></dd></div>
            <div><dt><?= e(t('alerts_v2.medium')) ?></dt><dd><?= $alertVisiblePriority['trung_binh'] ?></dd></div>
            <div><dt><?= e(t('alerts_v2.low')) ?></dt><dd><?= $alertVisiblePriority['thap'] ?></dd></div>
        </dl>
    </div>

</div>

<?php /* "Bất thường cấp tòa": giữ chức năng, ẩn khỏi flow demo chính (config alerts.building_scope_in_main_flow) */ ?>
<?php if (config('alerts.building_scope_in_main_flow', true)): ?>
<?php
$buildingStorageReady = (new \App\Repositories\AlertRepository())->buildingScopeStorageReady();
$buildingCanGenerate = $buildingStorageReady
    && $buildingPeriod !== null
    && in_array($buildingPeriod['status'], ['mo', 'mo_lai'], true);
?>
<section class="alt-eval-card hv-building-card" aria-labelledby="building-eval-title">
    <div class="alt-eval-form">
        <div class="alt-eval-form__left">
            <div class="alt-eval-form__icon" aria-hidden="true"><?= dss_ui_icon('building') ?></div>
            <div>
                <h2 class="alt-eval-form__title" id="building-eval-title"><?= e(t('alerts_v2.bld_title')) ?></h2>
                <p class="alt-eval-form__sub"><?= e(t('alerts_v2.bld_sub')) ?></p>
            </div>
        </div>
        <div class="alt-eval-form__right">
            <form method="get" action="<?= e(base_url('/alerts')) ?>" class="inline-form">
                <label class="sr-only" for="building_period_id"><?= e(t('alerts_v2.bld_period')) ?></label>
                <select id="building_period_id" name="period_id" class="alt-eval-select">
                    <?php foreach ($periods as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= $buildingPeriodId === (string) $p['id'] ? 'selected' : '' ?>>
                            <?= e($p['period_code']) ?> (<?= e($p['status']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="hidden" name="building_eval" value="1">
                <button type="submit" class="btn btn--ghost alt-eval-btn"><?= dss_ui_icon('chart') ?> <?= e(t('alerts_v2.dry_run')) ?></button>
            </form>
            <form method="post" action="<?= e(base_url('/alerts/evaluate-buildings')) ?>"
                  class="inline-form js-confirm"
                  data-confirm-title="<?= e(t('alerts_v2.gen_title')) ?>"
                  data-confirm-message="<?= e(t('alerts_v2.gen_msg')) ?>"
                  data-confirm-button="<?= e(t('alerts_v2.gen_button')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="period_id" value="<?= e($buildingPeriodId) ?>">
                <button type="submit" class="btn btn--primary alt-eval-btn" <?= $buildingCanGenerate ? '' : 'disabled' ?>>
                    <?= dss_ui_icon('alert') ?> <?= e(t('alerts_v2.gen_button')) ?>
                </button>
            </form>
        </div>
    </div>
    <div class="hv-building-status">
    <?php if ($buildingPeriod !== null): ?>
        <p class="form-hint"><?= e(t('alerts_v2.period_state', ['code' => $buildingPeriod['period_code'], 'status' => $buildingPeriod['status']])) ?>
            <?= e(t('alerts_v2.write_note')) ?></p>
    <?php endif; ?>
    <?php if (!$buildingStorageReady): ?>
        <p class="form-hint"><?= e(t('alerts_v2.not_ready')) ?></p>
    <?php elseif (!$buildingCanGenerate && $buildingPeriod !== null): ?>
        <p class="form-hint"><?= e(t('alerts_v2.only_open')) ?></p>
    <?php endif; ?>
    <?php if ($buildingEvaluationError !== null): ?>
        <p class="form-hint" role="alert"><?= e(message_t($buildingEvaluationError)) ?></p>
    <?php endif; ?>
    </div>
    <?php if ($buildingEvaluation !== null): ?>
        <div class="alt-eval-results">
            <p>
                <?= t('alerts_v2.eval_html', ['evaluated' => (int) $buildingEvaluation['evaluated'], 'new' => count($buildingEvaluation['would_create']), 'dup' => (int) $buildingEvaluation['duplicates']]) ?>
            </p>
            <?php foreach ($buildingEvaluation['skipped'] as $reason => $count): ?>
                <div class="form-hint"><?= e(message_t($reason)) ?>: <?= (int) $count ?></div>
            <?php endforeach; ?>
            <?php if ($buildingEvaluation['results'] !== []): ?>
                <div class="table-wrap">
                    <table class="data-table alt-table">
                        <thead>
                            <tr>
                                <th><?= e(t('alerts_v2.th_building')) ?></th><th><?= e(t('alerts_v2.th_utility')) ?></th><th><?= e(t('alerts_v2.th_rule')) ?></th><th><?= e(t('alerts_v2.th_data')) ?></th>
                                <th><?= e(t('alerts_v2.th_deviation')) ?></th><th><?= e(t('alerts_v2.th_result')) ?></th><th><?= e(t('alerts_v2.th_reason')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($buildingEvaluation['results'] as $item): ?>
                            <?php $unit = config('pricing.utility_unit')[$item['utility_type']] ?? ''; ?>
                            <tr>
                                <td><?= e($item['building_code']) ?></td>
                                <td><?= e(label_of('utility_type', $item['utility_type'])) ?></td>
                                <td><?= e($item['rule_name']) ?></td>
                                <td>
                                    <?= e(t('alerts_v2.actual')) ?> <?= $item['actual'] === null ? '—' : e(format_decimal($item['actual']) . ' ' . $unit) ?><br>
                                    Baseline: <?= $item['baseline'] === null ? '—' : e(format_decimal($item['baseline']) . ' ' . $unit) ?>
                                    <?= $item['baseline_id'] === null ? '' : '<small>#' . (int) $item['baseline_id'] . '</small>' ?>
                                    <?php if ($item['baseline_effective_date'] !== null): ?>
                                        <small><?= e(t('alerts_v2.effective', ['date' => $item['baseline_effective_date']])) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $item['deviation'] === null ? '—' : e(pct_text($item['deviation'])) ?>
                                    / <?= e(config('alerts.operator')[$item['operator']] ?? $item['operator']) ?>
                                    <?= e(\App\Services\RuleConditionEvaluator::plain((string) $item['threshold'])) ?>%
                                </td>
                                <td>
                                    <?php if ($item['alert_id'] !== null): ?>
                                        <a href="<?= e(base_url('/alerts/' . (int) $item['alert_id'])) ?>"><?= e($item['result']) ?> #<?= (int) $item['alert_id'] ?></a>
                                    <?php else: ?>
                                        <?= e($item['result']) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($item['reason'] !== '' ? message_t($item['reason']) : t('alerts_v2.over')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="form-hint"><?= e(t('alerts_v2.no_combo')) ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
</div>
<?php endif; ?>

<!-- Filter: all original GET names, including building_id and four advanced filters, are retained. -->
<section class="alt-filter-card hv-alert-filters no-print" aria-label="<?= e(t('alerts_v2.filters')) ?>">
    <details class="hv-filter-disclosure" open>
        <summary class="hv-filter-heading">
            <span><?= dss_ui_icon('filter') ?> <strong><?= e(t('alerts_v2.filters')) ?></strong></span>
            <span class="hv-filter-heading__toggle"><?= e(t('alerts_v2.toggle')) ?> <?= dss_ui_icon('chevron-down') ?></span>
        </summary>
        <form method="get" action="<?= e(base_url('/alerts')) ?>" class="alt-filter-form">
            <?php if (($filters['building_id'] ?? '') !== ''): ?><input type="hidden" name="building_id" value="<?= e($filters['building_id']) ?>"><?php endif; ?>
            <div class="alt-filter-form__fields">
                <div class="form-group"><label for="period_id"><?= e(t('common.fields.period')) ?></label>
                    <?= $opt('period_id', array_column($periods, 'period_code', 'id'), $filters['period_id']) ?></div>
                <div class="form-group"><label for="status"><?= e(t('common.fields.status')) ?></label>
                    <?= $opt('status', ['all' => t('common.options.all')] + config_labels('alerts.status'), $filters['status'], t('lit.not_closed')) ?></div>
                <div class="form-group"><label for="priority"><?= e(t('common.fields.priority')) ?></label>
                    <?= $opt('priority', config_labels('alerts.priority'), $filters['priority']) ?></div>
                <div class="form-group"><label for="utility_type"><?= e(t('common.fields.utility')) ?></label>
                    <?= $opt('utility_type', master_labels('utility_type'), $filters['utility_type']) ?></div>
                <div class="form-group"><label for="q"><?= e(t('common.fields.apartment_code_short')) ?></label>
                    <input id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('alerts_v2.search_ph')) ?>" autocomplete="off"></div>
            </div>
            <div class="alt-filter-form__actions">
                <button type="submit" class="btn btn--primary alt-filter-btn"><?= dss_ui_icon('search') ?><?= e(t('common.actions.filter')) ?></button>
                <a class="btn alt-filter-clear" href="<?= e(base_url('/alerts')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 11a9 9 0 1 1 2 6M3 4v7h7"/></svg>
                    <?= e(t('common.actions.clear_filters')) ?>
                </a>
            </div>
            <details class="alt-filter-more" <?= ($filters['zone_id'] !== '' || $filters['source'] !== '' || $filters['alert_type'] !== '' || $filters['rule_id'] !== '') ? 'open' : '' ?>>
                <summary><?= dss_ui_icon('chevron-right') ?><?= e(t('alerts_v2.advanced')) ?></summary>
                <div class="alt-filter-more__fields">
                    <div class="form-group"><label for="zone_id">Khu</label>
                        <?= $opt('zone_id', array_column($zones, 'label', 'id'), $filters['zone_id']) ?></div>
                    <div class="form-group"><label for="source"><?= e(t('common.fields.source')) ?></label>
                        <?= $opt('source', config_labels('alerts.source'), $filters['source']) ?></div>
                    <div class="form-group"><label for="alert_type"><?= e(t('common.fields.alert_type')) ?></label>
                        <?= $opt('alert_type', config_labels('alerts.alert_type'), $filters['alert_type']) ?></div>
                    <div class="form-group"><label for="rule_id"><?= e(t('common.fields.rule')) ?></label>
                        <?= $opt('rule_id', array_column($rules, 'name', 'id'), $filters['rule_id']) ?></div>
                </div>
            </details>
        </form>
    </details>
</section>

<!-- Table card -->
<section class="alt-data-card hv-alert-table" aria-label="<?= e(t('alerts_v2.list')) ?>">
    <header class="hv-alert-table__heading">
        <h2><?= dss_ui_icon('clipboard') ?> <?= e(t('alerts_v2.list')) ?> <span class="hv-alert-count"><?= $alertVisibleCount ?></span></h2>
        <span class="hv-alert-table__context"><?= e(t('alerts_v2.list_context')) ?></span>
    </header>
    <?php if ($rows === []): ?>
        <div class="dash-empty-state">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <p><?= e(t('landing.alerts.empty')) ?></p>
        </div>
    <?php else: ?>
        <div class="table-wrap alt-table-wrap">
            <table class="data-table alt-table">
                <thead>
                    <tr>
                        <th style="width:52px">#</th>
                        <th style="width:100px"><?= e(t('common.fields.priority')) ?></th>
                        <th><?= e(t('dashboard.apartment_meter')) ?></th>
                        <th style="width:82px"><?= e(t('common.fields.period')) ?></th>
                        <th style="width:80px"><?= e(t('common.fields.utility')) ?></th>
                        <th class="num" style="width:80px"><?= e(t('common.fields.value')) ?></th>
                        <th class="num" style="width:90px"><?= e(t('common.fields.change_pct')) ?></th>
                        <th><?= e(t('common.fields.source')) ?></th>
                        <th style="width:140px"><?= e(t('common.fields.status')) ?></th>
                        <th class="num" style="width:70px"><?= e(t('ui.days_open')) ?></th>
                        <th style="width:112px"><?= e(t('alerts_v2.th_detail')) ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $a): ?>
                    <?php $detailUrl = base_url('/alerts/' . $a['id']); ?>
                    <tr class="alt-row js-alert-row" data-href="<?= e($detailUrl) ?>" tabindex="0" aria-label="<?= e(t('alerts_v2.row_aria', ['id' => (int) $a['id']])) ?>">
                        <td class="alt-td-id">
                            <a href="<?= e(base_url('/alerts/' . $a['id'])) ?>">#<?= (int) $a['id'] ?></a>
                        </td>
                        <td><?= alert_priority_badge($a['priority']) ?></td>
                        <td class="alt-td-apt">
                            <?= e($a['building_code'] . ' / ' . ($a['apartment_code'] ?? t('alerts_v2.whole_building'))) ?>
                            <?= $a['meter_code'] ? '<a class="alt-meter-code" href="' . e($detailUrl) . '"> / ' . e($a['meter_code']) . '</a>' : '' ?>
                        </td>
                        <td class="alt-td-period"><?= e($a['period_code']) ?></td>
                        <td class="alt-td-utility"><?= e(\App\Services\NoUsageConsumptionService::utilityLabel($a)) ?></td>
                        <td class="num alt-td-num">
                            <?= $a['actual_value'] === null ? '<span class="alt-dash">—</span>' : e(format_decimal($a['actual_value'])) ?>
                        </td>
                        <td class="num"><?= $pctBadge($a['percent_change']) ?></td>
                        <td class="alt-td-source">
                            <span class="alt-source-label"><?= e(config_labels('alerts.source')[$a['source']]) ?></span>
                            <?php if ($a['rule_name']): ?>
                                <div class="alt-rule-name"><?= e($a['rule_name']) ?></div>
                            <?php endif; ?>
                            <?php if (\App\Services\NoUsageConsumptionService::isJ16($a)): ?>
                                <div class="alt-rule-name">
                                    <?= e(label_t('j16.label', (string) config('j16.label'))) ?>
                                    <span class="badge badge--warning" style="font-size:10px;padding:1px 5px;margin-left:3px"><?= e(t('guide.unused_badge')) ?></span>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?= alert_status_badge($a['status']) ?></td>
                        <td class="num alt-td-num"><?= (int) $a['days_open'] ?></td>
                        <td class="alt-td-action"><a href="<?= e($detailUrl) ?>"><?= e(t('alerts_v2.view_detail')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

</div>
<script>
/* Advanced filter is native <details>: no DOM relocation needed. */
document.addEventListener('click', function (event) {
  const row = event.target.closest('.js-alert-row');
  if (!row || event.target.closest('a,button,input,select,textarea,label,summary,details,form')) return;
  const selection = window.getSelection();
  if (selection && !selection.isCollapsed && selection.toString().trim()) return;
  window.location.href = row.dataset.href;
});
document.addEventListener('keydown', function (event) {
  const row = event.target.closest('.js-alert-row');
  if (!row || event.target !== row || !['Enter',' '].includes(event.key)) return;
  event.preventDefault(); window.location.href = row.dataset.href;
});
</script>
