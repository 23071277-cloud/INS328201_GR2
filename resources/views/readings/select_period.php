
<?php
/** @var array $periods @var ?array $selectedPeriod @var ?array $featuredPeriod */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';

$editablePeriods = array_values(array_filter(
    $periods,
    [\App\Repositories\BillingPeriodRepository::class, 'acceptsReadings']
));

$featuredPeriod ??= null;
$recentPeriods ??= array_slice($periods, 0, 6);
$statsByPeriod ??= [];
$dailyEntries ??= [];

$currentStats = $featuredPeriod === null
    ? null
    : ($statsByPeriod[(int) $featuredPeriod['id']] ?? null);

$whole = (int) ($currentStats['active_meters'] ?? 0);
$entered = (int) ($currentStats['entered'] ?? 0);
$pending = (int) ($currentStats['pending'] ?? 0);

$needsAction =
    (int) ($currentStats['unsubmitted'] ?? 0)
    + (int) ($currentStats['returned'] ?? 0);

$recorded = max(0, $entered - $needsAction);

$percent = $whole > 0
    ? round($entered * 100 / $whole, 1)
    : null;

$isEditable = $featuredPeriod !== null
    && \App\Repositories\BillingPeriodRepository::acceptsReadings($featuredPeriod);

$selectedId = (int) (
    $selectedPeriod['id']
    ?? $featuredPeriod['id']
    ?? 0
);

$json = json_encode([
    'daily' => $dailyEntries,
    'segments' => [
        [
            'label' => t('rd_pick.seg_recorded'),
            'value' => $recorded,
            'color' => '#12a880'
        ],
        [
            'label' => t('rd_pick.seg_pending'),
            'value' => $pending,
            'color' => '#f59a40'
        ],
        [
            'label' => t('rd_pick.seg_attention'),
            'value' => $needsAction,
            'color' => '#ed6577'
        ],
    ],
], JSON_UNESCAPED_UNICODE
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
    | JSON_INVALID_UTF8_SUBSTITUTE);
?>

<link
    rel="stylesheet"
    href="<?= e(asset('css/hybrid-v2-period-picker.css')) ?>"
>

