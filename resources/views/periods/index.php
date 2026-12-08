<?php
/** @var array $filters @var array $pager @var int[] $years */

// Tổng quan toàn bộ kỳ (không theo bộ lọc) - chỉ đọc, chỉ để hiển thị
$allPeriods = (new \App\Services\BillingPeriodService())->options();
$openPeriods = array_values(array_filter($allPeriods, static fn (array $p): bool => in_array($p['status'] ?? '', ['mo', 'mo_lai'], true)));
$lockedCount = count(array_filter($allPeriods, static fn (array $p): bool => ($p['status'] ?? '') === 'da_khoa'));
$latest = $allPeriods[0] ?? null;
$currentOpen = $openPeriods[0] ?? null;

$statusLabels = config_labels('readings.period_status');
$statusTone = ['mo' => 'open', 'mo_lai' => 'reopen', 'da_khoa' => 'locked'];
$filterUrl = static fn (array $over): string => url_with('/periods', $filters, $over + ['page' => null]);
$hasFilter = $filters['status'] !== '' || $filters['year'] !== '';

// Kế toán: cùng danh sách kỳ, nhưng bấm vào kỳ -> trang Tính phí của kỳ (chỉ đổi link, không đổi quyền)
$billingMode = (auth_user()['role'] ?? '') === 'ke_toan' && can('billing.view');
$periodHref = static fn (int $id): string => base_url('/periods/' . $id . ($billingMode ? '/billing' : ''));
$pageTitle = $billingMode ? t('menu.billing') : t('page.periods');
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-periods.css')) ?>">

