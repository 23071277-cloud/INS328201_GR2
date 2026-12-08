<?php
/** @var array $building BuildingService::detail() */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';

$isActive = ($building['status'] ?? '') === 'hoat_dong';
$buildingId = (int) $building['id'];
$zones = $building['zones'] ?? [];
$zoneCount = count($zones);
$activeApartments = (int) ($building['apartment_stats']['active'] ?? 0);
$totalApartments = (int) ($building['apartment_stats']['total'] ?? 0);
$apartmentUrl = url_with('/apartments', ['building_id' => (string) $buildingId]);
$meterUrl = url_with('/meters', ['building_id' => (string) $buildingId]);
$zoneIndexUrl = url_with('/zones', ['building_id' => (string) $buildingId]);
$auditUrl = url_with('/audit-logs', ['entity_type' => 'building', 'entity_id' => (string) $buildingId]);
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-building-detail.css')) ?>">
<div class="hv-building-detail" data-building-detail>
    <a class="btn btn--secondary detail-back-link hv-bldg-back" href="<?= e(base_url('/buildings')) ?>">
        <span aria-hidden="true">←</span><span><?= e(t('common.actions.back')) ?></span>
    </a>

    <header class="hv-bldg-hero">
        <div class="hv-bldg-hero__identity">
            <div class="hv-bldg-hero__symbol" aria-hidden="true"><?= dss_ui_icon('building') ?></div>
            <div class="hv-bldg-hero__text">
                <div class="hv-bldg-hero__status">
                    <?= status_badge($building['status']) ?>
                </div>
                <h1><?= e($building['code']) ?> <span aria-hidden="true">—</span> <?= e($building['name']) ?></h1>
                <div class="hv-bldg-hero__meta">
                    <span><?= dss_ui_icon('building') ?> <?= e(t('bldg_v2.code')) ?> <strong><?= e($building['code']) ?></strong></span>
                    <span><?= dss_ui_icon('calendar') ?> <?= e(t('bldg_v2.created')) ?> <strong><?= e(format_datetime($building['created_at'] ?? null)) ?></strong></span>
                    <span><?= dss_ui_icon('edit') ?> <?= e(t('bldg_v2.updated')) ?> <strong><?= e(format_datetime($building['updated_at'] ?? null)) ?></strong></span>
                </div>
            </div>
        </div>
        <div class="hv-bldg-hero__actions no-print">
            <?php if (can('buildings.update')): ?>
                <a class="btn hv-bldg-btn hv-bldg-btn--outline" href="<?= e(base_url('/buildings/' . $buildingId . '/edit')) ?>">
                    <?= dss_ui_icon('edit') ?> <?= e(t('bldg_v2.edit')) ?>
                </a>
            <?php endif; ?>
            <?php if ($isActive && can('buildings.deactivate')): ?>
                <?php
                $deactivateAction = '/buildings/' . $buildingId . '/deactivate';
                $deactivateMessage = t('lit.deactivate_building') . $building['code'] . t('lit.it_can_only_be_deactivated_when');
                $deactivateLabel = t('lit.deactivate_building_2');
                require BASE_PATH . '/resources/views/partials/deactivate_form.php';
                ?>
            <?php endif; ?>
        </div>
    </header>

    <nav class="hv-bldg-tabs no-print" aria-label="<?= e(t('bldg_v2.tabs_aria')) ?>">
        <a class="is-active" href="#hv-bldg-overview" aria-current="location"><?= dss_ui_icon('dashboard') ?> <?= e(t('bldg_v2.tab_overview')) ?></a>
        <a href="#hv-bldg-zones"><?= dss_ui_icon('map') ?> <?= e(t('bldg_v2.tab_zones')) ?> <span>(<?= $zoneCount ?>)</span></a>
        <?php if (can('apartments.view')): ?>
            <a href="<?= e($apartmentUrl) ?>"><?= dss_ui_icon('house') ?> <?= e(t('bldg_v2.tab_apartments')) ?> <span>(<?= $totalApartments ?>)</span></a>
        <?php endif; ?>
        <?php if (can('meters.view')): ?>
            <a href="<?= e($meterUrl) ?>"><?= dss_ui_icon('meter') ?> <?= e(t('bldg_v2.tab_meters')) ?></a>
        <?php endif; ?>
        <?php if (can('audit_logs.view')): ?>
            <a href="<?= e($auditUrl) ?>"><?= dss_ui_icon('clock') ?> <?= e(t('bldg_v2.tab_history')) ?></a>
        <?php endif; ?>
    </nav>

    <div class="hv-bldg-layout">
        <div class="hv-bldg-main">
            <section class="hv-bldg-panel hv-bldg-overview" id="hv-bldg-overview" aria-labelledby="hv-bldg-overview-title">
                <div class="hv-bldg-panel__head">
                    <div>
                        <h2 id="hv-bldg-overview-title"><?= dss_ui_icon('building') ?> <?= e(t('bldg_v2.overview_title')) ?></h2>
                        <p><?= e(t('bldg_v2.overview_sub')) ?></p>
                    </div>
                </div>
                <!-- Chi tiết dạng hàng thông tin, không tạo các card KPI của mockup. -->
                <dl class="hv-bldg-facts">
                    <div><dt><?= e(t('bldg_v2.building_code')) ?></dt><dd><?= e($building['code']) ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.building_name')) ?></dt><dd><?= e($building['name']) ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.status')) ?></dt><dd><?= status_badge($building['status']) ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.apartments_active_total')) ?></dt><dd><?= $activeApartments ?> / <?= $totalApartments ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.zones_in')) ?></dt><dd><?= e(t('bldg_v2.n_zones', ['n' => $zoneCount])) ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.created_at')) ?></dt><dd><?= e(format_datetime($building['created_at'] ?? null)) ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.updated_at')) ?></dt><dd><?= e(format_datetime($building['updated_at'] ?? null)) ?></dd></div>
                </dl>
            </section>

            <section class="hv-bldg-panel hv-bldg-zones" id="hv-bldg-zones" aria-labelledby="hv-bldg-zones-title">
                <div class="hv-bldg-panel__head hv-bldg-zones__head">
                    <div>
                        <h2 id="hv-bldg-zones-title"><?= dss_ui_icon('map') ?> <?= e(t('bldg_v2.zones_title')) ?> <span class="hv-bldg-count"><?= $zoneCount ?></span></h2>
                        <p><?= e(t('bldg_v2.zones_sub', ['code' => $building['code']])) ?></p>
                    </div>
                    <div class="hv-bldg-zones__actions no-print">
                        <?php if (can('apartments.view')): ?>
                            <a class="btn hv-bldg-btn hv-bldg-btn--outline" href="<?= e($apartmentUrl) ?>"><?= dss_ui_icon('house') ?> <?= e(t('bldg_v2.view_apartments')) ?></a>
                        <?php endif; ?>
                        <?php if ($isActive && can('zones.create')): ?>
                            <a class="btn hv-bldg-btn hv-bldg-btn--primary" href="<?= e(url_with('/zones/create', ['building_id' => (string) $buildingId])) ?>"><?= e(t('bldg_v2.add_zone')) ?></a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($zones === []): ?>
                    <div class="hv-bldg-empty"><?= dss_ui_icon('map') ?><p><?= e(t('ui.this_building_has_no_zones_yet')) ?></p></div>
                <?php else: ?>
                    <form class="hv-bldg-zone-filter no-print" data-zone-filter>
                        <label class="hv-bldg-zone-search" for="hv-bldg-zone-query">
                            <?= dss_ui_icon('search') ?>
                            <input id="hv-bldg-zone-query" type="search" placeholder="<?= e(t('bldg_v2.zone_search_ph')) ?>" autocomplete="off" data-zone-query>
                        </label>
                        <div class="hv-bldg-zone-filter__status">
                            <label for="hv-bldg-zone-status"><?= e(t('bldg_v2.status')) ?></label>
                            <select id="hv-bldg-zone-status" data-zone-status>
                                <option value=""><?= e(t('bldg_v2.all')) ?></option>
                                <?php foreach (master_labels('record_status') as $value => $label): ?>
                                    <option value="<?= e($value) ?>"><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn hv-bldg-btn hv-bldg-btn--primary" type="submit"><?= dss_ui_icon('search') ?> <?= e(t('bldg_v2.filter')) ?></button>
                        <button class="btn hv-bldg-btn hv-bldg-btn--outline" type="button" data-zone-reset><?= e(t('bldg_v2.reset')) ?></button>
                    </form>

                    <div class="hv-bldg-table-wrap">
                        <table class="data-table hv-bldg-table">
                            <thead><tr>
                                <th>#</th>
                                <th><?= e(t('bldg_v2.th_zone_code')) ?></th>
                                <th><?= e(t('bldg_v2.th_zone_name')) ?></th>
                                <th><?= e(t('bldg_v2.th_zone_type')) ?></th>
                                <th class="num"><?= e(t('bldg_v2.th_apartments')) ?></th>
                                <th><?= e(t('bldg_v2.status')) ?></th>
                                <?php if (can('zones.view')): ?><th class="hv-bldg-table__action"><?= e(t('bldg_v2.th_actions')) ?></th><?php endif; ?>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($zones as $i => $zone): ?>
                                <tr data-zone-row data-zone-status-value="<?= e($zone['status']) ?>"
                                    data-zone-search-text="<?= e($zone['code'] . ' ' . $zone['name'] . ' ' . label_of('zone_type', $zone['zone_type'])) ?>">
                                    <td><?= $i + 1 ?></td>
                                    <td class="hv-bldg-table__code">
                                        <?php if (can('zones.view')): ?>
                                            <a href="<?= e(base_url('/zones/' . $zone['id'])) ?>"><?= e($zone['code']) ?></a>
                                        <?php else: ?><?= e($zone['code']) ?><?php endif; ?>
                                    </td>
                                    <td><?= e($zone['name']) ?></td>
                                    <td><?= e(label_of('zone_type', $zone['zone_type'])) ?></td>
                                    <td class="num"><?= (int) $zone['apartment_count'] ?></td>
                                    <td><?= status_badge($zone['status']) ?></td>
                                    <?php if (can('zones.view')): ?>
                                        <td class="hv-bldg-table__action"><a href="<?= e(base_url('/zones/' . $zone['id'])) ?>"><?= dss_ui_icon('arrow-right') ?> <?= e(t('bldg_v2.details')) ?></a></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="hv-bldg-filter-empty" data-zone-empty hidden><?= e(t('bldg_v2.no_match')) ?></div>
                    <footer class="hv-bldg-zone-footer no-print" data-zone-footer>
                        <div class="hv-bldg-zone-footer__size">
                            <label for="hv-zone-size"><?= e(t('bldg_v2.show')) ?></label>
                            <select id="hv-zone-size" data-zone-size>
                                <option value="10">10</option><option value="20" selected>20</option><option value="50">50</option>
                            </select>
                            <span><?= e(t('bldg_v2.per_page')) ?></span>
                        </div>
                        <span class="hv-bldg-zone-footer__count" data-zone-count><?= e(t('bldg_v2.showing', ['from' => $zoneCount > 0 ? 1 : 0, 'to' => $zoneCount, 'total' => $zoneCount])) ?></span>
                        <div class="hv-bldg-zone-footer__pager">
                            <button type="button" data-zone-prev aria-label="<?= e(t('bldg_v2.prev')) ?>">‹</button>
                            <span data-zone-page aria-live="polite">1</span>
                            <button type="button" data-zone-next aria-label="<?= e(t('bldg_v2.next')) ?>">›</button>
                        </div>
                    </footer>
                <?php endif; ?>
            </section>
        </div>

        <aside class="hv-bldg-aside">
            <section class="hv-bldg-panel hv-bldg-aside__info">
                <h2><?= dss_ui_icon('info') ?> <?= e(t('bldg_v2.info_title')) ?></h2>
                <dl>
                    <div><dt><?= e(t('bldg_v2.building_code')) ?></dt><dd><?= e($building['code']) ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.status')) ?></dt><dd><?= status_badge($building['status']) ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.total_zones')) ?></dt><dd><?= $zoneCount ?></dd></div>
                    <div><dt><?= e(t('bldg_v2.active_apartments')) ?></dt><dd><?= $activeApartments ?> / <?= $totalApartments ?></dd></div>
                </dl>
            </section>
            <section class="hv-bldg-panel hv-bldg-aside__quick no-print">
                <h2><?= dss_ui_icon('arrow-right') ?> <?= e(t('bldg_v2.quick')) ?></h2>
                <?php if (can('buildings.update')): ?>
                    <a href="<?= e(base_url('/buildings/' . $buildingId . '/edit')) ?>"><?= dss_ui_icon('edit') ?> <?= e(t('bldg_v2.edit_building')) ?></a>
                <?php endif; ?>
                <?php if (can('apartments.view')): ?>
                    <a href="<?= e($apartmentUrl) ?>"><?= dss_ui_icon('house') ?> <?= e(t('bldg_v2.view_apartments')) ?></a>
                <?php endif; ?>
                <?php if (can('zones.view')): ?>
                    <a href="<?= e($zoneIndexUrl) ?>"><?= dss_ui_icon('map') ?> <?= e(t('bldg_v2.zone_list')) ?></a>
                <?php endif; ?>
                <?php if (can('audit_logs.view')): ?>
                    <a href="<?= e($auditUrl) ?>"><?= dss_ui_icon('clock') ?> <?= e(t('bldg_v2.audit')) ?></a>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</div>
<script src="<?= e(asset('js/hybrid-v2-building-detail.js')) ?>"></script>
