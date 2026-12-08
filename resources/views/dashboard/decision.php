
<?php require_once BASE_PATH . '/resources/views/partials/ui_icon.php'; ?>
<?php
/** @var array $d DashboardService::build @var array $options */
$f = $d['filters'];
$period = $d['period'];
$units = config('pricing.utility_unit');
$utilityWords = config_labels('alerts.utility_word');
$unknown = label_t('alerts.unknown_label', (string) config('alerts.unknown_label', 'Khong xac dinh'));
$utilityText = static fn (?string $key): string => $key === null || $key === ''
    ? t('dash_decision.both_utilities')
    : (string) ($utilityWords[$key] ?? $unknown);
$select = static function (string $name, array $items, string $current, string $all = ''): string {
    $html = '<select id="' . e($name) . '" name="' . e($name) . '">' . ($all !== '' ? '<option value="">' . e($all) . '</option>' : '');
    foreach ($items as $value => $label) {
        $html .= '<option value="' . e((string) $value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html . '</select>';
};
$percentage = static fn (?string $value, ?string $previous): string => $previous === null ? '&mdash;' : e(pct_text($value));
$role = auth_user()['role'] ?? '';
$selectedUtility = $f['utility_type'];
$selectedConsumption = $d['consumption'][$selectedUtility] ?? null;
$periodStatusLabel = static fn ($status): string => match ((string) $status) {
    'mo' => t('dash_decision.st_open'),
    'da_khoa' => t('dash_decision.st_locked'),
    'mo_lai' => t('dash_decision.st_reopened'),
    default => t('dash_decision.st_unknown'),
};
$periodTimingLabel = static function (array $p): string {
    $today = date('Y-m-d');
    return $p['start_date'] > $today ? t('dash_decision.timing_future') : ($p['end_date'] >= $today ? t('dash_decision.timing_ongoing') : t('dash_decision.timing_ended'));
};
$periodOptions = [];
foreach ($options['periods'] as $optionPeriod) {
    $periodOptions[(int) $optionPeriod['id']] = $optionPeriod['period_code'] . ' · ' . $periodTimingLabel($optionPeriod) . ' · ' . $periodStatusLabel($optionPeriod['status'] ?? null);
}
$selectedTargets = [];
foreach (($d['targets']['rows'] ?? []) as $targetRow) {
    if ($selectedUtility === '' || ($targetRow['utility_type'] ?? '') === $selectedUtility) $selectedTargets[] = $targetRow;
}
$targetCounts = ['dat' => 0, 'khong_dat' => 0, 'chua_du_du_lieu' => 0];
foreach ($selectedTargets as $targetRow) {
    $targetStatus = $targetRow['tracking']['target_status'] ?? 'chua_du_du_lieu';
    if (isset($targetCounts[$targetStatus])) $targetCounts[$targetStatus]++;
}
$trackedTargets = $targetCounts['dat'] + $targetCounts['khong_dat'];
$selectedAlertCount = isset($d['alerts']) ? (int) $d['alerts']['filtered_total'] : null;
$selectedAlerts = $d['alerts']['top'] ?? [];
$pendingDecisions=$d['pending_decisions']??['available'=>false,'total'=>null,'rows'=>[]];
$recommendationActions=$d['recommendation_actions']??['available'=>false,'total'=>null,'overdue'=>null,'rows'=>[]];
$selectedRecommendations = $d['recommendations']['recent'] ?? [];
$pendingReview = isset($d['alerts']) && $d['alerts']['pending_review'] !== null ? (int) $d['alerts']['pending_review'] : null;
$targetsOverLimit = isset($d['targets']) && $selectedTargets !== [] ? $targetCounts['khong_dat'] : null;
$alertScopeLink = can('alerts.view') ? url_with('/alerts', [
    'period_id' => $f['period_id'], 'building_id' => $f['building_id'], 'zone_id' => $f['zone_id'],
    'utility_type' => $selectedUtility,
]) : null;
$targetScopeLink = can('targets.view') ? url_with('/targets/tracking', [
    'period_id' => $f['period_id'], 'utility_type' => $selectedUtility,
]) : null;
$decisionScopeLink = $alertScopeLink;
$actionScopeLink = $alertScopeLink;
$issueCounts = \App\Services\IssueCounterService::forCurrentUser();
$actionProgressAvailable = \App\Services\IssueCounterService::available();
$workItems = [];
if (($issueCounts['periods'] ?? 0) > 0) {
    if (can('meter_readings.approve')) $workItems[] = [t('dashboard.todo.approve_readings', ['n' => $issueCounts['periods']]), (int) $issueCounts['periods'], '/periods', 'Cho xu ly'];
    elseif (can('meter_readings.create')) $workItems[] = [t('dashboard.todo.enter_readings', ['n' => $issueCounts['periods']]), (int) $issueCounts['periods'], '/periods', 'Cho xu ly'];
}
if (($issueCounts['billing'] ?? 0) > 0 && can('billing.confirm')) $workItems[] = [t('dashboard.todo.confirm_bills', ['n' => $issueCounts['billing']]), (int) $issueCounts['billing'], '/periods', 'Cho xu ly'];
if (($issueCounts['alerts'] ?? 0) > 0) {
    if (can('alerts.review')) $workItems[] = [t('dashboard.todo.review_alerts', ['n' => $issueCounts['alerts']]), (int) $issueCounts['alerts'], '/alerts', 'Can xem xet'];
    elseif (can('alerts.update_verification')) $workItems[] = [t('dashboard.todo.assigned_cases', ['n' => $issueCounts['alerts']]), (int) $issueCounts['alerts'], '/alerts', 'Dang xu ly'];
}
if (($issueCounts['emails'] ?? 0) > 0 && can('email_notifications.send')) $workItems[] = [t('dashboard.todo.failed_emails', ['n' => $issueCounts['emails']]), (int) $issueCounts['emails'], '/email-notifications', 'Can xu ly'];
/**
 * UI-only combined trend: kWh and m³ are converted independently to an index.
 * If every selected utility has a valid baseline for the selected period, index 100
 * = that utility's baseline in the selected period. Otherwise index 100 = its
 * first nonzero measured period. Never add kWh and m³ or invent missing months.
 */
$hybridCombinedChart = static function (array $trend, array $consumption, array $displayUtilities, array $units): array {
    /*
     * Presentation only:
     * - Retain only periods with a real numeric reading for at least one selected utility.
     * - Never invent values for missing months.
     * - Plot electricity and water as separate indexes because kWh and m³ differ.
     * - Shade under each continuous line using SVG gradients.
     */
    $validBaselines = true;
    foreach ($displayUtilities as $utility) {
        $baseline = $consumption[$utility]['baseline_value'] ?? null;
        if (!is_numeric($baseline) || (float) $baseline <= 0) {
            $validBaselines = false;
        }
    }
    $comparisonMode = $validBaselines ? 'baseline' : 'first_period';

    // Union of actual data periods across visible utilities, not placeholder months.
    $availableMonths = [];
    foreach ($displayUtilities as $utility) {
        foreach (($trend[$utility] ?? []) as $month => $value) {
            if ($value !== null && is_numeric($value) && is_finite((float) $value)) {
                $availableMonths[(string) $month] = true;
            }
        }
    }
    $months = array_keys($availableMonths);
    // Keep the chronological timeline even if two utilities have different coverage.
    usort($months, static function (string $a, string $b): int {
        if (preg_match('/^(\d{2})\/(\d{4})$/', $a, $am)
            && preg_match('/^(\d{2})\/(\d{4})$/', $b, $bm)) {
            return ((int) $am[2] * 12 + (int) $am[1])
                <=> ((int) $bm[2] * 12 + (int) $bm[1]);
        }
        return 0;
    });
    if ($months === []) {
        return ['svg' => null, 'mode' => $comparisonMode];
    }

    $series = [];
    $allIndexValues = [];
    foreach ($displayUtilities as $utility) {
        $raw = $trend[$utility] ?? [];
        $reference = null;
        if ($comparisonMode === 'baseline') {
            $reference = (float) $consumption[$utility]['baseline_value'];
        } else {
            foreach ($months as $month) {
                $value = $raw[$month] ?? null;
                if ($value !== null && is_numeric($value) && (float) $value > 0) {
                    $reference = (float) $value;
                    break;
                }
            }
        }

        $series[$utility] = [];
        foreach ($months as $month) {
            $value = $raw[$month] ?? null;
            $actual = $value !== null && is_numeric($value) && is_finite((float) $value)
                ? (float) $value : null;
            $index = $actual !== null && $reference !== null && $reference > 0
                ? 100.0 * $actual / $reference : null;
            $series[$utility][] = ['month' => $month, 'actual' => $actual, 'index' => $index];
            if ($index !== null) $allIndexValues[] = $index;
        }
    }
    if ($allIndexValues === []) {
        return ['svg' => null, 'mode' => $comparisonMode];
    }

    $w = 650; $h = 240; $left = 46; $right = 20; $top = 18; $bottom = 39;
    $plotW = $w - $left - $right;
    $plotH = $h - $top - $bottom;
    $plotBottom = $top + $plotH;
    $rangeMin = min(100.0, min($allIndexValues));
    $rangeMax = max(100.0, max($allIndexValues));
    $padding = max(8.0, ($rangeMax - $rangeMin) * .18);
    $minY = max(0.0, floor(($rangeMin - $padding) / 10) * 10);
    $maxY = ceil(($rangeMax + $padding) / 10) * 10;
    if ($maxY <= $minY) $maxY = $minY + 20;
    $x = static fn (int $i): float => $left + $plotW * (count($months) <= 1 ? .5 : $i / (count($months) - 1));
    $y = static fn (float $value): float => $top + $plotH * ($maxY - $value) / ($maxY - $minY);

    $out = '<svg class="hv-combined-svg" viewBox="0 0 ' . $w . ' ' . $h . '" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . e(t('dash_decision.svg_aria', ['ref' => $comparisonMode === 'baseline' ? t('dash_decision.svg_ref_baseline') : t('dash_decision.svg_ref_first')])) . '">';
    $out .= '<title>' . e(t('dash_decision.svg_title')) . '</title>';
    $out .= '<defs>'
        . '<linearGradient id="hv-fill-dien" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#2B74B8" stop-opacity=".26"/><stop offset="100%" stop-color="#2B74B8" stop-opacity=".025"/></linearGradient>'
        . '<linearGradient id="hv-fill-nuoc" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#43A69C" stop-opacity=".24"/><stop offset="100%" stop-color="#43A69C" stop-opacity=".02"/></linearGradient>'
        . '<clipPath id="hv-combined-plot-clip"><rect x="' . $left . '" y="' . $top . '" width="' . $plotW . '" height="' . $plotH . '"/></clipPath>'
        . '</defs>';

    for ($i = 0; $i <= 4; $i++) {
        $tick = $minY + ($maxY - $minY) * $i / 4;
        $yy = round($y($tick), 2);
        $out .= '<line x1="' . $left . '" x2="' . ($w - $right) . '" y1="' . $yy . '" y2="' . $yy . '" stroke="#E7EDF5"/>';
        $out .= '<text x="' . ($left - 10) . '" y="' . ($yy + 3) . '" text-anchor="end" font-size="10" fill="#8497AE">' . e((string) round($tick)) . '</text>';
    }

    
    $areaPaths = [];
    $linePaths = [];
    $markers = [];
    foreach ($displayUtilities as $utility) {
        $color = $utility === 'nuoc' ? '#43A69C' : '#2B74B8';
        $gradientId = $utility === 'nuoc' ? 'hv-fill-nuoc' : 'hv-fill-dien';
        $segments = [];
        $part = [];

        foreach ($series[$utility] as $i => $row) {
            if ($row['index'] === null) {
                if ($part !== []) $segments[] = $part;
                $part = [];
                continue; // Gap: do not interpolate missing values.
            }

            $px = round($x($i), 2);
            $py = round($y($row['index']), 2);
            $part[] = [$px, $py];

            $label = t('dash_decision.point_label', [
                'utility' => $utility === 'nuoc' ? t('dash_decision.water') : t('dash_decision.elec'), 'month' => $row['month'],
                'value' => format_decimal((string) $row['actual']), 'unit' => $units[$utility] ?? '', 'pct' => round($row['index'], 1),
            ]);
            $markers[] = '<circle cx="' . $px . '" cy="' . $py . '" r="4" fill="#FFF" stroke="' . $color
                . '" stroke-width="2.4"><title>' . e($label) . '</title></circle>';
        }
        if ($part !== []) $segments[] = $part;

        foreach ($segments as $segment) {
            if (count($segment) < 2) continue;
            $line = implode(' ', array_map(
                static fn ($point, $i) => ($i === 0 ? 'M' : 'L') . $point[0] . ' ' . $point[1],
                $segment,
                array_keys($segment)
            ));
            $first = $segment[0];
            $last = $segment[count($segment) - 1];
            $area = $line . ' L' . $last[0] . ' ' . $plotBottom
                . ' L' . $first[0] . ' ' . $plotBottom . ' Z';
            $areaPaths[] = '<path class="hv-chart-area" d="' . e($area) . '" fill="url(#' . $gradientId . ')"/>';
            $linePaths[] = '<path d="' . e($line) . '" fill="none" stroke="' . $color
                . '" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>';
        }
    }

    // Areas behind the data lines; reference remains a distinct dashed line.
    $out .= '<g clip-path="url(#hv-combined-plot-clip)">' . implode('', $areaPaths) . '</g>';
    $referenceY = round($y(100), 2);
    $out .= '<line class="hv-reference-line" x1="' . $left . '" x2="' . ($w - $right)
        . '" y1="' . $referenceY . '" y2="' . $referenceY
        . '" stroke="#B7C5D6" stroke-width="1.8" stroke-dasharray="5 6"/>';
    $out .= '<g clip-path="url(#hv-combined-plot-clip)">' . implode('', $linePaths) . implode('', $markers) . '</g>';

    foreach ($months as $i => $month) {
        $xx = round($x($i), 2);
        $label = preg_match('/^(\d{2})\/(\d{4})$/', (string) $month, $m) ? t('dash_decision.month_short', ['m' => $m[1]]) : (string) $month;
        $out .= '<text x="' . $xx . '" y="' . ($h - 13)
            . '" text-anchor="middle" fill="#8092AA" font-size="10">' . e($label) . '</text>';
    }
    $out .= '</svg>';
    return ['svg' => $out, 'mode' => $comparisonMode];
};
$hvDisplayUtilities = $selectedUtility === '' ? ['dien','nuoc'] : [$selectedUtility];
$hvCombined = $hybridCombinedChart($d['trend'] ?? [], $d['consumption'] ?? [], $hvDisplayUtilities, $units);
$hvDeviation = static function (?array $dto): array {
    if ($dto === null || !is_numeric($dto['current_value'] ?? null) || !is_numeric($dto['baseline_value'] ?? null)
        || (float) $dto['baseline_value'] <= 0 || !is_numeric($dto['percentage_change'] ?? null)) {
        return ['valid' => false, 'label' => t('dash_decision.insufficient'), 'percent' => 0.0, 'bar' => 0.0, 'higher' => false];
    }
    $delta = (float) $dto['percentage_change'];
    $ratio = max(0.0, 100 * (float) $dto['current_value'] / (float) $dto['baseline_value']);
    return [
        'valid' => true,
        'label' => ($delta > 0 ? '+' : ($delta < 0 ? '−' : '')) . format_decimal((string) abs(round($delta,1))) . '%',
        'percent' => $delta,
        'bar' => min(100.0,$ratio),
        'higher' => $delta > 0,
    ];
};

?>
<link rel="stylesheet" href="<?= e(asset('css/dashboard.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-dashboard.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-bql-final.css')) ?>">
<div class="bql-dashboard<?= $role === 'ky_thuat' ? ' bql-dashboard--technical' : '' ?><?= $role === 'bql' ? ' bql-dashboard--management' : '' ?>" data-selected-utility="<?= e($selectedUtility) ?>">
    <section class="bql-topline">
        <div class="bql-heading">
            <?php if ($role !== 'bql'): ?><span class="hybrid-eyebrow"><?= e(t('dash_decision.eyebrow')) ?></span><?php endif; ?>
            <h1><?= e($role === 'ky_thuat' ? t('dash_decision.title_tech') : t('dash_decision.title_bql')) ?></h1>

        </div>
        <div class="bql-actions no-print">
            <?php if ($role === 'ky_thuat' && can('meter_readings.create')): ?><a class="bql-btn bql-btn--primary" href="<?= e(base_url('/readings/input')) ?>"><?= e(t('period_show.enter_readings')) ?></a><?php endif; ?>
            <?php if ($role === 'ke_toan' && $period !== null): ?><a class="bql-btn bql-btn--primary" href="<?= e(base_url('/periods/' . $period['id'] . '/billing')) ?>"><?= e(t('dashboard.act_billing', ['code' => $period['period_code']])) ?></a><a class="bql-btn" href="<?= e(base_url('/payments')) ?>"><?= e(t('dashboard.act_payments')) ?></a><?php endif; ?>
            <?php if ($role === 'bql' && $period !== null): ?><a class="bql-btn" href="<?= e(base_url('/periods/' . $period['id'] . '/approvals')) ?>"><?= e(t('dashboard.act_approve_readings')) ?></a><a class="bql-btn" href="<?= e(base_url('/periods/' . $period['id'] . '/billing/approvals')) ?>"><?= e(t('dashboard.act_approve_bills')) ?></a><?php endif; ?>
            <?php if (can('reports.view')): ?><a class="bql-btn" href="<?= e(url_with('/reports/utility', ['period_id' => $f['period_id'], 'building_id' => $f['building_id'], 'zone_id' => $f['zone_id']])) ?>"><?= e(t('menu.reports')) ?></a><?php endif; ?>
        </div>
    </section>

    <form method="get" action="<?= e(base_url('/dashboard')) ?>" class="bql-filters no-print">
        <div><label for="period_id"><?= e(t('common.fields.period')) ?></label><?= $select('period_id', $periodOptions, $f['period_id']) ?></div>
        <div><label for="building_id"><?= e(t('common.fields.building')) ?></label><?= $select('building_id', array_column($options['buildings'], 'code', 'id'), $f['building_id'], t('dash_decision.all_buildings')) ?></div>
        <div><label for="zone_id"><?= e(t('dashboard.zone')) ?></label><?= $select('zone_id', array_column($options['zones'], 'name', 'id'), $f['zone_id'], t('dash_decision.all_zones')) ?></div>
        <div><label for="utility_type"><?= e(t('dashboard.utility_table')) ?></label><?= $select('utility_type', master_labels('utility_type'), $f['utility_type'], t('dash_decision.all_utilities')) ?></div>
        <button type="submit" class="bql-btn bql-btn--primary"><?= e(t('dash_decision.apply')) ?></button>
    </form>
    <?php if ($period !== null && $role !== 'bql'): ?><p class="hv-period-context"><span class="hv-period-indicator" aria-hidden="true"></span><?= e(t('dash_decision.period_prefix')) ?> <?= e($period['period_code']) ?> <span aria-hidden="true">·</span> <?= e($periodStatusLabel($period['status'] ?? null)) ?></p><?php endif; ?>
    <?php if ($f['zone_id'] !== '' && $role !== 'ky_thuat'): ?><p class="bql-filter-note"><?= t('dashboard.zone_hint_html') ?></p><?php endif; ?>
    <?php if (($d['period_context']['timing'] ?? '') === 'future'): ?><div class="bql-notice"><?= e(t('dash_decision.notice_future')) ?></div>
    <?php elseif (($d['period_context']['timing'] ?? '') === 'ongoing'): ?><div class="bql-notice"><?= e(t('dash_decision.notice_ongoing')) ?></div><?php endif; ?>
    <?php if ($period !== null && !($d['period_context']['status_known'] ?? false)): ?><div class="bql-notice"><?= e(t('dash_decision.notice_unknown')) ?></div><?php endif; ?>
    <?php if ($period === null || !$d['has_data']): ?><div class="bql-notice"><?= e(t('landing.dashboard.empty_period')) ?></div><?php endif; ?>

    <?php if ($period !== null && $role === 'ky_thuat'): require BASE_PATH . '/resources/views/dashboard/technical.php'; ?>
    <?php elseif ($period !== null): ?>
    <?php if ($role === 'bql'): ?><link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-reports.css')) ?>"><link rel="stylesheet" href="<?= e(asset('css/dashboard-overview.css')) ?>"><?php require BASE_PATH . '/resources/views/dashboard/_bql_overview.php'; ?><?php endif; ?>
    <?php if ($role === 'bql' && isset($d['dss_automation'])): $automation = $d['dss_automation']; ?>
    <?php
    $jobStatus = (string) ($automation['latest_job']['status'] ?? '');
    $coverageError = ($automation['coverage_error'] ?? null) !== null;
    $automationError = $coverageError
        || empty($automation['queue_ready'])
        || $jobStatus === 'failed'
        || in_array((string) ($automation['last_run_status'] ?? ''), ['failed', 'error'], true);
    if ($automationError) {
        $processingLabel = t('dash_decision.proc_error');
        $processingClass = 'is-error';
    } elseif (empty($automation['enabled'])) {
        $processingLabel = t('dash_decision.proc_off');
        $processingClass = 'is-disabled';
    } elseif (!$automation['complete']) {
        $processingLabel = t('dash_decision.proc_waiting_data');
        $processingClass = 'is-waiting';
    } elseif ($jobStatus === 'processing') {
        $processingLabel = t('dash_decision.proc_processing');
        $processingClass = 'is-processing';
    } elseif ($jobStatus === 'pending') {
        $processingLabel = t('dash_decision.proc_pending');
        $processingClass = 'is-waiting';
    } elseif ($jobStatus === 'completed') {
        $processingLabel = t('dash_decision.proc_done');
        $processingClass = 'is-complete';
    } else {
        $processingLabel = t('dash_decision.proc_pending');
        $processingClass = 'is-waiting';
    }
    $missingMeters = $automation['complete'] && !$coverageError
        ? max(0, (int) ($automation['missing_meter_baselines'] ?? 0))
        : 0;
    $missingBuildings = $automation['complete'] && !$coverageError
        ? max(0, (int) ($automation['missing_building_baselines'] ?? 0))
        : 0;
    ?>
    <section class="bql-dss-status<?= $automationError ? ' is-error' : '' ?>" aria-label="<?= e(t('dash_decision.dss_status')) ?>" aria-live="polite">
        <h2><?= e(t('dash_decision.dss_status')) ?></h2>
        <div class="bql-dss-status__item">
            <span>Automation</span>
            <strong class="<?= $automation['enabled'] ? 'is-enabled' : 'is-disabled' ?>">
                <?= e($automation['enabled'] ? t('dash_decision.dss_on') : t('dash_decision.proc_off')) ?>
            </strong>
        </div>
        <div class="bql-dss-status__item">
            <span><?= e(t('dash_decision.dss_processing')) ?></span>
            <strong class="<?= e($processingClass) ?>"><?= e($processingLabel) ?></strong>
        </div>
        <?php if ($missingMeters > 0 || $missingBuildings > 0): ?>
            <div class="bql-dss-status__item bql-dss-status__baseline">
                <span><?= e(t('dash_decision.missing_baseline')) ?></span>
                <strong>
                    <?php if ($missingMeters > 0): ?><?= e(t('dash_decision.n_meters', ['n' => $missingMeters])) ?><?php endif; ?>
                    <?php if ($missingMeters > 0 && $missingBuildings > 0): ?><span aria-hidden="true"> · </span><?php endif; ?>
                    <?php if ($missingBuildings > 0): ?><?= e(t('dash_decision.n_buildings', ['n' => $missingBuildings])) ?><?php endif; ?>
                </strong>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($role !== 'bql'): ?>
    <section class="bql-kpis" aria-label="<?= e(t('dash_decision.kpis_aria')) ?>">
        <?php foreach ([
            [t('dash_decision.kpi_pending_review'), $pendingReview, t('dash_decision.kpi_pending_review_hint'), $alertScopeLink],
            [t('dash_decision.kpi_targets_over'), $targetsOverLimit, t('dash_decision.kpi_targets_over_hint'), $targetScopeLink],
            [t('dash_decision.kpi_decisions'), $pendingDecisions['available'] ? (int) $pendingDecisions['total'] : null, t('dash_decision.kpi_decisions_hint'), $decisionScopeLink],
            [t('dash_decision.kpi_overdue'), $recommendationActions['available'] ? (int) $recommendationActions['overdue'] : null, t('dash_decision.kpi_overdue_hint'), $actionScopeLink],
        ] as $kpiIndex => [$label, $value, $hint, $href]): ?>

    
            <?php if ($href !== null): ?><a class="bql-kpi-link" href="<?= e($href) ?>"><?php endif; ?>
            <article class="bql-kpi"><div class="hybrid-kpi-top"><span><?= e($label) ?></span><?= dss_ui_icon(['alert-triangle','target','lightbulb','clock'][$kpiIndex] ?? 'chart') ?></div><strong<?= $value === null ? ' class="bql-kpi-unavailable"' : '' ?>><?= $value === null ? '&mdash;' : (int) $value ?></strong><p><?= e($hint) ?></p></article>
            <?php if ($href !== null): ?></a><?php endif; ?>
        <?php endforeach; ?>
    </section>

    <div class="hv-overview-grid">
        <section class="bql-panel hv-trend-panel">
            <header class="hv-panel-head">
                <div><h2><?= e(t('dash_decision.trend_title')) ?></h2><p><?= e(t('dash_decision.trend_sub')) ?></p></div>
                <span class="hv-chart-meta"><?= e(t('dash_decision.recent_periods')) ?></span>
            </header>
            <div class="hv-combined-legend" aria-label="<?= e(t('dash_decision.legend_aria')) ?>">
                <?php foreach ($hvDisplayUtilities as $utilityKey): ?>
                    <span><i class="hv-legend-dot <?= $utilityKey === 'nuoc' ? 'is-water' : '' ?>" aria-hidden="true"></i><?= e($utilityText($utilityKey)) ?> (<?= e($units[$utilityKey] ?? '') ?>)</span>
                <?php endforeach; ?>
                <span><i class="hv-legend-dot is-reference" aria-hidden="true"></i><?= e($hvCombined['mode'] === 'baseline' ? t('dash_decision.legend_baseline') : t('dash_decision.legend_first')) ?></span>
            </div>
            <?php if ($hvCombined['svg'] !== null): ?>
                <div class="hv-combined-chart"><?= $hvCombined['svg'] ?></div>
            <?php else: ?>
                <p class="hv-trend-empty"><?= e(t('helpers.chart_no_data')) ?></p>
            <?php endif; ?>
            <p class="hv-chart-footnote">
                <?php if ($hvCombined['mode'] === 'baseline'): ?>
                    <?= e(t('dash_decision.foot_baseline', ['period' => $period['period_code']])) ?>
                <?php else: ?>
                    <?= e(t('dash_decision.foot_first')) ?>
                <?php endif; ?>
                <?= e(t('dash_decision.foot_hover')) ?>
            </p>
        </section>
        <section class="bql-panel hv-efficiency-panel">
            <header class="hv-panel-head">
                <div><h2><?= e(t('dash_decision.eff_title')) ?></h2><p><?= e(t('dash_decision.eff_sub')) ?></p></div>
                <?= dss_ui_icon('target') ?>
            </header>
            <?php foreach ($hvDisplayUtilities as $utilityKey):
                $deviation = $hvDeviation($d['consumption'][$utilityKey] ?? null);
            ?>
                <div class="hv-efficiency-item">
                    <div class="hv-efficiency-stat">
                        <span><?= e(t('dash_decision.vs_baseline', ['utility' => $utilityText($utilityKey)])) ?></span>
                        <strong class="<?= !$deviation['valid'] ? 'is-unknown' : ($deviation['higher'] ? 'is-over' : 'is-under') ?>"><?= e($deviation['label']) ?></strong>
                    </div>
                    <div class="hv-efficiency-track" <?php if ($deviation['valid']): ?>role="progressbar" aria-label="<?= e(t('dash_decision.eff_aria', ['utility' => $utilityText($utilityKey)])) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) round($deviation['bar']) ?>"<?php else: ?>role="img" aria-label="<?= e(t('dash_decision.eff_aria_none', ['utility' => $utilityText($utilityKey)])) ?>"<?php endif; ?>>
                        <?php if ($deviation['valid']): ?><span class="<?= $deviation['higher'] ? 'is-over' : 'is-under' ?>" style="width:<?= e((string) round($deviation['bar'], 2)) ?>%"></span><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <div class="hv-efficiency-item">
                <div class="hv-efficiency-stat">
                    <span><?= e(t('dash_decision.targets_met')) ?></span>
                    <strong><?= $trackedTargets > 0 ? $targetCounts['dat'] . ' / ' . $trackedTargets : e(t('dash_decision.insufficient')) ?></strong>
                </div>
                <div class="hv-efficiency-track" <?php if ($trackedTargets > 0): ?>role="progressbar" aria-label="<?= e(t('dash_decision.targets_met_aria')) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) round(100*$targetCounts['dat']/$trackedTargets) ?>"<?php else: ?>role="img" aria-label="<?= e(t('dash_decision.targets_met_aria_none')) ?>"<?php endif; ?>>
                    <?php if ($trackedTargets > 0): ?><span class="is-target" style="width:<?= e((string) round(100*$targetCounts['dat']/$trackedTargets,2)) ?>%"></span><?php endif; ?>
                </div>
            </div>
            <div class="hv-efficiency-note">
                <?= dss_ui_icon('info') ?>
                <div><strong><?= e(t('dash_decision.eff_note_title')) ?></strong><p><?= e(t('dash_decision.eff_note')) ?></p></div>
            </div>
        </section>
    </div>
    <?php endif; ?>

    <section class="bql-panel bql-queue">
        <header><h2><?= e(t('dash_decision.queue_title')) ?></h2><a href="<?= e(url_with('/alerts', ['period_id' => $f['period_id'], 'building_id' => $f['building_id'], 'zone_id' => $f['zone_id'], 'utility_type' => $selectedUtility])) ?>"><?= e(t('dash_decision.view_all')) ?></a></header>
        <div class="bql-table-wrap"><table><thead><tr><th><?= e(t('dash_decision.th_meter_location')) ?></th><th><?= e(t('dash_decision.th_alert_reason')) ?></th><th><?= e(t('dash_decision.th_priority')) ?></th><th><?= e(t('dash_decision.th_status')) ?></th><th><?= e(t('dash_decision.th_action')) ?></th></tr></thead><tbody>
        <?php if (!isset($d['alerts'])): ?><tr><td colspan="5" class="bql-empty-row"><?= e(t('ui.access_restricted')) ?></td></tr>
        <?php elseif ($selectedAlerts === []): ?><tr><td colspan="5" class="bql-empty-row"><?= e(t('dash_decision.no_alerts', ['utility' => $utilityText($selectedUtility)])) ?></td></tr>
        <?php else: foreach ($selectedAlerts as $alert): ?><tr>
            <td><strong><?= $alert['meter_code'] ? e($alert['meter_code']) : e(t('dash_decision.no_meter')) ?></strong><small><?= !empty($alert['building_id']) ? e(t('dash_decision.building_whole', ['code' => $alert['building_code']])) : e(t('dash_decision.apartment_code', ['building' => $alert['building_code'] ?? '—', 'code' => $alert['apartment_code'] ?? '—'])) ?></small></td>
            <td><?= $alert['rule_name'] || $alert['description'] ? e($alert['rule_name'] ?: $alert['description']) : e(t('dash_decision.no_alert_desc')) ?><details><summary><?= e(t('dash_decision.evidence')) ?></summary><dl><div><dt><?= e(t('dash_decision.utility')) ?></dt><dd><?= e(alert_utility_text($alert)) ?></dd></div><div><dt><?= e(t('dash_decision.change')) ?></dt><dd><?= $alert['percent_change'] === null ? e(t('dash_decision.no_data')) : e(pct_text($alert['percent_change'])) ?></dd></div><div><dt>Baseline</dt><dd><?= e(t('dash_decision.baseline_not_in_payload')) ?></dd></div><div><dt><?= e(t('dash_decision.open_time')) ?></dt><dd><?= e(t('dash_decision.n_days', ['n' => (int) $alert['days_open']])) ?></dd></div></dl></details></td>
            <td><?= alert_priority_badge($alert['priority']) ?></td><td><?= alert_status_badge($alert['status']) ?></td><td><a class="bql-btn bql-btn--table" href="<?= e(base_url('/alerts/' . $alert['id'])) ?>"><?= e(t('dash_decision.review')) ?></a></td>
        </tr><?php endforeach; endif; ?></tbody></table></div>
    </section>

    <div class="bql-middle<?= $role === 'bql' ? ' bql-middle--single' : '' ?>">
        <?php if ($role !== 'bql'): ?>
        <section class="bql-panel bql-consumption">
            <header><h2><?= e(t('dash_decision.consumption_targets')) ?></h2><span><?= e($utilityText($selectedUtility)) ?></span></header>
            <?php if ($selectedUtility === ''): foreach (['dien', 'nuoc'] as $utilityKey): $utilityDto = $d['consumption'][$utilityKey] ?? null; ?>
            <div class="bql-metrics bql-utility-metrics">
                <div><span><?= e(t('dash_decision.actual_of', ['utility' => $utilityText($utilityKey)])) ?></span><strong><?= $utilityDto === null || $utilityDto['current_value'] === null ? '&mdash;' : e(format_decimal($utilityDto['current_value'])) . ' ' . e($units[$utilityKey] ?? '') ?></strong></div>
                <div><span><?= e(t('dash_decision.reference')) ?></span><strong><?= $utilityDto === null || $utilityDto['baseline_value'] === null ? e(t('dash_decision.no_reference')) : e(format_decimal($utilityDto['baseline_value'])) . ' ' . e($units[$utilityKey] ?? '') ?></strong></div>
                <div><span><?= e(t('dash_decision.target')) ?></span><strong><?= e(t('dash_decision.n_targets', ['n' => count(array_filter($selectedTargets, static fn ($row) => $row['utility_type'] === $utilityKey))])) ?></strong></div>
            </div>
            <?php endforeach; else: ?>
            <div class="bql-metrics">
                <div><span><?= e(t('dash_decision.actual')) ?></span><strong><?= $selectedConsumption === null || $selectedConsumption['current_value'] === null ? '&mdash;' : e(format_decimal($selectedConsumption['current_value'])) . ' ' . e($units[$selectedUtility] ?? '') ?></strong></div>
                <div><span><?= e(t('dash_decision.reference')) ?></span><strong><?= $selectedConsumption === null || $selectedConsumption['baseline_value'] === null ? e(t('dash_decision.no_reference')) : e(format_decimal($selectedConsumption['baseline_value'])) . ' ' . e($units[$selectedUtility] ?? '') ?></strong></div>
                <div><span><?= e(t('dash_decision.target')) ?></span><strong><?= e($selectedTargets === [] ? t('dash_decision.no_target') : t('dash_decision.n_met', ['met' => $targetCounts['dat'], 'tracked' => $trackedTargets])) ?></strong></div>
            </div>
            <?php endif; ?>
            <?php if ($selectedTargets !== []): ?><div class="bql-target-counts"><span><?= e(t('dash_decision.met')) ?> <b><?= $targetCounts['dat'] ?></b></span><span><?= e(t('dash_decision.not_met')) ?> <b><?= $targetCounts['khong_dat'] ?></b></span><span><?= e(t('dash_decision.insufficient')) ?> <b><?= $targetCounts['chua_du_du_lieu'] ?></b></span></div><?php endif; ?>
        </section>
        <?php endif; ?>
        <section class="bql-panel bql-progress">
            <header><h2><?= e(t('dash_decision.progress_title')) ?> <small><?= e(t('dash_decision.whole_scope')) ?></small></h2><?php if ($actionScopeLink !== null): ?><a href="<?= e($actionScopeLink) ?>"><?= e(t('dash_decision.view_actions')) ?></a><?php endif; ?></header>
            <?php $progressStatusLabels = [
                'cho_thuc_hien' => t('reco_decision.st_cho_thuc_hien'),
                'dang_thuc_hien' => t('reco_decision.st_dang_thuc_hien'),
                'hoan_thanh' => t('reco_decision.st_hoan_thanh'),
                'da_huy' => t('reco_decision.st_da_huy'),
            ]; ?>
            <div class="bql-table-wrap bql-progress__table-wrap"><table class="bql-progress-table"><thead><tr><th><?= e(t('dash_decision.th_task')) ?></th><th><?= e(t('dash_decision.th_owner')) ?></th><th><?= e(t('dash_decision.th_due')) ?></th><th><?= e(t('dash_decision.th_status')) ?></th><th><?= e(t('common.fields.actions')) ?></th></tr></thead><tbody>
            <?php if (!$recommendationActions['available']): ?><tr><td colspan="5" class="bql-empty-row"><?= e(t('dash_decision.no_progress')) ?></td></tr>
            <?php elseif ($recommendationActions['rows'] === []): ?><tr><td colspan="5" class="bql-empty-row"><?= e(t('dash_decision.no_backlog')) ?></td></tr>
            <?php else: foreach ($recommendationActions['rows'] as $action): ?>
                <tr>
                    <td class="bql-progress__task"><a href="<?= e(base_url('/alerts/'.$action['alert_id'])) ?>"><?= e($action['content']) ?></a></td>
                    <td class="bql-progress__owner"><?= e($action['assigned_to_name']) ?></td>
                    <td class="bql-progress__due">
                        <?php if ($action['due_at'] === null): ?>
                            <?= e(t('dash_decision.no_due')) ?>
                        <?php else: ?>
                            <time datetime="<?= e(str_replace(' ', 'T', (string) $action['due_at'])) ?>"><span><?= e(format_date($action['due_at'])) ?></span><small><?= e(date('H:i', strtotime($action['due_at']))) ?></small></time>
                        <?php endif; ?>
                    </td>
                    <td class="bql-progress__status"><span class="bql-state"><?= e($progressStatusLabels[$action['status']] ?? $action['status']) ?></span></td>
                    <td class="bql-progress__actions">
                        <?php if(can('recommendation_actions.update') && in_array($action['status'],['cho_thuc_hien','dang_thuc_hien'],true)): ?>
                            <div class="bql-progress__action-buttons">
                                <?php foreach(($action['status']==='cho_thuc_hien'?['start','complete','cancel']:['complete','cancel']) as $op): ?>
                                    <form class="inline-form bql-progress__action-form" method="post" action="<?= e(base_url('/recommendation-actions/'.$action['id'].'/'.$op)) ?>"><?= csrf_field() ?><button class="bql-btn bql-btn--table" type="submit"><?= e(['start'=>t('dash_decision.op_start'),'complete'=>t('dash_decision.op_complete'),'cancel'=>t('dash_decision.op_cancel')][$op]) ?></button></form>
                                <?php endforeach; ?>
                            </div>
                            <form class="inline-form bql-progress__reschedule" method="post" action="<?= e(base_url('/recommendation-actions/'.$action['id'].'/reschedule')) ?>"><?= csrf_field() ?><input type="datetime-local" name="due_at" aria-label="<?= e(t('dash_decision.th_due')) ?>"><button class="bql-btn bql-btn--table" type="submit"><?= e(t('dash_decision.reschedule')) ?></button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody></table></div>
        </section>
    </div>

    <?php if ($role !== 'bql'): ?>
    <section class="bql-panel bql-operations hv-operations">
        <header><h2><?= e(t('dash_decision.ops_title')) ?></h2></header>
        <dl>
          <div><dt><?= e(t('dash_decision.open_alerts_of', ['utility' => $utilityText($selectedUtility)])) ?></dt><dd><?= $selectedAlertCount === null ? e(t('dash_decision.no_access')) : $selectedAlertCount ?></dd></div>
          <div><dt><?= e(t('dash_decision.total_due_scope')) ?></dt><dd><?= isset($d['cost']) ? e(money_vnd($d['cost']['total_due'])) : e(t('dash_decision.no_data')) ?></dd></div>
          <div><dt><?= e(t('dash_decision.recs_generated', ['utility' => $utilityText($selectedUtility)])) ?></dt><dd><?= isset($d['recommendations']) ? (int) $d['recommendations']['total'] : e(t('dash_decision.no_access')) ?></dd></div>
        </dl>
    </section>
    <?php endif; ?>

    <details class="bql-more">
        <summary><?= e(t('dash_decision.more')) ?></summary>
        <div class="bql-more-grid">
            <section class="bql-panel">
                <?php foreach (($selectedUtility === '' ? ['dien', 'nuoc'] : [$selectedUtility]) as $utilityKey): $topRows = $d['top_consumers_by_utility'][$utilityKey] ?? []; ?>
                <header><h2><?= e(t('dash_decision.top5', ['utility' => $utilityText($utilityKey)])) ?></h2></header>
                <?php if ($topRows === []): ?><p class="bql-empty"><?= e(t('dash_decision.no_data_dot')) ?></p><?php else: ?><ol class="bql-top-five"><?php foreach ($topRows as $row): ?><li><span><?= e($row['apartment']['code']) ?></span><strong><?= e(format_decimal(\App\Core\Decimal::fromCents($row['value']))) ?> <?= e($units[$utilityKey] ?? '') ?></strong></li><?php endforeach; ?></ol><?php endif; ?>
                <?php endforeach; ?>
            </section>
            <section class="bql-panel"><header><h2><?= e(t('dash_decision.recs_of', ['utility' => $utilityText($selectedUtility)])) ?></h2></header><?php if (!isset($d['recommendations'])): ?><p class="bql-analysis-line"><?= e(t('dash_decision.recs_no_access')) ?></p><?php elseif ($d['recommendations']['total'] === 0): ?><p class="bql-analysis-line"><?= e(t('dash_decision.recs_none', ['utility' => $utilityText($selectedUtility)])) ?></p><?php else: ?><p class="bql-analysis-line"><?= e(t('dash_decision.recs_count', ['n' => (int) $d['recommendations']['total'], 'alerts' => (int) $d['recommendations']['alerts']])) ?></p><ul class="bql-recommendations"><?php foreach ($selectedRecommendations as $recommendation): ?><li><a href="<?= e(base_url('/alerts/' . $recommendation['alert_id'])) ?>"><?= e(t('dash_decision.alert_n', ['id' => (int) $recommendation['alert_id']])) ?></a><span><?= e($recommendation['recommendation_text']) ?></span></li><?php endforeach; ?></ul><?php endif; ?></section>
        </div>
    </details>
    <?php endif; ?>
</div>


    


