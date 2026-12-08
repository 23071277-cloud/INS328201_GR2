<?php
/** @var array $r UtilityReportService::build @var array $options */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';
require_once BASE_PATH . '/resources/views/reports/_overview_helpers.php';
$f = $r['filters'];
$p = $r['period'];
$show = $r['show'];
$rows = $r['rows'];
$t = $r['totals'];
$units = config('pricing.utility_unit');
$states = \App\Services\UtilityReportService::stateLabels();
$stateClass = ['official'=>'badge--active','unconfirmed'=>'badge--warning','stale'=>'badge--danger','missing'=>'badge--muted'];
$moneyFromCents = static fn (int $value): string => money_vnd(\App\Core\Decimal::fromCents($value));
$select = static function (string $name, array $opts, string $current, string $all = ''): string {
    $html = '<select id="' . e($name) . '" name="' . e($name) . '">';
    if ($all !== '') $html .= '<option value="">' . e($all) . '</option>';
    foreach ($opts as $value => $label) {
        $html .= '<option value="' . e((string) $value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . e((string) $label) . '</option>';
    }
    return $html . '</select>';
};
$ov = $overview ?? (new \App\Services\UtilityReportOverview())->build($r);
$ovTrend = $ov['trend'];
$buildingCode = (string) (array_column($options['buildings'], 'code', 'id')[(int) $f['building_id']] ?? '');
$zoneName = $f['zone_id'] !== '' ? (string) (array_column($options['zones'], 'name', 'id')[(int) $f['zone_id']] ?? '') : '';
$cards = [];
foreach ($r['utilities'] as $utility) {
    $cards[] = [
        'label' => $utility === 'nuoc' ? t('report_v2.total_water') : t('report_v2.total_elec'),
        'value' => $t === null ? '—' : format_decimal(\App\Core\Decimal::fromCents($t['consumption'][$utility])) . ' ' . ($units[$utility] ?? ''),
        'hint' => $t !== null && $t['incomplete'][$utility] > 0 ? t('report_v2.n_incomplete', ['n' => $t['incomplete'][$utility]]) : t('report_v2.valid_only'),
        'icon' => $utility === 'nuoc' ? 'droplet' : 'bolt',
        'tone' => $utility === 'nuoc' ? 'teal' : 'blue',
        'delta' => $ov['delta'][$utility] ?? null,
        'spark' => hv_sparkline(array_column($ovTrend, $utility), $utility === 'nuoc' ? 'teal' : 'blue'),
    ];
}
if ($show['cost']) {
    $cards[] = [
        'label' => 'Chi phí điện + nước',
        'value' => $t === null || $t['official'] === 0 ? t('report_v2.no_official') : $moneyFromCents($t['electricity_cost'] + $t['water_cost']),
        'hint' => 'Chưa gồm phí cố định', 'icon' => 'calculator', 'tone' => 'amber',
        'delta' => $ov['delta']['cost'] ?? null, 'spark' => '',
    ];
    $cards[] = [
        'label' => t('report_v2.official_total'),
        'value' => $t === null || $t['official'] === 0 ? t('report_v2.no_official') : $moneyFromCents($t['total_arising']),
        'hint' => $t === null ? t('report_v2.no_period') : t('report_v2.official_hint', ['official' => $t['official'], 'excluded' => $t['excluded']]),
        'icon' => 'receipt', 'tone' => 'violet',
        'delta' => $ov['delta']['total'] ?? null, 'spark' => '',
    ];
}
if (!$show['cost']) {
    if ($ov['alerts'] !== null) {
        $cards[] = ['label' => 'Cảnh báo đang mở', 'value' => (string) $ov['alert_total'], 'hint' => $ov['alert_total'] > 0 ? 'Trong phạm vi đang xem' : '✓ Không có cảnh báo đang mở', 'icon' => 'alert', 'tone' => 'amber', 'delta' => null, 'spark' => ''];
    }
    if ($ov['tasks_open'] !== null) {
        $cards[] = ['label' => 'Công việc cần xử lý', 'value' => (string) $ov['tasks_open'], 'hint' => $ov['tasks_open'] > 0 ? 'Được giao cho bạn' : '✓ Không có công việc đang chờ', 'icon' => 'clipboard', 'tone' => 'violet', 'delta' => null, 'spark' => ''];
    }
}
$csvLink = url_with('/reports/utility/export', $f);
$prevCode = $ov['prev']['period']['period_code'] ?? null;
$aiMode = !empty($renderAiBlocks) && !empty($aiReport);
$canAi = !empty($renderAiBlocks) && can('reports.ai_create') && $p !== null;
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-reports.css')) ?>">
<div class="hv-report hv-report--ov<?= $aiMode ? ' hv-report--ai-mode' : '' ?>" data-hv-report>
    <header class="hv-report-hero">
        <div class="hv-report-hero__main">
            <span class="hv-report-hero__icon" aria-hidden="true"><?= dss_ui_icon('chart-bars') ?></span>
            <div>
                <h1><?= e(t('report_v2.title')) ?><?= $p ? e(t('report_v2.title_period', ['code' => $p['period_code']])) : '' ?></h1>
                <?php if ($p): ?>
                <div class="hv-chips">
                    <?php if ($buildingCode !== ''): ?><span class="hv-chip"><?= dss_ui_icon('building') ?> Tòa <?= e($buildingCode) ?></span><?php endif; ?>
                    <span class="hv-chip"><?= dss_ui_icon('house') ?> <?= count($rows) ?> căn hộ</span>
                    <span class="hv-chip"><?= dss_ui_icon('map') ?> <?= e($zoneName !== '' ? $zoneName : t('dashboard.whole_building')) ?></span>
                    <?php if ($prevCode): ?><span class="hv-chip hv-chip--muted"><?= dss_ui_icon('clock') ?> So với <?= e($prevCode) ?></span><?php elseif ($ov['missing_prev']): ?><span class="hv-chip hv-chip--warn"><?= dss_ui_icon('info') ?> Chưa có kỳ <?= e($ov['missing_prev']) ?> để so sánh</span><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="hv-report-hero__actions no-print">
            <?php if (!empty($renderAiBlocks)) { $aiEntryOnly = true; require BASE_PATH . '/resources/views/reports/_ai_analysis.php'; $aiEntryOnly = false; $aiSkipEntry = true; } ?>
            <?php if (can('reports.export') && $p): ?>
                <a class="btn hv-report-btn hv-report-btn--outline" href="<?= e($csvLink) ?>" data-no-live title="<?= e(t('report_v2.csv_title')) ?>">
                    <?= dss_ui_icon('download') ?> <?= e(t('report_v2.export_csv')) ?>
                </a>
            <?php endif; ?>
            <button class="btn hv-report-btn hv-report-btn--outline" type="button" onclick="window.print()">
                <?= dss_ui_icon('file') ?> <?= e(t('report_v2.print')) ?>
            </button>
        </div>
    </header>

    <?php if ($aiMode): ?>
        <?php require BASE_PATH . '/resources/views/reports/_ai_analysis.php'; ?>
    <?php endif; ?>

    <?php if ($p !== null && $rows !== []): ?>
        <section class="hv-report-kpis hv-ov-kpis" aria-label="<?= e(t('report_v2.kpis_aria')) ?>">
            <?php foreach ($cards as $card): ?>
                <article class="hv-report-kpi hv-report-kpi--<?= e($card['tone']) ?>">
                    <span class="hv-report-kpi__icon" aria-hidden="true"><?= dss_ui_icon($card['icon']) ?></span>
                    <div class="hv-report-kpi__body">
                        <h2><?= e($card['label']) ?> <?= hv_delta_badge($card['delta']) ?></h2>
                        <strong><?= e((string) $card['value']) ?></strong>
                        <small><?= e($card['hint']) ?></small>
                        <?= $card['spark'] ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <section class="hv-report-panel hv-report-filters no-print">
        <details class="hv-report-filter-details"<?= $aiMode ? '' : ' open' ?>>
            <summary class="hv-report-panel__head">
                <h2><?= dss_ui_icon('filter') ?> <?= e(t('report_v2.filters')) ?></h2>
                <span class="hv-report-toggle"><?= e(t('report_v2.toggle')) ?> <?= dss_ui_icon('chevron-down') ?></span>
            </summary>
        <form method="get" action="<?= e(base_url('/reports/utility')) ?>" class="hv-report-filter-form">
            <div class="form-group"><label for="period_id"><?= e(t('report_v2.f_period')) ?></label>
                <?= $select('period_id', array_column($options['periods'], 'period_code', 'id'), $f['period_id']) ?>
            </div>
            <div class="form-group"><label for="building_id"><?= e(t('report_v2.f_building')) ?></label>
                <?= $select('building_id', array_column($options['buildings'], 'code', 'id'), $f['building_id']) ?>
            </div>
            <div class="form-group"><label for="zone_id"><?= e(t('report_v2.f_zone')) ?></label>
                <?= $select('zone_id', array_column($options['zones'], 'name', 'id'), $f['zone_id'], t('dashboard.whole_building')) ?>
            </div>
            <div class="form-group"><label for="utility_type"><?= e(t('report_v2.f_utility')) ?></label>
                <?= $select('utility_type', master_labels('utility_type'), $f['utility_type'], t('lit.electricity_and_water')) ?>
            </div>
            <div class="form-group"><label for="apartment"><?= e(t('report_v2.f_apartment')) ?></label>
                <input id="apartment" name="apartment" type="search" value="<?= e($f['apartment']) ?>" placeholder="<?= e(t('report_v2.ph_apartment')) ?>" autocomplete="off">
            </div>
            <div class="hv-report-filter-actions">
                <a class="btn hv-report-btn hv-report-btn--outline" href="<?= e(base_url('/reports/utility')) ?>"><?= e(t('report_v2.reset')) ?></a>
                <button class="btn hv-report-btn hv-report-btn--primary" type="submit"><?= dss_ui_icon('search') ?> <?= e(t('report_v2.view')) ?></button>
            </div>
        </form>
        </details>
    </section>

    <?php if ($p !== null && $rows !== []):
        $movers = $ov['movers'];
        $utilLabel = ['dien' => 'Điện', 'nuoc' => 'Nước'];
        $mixLabel = ['dien' => ['Điện', 'bolt'], 'nuoc' => ['Nước', 'droplet'], 'fixed' => ['Phí cố định', 'settings']];
    ?>
    <?php if (!$show['cost']): ?>
    <section class="hv-ov-tech" aria-label="Biểu đồ tiêu thụ">
        <?php foreach ($r['utilities'] as $u): $uTrend = array_map(static fn ($pt) => ['label' => $pt['label'], 'dien' => $u === 'dien' ? $pt['dien'] : null, 'nuoc' => $u === 'nuoc' ? $pt['nuoc'] : null, 'gap' => $pt['gap'] ?? false], $ovTrend); ?>
        <article class="hv-ov-card hv-ov-trend1 hv-ov-trend1--<?= e($u) ?>">
            <h3><?= dss_ui_icon($u === 'nuoc' ? 'droplet' : 'bolt') ?> Xu hướng tiêu thụ <?= e(mb_strtolower($utilLabel[$u])) ?> <small><?= count(array_filter($ovTrend, static fn ($pt) => empty($pt['gap']))) ?> kỳ gần nhất · <?= e($units[$u]) ?></small></h3>
            <?php if (array_filter(array_column($uTrend, $u), static fn ($v) => $v !== null) === []): ?><p class="hv-ov-empty"><?= dss_ui_icon('info') ?> Chưa đủ dữ liệu.</p><?php else: ?><?= hv_trend_chart($uTrend, [$u]) ?><?php endif; ?>
        </article>
        <?php endforeach; ?>
        <article class="hv-ov-card hv-ov-top">
            <h3><?= dss_ui_icon('chart-bars') ?> Top 5 căn tiêu thụ cao</h3>
            <?php foreach ($r['utilities'] as $ui => $u): $list = $ov['top_consumers'][$u] ?? []; $mx = $list === [] ? 1 : max(1, $list[0]['cents']); ?>
            <?php if (count($r['utilities']) > 1): ?><input type="radio" name="hv-top-u" id="hv-top-<?= e($u) ?>" class="hv-ov-top__radio"<?= $ui === 0 ? ' checked' : '' ?>><?php endif; ?>
            <?php endforeach; ?>
            <?php if (count($r['utilities']) > 1): ?><div class="hv-ov-top__tabs"><?php foreach ($r['utilities'] as $u): ?><label for="hv-top-<?= e($u) ?>"><?= e($utilLabel[$u]) ?></label><?php endforeach; ?></div><?php endif; ?>
            <?php foreach ($r['utilities'] as $u): $list = $ov['top_consumers'][$u] ?? []; $mx = $list === [] ? 1 : max(1, $list[0]['cents']); ?>
            <ol class="hv-ov-top__list hv-ov-top__list--<?= e($u) ?>">
                <?php if ($list === []): ?><li class="hv-ov-empty">Chưa có dữ liệu.</li><?php endif; ?>
                <?php foreach ($list as $it): ?><li><span><?= e($it['code']) ?></span><b><?= e(format_decimal(\App\Core\Decimal::fromCents($it['cents']))) ?> <?= e($units[$u]) ?></b><i><em style="width:<?= max(3, (int) round(100 * $it['cents'] / $mx)) ?>%"></em></i></li><?php endforeach; ?>
            </ol>
            <?php endforeach; ?>
        </article>
    </section>
    <?php endif; ?>
    <section class="hv-ov-grid<?= $show['cost'] ? '' : ' hv-ov-grid--tech' ?>" aria-label="Tổng quan báo cáo">
        <?php if ($ov['cost_mix'] !== null): ?>
        <article class="hv-ov-card hv-ov-mix">
            <h3><?= dss_ui_icon('calculator') ?> Cơ cấu chi phí</h3>
            <div class="hv-ov-mix__body">
                <?= hv_donut($ov['cost_mix']['parts'], hv_money_short($ov['cost_mix']['total']), 'tổng phát sinh') ?>
                <ul class="hv-ov-legend">
                    <?php foreach ($ov['cost_mix']['parts'] as $key => $part): ?>
                    <li class="hv-ov-legend--<?= e($key) ?>">
                        <span class="hv-ov-legend__icon"><?= dss_ui_icon($mixLabel[$key][1]) ?></span>
                        <span class="hv-ov-legend__name"><?= e($mixLabel[$key][0]) ?> <small><?= e(hv_money_short($part['cents'])) ?></small></span>
                        <b><?= e(number_format($part['pct'], 1, ',', '.')) ?>%</b>
                        <i><em style="width:<?= max(2, (int) round($part['pct'])) ?>%"></em></i>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </article>
        <?php endif; ?>

        <?php if ($show['cost']): ?>
        <article class="hv-ov-card hv-ov-trend">
            <h3><?= dss_ui_icon('chart') ?> Xu hướng tiêu thụ <small><?= count(array_filter($ovTrend, static fn ($pt) => empty($pt['gap']))) ?> kỳ gần nhất</small>
                <span class="hv-ov-key"><?php foreach ($r['utilities'] as $u): ?><i class="hv-ov-key--<?= e($u) ?>"></i><?= e($utilLabel[$u] . ' (' . $units[$u] . ')') ?> <?php endforeach; ?></span>
            </h3>
            <?php if (count(array_filter($ovTrend, static fn ($pt) => $pt['dien'] !== null || $pt['nuoc'] !== null)) === 0): ?>
                <p class="hv-ov-empty"><?= dss_ui_icon('info') ?> Chưa đủ dữ liệu để vẽ xu hướng.</p>
            <?php else: ?>
                <?= hv_trend_chart($ovTrend, $r['utilities']) ?>
                <?php if (array_filter($ovTrend, static fn ($pt) => empty($pt['gap']) && array_filter($r['utilities'], static fn ($u) => $pt[$u] === null) !== [])): ?><p class="hv-ov-note">Kỳ chưa đủ dữ liệu không được vẽ điểm.</p><?php endif; ?><?php if ($ov['gaps'] !== []): ?><p class="hv-ov-note">Không có kỳ thu phí: <?= e(implode(', ', $ov['gaps'])) ?> — đường bị ngắt tại đó.</p><?php endif; ?>
            <?php endif; ?>
        </article>
        <?php endif; ?>

        <?php if ($ov['alerts'] !== null): ?>
        <article class="hv-ov-card hv-ov-alerts">
            <h3><?= dss_ui_icon('alert-triangle') ?> Cảnh báo đang mở <span class="hv-ov-count<?= $ov['alert_total'] > 0 ? ' is-hot' : '' ?>"><?= (int) $ov['alert_total'] ?></span></h3>
            <?php if ($ov['alerts'] === []): ?>
                <p class="hv-ov-ok"><?= dss_ui_icon('check') ?> Không có cảnh báo đang mở</p>
            <?php else: ?>
                <ul>
                <?php foreach ($ov['alerts'] as $al): $u = (string) ($al['utility_type'] ?? ''); $pc = $al['percent_change'] !== null ? (float) $al['percent_change'] : null; ?>
                    <li><a href="<?= e(base_url('/alerts/' . (int) $al['id'])) ?>">
                        <span class="hv-ov-ico hv-ov-ico--<?= e($u !== '' ? $u : 'both') ?>"><?= dss_ui_icon($u === 'nuoc' ? 'droplet' : ($u === 'dien' ? 'bolt' : 'alert')) ?></span>
                        <span class="hv-ov-alerts__name"><b><?= e((string) ($al['apartment_code'] ?? $al['building_code'] ?? '#' . $al['id'])) ?></b><small><?= e(config_label('alerts.utility_label', $u !== '' ? $u : 'both')) ?><?= $pc !== null && abs($pc) < 1000 ? ' · ' . e(hv_pct_text($pc)) : '' ?></small></span>
                        <span class="hv-ov-prio hv-ov-prio--<?= e((string) $al['priority']) ?>"><?= e(config_label('alerts.priority', (string) $al['priority'])) ?></span>
                    </a></li>
                <?php endforeach; ?>
                </ul>
                <?php if ($ov['alert_total'] > count($ov['alerts'])): ?><a class="hv-ov-more" href="<?= e(url_with('/alerts', ['period_id' => $f['period_id'], 'building_id' => $f['building_id'], 'status' => 'open'])) ?>">Xem tất cả <?= (int) $ov['alert_total'] ?> ›</a><?php endif; ?>
            <?php endif; ?>
        </article>
        <?php endif; ?>

        <?php if (!$aiMode): ?>
        <article class="hv-ov-card hv-ov-movers">
            <h3><?= dss_ui_icon('target') ?> Top tăng so với kỳ trước</h3>
            <?php if ($prevCode === null): ?>
                <p class="hv-ov-empty"><?= dss_ui_icon('info') ?> <?= $ov['missing_prev'] ? e('Chưa có kỳ ' . $ov['missing_prev'] . ' để so sánh.') : 'Chưa có kỳ trước để so sánh.' ?></p>
            <?php elseif ($movers === []): ?>
                <p class="hv-ov-ok"><?= dss_ui_icon('check') ?> Không căn nào tăng so với <?= e($prevCode) ?></p>
            <?php else: $maxPct = max(array_column($movers, 'pct')); ?>
                <ol>
                <?php foreach ($movers as $i => $m): ?>
                    <li><span class="hv-ov-rank"><?= $i + 1 ?></span><span class="hv-ov-ico hv-ov-ico--<?= e($m['u']) ?>"><?= dss_ui_icon($m['u'] === 'nuoc' ? 'droplet' : 'bolt') ?></span><b><?= e($m['code']) ?></b><i><em style="width:<?= max(4, (int) round(100 * $m['pct'] / $maxPct)) ?>%"></em></i><span class="hv-delta hv-delta--up">▲ <?= e(hv_pct_text($m['pct'])) ?></span></li>
                <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </article>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($aiMode): ?>
        <?php require BASE_PATH . '/resources/views/reports/_ai_comparison.php'; ?>
    <?php elseif ($canAi && $rows !== []): ?>
        <section class="hv-ai-cta no-print">
            <span class="hv-ai-cta__icon" aria-hidden="true"><?= dss_ui_icon('lightbulb') ?></span>
            <div><h3>Chưa có phân tích AI cho kỳ này</h3><p>AI sẽ tóm tắt, chỉ ra điểm nhấn và gợi ý việc nên làm từ số liệu trên.</p></div>
            <ol class="hv-ai-cta__steps" aria-hidden="true"><li><?= dss_ui_icon('chart') ?>Số liệu</li><li><?= dss_ui_icon('lightbulb') ?>AI phân tích</li><li><?= dss_ui_icon('target') ?>Khuyến nghị</li></ol>
            <button type="submit" form="hv-ai-form" class="btn hv-report-btn hv-report-btn--primary"><?= dss_ui_icon('lightbulb') ?> Phân tích AI</button>
        </section>
    <?php endif; ?>

    <section class="hv-report-panel hv-report-results" aria-labelledby="hv-report-table-title">
        <div class="hv-report-panel__head hv-report-results__head">
            <h2 id="hv-report-table-title"><?= dss_ui_icon('clipboard') ?> <?= e(t('report_v2.list')) ?> <span class="hv-report-count"><?= e(t('report_v2.n_records', ['n' => count($rows)])) ?></span></h2>
            <?php if ($rows !== []): ?>
                <div class="hv-report-toolbar no-print">
                    <label class="sr-only" for="hv-report-search"><?= e(t('report_v2.search_label')) ?></label>
                    <input id="hv-report-search" type="search" data-rpt-search placeholder="<?= e($show['names'] ? t('report_v2.search_ph_names') : t('report_v2.search_ph')) ?>" autocomplete="off">
                    <label for="hv-report-size"><?= e(t('report_v2.show')) ?></label>
                    <select id="hv-report-size" data-rpt-size><option value="10">10</option><option value="20" selected>20</option><option value="50">50</option><option value="all"><?= e(t('report_v2.all')) ?></option></select>
                    <span><?= e(t('report_v2.per_page')) ?></span>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($p === null || $rows === []): ?>
            <div class="hv-report-empty"><?= dss_ui_icon('file') ?><p><?= e(t('landing.reports.empty')) ?></p></div>
        <?php else: ?>
            <div class="hv-report-selection no-print">
                <span data-rpt-selected><?= e(t('report_v2.selected_0')) ?></span>
                <button type="button" class="btn hv-report-btn hv-report-btn--outline" data-rpt-copy disabled><?= e(t('report_v2.copy')) ?></button>
                <span data-rpt-copy-message role="status" aria-live="polite"></span>
            </div>
            <div class="table-wrap hv-report-table-wrap">
                <table class="data-table hv-report-table">
                    <thead><tr>
                        <th class="no-print hv-report-check"><input type="checkbox" data-rpt-all aria-label="<?= e(t('report_v2.check_page')) ?>"></th>
                        <th data-rpt-sort="text"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_apartment')) ?> <span aria-hidden="true">↕</span></button></th>
                        <th data-rpt-sort="text"><button type="button" class="hv-report-sort">Khu <span aria-hidden="true">↕</span></button></th>
                        <?php if ($show['names']): ?><th data-rpt-sort="text"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_owner')) ?> <span aria-hidden="true">↕</span></button></th><?php endif; ?>
                        <?php foreach ($r['utilities'] as $u): ?>
                            <th data-rpt-sort="number" class="num"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_cons', ['utility' => $u === 'nuoc' ? t('report_v2.water') : t('report_v2.elec'), 'unit' => $units[$u]])) ?> <span aria-hidden="true">↕</span></button></th>
                        <?php endforeach; ?>
                        <?php if ($prevCode !== null): ?><th data-rpt-sort="number" class="num"><button type="button" class="hv-report-sort">So với <?= e($prevCode) ?> <span aria-hidden="true">↕</span></button></th><?php endif; ?>
                        <?php if ($ov['alerts'] !== null): ?><th data-rpt-sort="text"><button type="button" class="hv-report-sort">Trạng thái <span aria-hidden="true">↕</span></button></th><?php endif; ?>
                        <?php if ($show['cost']): ?>
                            <th data-rpt-sort="number" class="num"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_elec_cost')) ?> <span aria-hidden="true">↕</span></button></th>
                            <th data-rpt-sort="number" class="num"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_water_cost')) ?> <span aria-hidden="true">↕</span></button></th>
                            <th data-rpt-sort="number" class="num"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_fixed')) ?> <span aria-hidden="true">↕</span></button></th>
                            <th data-rpt-sort="number" class="num"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_arising')) ?> <span aria-hidden="true">↕</span></button></th>
                            <th data-rpt-sort="number" class="num"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_debt')) ?> <span aria-hidden="true">↕</span></button></th>
                            <th data-rpt-sort="number" class="num"><button type="button" class="hv-report-sort"><?= e(t('report_v2.th_due')) ?> <span aria-hidden="true">↕</span></button></th>
                            <th><?= e(t('report_v2.th_bill')) ?></th>
                        <?php endif; ?>
                    </tr></thead>
                    <tbody data-rpt-body>
                    <?php foreach ($rows as $row):
                        $a = $row['apartment']; $c = $row['charge'];
                        $code = $a['building_code'] . ' / ' . $a['code'];
                        $search = $code . ' ' . ($a['zone_name'] ?? '') . ' ' . ($show['names'] ? ($row['owner'] ?? '') : '');
                    ?>
                        <tr class="rpt-row" data-rpt-row data-rpt-search-text="<?= e($search) ?>" data-rpt-code="<?= e($code) ?>">
                            <td class="no-print hv-report-check"><input type="checkbox" data-rpt-check aria-label="<?= e(t('report_v2.select_row', ['code' => $code])) ?>"></td>
                            <td class="rpt-td-apt" data-sort-value="<?= e($code) ?>"><?= e($code) ?></td>
                            <td class="rpt-td-zone" data-sort-value="<?= e($a['zone_name'] ?? '') ?>"><?= e($a['zone_name'] ?? '—') ?></td>
                            <?php if ($show['names']): ?><td class="rpt-td-owner" data-sort-value="<?= e($row['owner'] ?? '') ?>"><?= e($row['owner'] ?? '—') ?></td><?php endif; ?>
                            <?php foreach ($r['utilities'] as $u): $reading = $row['consumption'][$u]; ?>
                                <td class="num rpt-td-num" data-sort-value="<?= $reading['value'] === null ? '' : (int) $reading['value'] ?>">
                                    <?php if ($reading['value'] !== null): ?><?= e(format_decimal(\App\Core\Decimal::fromCents($reading['value']))) ?>
                                    <?php elseif ($reading['status'] === 'no_data'): ?><span class="rpt-dash">—</span>
                                    <?php else: ?><span class="rpt-insufficient"><?= e(t('lit.insufficient')) ?></span><?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <?php if ($prevCode !== null): $dl = $ov['apartment_delta'][(int) $a['id']] ?? []; $sortD = null; foreach ($r['utilities'] as $u) { if (($dl[$u] ?? null) !== null) { $sortD = $dl[$u]; break; } } ?>
                                <td class="num hv-td-delta" data-sort-value="<?= $sortD === null ? '' : e((string) $sortD) ?>"><?php $any = false; foreach ($r['utilities'] as $u): if (($dl[$u] ?? null) === null) continue; $any = true; ?><span class="hv-td-delta__item"><?= dss_ui_icon($u === 'nuoc' ? 'droplet' : 'bolt') ?><?= hv_delta_badge($dl[$u]) ?></span><?php endforeach; ?><?= $any ? '' : '<span class="rpt-dash">—</span>' ?></td>
                            <?php endif; ?>
                            <?php if ($ov['alerts'] !== null): $alP = $ov['alert_apartments'][(string) $a['code']] ?? null; ?>
                                <td data-sort-value="<?= $alP === null ? '0' : '1' ?>"><?= $alP === null ? '<span class="hv-st hv-st--ok">✓ Bình thường</span>' : '<span class="hv-st hv-st--' . ($alP === 'cao' ? 'bad' : 'warn') . '">⚠ Cần kiểm tra</span>' ?></td>
                            <?php endif; ?>
                            <?php if ($show['cost']): ?>
                                <?php
                                $costValues = $c === null ? null : [
                                    \App\Services\MoneyCalculator::fromDb($c['electricity_amount']) + \App\Services\MoneyCalculator::fromDb($c['electricity_vat_amount']),
                                    \App\Services\MoneyCalculator::fromDb($c['water_amount']),
                                    \App\Services\MoneyCalculator::fromDb($c['service_fee_amount']) + \App\Services\MoneyCalculator::fromDb($c['fire_insurance_amount']) + \App\Services\MoneyCalculator::fromDb($c['parking_fee_amount']),
                                    \App\Services\MoneyCalculator::fromDb($c['total_arising']),
                                    \App\Services\MoneyCalculator::fromDb($c['old_debt_amount']),
                                    \App\Services\MoneyCalculator::fromDb($c['total_due']),
                                ];
                                ?>
                                <?php for ($i = 0; $i < 6; $i++): ?>
                                    <td class="num rpt-td-num<?= $i === 5 ? ' rpt-td-total' : '' ?>" data-sort-value="<?= $costValues === null ? '' : $costValues[$i] ?>">
                                        <?= $costValues === null ? '<span class="rpt-dash">—</span>' : e($moneyFromCents($costValues[$i])) ?>
                                    </td>
                                <?php endfor; ?>
                                <td class="hv-report-state">
                                    <span class="badge <?= e($stateClass[$row['charge_state']] ?? 'badge--muted') ?>"><?= e(label_t('report.charge_state.' . $row['charge_state'], $states[$row['charge_state']] ?? $row['charge_state'])) ?></span>
                                    <?php if ($c !== null && can('billing.view')): ?>
                                        <a class="hv-report-detail no-print" href="<?= e(base_url('/charges/' . $c['id'])) ?>"><?= e(t('report_v2.details')) ?></a>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <?php if ($t !== null): ?>
                        <tfoot><tr class="rpt-tfoot-row">
                            <th class="no-print"></th>
                            <th colspan="<?= 2 + ($show['names'] ? 1 : 0) ?>"><?= e(t('report_v2.total_row', ['n' => count($rows)])) ?></th>
                            <?php foreach ($r['utilities'] as $u): ?>
                                <th class="num rpt-tfoot-num"><?= e(format_decimal(\App\Core\Decimal::fromCents($t['consumption'][$u]))) ?> <?= e($units[$u]) ?>
                                    <?php if ($t['incomplete'][$u] > 0): ?><small><?= e(t('report_v2.n_incomplete', ['n' => (int) $t['incomplete'][$u]])) ?></small><?php endif; ?>
                                </th>
                            <?php endforeach; ?>
                            <?php if ($prevCode !== null): ?><th class="num rpt-tfoot-num hv-td-delta"><?php foreach ($r['utilities'] as $u) echo ($ov['delta'][$u] ?? null) === null ? '' : '<span class="hv-td-delta__item">' . dss_ui_icon($u === 'nuoc' ? 'droplet' : 'bolt') . hv_delta_badge($ov['delta'][$u]) . '</span>'; ?></th><?php endif; ?>
                            <?php if ($ov['alerts'] !== null): ?><th><?= count($ov['alert_apartments']) ?> căn cần kiểm tra</th><?php endif; ?>
                            <?php if ($show['cost']): ?>
                                <th class="num rpt-tfoot-num"><?= e($moneyFromCents($t['electricity_cost'])) ?></th>
                                <th class="num rpt-tfoot-num"><?= e($moneyFromCents($t['water_cost'])) ?></th>
                                <th class="num rpt-tfoot-num"><?= e($moneyFromCents($t['fixed_fee'])) ?></th>
                                <th class="num rpt-tfoot-num"><?= e($moneyFromCents($t['total_arising'])) ?></th>
                                <th colspan="3" class="hv-report-total-note"><?= e(t('report_v2.total_note', ['official' => (int) $t['official'], 'excluded' => (int) $t['excluded']])) ?></th>
                            <?php endif; ?>
                        </tr></tfoot>
                    <?php endif; ?>
                </table>
            </div>
            <footer class="hv-report-footer no-print">
                <span data-rpt-counter><?= e(t('report_v2.counter', ['to' => min(20, count($rows)), 'n' => count($rows)])) ?></span>
                <div class="hv-report-pager">
                    <button type="button" data-rpt-prev aria-label="<?= e(t('report_v2.prev')) ?>">‹</button>
                    <span data-rpt-pages></span>
                    <button type="button" data-rpt-next aria-label="<?= e(t('report_v2.next')) ?>">›</button>
                    <label for="hv-rpt-jump"><?= e(t('report_v2.jump')) ?></label>
                    <input id="hv-rpt-jump" data-rpt-jump type="number" min="1" value="1">
                    <button type="button" data-rpt-go><?= e(t('report_v2.go')) ?></button>
                </div>
            </footer>
        <?php endif; ?>
    </section>
</div>
<script src="<?= e(asset('js/hybrid-v2-reports.js')) ?>"></script>
