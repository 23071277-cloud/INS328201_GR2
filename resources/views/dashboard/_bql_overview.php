<?php
/**
 * Dashboard BQL - phần tổng quan dạng sơ đồ (chỉ trình bày; mọi số lấy từ DashboardService::build, không tính KPI mới).
 * Biến dùng từ decision.php: $d $f $period $options $units $selectedUtility $targetCounts $trackedTargets $selectedAlertCount
 * $selectedAlerts $pendingDecisions $recommendationActions $pendingReview $targetsOverLimit $alertScopeLink $targetScopeLink
 */
require_once BASE_PATH . '/resources/views/reports/_overview_helpers.php';

$ovUtils = $selectedUtility === '' ? ['dien', 'nuoc'] : [$selectedUtility];
$ovUnit = static fn (string $u): string => (string) ($units[$u] ?? ($u === 'dien' ? 'kWh' : 'm³'));
$ovMonthIdx = static fn (string $code): ?int => preg_match('~^(\d{2})/(\d{4})$~', $code, $m) ? (int) $m[2] * 12 + (int) $m[1] - 1 : null;
$ovMonthLabel = static fn (int $i): string => sprintf('%02d/%04d', $i % 12 + 1, intdiv($i, 12));
$ovCents = static fn ($v): ?int => $v === null || !is_numeric($v) ? null : (int) round((float) $v * 100);

// Xu hướng: chỉ các tháng có số liệu thật; chèn điểm "chưa có kỳ" cho tháng bị thiếu ở giữa (không nối thẳng).
$ovMonths = [];
foreach (['dien', 'nuoc'] as $u) {
    foreach (($d['trend'][$u] ?? []) as $month => $value) {
        if ($value !== null && is_numeric($value) && $ovMonthIdx((string) $month) !== null) {
            $ovMonths[$ovMonthIdx((string) $month)] = (string) $month;
        }
    }
}
ksort($ovMonths);
$ovTrend = [];
$ovGaps = [];
$prevIdx = null;
foreach ($ovMonths as $idx => $month) {
    if ($prevIdx !== null && $idx - $prevIdx > 1) {
        $a = $prevIdx + 1; $b = $idx - 1;
        $label = $a === $b ? $ovMonthLabel($a) : (intdiv($a, 12) === intdiv($b, 12) ? sprintf('%02d', $a % 12 + 1) . '–' . $ovMonthLabel($b) : $ovMonthLabel($a) . '–' . $ovMonthLabel($b));
        $ovTrend[] = ['label' => $label, 'dien' => null, 'nuoc' => null, 'gap' => true];
        $ovGaps[] = $label;
    }
    $ovTrend[] = ['label' => $month, 'dien' => $ovCents($d['trend']['dien'][$month] ?? null), 'nuoc' => $ovCents($d['trend']['nuoc'][$month] ?? null), 'gap' => false];
    $prevIdx = $idx;
}

// So với kỳ trước: CHỈ khi kỳ trước là tháng liền kề.
$ovCurIdx = $period ? $ovMonthIdx((string) $period['period_code']) : null;
$ovDelta = static function (?array $dto) use ($ovMonthIdx, $ovCurIdx): ?float {
    if ($dto === null || $ovCurIdx === null || !is_numeric($dto['current_value'] ?? null) || !is_numeric($dto['previous_value'] ?? null) || (float) $dto['previous_value'] <= 0) return null;
    if ($ovMonthIdx((string) ($dto['previous_period_code'] ?? '')) !== $ovCurIdx - 1) return null;
    return round(100 * ((float) $dto['current_value'] - (float) $dto['previous_value']) / (float) $dto['previous_value'], 1);
};
$ovMissingPrev = $ovCurIdx !== null && !isset($ovMonths[$ovCurIdx - 1]) ? $ovMonthLabel($ovCurIdx - 1) : null;

