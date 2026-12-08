<?php
$filters = $d['filters'];
$labels = [
    'da_giao' => t('tasks_v2.st_assigned'),
    'cho_thuc_hien' => t('tasks_v2.st_todo'),
    'dang_thuc_hien' => t('tasks_v2.st_doing'),
    'hoan_thanh' => t('tasks_v2.st_done'),
    'da_huy' => t('tasks_v2.st_cancelled'),
];
$select = static function (string $name, array $items, string $current, string $all = ''): void {
    echo '<select name="' . e($name) . '">';
    if ($all !== '') {
        echo '<option value="">' . e($all) . '</option>';
    }
    foreach ($items as $value => $label) {
        echo '<option value="' . e((string) $value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    echo '</select>';
};
$sources = $tasks['sources'] ?? [];
?>
<link rel="stylesheet" href="<?= e(asset('css/dashboard.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/technical-tasks.css')) ?>">
<div class="bql-dashboard tech-task-page">
    <header class="bql-topline">
        <div class="bql-heading">
            <h1><?= e($overdueOnly ? t('tasks_v2.title_overdue') : t('tasks_v2.title')) ?></h1>
        </div>
    </header>

    <form class="bql-filters" method="get">
        <div><label for="task_period"><?= e(t('tasks_v2.f_period')) ?></label><select id="task_period" name="period_id">
            <?php foreach ($options['periods'] as $period): ?>
                <option value="<?= (int) $period['id'] ?>" <?= (string) $period['id'] === $filters['period_id'] ? 'selected' : '' ?>><?= e($period['period_code']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div><label for="task_building"><?= e(t('tasks_v2.f_building')) ?></label><select id="task_building" name="building_id">
            <option value=""><?= e(t('tasks_v2.all_buildings')) ?></option>
            <?php foreach ($options['buildings'] as $building): ?>
                <option value="<?= (int) $building['id'] ?>" <?= (string) $building['id'] === $filters['building_id'] ? 'selected' : '' ?>><?= e($building['code']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div><label for="task_zone"><?= e(t('tasks_v2.f_zone')) ?></label><select id="task_zone" name="zone_id">
            <option value=""><?= e(t('tasks_v2.all_zones')) ?></option>
            <?php foreach ($options['zones'] as $zone): ?>
                <option value="<?= (int) $zone['id'] ?>" <?= (string) $zone['id'] === $filters['zone_id'] ? 'selected' : '' ?>><?= e($zone['name']) ?></option>
            <?php endforeach; ?>
        </select></div>
        <div><label for="task_utility"><?= e(t('tasks_v2.f_utility')) ?></label><select id="task_utility" name="utility_type">
            <option value=""><?= e(t('tasks_v2.all_utilities')) ?></option>
            <?php foreach (master_labels('utility_type') as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $value === $filters['utility_type'] ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select></div>
        <?php if ($overdueOnly): ?><input type="hidden" name="overdue_only" value="1"><?php endif; ?>
        <button class="bql-btn bql-btn--primary" type="submit"><?= e(t('tasks_v2.apply')) ?></button>
    </form>

    <section class="tech-kpis" aria-label="<?= e(t('tasks_v2.kpis_aria')) ?>">
        <?php foreach ([
            [t('tasks_v2.k_total'), $tasks['available'] ? $tasks['total'] : null],
            [t('tasks_v2.k_cases'), !empty($sources['inspection_cases']['available']) ? $sources['inspection_cases']['total'] : null],
            [t('tasks_v2.k_actions'), !empty($sources['recommendation_actions']['available']) ? $sources['recommendation_actions']['total'] : null],
            [t('tasks_v2.k_overdue'), $tasks['overdue']],
        ] as [$label, $value]): ?>
            <article class="tech-kpi"><span><?= e($label) ?></span><strong><?= $value === null ? '&mdash;' : (int) $value ?></strong></article>
        <?php endforeach; ?>
    </section>

    <section class="tech-panel">
        <header>
            <div><h2><?= e(t('tasks_v2.list')) ?></h2><p><?= e(t('tasks_v2.list_sub')) ?></p></div>
            <a href="<?= e(base_url('/dashboard')) ?>"><?= e(t('tasks_v2.back')) ?></a>
        </header>
        <?php if (!$tasks['available']): ?><div class="tech-source-warning"><?= e(t('tasks_v2.partial')) ?></div><?php endif; ?>
        <div class="tech-table-wrap">
            <table class="tech-table">
                <thead><tr><th><?= e(t('tasks_v2.th_task')) ?></th><th><?= e(t('tasks_v2.th_assignee')) ?></th><th><?= e(t('tasks_v2.th_meter')) ?></th><th><?= e(t('tasks_v2.th_due')) ?></th><th><?= e(t('tasks_v2.th_status')) ?></th><th><?= e(t('tasks_v2.th_actions')) ?></th></tr></thead>
                <tbody>
                <?php if ($tasks['available'] && (int) $tasks['total'] === 0): ?>
                    <tr><td colspan="6" class="tech-empty"><?= e(t('tasks_v2.none')) ?></td></tr>
                <?php elseif (!$tasks['rows']): ?>
                    <tr><td colspan="6" class="tech-empty"><?= e(t('tasks_v2.na')) ?></td></tr>
                <?php else: foreach ($tasks['rows'] as $task):
                    $inspection = $task['task_type'] === 'inspection_case';
                    $overdue = !$inspection
                        && in_array($task['status'], ['cho_thuc_hien', 'dang_thuc_hien'], true)
                        && $task['due_at'] !== null && strtotime($task['due_at']) < time();
                    ?>
                    <tr class="<?= $overdue ? 'is-overdue' : '' ?>">
                        <td data-label="<?= e(t('tasks_v2.l_task')) ?>"><span class="tech-task-type"><?= e($inspection ? t('tasks_v2.k_cases') : t('tasks_v2.k_actions')) ?></span><?= e($task['content']) ?></td>
                        <td data-label="<?= e(t('tasks_v2.th_assignee')) ?>"><?= e($task['assigned_to_name'] ?? t('tasks_v2.you')) ?></td>
                        <td data-label="<?= e(t('tasks_v2.th_meter')) ?>"><strong><?= $task['meter_code'] ? e($task['meter_code']) : e(t('tasks_v2.no_meter')) ?></strong><small><?= !empty($task['building_id']) ? e(t('tasks_v2.whole_building', ['code' => $task['building_code']])) : e(!empty($task['apartment_code']) ? ($task['building_code'] ?? '—') . ' / ' . $task['apartment_code'] : t('tasks_v2.no_location')) ?></small></td>
                        <td data-label="<?= e(t('tasks_v2.th_due')) ?>"><?= $task['due_at'] ? ($overdue ? '<b>' . e(t('tasks_v2.overdue')) . '</b> ' : '') . e(format_datetime($task['due_at'])) : e(t('tasks_v2.no_due')) ?></td>
                        <td data-label="<?= e(t('tasks_v2.th_status')) ?>"><span class="tech-task-status tech-task-status--<?= e($task['status']) ?>"><?= e($labels[$task['status']] ?? $task['status']) ?></span></td>
                        <td data-label="<?= e(t('tasks_v2.th_actions')) ?>"><a class="tech-btn tech-btn--compact" href="<?= e(base_url('/alerts/' . $task['alert_id'])) ?>"><?= e(t('tasks_v2.open')) ?></a></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>