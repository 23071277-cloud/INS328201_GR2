<div class="page-head"><h1 class="page-title"><?= e(t('adj_v2.title')) ?></h1></div>
<?php if (!$ready): ?><div class="alert alert-warning"><?= e(t('adj_v2.no_migration_ro')) ?></div><?php endif; ?>
<div class="card"><p><?= e(t('adj_v2.index_hint')) ?></p>
<table class="table"><thead><tr><th><?= e(t('adj_v2.th_request')) ?></th><th><?= e(t('adj_v2.th_apartment_period')) ?></th><th><?= e(t('adj_v2.th_status')) ?></th><th><?= e(t('adj_v2.th_proposed_debit')) ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a href="<?= e(base_url('/billing-adjustments/'.$r['id'])) ?>">#<?= e($r['id']) ?></a></td><td><?= e($r['code'].' / '.$r['period_code']) ?></td><td><?= e(label_t('billing_adjustment.status.' . $r['status'], \App\Services\BillingAdjustmentService::statusLabel($r['status']))) ?></td><td><?= e(money_vnd($r['amount'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