// Phạm vi
$ovBuilding = $f['building_id'] !== '' ? (string) (array_column($options['buildings'], 'code', 'id')[(int) $f['building_id']] ?? '') : '';
$ovZone = $f['zone_id'] !== '' ? (string) (array_column($options['zones'], 'name', 'id')[(int) $f['zone_id']] ?? '') : '';
$ovHigh = (int) ($d['alerts']['high'] ?? 0);
$ovOpen = $selectedAlertCount;
$ovStatus = $ovOpen === null ? null : ($ovHigh > 0 ? ['Cần chú ý', 'bad'] : ($ovOpen > 0 ? ['Theo dõi', 'warn'] : ['Ổn định', 'ok']));
$ovCost = $d['cost'] ?? null;
$ovCostCents = $ovCost === null ? null : ['dien' => $ovCents($ovCost['electricity_cost']) ?? 0, 'nuoc' => $ovCents($ovCost['water_cost']) ?? 0, 'fixed' => $ovCents($ovCost['fixed_fee']) ?? 0];
$ovUtilLabel = ['dien' => 'Điện', 'nuoc' => 'Nước'];
$ovToggle = ['' => ['Điện + Nước', 'bolt'], 'dien' => ['Điện', 'bolt'], 'nuoc' => ['Nước', 'droplet']];
?>
<section class="dv-head" aria-label="Phạm vi đang xem">
    <span class="dv-chip"><?= dss_ui_icon('calendar') ?> Kỳ <?= e((string) $period['period_code']) ?></span>
    <?php if ($ovMissingPrev !== null): ?><span class="dv-chip dv-chip--warn"><?= dss_ui_icon('info') ?> Chưa có kỳ <?= e($ovMissingPrev) ?> để so sánh</span><?php endif; ?>
    <nav class="dv-toggle no-print" aria-label="Chọn tiện ích">
        <?php foreach ($ovToggle as $key => [$label, $icon]): ?>
            <a href="<?= e(url_with('/dashboard', array_merge($f, ['utility_type' => $key]))) ?>" class="<?= $selectedUtility === $key ? 'is-on' : '' ?>"<?= $selectedUtility === $key ? ' aria-current="true"' : '' ?>><?= dss_ui_icon($icon) ?> <?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
</section>

<section class="dv-kpis" aria-label="Chỉ số chính">
    <article class="dv-card dv-scope">
        <span class="dv-scope__art" aria-hidden="true"><?= dss_ui_icon('building') ?></span>
        <div>
            <h2><?= e($ovBuilding !== '' ? 'Tòa ' . $ovBuilding : t('dash_decision.all_buildings')) ?></h2>
            <p><?= dss_ui_icon('map') ?> <?= e($ovZone !== '' ? $ovZone : t('dashboard.whole_building')) ?><?php if ($ovCost !== null): ?> · <?= (int) $ovCost['charges'] ?> hóa đơn<?php endif; ?></p>
            <?php if ($ovStatus !== null): ?><span class="dv-status dv-status--<?= e($ovStatus[1]) ?>"><?= dss_ui_icon($ovStatus[1] === 'ok' ? 'check' : 'alert-triangle') ?> <?= e($ovStatus[0]) ?></span><?php endif; ?>
        </div>
    </article>
    <?php foreach ($ovUtils as $u): $dto = $d['consumption'][$u] ?? null; $cur = is_numeric($dto['current_value'] ?? null) ? (float) $dto['current_value'] : null; ?>
    <article class="dv-card dv-kpi dv-kpi--<?= e($u) ?>">
        <header><span class="dv-ico dv-ico--<?= e($u) ?>"><?= dss_ui_icon($u === 'nuoc' ? 'droplet' : 'bolt') ?></span><h3><?= e($ovUtilLabel[$u]) ?></h3><?= hv_delta_badge($ovDelta($dto)) ?></header>
        <strong<?= $cur === null ? ' class="is-na"' : '' ?>><?= $cur === null ? e(t('dash_decision.insufficient')) : e(format_decimal((string) $cur)) . ' <small>' . e($ovUnit($u)) . '</small>' ?></strong>
        <?= hv_sparkline(array_column(array_filter($ovTrend, static fn ($p) => !$p['gap']), $u), $u === 'nuoc' ? 'teal' : 'blue') ?>
    </article>
    <?php endforeach; ?>
    <?php if ($ovCost !== null && $ovCostCents !== null): ?>
    <article class="dv-card dv-kpi dv-kpi--cost">
        <header><span class="dv-ico dv-ico--cost"><?= dss_ui_icon('calculator') ?></span><h3>Chi phí điện + nước</h3></header>
        <strong title="<?= e(money_vnd((string) ((float) $ovCost['electricity_cost'] + (float) $ovCost['water_cost']))) ?>"><?= e(hv_money_short($ovCostCents['dien'] + $ovCostCents['nuoc'])) ?></strong>
        <small><?= empty($ovCost['official']) ? 'Chưa chốt kỳ' : 'Chính thức' ?> · <?= (int) $ovCost['confirmed'] ?>/<?= (int) $ovCost['charges'] ?> hóa đơn</small>
    </article>
    <article class="dv-card dv-kpi dv-kpi--total">
        <header><span class="dv-ico dv-ico--total"><?= dss_ui_icon('receipt') ?></span><h3>Tổng phát sinh</h3></header>
        <strong title="<?= e(money_vnd((string) $ovCost['total_arising'])) ?>"><?= e(hv_money_short((int) round((float) $ovCost['total_arising'] * 100))) ?></strong>
        <small>Gồm <?= e(hv_money_short($ovCostCents['fixed'])) ?> phí cố định</small>
    </article>
    <?php endif; ?>
