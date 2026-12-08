<?php
$openPeriods = $choices['open'] ?? [];
$historicalPeriods = $choices['historical'] ?? [];
?>
<div class="page-head">
    <div>
        <h1 class="page-title"><?= e(t('approvals_v2.title')) ?></h1>
        <p class="page-subtitle"><?= e(t('approvals_v2.subtitle')) ?></p>
    </div>
</div>

<?php if ($openPeriods !== []): ?>
    <section class="panel">
        <div class="panel__head"><h2 class="panel__title"><?= e(t('approvals_v2.open_title')) ?></h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th><?= e(t('approvals_v2.th_period')) ?></th><th><?= e(t('approvals_v2.th_status')) ?></th><th><?= e(t('approvals_v2.th_time')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($openPeriods as $period): ?>
                    <tr>
                        <td><?= e($period['period_code']) ?></td>
                        <td><?= e(label_of('period_status', $period['status'])) ?></td>
                        <td><?= e($period['start_date']) ?> – <?= e($period['end_date']) ?></td>
                        <td><a class="btn btn--primary btn--sm" href="<?= e(base_url('/periods/' . (int) $period['id'] . '/approvals')) ?>"><?= e(t('approvals_v2.open_list')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <div class="notice-box"><?= e(t('approvals_v2.no_open')) ?></div>
<?php endif; ?>

<?php if ($historicalPeriods !== []): ?>
    <section class="panel">
        <div class="panel__head"><h2 class="panel__title"><?= e(t('approvals_v2.history_title')) ?></h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th><?= e(t('approvals_v2.th_period')) ?></th><th><?= e(t('approvals_v2.th_status')) ?></th><th><?= e(t('approvals_v2.th_time')) ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($historicalPeriods as $period): ?>
                    <tr>
                        <td><?= e($period['period_code']) ?></td>
                        <td><?= e(label_of('period_status', $period['status'])) ?></td>
                        <td><?= e($period['start_date']) ?> – <?= e($period['end_date']) ?></td>
                        <td><a class="btn btn--secondary btn--sm" href="<?= e(base_url('/periods/' . (int) $period['id'] . '/approvals')) ?>"><?= e(t('approvals_v2.view_history')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
