
<?php
/** Scoped input from DashboardService::build(). No SQL or business writes here. */

$tasks = $d['technical_tasks'] ?? [
    'available' => false,
    'total' => null,
    'overdue' => null,
    'rows' => [],
    'drafts' => ['available' => false, 'rows' => []]
];

$drafts = $tasks['drafts'] ?? ['available' => false, 'rows' => []];

$unread = array_key_exists('unread_meters', $d)
    ? (int) $d['unread_meters'] : null;

$needsAction = !empty($drafts['available'])
    ? (int) ($drafts['draft_total'] ?? 0)
        + (int) ($drafts['returned_total'] ?? 0)
    : null;

$alertsAvailable = isset($d['alerts']);
$alerts = $d['alerts']['top'] ?? [];

$alertTotal = $alertsAvailable
    ? (int) ($d['alerts']['filtered_total'] ?? 0)
    : null;

$assigned = $alertTotal !== null && !empty($tasks['available'])
    ? $alertTotal + (int) $tasks['total']
    : null;

$overdue = !empty($tasks['available'])
    ? (int) ($tasks['overdue'] ?? 0)
    : null;

$filters = [
    'period_id' => (string) $f['period_id'],
    'building_id' => (string) $f['building_id'],
    'zone_id' => (string) $f['zone_id'],
    'utility_type' => $selectedUtility
];

$taskUrl = can('alerts.update_verification')
    && can('recommendation_actions.update')
    ? url_with('/technical-tasks', $filters)
    : null;

$alertUrl = can('alerts.view')
    ? url_with('/alerts', $d['alerts']['filters'] ?? $filters)
    : null;

$readingUrl = can('meter_readings.view')
    ? url_with('/readings', $filters)
    : null;

$actionUrl = can('meter_readings.view')
    ? url_with('/readings', $filters, ['status' => 'action'])
    : null;

$entryUrl = $acceptsReadings && can('meter_readings.create')
    ? url_with('/readings/input', [
        'period_id' => (string) $period['id']
    ])
    : null;

$work = [];

foreach ($alerts as $row) {
    $work[] = ['type' => 'alert', 'record' => $row];
}

foreach ($tasks['rows'] ?? [] as $row) {
    $work[] = [
        'type' => $row['task_type'] ?? 'task',
        'record' => $row
    ];
}

$kpis = [
    [
        'key' => 'unread',
        'label' => t('dash_tech.kpi_unread'),
        'value' => $unread,
        'note' => t('dash_tech.kpi_unread_note'),
        'icon' => 'meter',
        'url' => $entryUrl ?? $readingUrl
    ],
    [
        'key' => 'action',
        'label' => t('dash_tech.kpi_action'),
        'value' => $needsAction,
        'note' => t('dash_tech.kpi_action_note'),
        'icon' => 'edit',
        'url' => $actionUrl
    ],
    [
        'key' => 'assigned',
        'label' => t('dash_tech.kpi_assigned'),
        'value' => $assigned,
        'note' => t('dash_tech.kpi_assigned_note'),
        'icon' => 'alert',
        'url' => $taskUrl ?? $alertUrl
    ],
    [
        'key' => 'overdue',
        'label' => t('dash_tech.kpi_overdue'),
        'value' => $overdue,
        'note' => t('dash_tech.kpi_overdue_note'),
        'icon' => 'clock',
        'url' => $taskUrl
            ? url_with('/technical-tasks', $filters, [
                'overdue_only' => '1'
            ])
            : null
    ]
];

/* Xu hướng Điện / Nước. Giữ giá trị null của kỳ thiếu dữ liệu. */

$trendCharts = [];

foreach (['dien', 'nuoc'] as $utility) {
    if ($selectedUtility !== '' && $utility !== $selectedUtility) {
        continue;
    }

    $points = [];

    foreach (($d['trend'][$utility] ?? []) as $month => $value) {
        $points[] = [
            'label' => (string) $month,
            'value' => is_numeric($value) ? (float) $value : null
        ];
    }

    $trendCharts[$utility] = $points;
}

/* Nhóm căn tiêu thụ cao */

$topByUtility = [];

foreach (($d['top_consumers_by_utility'] ?? []) as $utility => $items) {
    $topByUtility[$utility] = [];

    foreach ($items as $item) {
        $apt = $item['apartment'];

        $topByUtility[$utility][] = [
            'label' => (string) (
                ($apt['building_code'] ?? '')
                . ' / ' . ($apt['code'] ?? '')
            ),
            'value' => (float) $item['value'] / 100
        ];
    }
}