</section>

<section class="dv-grid dv-grid--3" aria-label="Biểu đồ tổng quan">
    <article class="dv-card dv-trend">
        <h3><?= dss_ui_icon('chart') ?> Xu hướng tiêu thụ <span class="hv-ov-key"><?php foreach ($ovUtils as $u): ?><i class="hv-ov-key--<?= e($u) ?>"></i><?= e($ovUtilLabel[$u] . ' (' . $ovUnit($u) . ')') ?> <?php endforeach; ?></span></h3>
        <?php if (array_filter($ovTrend, static fn ($p) => !$p['gap']) === []): ?>
            <p class="dv-empty"><?= dss_ui_icon('info') ?> <?= e(t('dash_decision.no_data_dot')) ?></p>
        <?php else: ?>
            <?= hv_trend_chart($ovTrend, $ovUtils) ?>
            <?php if ($ovGaps !== []): ?><p class="dv-note">Không có kỳ: <?= e(implode(', ', $ovGaps)) ?> — đường bị ngắt tại đó.</p><?php endif; ?>
        <?php endif; ?>
    </article>

    <?php if ($ovCostCents !== null && array_sum($ovCostCents) > 0): $sum = array_sum($ovCostCents); $parts = array_map(static fn ($v) => ['cents' => $v, 'pct' => round(100 * $v / $sum, 1)], $ovCostCents); $mixLabel = ['dien' => ['Điện', 'bolt'], 'nuoc' => ['Nước', 'droplet'], 'fixed' => ['Phí cố định', 'settings']]; ?>
    <article class="dv-card dv-mix">
        <h3><?= dss_ui_icon('calculator') ?> Cơ cấu chi phí</h3>
        <div class="hv-ov-mix__body">
            <?= hv_donut($parts, hv_money_short((int) round((float) $ovCost['total_arising'] * 100)), 'tổng phát sinh') ?>
            <ul class="hv-ov-legend">
                <?php foreach ($parts as $key => $part): ?>
                <li class="hv-ov-legend--<?= e($key) ?>"><span class="hv-ov-legend__icon"><?= dss_ui_icon($mixLabel[$key][1]) ?></span><span class="hv-ov-legend__name"><?= e($mixLabel[$key][0]) ?> <small><?= e(hv_money_short($part['cents'])) ?></small></span><b><?= e(number_format($part['pct'], 1, ',', '.')) ?>%</b><i><em style="width:<?= max(2, (int) round($part['pct'])) ?>%"></em></i></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </article>
    <?php endif; ?>

    <?php if (isset($d['alerts'])): ?>
    <article class="dv-card dv-alerts hv-ov-alerts">
        <h3><?= dss_ui_icon('alert-triangle') ?> Cảnh báo ưu tiên <span class="hv-ov-count<?= ($ovOpen ?? 0) > 0 ? ' is-hot' : '' ?>"><?= (int) $ovOpen ?></span><?php if ($alertScopeLink !== null): ?><a class="dv-more" href="<?= e($alertScopeLink) ?>" aria-label="Xem tất cả cảnh báo">›</a><?php endif; ?></h3>
        <?php if ($selectedAlerts === []): ?>
            <p class="hv-ov-ok"><?= dss_ui_icon('check') ?> Không có cảnh báo đang mở</p>
        <?php else: ?>
            <ul>
            <?php foreach (array_slice($selectedAlerts, 0, 4) as $al): $u = (string) ($al['utility_type'] ?? ''); $pc = is_numeric($al['percent_change'] ?? null) ? (float) $al['percent_change'] : null; ?>
                <li><a href="<?= e(base_url('/alerts/' . (int) $al['id'])) ?>">
                    <span class="hv-ov-ico hv-ov-ico--<?= e($u !== '' ? $u : 'both') ?>"><?= dss_ui_icon($u === 'nuoc' ? 'droplet' : ($u === 'dien' ? 'bolt' : 'alert')) ?></span>
                    <span class="hv-ov-alerts__name"><b><?= e((string) ($al['apartment_code'] ?? $al['building_code'] ?? '#' . $al['id'])) ?></b><small><?= e(config_label('alerts.utility_label', $u !== '' ? $u : 'both')) ?><?= $pc !== null && abs($pc) < 1000 ? ' · ' . e(hv_pct_text($pc)) : ($pc !== null ? ' · tăng rất mạnh' : '') ?></small></span>
                    <span class="hv-ov-prio hv-ov-prio--<?= e((string) $al['priority']) ?>"><?= e(config_label('alerts.priority', (string) $al['priority'])) ?></span>
                </a></li>
            <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
    <?php endif; ?>