<div class="hv-period-picker" data-period-picker>

    <!-- PAGE HEADER -->

    <header class="hv-pick-heading">
        <div class="hv-pick-heading__title">
            <span class="hv-pick-icon" aria-hidden="true">
                <?= dss_ui_icon('calendar') ?>
            </span>

            <div>
                <div class="hv-pick-eyebrow">
                    FIELD OPERATIONS / METER READINGS
                </div>

                <h1><?= e(t('rd_pick.title')) ?></h1>

                <p>
                    <?= e(t('rd_pick.subtitle')) ?>
                </p>
            </div>
        </div>

        <?php if (can('billing_periods.view')): ?>
            <a
                class="hv-pick-btn hv-pick-btn--outline"
                href="<?= e(base_url('/periods')) ?>"
            >
                <?= dss_ui_icon('calendar') ?>
                <?= e(t('rd_pick.all_periods')) ?>
            </a>
        <?php endif; ?>
    </header>

    <!-- PERIOD PICKER + LIVE STATISTICS -->

    <section
        class="hv-pick-shell"
        aria-label="<?= e(t('rd_pick.shell_aria')) ?>"
    >
        <div class="hv-pick-select-card">

            <div class="hv-pick-card-title">
                <span class="hv-pick-small-icon">
                    <?= dss_ui_icon('calendar') ?>
                </span>
                <strong><?= e(t('rd_pick.reading_period')) ?></strong>
            </div>

            <form
                method="get"
                action="<?= e(base_url('/readings/input')) ?>"
                class="hv-pick-form"
            >
                <label
                    for="hv-period-id"
                    class="hv-pick-sr"
                >
                    <?= e(t('rd_pick.choose_editable')) ?>
                </label>

                <select
                    id="hv-period-id"
                    name="period_id"
                    required
                    <?= $editablePeriods === [] ? 'disabled' : '' ?>
                >
                    <option value=""><?= e(t('rd_pick.choose')) ?></option>

                    <?php foreach ($editablePeriods as $p): ?>
                        <option
                            value="<?= (int) $p['id'] ?>"
                            <?= $selectedId === (int) $p['id']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= e($p['period_code']) ?>
                            ·
                            <?= e(config_label(
                                'readings.period_status',
                                $p['status']
                            )) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button
                    class="hv-pick-btn hv-pick-btn--primary"
                    type="submit"
                    name="open"
                    value="1"
                    <?= $editablePeriods === [] ? 'disabled' : '' ?>
                >
                    <?= e(t('rd_pick.open_entry')) ?>
                    <?= dss_ui_icon('arrow-right') ?>
                </button>
            </form>

            <?php if ($featuredPeriod !== null): ?>
                <div class="hv-pick-period-meta">
                    <span>
                        <?= period_badge($featuredPeriod['status']) ?>
                    </span>

                    <span>
                        <?= e(format_date($featuredPeriod['start_date'])) ?>
                        –
                        <?= e(format_date($featuredPeriod['end_date'])) ?>
                    </span>
                </div>

                <p class="hv-pick-muted">
                    <?= $isEditable
                        ? e(t('rd_pick.editable'))
                        : e(t('rd_pick.not_editable')) ?>
                </p>

            <?php else: ?>
                <p class="hv-pick-muted">
                    <?= e(t('rd_pick.no_period')) ?>
                </p>
            <?php endif; ?>
        </div>

        <div
            class="hv-pick-metrics"
            aria-label="<?= e(t('rd_pick.metrics_aria')) ?>"
        >
            <?php
            $metrics = [
                [
                    'label' => t('rd_pick.m_total'),
                    'value' => $currentStats === null
                        ? '—'
                        : number_format($whole, 0, ',', '.'),
                    'sub' => t('rd_pick.m_total_sub'),
                    'icon' => 'meter',
                    'tone' => 'blue',
                ],
                [
                    'label' => t('rd_pick.m_entered'),
                    'value' => $currentStats === null
                        ? '—'
                        : number_format($entered, 0, ',', '.'),
                    'sub' => $percent === null
                        ? t('rd_pick.m_no_base')
                        : t('rd_pick.m_pct', ['pct' => number_format($percent, 1, ',', '.')]),
                    'icon' => 'check',
                    'tone' => 'green',
                ],
                [
                    'label' => t('rd_pick.m_pending'),
                    'value' => $currentStats === null
                        ? '—'
                        : number_format($pending, 0, ',', '.'),
                    'sub' => t('rd_pick.m_pending_sub'),
                    'icon' => 'clock',
                    'tone' => 'orange',
                ],
                [
                    'label' => t('rd_pick.m_action'),
                    'value' => $currentStats === null
                        ? '—'
                        : number_format($needsAction, 0, ',', '.'),
                    'sub' => t('rd_pick.m_action_sub'),
                    'icon' => 'alert-triangle',
                    'tone' => 'red',
                ],
            ];
            ?>

            <?php foreach ($metrics as $metric): ?>
                <article class="hv-pick-metric hv-pick-metric--<?= e($metric['tone']) ?>">
                    <span
                        class="hv-pick-metric__icon"
                        aria-hidden="true"
                    >
                        <?= dss_ui_icon($metric['icon']) ?>
                    </span>

                    <div>
                        <span class="hv-pick-metric__label">
                            <?= e($metric['label']) ?>
                        </span>

                        <strong><?= e($metric['value']) ?></strong>

                        <small><?= e($metric['sub']) ?></small>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- ANALYTICS -->

    <div class="hv-pick-analytics">

        <section
            class="hv-pick-panel"
            aria-labelledby="hv-daily-title"
        >
            <div class="hv-pick-panel__heading">
                <div>
                    <h2 id="hv-daily-title">
                        <?= e(t('rd_pick.daily_title')) ?>
                    </h2>

                    <p>
                        <?= e(t('rd_pick.daily_sub')) ?>
                    </p>
                </div>

                <div class="hv-pick-key">
                    <span class="hv-pick-legend-blue">
                        <?= e(t('rd_pick.legend_new')) ?>
                    </span>
                    <span class="hv-pick-legend-green">
                        <?= e(t('rd_pick.legend_cum')) ?>
                    </span>
                </div>
            </div>

            <div
                class="hv-pick-chart"
                data-pick-timeline
                role="img"
                aria-label="<?= e(t('rd_pick.daily_aria')) ?>"
            ></div>

            <div class="hv-pick-panel__foot">
                <?= e(t('rd_pick.daily_foot')) ?>
            </div>
        </section>

        <!-- DONUT -->

        <section
            class="hv-pick-panel"
            aria-labelledby="hv-progress-title"
        >
            <div class="hv-pick-panel__heading">
                <div>
                    <h2 id="hv-progress-title">
                        <?= e(t('rd_pick.status_title')) ?>
                    </h2>

                    <p><?= e(t('rd_pick.status_sub')) ?></p>
                </div>
            </div>

            <div class="hv-pick-donut-area">
                <div
                    class="hv-pick-donut"
                    data-pick-donut
                    role="img"
                    aria-label="<?= e(t('rd_pick.donut_aria')) ?>"
                ></div>

                <div
                    class="hv-pick-donut-legend"
                    data-pick-legend
                ></div>
            </div>

            <div class="hv-pick-panel__foot">
                <?php if ($currentStats !== null): ?>
                    <?= e(t('rd_pick.confirmed_n', ['n' => number_format(
                        (int) ($currentStats['confirmed'] ?? 0),
                        0,
                        ',',
                        '.'
                    )])) ?>
                <?php else: ?>
                    <?= e(t('rd_pick.no_stats')) ?>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <!-- RECENT PERIODS -->

    <section
        class="hv-pick-panel hv-pick-recent"
        aria-labelledby="hv-recent-title"
    >
        <div class="hv-pick-panel__heading">
            <div>
                <h2 id="hv-recent-title"><?= e(t('rd_pick.recent_title')) ?></h2>
                <p>
                    <?= e(t('rd_pick.recent_sub')) ?>
                </p>
            </div>

            <span class="hv-pick-count">
                <?= e(t('rd_pick.n_periods', ['n' => count($recentPeriods)])) ?>
            </span>
        </div>

        <?php if ($recentPeriods === []): ?>

            <div class="hv-pick-empty">
                <?= e(t('rd_pick.no_recent')) ?>
            </div>

        <?php else: ?>

            <div class="hv-pick-table-scroll">
                <table class="hv-pick-table">
                    <thead>
                        <tr>
                            <th><?= e(t('rd_pick.th_period')) ?></th>
                            <th><?= e(t('rd_pick.th_time')) ?></th>
                            <th><?= e(t('rd_pick.th_status')) ?></th>
                            <th><?= e(t('rd_pick.th_progress')) ?></th>
                            <th class="num"><?= e(t('rd_pick.th_done')) ?></th>
                            <th class="num"><?= e(t('rd_pick.th_remaining')) ?></th>
                            <th class="num"><?= e(t('rd_pick.th_issues')) ?></th>
                            <th><?= e(t('rd_pick.th_actions')) ?></th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($recentPeriods as $p):

                        $editable =
                            \App\Repositories\BillingPeriodRepository::acceptsReadings($p);

                        $s = $statsByPeriod[(int) $p['id']] ?? [];

                        $total = (int) ($s['active_meters'] ?? 0);
                        $done = (int) ($s['entered'] ?? 0);
                        $remaining = (int) ($s['pending'] ?? 0);

                        $issues =
                            (int) ($s['unsubmitted'] ?? 0)
                            + (int) ($s['returned'] ?? 0);

                        $pct = $total > 0
                            ? min(100, round($done * 100 / $total, 1))
                            : 0;

                    ?>
                        <tr>
                            <td>
                                <strong>
                                    <?= e($p['period_code']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e(format_date($p['start_date'])) ?>
                                –
                                <?= e(format_date($p['end_date'])) ?>
                            </td>

                            <td>
                                <?= period_badge($p['status']) ?>
                            </td>

                            <td>
                                <div class="hv-pick-progress">
                                    <span style="width:<?= $pct ?>%"></span>
                                </div>

                                <small>
                                    <?= $total > 0
                                        ? e(number_format(
                                            $pct,
                                            1,
                                            ',',
                                            '.'
                                        )) . '%'
                                        : e(t('rd_pick.no_meters')) ?>
                                </small>
                            </td>

                            <td class="num">
                                <?= number_format($done, 0, ',', '.') ?>
                            </td>

                            <td class="num">
                                <?= number_format($remaining, 0, ',', '.') ?>
                            </td>

                            <td class="num">
                                <?= number_format($issues, 0, ',', '.') ?>
                            </td>

                            <td>
                                <?php if ($editable): ?>
                                    <a
                                        class="hv-pick-btn hv-pick-btn--primary hv-pick-btn--small"
                                        href="<?= e(base_url(
                                            '/periods/'
                                            . (int) $p['id']
                                            . '/readings/create'
                                        )) ?>"
                                    >
                                        <?= e(t('rd_pick.enter')) ?>
                                    </a>

                                <?php else: ?>
                                    <a
                                        class="hv-pick-btn hv-pick-btn--outline hv-pick-btn--small"
                                        href="<?= e(url_with(
                                            '/readings',
                                            [
                                                'period_id' =>
                                                (string) $p['id']
                                            ]
                                        )) ?>"
                                    >
                                        <?= e(t('rd_pick.view')) ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<script
    type="application/json"
    id="hv-pick-data"
><?= $json ?: '{}' ?></script>

<script src="<?= e(asset('js/hybrid-v2-period-picker.js')) ?>"></script>