/* Dữ liệu biểu đồ cảnh báo */

$priority = $d['alerts']['by']['priority'] ?? [];
$status = $d['alerts']['by']['status'] ?? [];

$statusNames = [
    'moi' => t('dash_tech.as_new'),
    'dang_xu_ly' => t('dash_tech.as_processing'),
    'can_kiem_tra_lai' => t('dash_tech.as_recheck'),
    'da_dong' => t('dash_tech.as_closed'),
    'cho_xu_ly' => t('dash_tech.as_pending')
];

$statusChart = [];

foreach ($status as $key => $count) {
    $statusChart[] = [
        'label' => $statusNames[$key] ?? config_labels('alerts.status')[$key] ?? (string) $key, // da_review / da_xac_nhan: nhãn config (không hiện mã thô)
        'value' => (int) $count
    ];
}

$priorityNames = [
    'cao' => t('dash_tech.pr_high'),
    'trung_binh' => t('dash_tech.pr_medium'),
    'thap' => t('dash_tech.pr_low')
];

$priorityChart = [];

foreach ($priority as $key => $count) {
    $priorityChart[] = [
        'label' => $priorityNames[$key] ?? (string) $key,
        'value' => (int) $count
    ];
}

/* Ma trận công việc trên các mục đang hiển thị */

$workMatrix = [];

foreach ($work as $item) {
    $kind = $item['type'] === 'alert'
        ? t('dash_tech.kind_alert')
        : (
            $item['type'] === 'inspection_case'
            ? t('dash_tech.kind_case')
            : t('dash_tech.kind_action')
        );

    $workMatrix[$kind] ??= [
        'Mới / Giao' => 0,
        'Đang làm' => 0,
        'Cần kiểm tra' => 0,
        'Khác' => 0
    ];

    $st = (string) ($item['record']['status'] ?? '');

    $bucket = match ($st) {
        'moi', 'da_giao', 'cho_thuc_hien' => 'Mới / Giao',
        'dang_thuc_hien', 'dang_xu_ly' => 'Đang làm',
        'can_kiem_tra_lai' => 'Cần kiểm tra',
        default => 'Khác'
    };

    $workMatrix[$kind][$bucket]++;
}

$chartPayload = [
    'trends' => $trendCharts,
    'top' => $topByUtility,
    'alerts' => [
        'status' => $statusChart,
        'priority' => $priorityChart
    ],
    'matrix' => $workMatrix
];

$json = json_encode(
    $chartPayload,
    JSON_UNESCAPED_UNICODE
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
    | JSON_INVALID_UTF8_SUBSTITUTE
);

$readingActionRows = array_values(array_filter(
    $drafts['rows'] ?? [],
    static function (array $r): bool {
        if (($r['workflow_action'] ?? '') === 'RETURN_METER_READING') {
            return true;
        }

        $wf = json_decode(
            (string) ($r['workflow_value'] ?? ''),
            true
        );

        return is_array($wf)
            && ($wf['workflow_state'] ?? '') === 'draft';
    }
));
?>

