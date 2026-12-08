
<?php
/** @var array $filters @var array $pager @var array $periodOptions @var array $buildingOptions @var array $zoneOptions */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';
$breadcrumbs = [[t('crumbs.readings'), null], [t('page.readings'), null]];
require BASE_PATH . '/resources/views/partials/breadcrumb.php';

$rows = $pager['data'];
$onPage = ['confirmed' => 0, 'pending' => 0, 'attention' => 0];
$readingState = static function (array $r): array {
    $workflow = json_decode((string) ($r['workflow_value'] ?? ''), true);
    if (($r['status'] ?? '') === 'nhap' && ($r['workflow_action'] ?? '') === 'RETURN_METER_READING') {
        return [t('rd_index.st_returned'), 'badge--danger', 'attention', is_array($workflow) ? ($workflow['reason'] ?? '') : ''];
    }
    if (($r['status'] ?? '') === 'nhap' && is_array($workflow) && ($workflow['workflow_state'] ?? '') === 'draft') {
        return [t('rd_index.st_draft'), 'badge--muted', 'attention', ''];
    }
    if (($r['status'] ?? '') === 'nhap') {
        return [t('rd_index.st_pending'), 'badge--warning', 'pending', ''];
    }
    if (($r['status'] ?? '') === 'da_xac_nhan') {
        return [t('rd_index.st_confirmed'), 'badge--active', 'confirmed', ''];
    }
    return [t('rd_index.st_unknown'), 'badge--muted', 'attention', ''];
};
foreach ($rows as $row) {
    $status = $readingState($row);
    $onPage[$status[2]]++;
}
$filterKeys = ['period_id','building_id','zone_id','q','meter_code','utility_type','status','source'];
$sortChoices = [
    'period_desc' => t('rd_index.sort_period_desc'), 'period_asc' => t('rd_index.sort_period_asc'),
    'apartment' => t('rd_index.sort_apartment'), 'consumption_desc' => t('rd_index.sort_consumption_desc'),
    'consumption_asc' => t('rd_index.sort_consumption_asc'), 'entry_desc' => t('rd_index.sort_entry_desc'),
];
$allFilters = $filters;
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-readings.css')) ?>">
<div class="hv-readings">
    <section class="hv-rd-hero">
        <div class="hv-rd-hero__main">
            <span class="hv-rd-hero__icon" aria-hidden="true"><?= dss_ui_icon('search') ?></span>
            <div>
                <h1><?= e(t('rd_index.title')) ?></h1>
                <p><?= e(t('rd_index.subtitle')) ?></p>
            </div>
        </div>
        <div class="hv-rd-hero__actions">
            <?php if ((auth_user()['role'] ?? '') === 'ky_thuat' && can('meter_readings.create')): ?>
                <a class="btn btn--ghost" href="<?= e(base_url('/readings/input')) ?>"><?= dss_ui_icon('edit') ?> <?= e(t('rd_index.enter_readings')) ?></a>
            <?php endif; ?>
            <a class="btn btn--ghost" href="<?= e(url_with('/readings/export', $allFilters)) ?>" data-no-live>
                <?= dss_ui_icon('download') ?> <?= e(t('rd_index.export')) ?>
            </a>
        </div>
    </section>

    <section class="hv-rd-kpis" aria-label="<?= e(t('rd_index.kpis_aria')) ?>">
        <?php foreach ([
            [t('rd_index.kpi_total'), (int) $pager['total'], t('rd_index.kpi_total_note'), 'meter', 'blue'],
            [t('rd_index.st_confirmed'), $onPage['confirmed'], t('rd_index.kpi_on_page'), 'check', 'green'],
            [t('rd_index.st_pending'), $onPage['pending'], t('rd_index.kpi_on_page'), 'clock', 'orange'],
            [t('rd_index.kpi_attention'), $onPage['attention'], t('rd_index.kpi_on_page'), 'alert-triangle', 'red'],
        ] as [$name,$value,$note,$icon,$tone]): ?>
            <article class="hv-rd-kpi hv-rd-kpi--<?= e($tone) ?>">
                <span class="hv-rd-kpi__icon" aria-hidden="true"><?= dss_ui_icon($icon) ?></span>
                <div><span><?= e($name) ?></span><strong><?= (int) $value ?></strong><small><?= e($note) ?></small></div>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="hv-rd-panel hv-rd-filters" aria-label="<?= e(t('rd_index.filters_aria')) ?>">
        <details open>
            <summary><span><?= dss_ui_icon('filter') ?> <strong><?= e(t('rd_index.filters_aria')) ?></strong></span><small><?= e(t('rd_index.toggle')) ?> <?= dss_ui_icon('chevron-down') ?></small></summary>
            <form method="get" action="<?= e(base_url('/readings')) ?>" class="hv-rd-filter-form">
                <input type="hidden" name="sort" value="<?= e($filters['sort']) ?>">
                <input type="hidden" name="per_page" value="<?= e($filters['per_page']) ?>">
                <div class="form-group">
                    <label for="period_id"><?= e(t('rd_index.f_period')) ?></label>
                    <select id="period_id" name="period_id"><option value=""><?= e(t('rd_index.all')) ?></option>
                        <?php foreach ($periodOptions as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $filters['period_id'] === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['period_code']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="building_id"><?= e(t('rd_index.f_building')) ?></label>
                    <select id="building_id" name="building_id"><option value=""><?= e(t('rd_index.all')) ?></option>
                        <?php foreach ($buildingOptions as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $filters['building_id'] === (string) $b['id'] ? 'selected' : '' ?>><?= e($b['code']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="zone_id"><?= e(t('rd_index.f_zone')) ?></label>
                    <select id="zone_id" name="zone_id"><option value=""><?= e(t('rd_index.all')) ?></option>
                        <?php foreach ($zoneOptions as $z): ?><option value="<?= (int) $z['id'] ?>" <?= $filters['zone_id'] === (string) $z['id'] ? 'selected' : '' ?>><?= e($z['building_code'] . ' / ' . $z['code']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label for="q"><?= e(t('rd_index.f_apartment')) ?></label><input id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('rd_index.ph_apartment')) ?>"></div>
                <div class="form-group"><label for="meter_code"><?= e(t('rd_index.f_meter')) ?></label><input id="meter_code" name="meter_code" value="<?= e($filters['meter_code']) ?>" placeholder="<?= e(t('rd_index.f_meter')) ?>"></div>
                <div class="form-group">
                    <label for="utility_type"><?= e(t('rd_index.f_utility')) ?></label>
                    <select id="utility_type" name="utility_type"><option value=""><?= e(t('rd_index.all')) ?></option>
                        <?php foreach (master_labels('utility_type') as $v => $label): ?><option value="<?= e($v) ?>" <?= $filters['utility_type'] === $v ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status"><?= e(t('rd_index.f_status')) ?></label>
                    <select id="status" name="status"><option value=""><?= e(t('rd_index.all')) ?></option>
                        <?php foreach (['action'=>t('rd_index.st_action'),'draft'=>t('rd_index.st_draft'),'nhap'=>t('rd_index.st_pending'),'returned'=>t('rd_index.st_returned'),'da_xac_nhan'=>t('rd_index.st_confirmed')] as $v => $label): ?><option value="<?= e($v) ?>" <?= $filters['status'] === $v ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="source"><?= e(t('rd_index.f_source')) ?></label>
                    <select id="source" name="source"><option value=""><?= e(t('rd_index.all')) ?></option>
                        <?php foreach (config_labels('readings.reading_source') as $v => $label): ?><option value="<?= e($v) ?>" <?= $filters['source'] === $v ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="hv-rd-filter-actions">
                    <a class="btn btn--ghost" href="<?= e(base_url('/readings')) ?>"><?= e(t('rd_index.clear')) ?></a>
                    <button class="btn btn--primary" type="submit"><?= dss_ui_icon('search') ?> <?= e(t('rd_index.apply_filter')) ?></button>
                </div>
            </form>
        </details>
    </section>

    <section class="hv-rd-panel hv-rd-results" aria-labelledby="hv-rd-list-title">
        <header class="hv-rd-results__head">
            <div class="hv-rd-results__title">
                <?= dss_ui_icon('clipboard') ?>
                <h2 id="hv-rd-list-title"><?= e(t('rd_index.list_title')) ?> <span><?= e(t('rd_index.n_records', ['n' => (int) $pager['total']])) ?></span></h2>
            </div>
            <form class="hv-rd-results__controls" method="get" action="<?= e(base_url('/readings')) ?>">
                <?php foreach ($filterKeys as $key): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($filters[$key]) ?>"><?php endforeach; ?>
                <label for="rd-sort"><?= e(t('rd_index.sort')) ?></label>
                <select id="rd-sort" name="sort" data-rd-autosubmit>
                    <?php foreach ($sortChoices as $v => $label): ?><option value="<?= e($v) ?>" <?= $filters['sort'] === $v ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
                <label for="rd-page-size"><?= e(t('rd_index.show')) ?></label>
                <select id="rd-page-size" name="per_page" data-rd-autosubmit>
                    <?php foreach ([10,20,50] as $size): ?><option value="<?= $size ?>" <?= (int) $filters['per_page'] === $size ? 'selected' : '' ?>><?= e(t('rd_index.per_page', ['n' => $size])) ?></option><?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn btn--ghost"><?= e(t('rd_index.apply')) ?></button></noscript>
            </form>
        </header>
        <?php if ($rows === []): ?>
            <div class="empty-state"><p><?= e(t('landing.readings.empty')) ?></p></div>
        <?php else: ?>
            <div class="hv-rd-selection-bar">
                <span data-rd-selected-count><?= e(t('rd_index.selected_0')) ?></span>
                <button class="btn btn--ghost" type="button" data-rd-copy disabled><?= e(t('rd_index.copy')) ?></button>
                <span class="hv-rd-selection-feedback" role="status" aria-live="polite" data-rd-feedback></span>
            </div>
            <div class="table-wrap hv-rd-table-wrap">
                <table class="data-table hv-rd-table">
                    <thead><tr>
                        <th><input type="checkbox" aria-label="<?= e(t('rd_index.check_all')) ?>" data-rd-check-all></th>
                        <th><?= e(t('rd_index.th_period')) ?></th><th><?= e(t('rd_index.th_apartment')) ?></th><th><?= e(t('rd_index.th_meter')) ?></th><th><?= e(t('rd_index.th_utility')) ?></th>
                        <th class="num"><?= e(t('rd_index.th_prev')) ?></th><th class="num"><?= e(t('rd_index.th_curr')) ?></th><th class="num"><?= e(t('rd_index.th_cons')) ?></th>
                        <th><?= e(t('rd_index.th_status')) ?></th><th><?= e(t('rd_index.th_source')) ?></th><th><?= e(t('rd_index.th_entered_by')) ?></th><th><?= e(t('rd_index.th_time')) ?></th><th><?= e(t('rd_index.th_actions')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): [$label, $badge, $type, $reason] = $readingState($r); ?>
                        <tr>
                            <td><input type="checkbox" aria-label="<?= e(t('rd_index.check_meter', ['code' => $r['meter_code']])) ?>" data-rd-check value="<?= e($r['meter_code']) ?>"></td>
                            <td><strong><?= e($r['period_code']) ?></strong></td>
                            <td><?= e($r['building_code'] . ' / ' . $r['apartment_code']) ?></td>
                            <td><?= e($r['meter_code']) ?></td>
                            <td><span class="hv-rd-utility <?= $r['utility_type'] === 'nuoc' ? 'is-water' : 'is-electricity' ?>">
                                <?= dss_ui_icon($r['utility_type'] === 'nuoc' ? 'droplet' : 'bolt') ?> <?= e(label_of('utility_type', $r['utility_type'])) ?>
                            </span></td>
                            <td class="num"><?= e(format_decimal($r['previous_reading'])) ?></td>
                            <td class="num"><?= e(format_decimal($r['current_reading'])) ?></td>
                            <td class="num hv-rd-consumption"><strong><?= e(format_decimal($r['consumption'])) ?></strong></td>
                            <td><span class="badge <?= e($badge) ?>"><?= e($label) ?></span><?php if ($reason !== ''): ?><small class="hv-rd-reason"><?= e($reason) ?></small><?php endif; ?></td>
                            <td><?= e(config_labels('readings.reading_source')[$r['source']] ?? $r['source']) ?>
                                <?php if ($r['import_batch_id']): ?><a href="<?= e(base_url('/imports/' . $r['import_batch_id'])) ?>">#<?= (int) $r['import_batch_id'] ?></a><?php endif; ?>
                            </td>
                            <td><?= e($r['entered_by_name'] ?? '—') ?></td>
                            <td><?= e($r['created_at']) ?></td>
                            <td><a class="hv-rd-detail" href="<?= e(base_url('/readings/' . $r['id'])) ?>"><?= e(t('rd_index.details')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php $basePath = '/readings'; require BASE_PATH . '/resources/views/partials/pagination.php'; ?>
    </section>
</div>
<script src="<?= e(asset('js/hybrid-v2-readings.js')) ?>"></script>