</section>

<section class="dv-grid dv-grid--row3" aria-label="Mục tiêu và vận hành">
    <article class="dv-card dv-targets">
        <h3><?= dss_ui_icon('target') ?> Mức tiêu thụ so với mức chuẩn</h3>
        <?php foreach ($ovUtils as $u): $dto = $d['consumption'][$u] ?? null; $ok = $dto !== null && is_numeric($dto['current_value'] ?? null) && is_numeric($dto['baseline_value'] ?? null) && (float) $dto['baseline_value'] > 0; ?>
        <div class="dv-bar dv-bar--<?= e($u) ?>">
            <span class="dv-ico dv-ico--<?= e($u) ?>"><?= dss_ui_icon($u === 'nuoc' ? 'droplet' : 'bolt') ?></span>
            <div>
                <p><b><?= e($ovUtilLabel[$u]) ?></b><span><?= $ok ? e(format_decimal((string) $dto['current_value']) . ' / ' . format_decimal((string) round((float) $dto['baseline_value'], 2)) . ' ' . $ovUnit($u)) : 'Chưa có mức chuẩn' ?></span></p>
                <i><em style="width:<?= $ok ? min(100, max(3, (int) round(100 * (float) $dto['current_value'] / max((float) $dto['current_value'], (float) $dto['baseline_value'])))) : 0 ?>%"></em><?php if ($ok): ?><s style="left:<?= min(100, (int) round(100 * (float) $dto['baseline_value'] / max((float) $dto['current_value'], (float) $dto['baseline_value']))) ?>%" title="Mức chuẩn"></s><?php endif; ?></i>
            </div>
            <?= $ok && is_numeric($dto['percentage_change'] ?? null) ? hv_delta_badge((float) round((float) $dto['percentage_change'], 1)) : '' ?>
        </div>
        <?php endforeach; ?>
        <p class="dv-note">Vạch dọc = mức chuẩn (baseline). Đỏ là vượt mức chuẩn, xanh là thấp hơn.</p>
    </article>

    <article class="dv-card dv-gauge">
        <h3><?= dss_ui_icon('check') ?> Hiệu quả sử dụng</h3>
        <?php $met = (int) $targetCounts['dat']; $tot = (int) $trackedTargets; $ratio = $tot > 0 ? $met / $tot : 0; $arc = 157.08; ?>
        <svg viewBox="0 0 120 70" class="dv-gauge__svg" role="img" aria-label="<?= e($tot > 0 ? "$met trên $tot mục tiêu đạt" : 'Chưa có mục tiêu') ?>">
            <path d="M10 62 A50 50 0 0 1 110 62" class="dv-gauge__bg"/>
            <?php if ($met > 0): ?><path d="M10 62 A50 50 0 0 1 110 62" class="dv-gauge__fg<?= $tot > 0 && $ratio < .5 ? ' is-low' : '' ?>" stroke-dasharray="<?= round($arc * $ratio, 2) ?> <?= $arc ?>"/><?php endif; ?>
        </svg>
        <strong><?= $tot > 0 ? $met . ' / ' . $tot : '—' ?></strong>
        <small><?= $tot > 0 ? 'Mục tiêu đạt' : 'Chưa có mục tiêu được theo dõi' ?></small>
        <?php if ($targetScopeLink !== null): ?><a class="dv-link" href="<?= e($targetScopeLink) ?>">Xem mục tiêu ›</a><?php endif; ?>
    </article>

    <article class="dv-card dv-ops">
        <h3><?= dss_ui_icon('clipboard') ?> Thông tin vận hành</h3>
        <ul>
            <li><span class="dv-ops__ico dv-ops__ico--red"><?= dss_ui_icon('alert') ?></span><b><?= $ovOpen === null ? '—' : (int) $ovOpen ?></b><small>Cảnh báo mở</small></li>
            <li><span class="dv-ops__ico dv-ops__ico--amber"><?= dss_ui_icon('calculator') ?></span><b title="<?= $ovCost !== null ? e(money_vnd((string) $ovCost['total_due'])) : '' ?>"><?= $ovCost !== null ? e(hv_money_short((int) round((float) $ovCost['total_due'] * 100))) : '—' ?></b><small>Tổng phải thu</small></li>
            <li><span class="dv-ops__ico dv-ops__ico--blue"><?= dss_ui_icon('lightbulb') ?></span><b><?= isset($d['recommendations']) ? (int) $d['recommendations']['total'] : '—' ?></b><small>Khuyến nghị</small></li>
        </ul>
    </article>