<div class="techpro-dashboard">

    <section class="techpro-kpis" aria-label="<?= e(t('dash_tech.kpis_aria')) ?>">
        <?php foreach ($kpis as $k): ?>
            <?php if ($k['url'] !== null): ?>
                <a class="techpro-kpi-link" href="<?= e($k['url']) ?>">
            <?php endif; ?>

            <article class="techpro-kpi techpro-kpi--<?= e($k['key']) ?>">
                <div class="techpro-kpi__head">
                    <span><?= e($k['label']) ?></span>
                    <span class="techpro-kpi__icon" aria-hidden="true">
                        <?= dss_ui_icon($k['icon']) ?>
                    </span>
                </div>

                <strong>
                    <?= $k['value'] === null
                        ? '—'
                        : number_format((int) $k['value'], 0, ',', '.') ?>
                </strong>

                <small><?= e($k['note']) ?></small>
            </article>

            <?php if ($k['url'] !== null): ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </section>

    <!-- CÔNG VIỆC CHÍNH: nhập chỉ số điện/nước (ngay dưới 4 ô tổng) -->

    <?php if (can('meter_readings.create')): ?>
        <section class="techpro-primary<?= $entryUrl ? '' : ' is-closed' ?>" aria-labelledby="techpro-primary-title">
            <span class="techpro-primary__icon" aria-hidden="true"><?= dss_ui_icon('meter') ?></span>

            <div class="techpro-primary__body">
                <h2 id="techpro-primary-title"><?= e(t('dash_tech.primary_title')) ?></h2>
            </div>

            <?php if ($entryUrl): ?>
                <a class="techpro-primary__cta" href="<?= e($entryUrl) ?>">
                    <span><?= e(t('dash_tech.primary_title')) ?></span>
                    <?= dss_ui_icon('arrow-right') ?>
                </a>
            <?php else: ?>
                <span class="techpro-primary__cta is-disabled" aria-disabled="true"><?= e(t('dash_tech.primary_closed')) ?></span>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- VIỆC CẦN XỬ LÝ: cảnh báo / công việc được giao (ngay dưới 4 ô tổng) -->
    <div class="techpro-board">

    <div class="techpro-section-label">
        <span class="techpro-section-label__icon" aria-hidden="true"><?= dss_ui_icon('clipboard') ?></span>
        <div><h2><?= e(t('dash_tech.section_work')) ?></h2></div>
    </div>

    <!-- TRUNG TÂM CÔNG VIỆC -->

    <section class="techpro-surface techpro-work"
             aria-labelledby="techpro-work-title">

        <header class="techpro-panel-head">
            <div>
                <h2 id="techpro-work-title">
                    <?= e(t('dash_tech.work_title')) ?>
                </h2>
            </div>

            <div class="techpro-head-links">
                <?php if ($alertUrl): ?>
                    <a href="<?= e($alertUrl) ?>">
                        <?= e(t('dash_tech.all_alerts')) ?>
                    </a>
                <?php endif; ?>

                <?php if ($taskUrl): ?>
                    <a href="<?= e($taskUrl) ?>">
                        <?= e(t('dash_tech.all_tasks')) ?>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <?php if (
            !$alertsAvailable || empty($tasks['available'])
        ): ?>
            <p class="techpro-warning">
                <?= e(t('dash_tech.source_na')) ?>
            </p>
        <?php endif; ?>

        <?php if (!$work): ?>

            <p class="techpro-empty">
                <?= e(t('dash_tech.no_work')) ?>
            </p>

        <?php else: ?>

            <div class="techpro-work-tools no-print">

                <div class="techpro-pills">
                    <button type="button"
                            class="is-active"
                            data-techpro-work-filter="all">
                        <?= e(t('dash_tech.tab_all')) ?>
                    </button>

                    <button type="button"
                            data-techpro-work-filter="alert">
                        <?= e(t('dash_tech.tab_alert')) ?>
                    </button>

                    <button type="button"
                            data-techpro-work-filter="task">
                        <?= e(t('dash_tech.tab_task')) ?>
                    </button>
                </div>

                <label class="techpro-search">
                    <?= dss_ui_icon('search') ?>
                    <input
                        type="search"
                        data-techpro-work-search
                        placeholder="<?= e(t('dash_tech.search_ph')) ?>"
                        aria-label="<?= e(t('dash_tech.search_aria')) ?>"
                    >
                </label>
            </div>

            <div class="techpro-table-wrap">
                <table class="techpro-table">
                    <thead>
                        <tr>
                            <th><?= e(t('dash_tech.th_kind')) ?></th>
                            <th><?= e(t('dash_tech.th_owner')) ?></th>
                            <th><?= e(t('dash_tech.th_meter_loc')) ?></th>
                            <th><?= e(t('dash_tech.th_due')) ?></th>
                            <th><?= e(t('dash_tech.th_status')) ?></th>
                            <th><?= e(t('dash_tech.th_actions')) ?></th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($work as $item):

                        $r = $item['record'];
                        $isAlert = $item['type'] === 'alert';
                        $type = $isAlert ? 'alert' : 'task';

                        $detailId = (int) (
                            $isAlert
                                ? ($r['id'] ?? 0)
                                : ($r['alert_id'] ?? 0)
                        );

                        $due = $isAlert
                            ? null
                            : ($r['due_at'] ?? null);

                        $late = $due !== null
                            && in_array(
                                $r['status'] ?? '',
                                [
                                    'cho_thuc_hien',
                                    'dang_thuc_hien'
                                ],
                                true
                            )
                            && strtotime($due) < time();

                        $workTitle = (string) (
                            $isAlert
                                ? (
                                    ($r['rule_name'] ?? '')
                                    ?: (
                                        ($r['description'] ?? '')
                                        ?: t('dash_tech.alert_fallback')
                                    )
                                )
                                : (
                                    $r['content']
                                    ?? t('dash_tech.task_fallback')
                                )
                        );
                    ?>

                        <tr
                            data-techpro-work-row
                            data-kind="<?= e($type) ?>"
                            data-search="<?= e(
                                (
                                    $isAlert
                                        ? ($r['rule_name'] ?? '')
                                            . ' '
                                            . ($r['description'] ?? '')
                                        : ($r['content'] ?? '')
                                )
                                . ' '
                                . ($r['meter_code'] ?? '')
                                . ' '
                                . ($r['apartment_code'] ?? '')
                            ) ?>"
                        >

                            <td>
                                <span class="techpro-task-kind">
                                    <?= $isAlert
                                        ? e(t('dash_tech.tag_alert'))
                                        : (
                                            $item['type']
                                                === 'inspection_case'
                                                ? e(t('dash_tech.tag_case'))
                                                : e(t('dash_tech.tag_action'))
                                        ) ?>
                                </span>

                                <strong
                                    class="techpro-work-title"
                                    title="<?= e($workTitle) ?>"
                                >
                                    <?= e($workTitle) ?>
                                </strong>

                                <?php if (strlen($workTitle) > 140): ?>
                                    <details class="techpro-work-more">
                                        <summary>
                                            <?= e(t('dash_tech.show_full')) ?>
                                        </summary>
                                        <div>
                                            <?= nl2br(e($workTitle)) ?>
                                        </div>
                                    </details>
                                <?php endif; ?>

                                <?php if ($isAlert): ?>
                                    <div>
                                        <?= alert_priority_badge(
                                            $r['priority']
                                        ) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= e(
                                    $isAlert
                                        ? (
                                            $r['created_by_name']
                                            ?? t('dash_tech.alert_creator')
                                        )
                                        : (
                                            $r['assigned_to_name']
                                            ?? t('dash_tech.you')
                                        )
                                ) ?>

                                <small>
                                    <?= $isAlert
                                        ? e(t('dash_tech.creator'))
                                        : e(t('dash_tech.assigned')) ?>
                                </small>
                            </td>

                            <td>
                                <?= e(
                                    ($r['meter_code'] ?? '')
                                    ?: t('dash_tech.no_meter')
                                ) ?>

                                <small>
                                    <?= e(
                                        implode(
                                            ' / ',
                                            array_filter(
                                                [
                                                    $r['building_code'] ?? null,
                                                    $r['zone_code'] ?? null,
                                                    $r['apartment_code'] ?? null
                                                ],
                                                static fn($x) =>
                                                    $x !== null
                                                    && $x !== ''
                                            )
                                        ) ?: t('dash_tech.no_location')
                                    ) ?>
                                </small>
                            </td>

                            <td class="<?= $late
                                ? 'techpro-late'
                                : '' ?>">

                                <?= $due !== null
                                    ? e(format_datetime($due))
                                    : e(t('dash_tech.no_due')) ?>
                            </td>

                            <td>
                                <?= $isAlert
                                    ? alert_status_badge($r['status'])
                                    : e(
                                        [
                                            'da_giao' => t('dash_tech.ts_assigned'),
                                            'cho_thuc_hien' => t('dash_tech.ts_todo'),
                                            'dang_thuc_hien' => t('dash_tech.ts_doing'),
                                            'hoan_thanh' => t('dash_tech.ts_done'),
                                            'da_huy' => t('dash_tech.ts_cancelled')
                                        ][$r['status']]
                                        ?? $r['status']
                                    ) ?>
                            </td>

                            <td>
                                <?php if (
                                    $detailId > 0
                                    && can('alerts.view')
                                ): ?>
                                    <a
                                        class="techpro-row-action"
                                        href="<?= e(
                                            base_url(
                                                '/alerts/' . $detailId
                                            )
                                        ) ?>"
                                    >
                                        <?= $isAlert
                                            ? e(t('dash_tech.view_alerts'))
                                            : e(t('dash_tech.open_task')) ?>
                                    </a>
                                <?php else: ?>
                                    <span>—</span>
                                <?php endif; ?>
                            </td>

                        </tr>
                    <?php endforeach; ?>

                    </tbody>
                </table>
            </div>

            <p
                class="techpro-table-note"
                data-techpro-work-counter
            >
                <?= e(t('dash_tech.showing_n', ['n' => count($work)])) ?>
            </p>
        <?php endif; ?>
    </section>

    <!-- PHÂN TÍCH: xu hướng tiêu thụ (cả hàng) + cơ cấu trạng thái cảnh báo + nhóm căn tiêu thụ cao -->

    <div class="techpro-section-label">
        <span class="techpro-section-label__icon" aria-hidden="true"><?= dss_ui_icon('chart') ?></span>
        <div><h2><?= e(t('dash_tech.section_analytics')) ?></h2></div>
    </div>

    <?php /* Bố cục 2 cột: xu hướng + công việc (trái), cơ cấu cảnh báo + nhóm căn tiêu thụ cao (phải) */ ?>



        <section class="techpro-surface techpro-chart-panel techpro-chart-panel--combined techpro-analytics__trend">

            <header class="techpro-panel-head">
                <div>

                    <h2><?= e(t('dash_tech.trend_title')) ?></h2>
                </div>

                <select
                    data-techpro-range
                    aria-label="<?= e(t('dash_tech.range_aria')) ?>"
                >
                    <option value="6"><?= e(t('dash_tech.n_periods', ['n' => 6])) ?></option>
                    <option value="3"><?= e(t('dash_tech.n_periods', ['n' => 3])) ?></option>
                </select>
            </header>

            <div class="techpro-combined-legend"
                 aria-label="<?= e(t('dash_tech.legend_aria')) ?>">

                <?php if (isset($trendCharts['dien'])): ?>
                    <span>
                        <i class="techpro-legend-line is-electric"></i>
                        <?= e(t('dash_tech.elec')) ?> <small><?= e(t('dash_tech.axis_left')) ?></small>
                    </span>
                <?php endif; ?>

                <?php if (isset($trendCharts['nuoc'])): ?>
                    <span>
                        <i class="techpro-legend-line is-water"></i>
                        <?= e(t('dash_tech.water')) ?> <small><?= e(t('dash_tech.axis_right')) ?></small>
                    </span>
                <?php endif; ?>
            </div>

            <div
                class="techpro-svg techpro-svg--combined"
                data-techpro-combined
                role="img"
                aria-label="<?= e(t('dash_tech.trend_aria')) ?>"
            ></div>

            <div class="techpro-chart-foot">
                <span>
                    <?= e(t('dash_tech.axes_note')) ?>
                </span>

                <?php if ($readingUrl): ?>
                    <a href="<?= e($readingUrl) ?>">
                        <?= e(t('dash_tech.reading_lookup')) ?>
                    </a>
                <?php endif; ?>
            </div>
        </section>

        <!-- DONUT CẢNH BÁO -->

        <section class="techpro-surface techpro-chart-panel techpro-analytics__status">
            <header class="techpro-panel-head">
                <div>
                    <h2><?= e(t('dash_tech.status_title')) ?></h2>
                </div>
            </header>

            <div class="techpro-donut-layout">
                <div
                    class="techpro-donut"
                    data-techpro-donut
                    role="img"
                    aria-label="<?= e(t('dash_tech.status_aria')) ?>"
                ></div>

                <div class="techpro-legend"
                     data-techpro-legend></div>
            </div>

            <div class="techpro-chart-foot">
                <span>
                    <?= e(t('dash_tech.status_note')) ?>
                </span>

                <?php if ($alertUrl): ?>
                    <a href="<?= e($alertUrl) ?>"><?= e(t('dash_tech.view_alerts')) ?></a>
                <?php endif; ?>
            </div>
        </section>

        <section class="techpro-surface techpro-chart-panel techpro-chart-panel--ranking">
            <header class="techpro-panel-head">
                <div>

                    <h2><?= e(t('dash_tech.rank_title')) ?></h2>
                </div>

                <?php if ($selectedUtility === ''): ?>
                    <select
                        data-techpro-rank-utility
                        aria-label="<?= e(t('dash_tech.rank_aria')) ?>"
                    >
                        <option value="dien"><?= e(t('dash_tech.elec')) ?></option>
                        <option value="nuoc"><?= e(t('dash_tech.water')) ?></option>
                    </select>
                <?php endif; ?>
            </header>

            <div
                class="techpro-ranking"
                data-techpro-ranking
                data-selected-utility="<?= e(
                    $selectedUtility !== ''
                        ? $selectedUtility
                        : 'dien'
                ) ?>"
            ></div>

            <div class="techpro-chart-foot">
                <span>
                    <?= e(t('dash_tech.rank_note')) ?>
                </span>

                <?php if ($readingUrl): ?>
                    <a href="<?= e($readingUrl) ?>"><?= e(t('dash_tech.details')) ?></a>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<script type="application/json" data-techpro-data><?= $json ?: '{}' ?></script>
