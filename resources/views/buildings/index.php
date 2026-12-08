
<?php
/** @var array $filters @var array $pager */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';

$rows = $pager['data'];
$page = (int) $pager['page'];
$lastPage = (int) $pager['last_page'];
$perPage = (int) $pager['per_page'];
$total = (int) $pager['total'];
$from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
$to = min($total, $page * $perPage);
$basePath = '/buildings';
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-buildings.css')) ?>">
<div class="hv-buildings">
    <section class="hv-buildings__hero" aria-labelledby="hv-buildings-title">
        <div class="hv-buildings__identity">
            <span class="hv-buildings__hero-icon" aria-hidden="true"><?= dss_ui_icon('building') ?></span>
            <div>
                <h1 id="hv-buildings-title"><?= e(t('page.buildings')) ?></h1>
                <p><?= e(t('landing.buildings.subtitle')) ?></p>
            </div>
        </div>
        <?php if (can('buildings.create')): ?>
            <a class="btn hv-buildings__btn hv-buildings__btn--primary" href="<?= e(base_url('/buildings/create')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                <?= e(t('common.actions.add_building')) ?>
            </a>
        <?php endif; ?>
    </section>

    <section class="hv-buildings__panel" aria-labelledby="hv-buildings-list-title">
        <div class="hv-buildings__panel-top">
            <div class="hv-buildings__panel-name">
                <h2 id="hv-buildings-list-title"><?= e(t('bldg_v2.list_title')) ?></h2>
                <span class="hv-buildings__count"><?= e(t('bldg_v2.n_records', ['n' => $total])) ?></span>
            </div>
            <form class="hv-buildings__filters" method="get" action="<?= e(base_url('/buildings')) ?>">
                <input type="hidden" name="per_page" value="<?= $perPage ?>">
                <div class="hv-buildings__search">
                    <label class="sr-only" for="hv-building-q"><?= e(t('common.fields.search')) ?></label>
                    <?= dss_ui_icon('search') ?>
                    <input id="hv-building-q" name="q" type="search" value="<?= e($filters['q']) ?>"
                        placeholder="<?= e(t('bldg_v2.search_ph')) ?>" autocomplete="off">
                </div>
                <div class="hv-buildings__status">
                    <label for="hv-building-status"><?= e(t('common.fields.status')) ?></label>
                    <select id="hv-building-status" name="status">
                        <option value=""><?= e(t('common.options.all')) ?></option>
                        <?php foreach (master_labels('record_status') as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn hv-buildings__btn hv-buildings__btn--primary"><?= dss_ui_icon('filter') ?> <?= e(t('common.actions.filter')) ?></button>
                <a class="btn hv-buildings__btn hv-buildings__btn--outline" href="<?= e(base_url('/buildings')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11a9 9 0 1 1 2 6M3 4v7h7"/></svg>
                    <?= e(t('common.actions.clear_filters')) ?>
                </a>
            </form>
        </div>

        <?php if ($rows === []): ?>
            <div class="hv-buildings__empty">
                <?= dss_ui_icon('building') ?>
                <p><?= e(t('landing.buildings.empty')) ?></p>
                <?php if ($filters['q'] !== '' || $filters['status'] !== ''): ?>
                    <a href="<?= e(base_url('/buildings')) ?>"><?= e(t('bldg_v2.clear_to_all')) ?></a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="hv-buildings__table-wrap">
                <table class="data-table hv-buildings__table">
                    <thead>
                        <tr>
                            <th scope="col" class="hv-buildings__index">#</th>
                            <th scope="col"><?= e(t('common.fields.code')) ?></th>
                            <th scope="col"><?= e(t('common.fields.building_name')) ?></th>
                            <th scope="col" class="num"><?= e(t('common.fields.zone')) ?></th>
                            <th scope="col" class="num"><?= e(t('common.fields.apartment')) ?></th>
                            <th scope="col"><?= e(t('common.fields.status')) ?></th>
                            <th scope="col"><?= e(t('bldg_v2.th_created_at')) ?></th>
                            <th scope="col"><?= e(t('bldg_v2.th_created_by')) ?></th>
                            <th scope="col" class="hv-buildings__actions-head"><?= e(t('common.fields.actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $i => $row): ?>
                            <tr class="<?= $row['status'] === 'ngung' ? 'row-muted' : '' ?>">
                                <td class="hv-buildings__index"><?= $from + $i ?></td>
                                <td><a class="hv-buildings__code" href="<?= e(base_url('/buildings/' . $row['id'])) ?>"><?= e($row['code']) ?></a></td>
                                <td class="hv-buildings__name"><?= e($row['name']) ?></td>
                                <td class="num"><?= (int) $row['zone_count'] ?></td>
                                <td class="num"><?= (int) $row['apartment_count'] ?></td>
                                <td><?= status_badge($row['status']) ?></td>
                                <td class="hv-buildings__date"><?= e(format_datetime($row['created_at'] ?? null)) ?></td>
                                <td class="hv-buildings__creator"><?= e($row['created_by_name'] ?? '—') ?></td>
                                <td class="hv-buildings__actions">
                                    <a href="<?= e(base_url('/buildings/' . $row['id'])) ?>"><?= dss_ui_icon('file') ?> <?= e(t('common.actions.details')) ?></a>
                                    <?php if (can('buildings.update')): ?>
                                        <a href="<?= e(base_url('/buildings/' . $row['id'] . '/edit')) ?>"><?= dss_ui_icon('edit') ?> <?= e(t('common.actions.edit')) ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <footer class="hv-buildings__footer">
            <form method="get" action="<?= e(base_url($basePath)) ?>" class="hv-buildings__page-size">
                <input type="hidden" name="q" value="<?= e($filters['q']) ?>">
                <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
                <label class="sr-only" for="hv-buildings-per-page"><?= e(t('bldg_v2.per_page_label')) ?></label>
                <select id="hv-buildings-per-page" name="per_page" onchange="this.form.requestSubmit()">
                    <?php foreach ([10, 20, 50] as $size): ?>
                        <option value="<?= $size ?>" <?= $perPage === $size ? 'selected' : '' ?>><?= e(t('bldg_v2.n_per_page', ['n' => $size])) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit"><?= e(t('bldg_v2.apply')) ?></button></noscript>
            </form>
            <span class="hv-buildings__summary"><?= e(t('bldg_v2.showing', ['from' => $from, 'to' => $to, 'total' => $total])) ?></span>
            <nav class="hv-buildings__pagination" aria-label="<?= e(t('bldg_v2.pager_aria')) ?>">
                <?php if ($page > 1): ?>
                    <a class="hv-buildings__page-button" href="<?= e(url_with($basePath, $filters, ['page' => $page - 1])) ?>" aria-label="<?= e(t('bldg_v2.prev')) ?>">‹</a>
                <?php else: ?>
                    <span class="hv-buildings__page-button is-disabled" aria-disabled="true" aria-label="<?= e(t('bldg_v2.no_prev')) ?>">‹</span>
                <?php endif; ?>
                <?php for ($n = max(1, $page - 2); $n <= min($lastPage, $page + 2); $n++): ?>
                    <?php if ($n === $page): ?>
                        <span class="hv-buildings__page-button is-current" aria-current="page"><?= $n ?></span>
                    <?php else: ?>
                        <a class="hv-buildings__page-button" href="<?= e(url_with($basePath, $filters, ['page' => $n])) ?>"><?= $n ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $lastPage): ?>
                    <a class="hv-buildings__page-button" href="<?= e(url_with($basePath, $filters, ['page' => $page + 1])) ?>" aria-label="<?= e(t('bldg_v2.next')) ?>">›</a>
                <?php else: ?>
                    <span class="hv-buildings__page-button is-disabled" aria-disabled="true" aria-label="<?= e(t('bldg_v2.no_next')) ?>">›</span>
                <?php endif; ?>
            </nav>
            <form class="hv-buildings__jump" method="get" action="<?= e(base_url($basePath)) ?>">
                <input type="hidden" name="q" value="<?= e($filters['q']) ?>">
                <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
                <input type="hidden" name="per_page" value="<?= $perPage ?>">
                <label for="hv-buildings-go-page"><?= e(t('bldg_v2.jump')) ?></label>
                <input id="hv-buildings-go-page" type="number" name="page" value="<?= $page ?>" min="1" max="<?= $lastPage ?>" required>
                <button type="submit" class="hv-buildings__page-button hv-buildings__go"><?= e(t('bldg_v2.go')) ?></button>
            </form>
        </footer>
    </section>
</div>