</section>

<?php
$ovSteps = [
    ['Chờ xem xét', 'search', $pendingReview, $alertScopeLink],
    ['Cần kiểm tra lại', 'edit', isset($d['alerts']['recheck']) ? (int) $d['alerts']['recheck'] : null, $alertScopeLink],
    ['Đề xuất chờ quyết định', 'lightbulb', $pendingDecisions['available'] ? (int) $pendingDecisions['total'] : null, $alertScopeLink],
    ['Hành động quá hạn', 'clock', $recommendationActions['available'] ? (int) $recommendationActions['overdue'] : null, $alertScopeLink],
    ['Mục tiêu vượt giới hạn', 'target', $targetsOverLimit, $targetScopeLink],
];
?>
<section class="dv-card dv-flow" aria-label="Quy trình xử lý">
    <h3><?= dss_ui_icon('settings') ?> Quy trình xử lý</h3>
    <ol>
        <?php foreach ($ovSteps as $i => [$label, $icon, $count, $href]): $state = $count === null ? 'na' : ($count > 0 ? 'todo' : 'done'); ?>
        <li class="dv-step dv-step--<?= $state ?>">
            <?php if ($href !== null): ?><a href="<?= e($href) ?>"><?php else: ?><span><?php endif; ?>
                <span class="dv-step__ico"><?= dss_ui_icon($icon) ?></span>
                <span class="dv-step__txt"><b><?= $count === null ? '—' : (int) $count ?></b><small><?= e($label) ?></small></span>
                <span class="dv-step__state" aria-hidden="true"><?= $state === 'done' ? dss_ui_icon('check') : ($state === 'todo' ? '!' : '') ?></span>
            <?php if ($href !== null): ?></a><?php else: ?></span><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ol>
</section>