<div class="pl-page">

    <header class="pl-hero">
        <div class="pl-hero__title">
            <span class="pl-hero__icon" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            </span>
            <div>
                <h1><?= e($pageTitle) ?></h1>
            </div>
        </div>
        <div class="pl-hero__actions">
            <?php if ($currentOpen !== null): ?>
                <a class="pl-btn" href="<?= e($periodHref((int) $currentOpen['id'])) ?>">
                    <span class="pl-dot pl-dot--open" aria-hidden="true"></span>
                    <?= e(t('per_list.go_open', ['code' => $currentOpen['period_code']])) ?>
                </a>
            <?php endif; ?>
            <?php if (can('billing_periods.create')): ?>
                <a class="pl-btn pl-btn--primary" href="<?= e(base_url('/periods/create')) ?>">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    <?= e(ltrim(t('common.actions.new_period'), '+ ')) ?>
                </a>
            <?php endif; ?>
        </div>
    </header>

    <!-- Kỳ đang mở: lên đầu để bấm vào làm việc ngay -->
    <section class="pl-open" aria-labelledby="pl-open-title">
        <header class="pl-open__head">
            <h2 id="pl-open-title"><span class="pl-dot pl-dot--open" aria-hidden="true"></span><?= e(t('per_list.open_title')) ?> <span class="pl-count"><?= count($openPeriods) ?></span></h2>
        </header>
        <?php if ($openPeriods === []): ?>
            <p class="pl-open__none"><?= e(t('per_list.open_none')) ?></p>
        <?php else: ?>
            <div class="pl-open__grid">
                <?php foreach ($openPeriods as $op):
                    [$omm, $oyy] = array_pad(explode('/', (string) $op['period_code'], 2), 2, '');
                    $otone = $statusTone[$op['status']] ?? 'open'; ?>
                    <a class="pl-open-card pl-open-card--<?= e($otone) ?>" href="<?= e($periodHref((int) $op['id'])) ?>">
                        <span class="pl-period__tile" aria-hidden="true"><b><?= e($omm) ?></b><small><?= e($oyy) ?></small></span>
                        <span class="pl-open-card__body">
                            <strong><?= e(t('common.fields.period')) ?> <?= e($op['period_code']) ?></strong>
                            <small><?= e(format_date($op['start_date'])) ?> → <?= e(format_date($op['end_date'])) ?></small>
                            <span class="pl-status pl-status--<?= e($otone) ?>"><span class="pl-dot pl-dot--<?= e($otone) ?>" aria-hidden="true"></span><?= e($statusLabels[$op['status']] ?? $op['status']) ?></span>
                        </span>
                        <span class="pl-open-card__cta"><?= e($billingMode ? t('per_list.cta_billing') : t('per_list.cta_open')) ?> <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="pl-stats" aria-label="<?= e(t('per_list.stats_aria')) ?>">
        <article class="pl-stat pl-stat--total">
            <span class="pl-stat__label"><?= e(t('per_list.stat_total')) ?></span>
            <strong><?= count($allPeriods) ?></strong>
            <small><?= e(t('per_list.stat_total_note')) ?></small>
        </article>
        <article class="pl-stat pl-stat--open">
            <span class="pl-stat__label"><?= e(t('per_list.stat_open')) ?></span>
            <strong><?= count($openPeriods) ?></strong>
            <small><?= e(t('per_list.stat_open_note')) ?></small>
        </article>
        <article class="pl-stat pl-stat--locked">
            <span class="pl-stat__label"><?= e(t('per_list.stat_locked')) ?></span>
            <strong><?= $lockedCount ?></strong>
            <small><?= e(t('per_list.stat_locked_note')) ?></small>
        </article>
        <article class="pl-stat pl-stat--latest">
            <span class="pl-stat__label"><?= e(t('per_list.stat_latest')) ?></span>
            <strong><?= e($latest['period_code'] ?? '—') ?></strong>
            <small><?= $latest !== null ? e($statusLabels[$latest['status']] ?? $latest['status']) . ' · ' . e(format_date($latest['start_date'])) . ' – ' . e(format_date($latest['end_date'])) : '—' ?></small>
        </article>
    </section>

    <section class="pl-card">
        <header class="pl-card__head">
            <div>
                <h2><?= e(t('per_list.list_title')) ?> <span class="pl-count"><?= (int) $pager['total'] ?></span></h2>
            </div>

            <div class="pl-toolbar">
                <nav class="pl-chips" aria-label="<?= e(t('common.fields.status')) ?>">
                    <a class="pl-chip<?= $filters['status'] === '' ? ' is-active' : '' ?>" href="<?= e($filterUrl(['status' => null])) ?>"<?= $filters['status'] === '' ? ' aria-current="true"' : '' ?>><?= e(t('common.options.all')) ?></a>
                    <?php foreach ($statusLabels as $value => $label): ?>
                        <a class="pl-chip<?= $filters['status'] === $value ? ' is-active' : '' ?>" href="<?= e($filterUrl(['status' => $value])) ?>"<?= $filters['status'] === $value ? ' aria-current="true"' : '' ?>>
                            <span class="pl-dot pl-dot--<?= e($statusTone[$value] ?? 'muted') ?>" aria-hidden="true"></span><?= e($label) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <form method="get" action="<?= e(base_url('/periods')) ?>" class="pl-year">
                    <?php if ($filters['status'] !== ''): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif; ?>
                    <label for="year" class="pl-sr"><?= e(t('common.fields.year')) ?></label>
                    <select id="year" name="year" data-pl-autosubmit>
                        <option value=""><?= e(t('per_list.all_years')) ?></option>
                        <?php foreach ($years as $y): ?>
                            <option value="<?= (int) $y ?>" <?= $filters['year'] === (string) $y ? 'selected' : '' ?>><?= e(t('common.fields.year')) ?> <?= (int) $y ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="pl-btn pl-btn--sm"><?= e(t('common.actions.filter')) ?></button>
                    <?php if ($hasFilter): ?>
                        <a class="pl-clear" href="<?= e(base_url('/periods')) ?>"><?= e(t('common.actions.clear_filters')) ?></a>
                    <?php endif; ?>
                </form>
            </div>
        </header>

        <?php if ($pager['data'] === []): ?>
            <div class="pl-empty">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                <p><?= e(t('landing.periods.empty')) ?></p>
            </div>
        <?php else: ?>
            <div class="pl-table-wrap">
                <table class="pl-table">
                    <thead>
                        <tr>
                            <th><?= e(t('common.fields.period')) ?></th>
                            <th><?= e(t('per_list.th_range')) ?></th>
                            <th><?= e(t('ui.reading_due')) ?></th>
                            <th><?= e(t('common.fields.status')) ?></th>
                            <th class="num"><?= e(t('ui.readings_entered')) ?></th>
                            <th class="num"><?= e(t('period_v2.th_pending')) ?></th>
                            <th><?= e(t('common.fields.created_by')) ?></th>
                            <th><span class="pl-sr"><?= e(t('period_v2.th_actions')) ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pager['data'] as $row):
                        $href = $periodHref((int) $row['id']);
                        $code = (string) $row['period_code'];
                        [$mm, $yy] = array_pad(explode('/', $code, 2), 2, '');
                        $tone = $statusTone[$row['status']] ?? 'muted';
                        $rc = (int) $row['reading_count'];
                        $dc = (int) $row['draft_count'];
                        $creator = trim((string) ($row['created_by_name'] ?? ''));
                        $initials = $creator === '' ? '—' : mb_strtoupper(implode('', array_map(static fn (string $w): string => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', $creator), -2))));
                        ?>
                        <tr class="pl-row pl-row--<?= e($tone) ?>" data-href="<?= e($href) ?>">
                            <td data-label="<?= e(t('common.fields.period')) ?>">
                                <a class="pl-period" href="<?= e($href) ?>">
                                    <span class="pl-period__text"><strong><?= e($code) ?></strong></span>
                                </a>
                            </td>
                            <td data-label="<?= e(t('per_list.th_range')) ?>" class="pl-muted"><?= e(format_date($row['start_date'])) ?> <span aria-hidden="true">→</span> <?= e(format_date($row['end_date'])) ?></td>
                            <td data-label="<?= e(t('ui.reading_due')) ?>" class="pl-muted"><?= $row['reading_due_date'] ? e(format_date($row['reading_due_date'])) : '<span class="pl-faint">—</span>' ?></td>
                            <td data-label="<?= e(t('common.fields.status')) ?>"><span class="pl-status pl-status--<?= e($tone) ?>"><span class="pl-dot pl-dot--<?= e($tone) ?>" aria-hidden="true"></span><?= e($statusLabels[$row['status']] ?? label_t('readings.period_status_unknown', 'Chưa xác định')) ?></span></td>
                            <td data-label="<?= e(t('ui.readings_entered')) ?>" class="num"><span class="pl-num<?= $rc === 0 ? ' pl-faint' : '' ?>"><?= $rc ?></span></td>
                            <td data-label="<?= e(t('period_v2.th_pending')) ?>" class="num"><?= $dc > 0 ? '<span class="pl-pending">' . $dc . '</span>' : '<span class="pl-faint">0</span>' ?></td>
                            <td data-label="<?= e(t('common.fields.created_by')) ?>"><span class="pl-user"><span class="pl-avatar" aria-hidden="true"><?= e($initials) ?></span><?= e($creator === '' ? '—' : $creator) ?></span></td>
                            <td class="pl-action"><a class="pl-detail" href="<?= e($href) ?>"><?= e($billingMode ? t('per_list.cta_billing') : t('common.actions.details')) ?><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php $basePath = '/periods'; require BASE_PATH . '/resources/views/partials/pagination.php'; ?>
</div>
<script>
document.querySelectorAll('tr.pl-row[data-href]').forEach(function (tr) {
    tr.addEventListener('click', function (ev) {
        if (ev.target.closest('a,button,input,select,label,form')) return;
        if (window.getSelection && window.getSelection().toString()) return;
        window.location.href = tr.dataset.href;
    });
});
document.querySelectorAll('[data-pl-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { sel.form.submit(); });
});
</script>
