<?php
$snapshot = json_decode($q['snapshot'],true);
$statusClasses = ['submitted'=>'badge--warning','approved'=>'badge--active','rejected'=>'badge--danger','withdrawn'=>'badge--muted','stale_input'=>'badge--warning'];
?>
<div class="adjustment-detail-page">
<header class="card adjustment-detail-header">
<div><h1 class="page-title"><?= e(t('adj_v2.request_title', ['id' => $q['id']])) ?></h1><span class="badge <?= e($statusClasses[$q['status']] ?? 'badge--muted') ?>"><?= e(label_t('billing_adjustment.status.' . $q['status'], \App\Services\BillingAdjustmentService::statusLabel($q['status']))) ?></span></div>
<a class="btn btn--secondary detail-back-link" href="<?= e(base_url('/charges/'.$q['charge_id'].'/adjustments')) ?>"><span aria-hidden="true">←</span><span><?= e(t('common.actions.back')) ?></span></a>
</header>
<?php if ($q['status'] === 'approved' && !$reconciliationCurrent): ?><div class="alert alert-warning"><?= e(t('adj_v2.mismatch')) ?></div><?php endif; ?>
<section class="card adjustment-detail-info"><h2><?= e(t('adj_v2.info')) ?></h2>
<dl class="adjustment-info-grid">
<div><dt><?= e(t('adj_v2.period')) ?></dt><dd><?= e($snapshot['period']['period_code']) ?></dd></div>
<div><dt><?= e(t('adj_v2.apartment')) ?></dt><dd><?= e($snapshot['current']['apartment']['code']) ?></dd></div>
<div><dt><?= e(t('adj_v2.original_bill')) ?></dt><dd>#<?= e($q['charge_id']) ?></dd></div>
<div><dt><?= e(t('adj_v2.start_date')) ?></dt><dd><?= e(format_date($q['effective_date'])) ?></dd></div>
<div class="adjustment-info-amount"><dt><?= e(t('adj_v2.th_proposed_debit')) ?></dt><dd><?= e(money_vnd($q['amount'])) ?></dd></div>
</dl>
<div class="adjustment-content-grid">
<div class="adjustment-content-block"><h3><?= e(t('adj_v2.explanation')) ?></h3><p><?= e($q['explanation']) ?></p></div>
<div class="adjustment-content-block"><h3><?= e(t('adj_v2.evidence_short')) ?></h3><p><?= e($q['evidence']) ?></p></div>
</div></section>
<section class="card adjustment-detail-fees"><h2><?= e(t('adj_v2.parking')) ?></h2>
<div class="adjustment-detail-table-wrap" tabindex="0" role="region" aria-label="<?= e(t('adj_v2.parking')) ?>">
<table class="table"><thead><tr><th><?= e(t('adj_v2.th_fee_type')) ?></th><th><?= e(t('adj_v2.th_qty')) ?></th><th><?= e(t('adj_v2.th_unit_price')) ?></th><th><?= e(t('adj_v2.th_version')) ?></th><th><?= e(t('adj_v2.th_amount')) ?></th></tr></thead><tbody>
<?php foreach ($snapshot['current']['fees'] as $f): if ($f['group'] !== 'parking') continue; ?><tr><td><?= e(config_labels('pricing.fee_type')[$f['fee_type']]['label'] ?? $f['fee_type']) ?></td><td><?= e($f['base_quantity']) ?></td><td><?= e(money_vnd($f['unit_price'])) ?></td><td>#<?= e($f['rate_id']) ?> / <?= e($f['rate_effective_date']) ?></td><td><?= e(money_vnd($f['amount'])) ?></td></tr><?php endforeach; ?></tbody></table>
</div><div class="adjustment-fees-total"><span><?= e(t('adj_v2.th_proposed_debit')) ?></span><strong><?= e(money_vnd($q['amount'])) ?></strong></div></section>
<?php if ($q['status'] === 'submitted'): ?>
<?php foreach (['approve'=>t('adj_v2.approve'),'reject'=>t('adj_v2.reject'),'withdraw'=>t('adj_v2.withdraw')] as $action=>$label):
if ($action === 'withdraw' ? (!can('billing_adjustments.submit') || auth_user()['id'] != $q['initiated_by']) : (!can('billing_adjustments.decide') || auth_user()['id'] == $q['initiated_by'])) continue; ?>
<?php if ($action === 'withdraw'): ?><details class="card adjustment-detail-withdraw"><summary><?= e(t('adj_v2.withdraw')) ?></summary><?php else: ?><section class="card adjustment-detail-decision"><?php endif; ?>
<form method="post" action="<?= e(base_url('/billing-adjustments/'.$q['id'].'/'.$action)) ?>"><?= csrf_field() ?><div class="form-group"><label><?= e(t('adj_v2.reason_for', ['action' => $label])) ?></label><textarea class="form-control" name="reason" maxlength="1000" required></textarea></div><button class="btn <?= $action === 'approve' ? 'btn--primary' : 'btn--danger-ghost' ?>"><?= e($label) ?></button></form>
<?php if ($action === 'withdraw'): ?></details><?php else: ?></section><?php endif; ?>
<?php endforeach; endif; ?>
<section class="adjustment-detail-financial"><h2><?= e(t('adj_v2.original_and_extra')) ?></h2>
<div class="adjustment-detail-summary-grid">
<article class="card adjustment-detail-summary"><h3><?= e(t('adj_v2.original_kept')) ?></h3><dl>
<div class="adjustment-detail-summary-main"><dt><?= e(t('adj_v2.due')) ?></dt><dd><?= e(money_vnd($balances['original'])) ?></dd></div>
<div><dt><?= e(t('adj_v2.recorded')) ?></dt><dd><?= e(money_vnd($balances['original_paid'])) ?></dd></div>
<div><dt><?= e(t('adj_v2.remaining')) ?></dt><dd><?= e(money_vnd($balances['original_remaining'])) ?></dd></div>
</dl></article>
<article class="card adjustment-detail-summary"><h3><?= e(t('adj_v2.extra_debit')) ?><?= $balances['debit'] ? ' #'.e($balances['debit']['id']) : '' ?></h3><dl>
<div class="adjustment-detail-summary-main"><dt><?= e(t('adj_v2.due')) ?></dt><dd><?= e(money_vnd($balances['supplementary'])) ?></dd></div>
<div><dt><?= e(t('adj_v2.recorded')) ?></dt><dd>0,00 VND</dd></div>
<div><dt><?= e(t('adj_v2.remaining')) ?></dt><dd><?= e(money_vnd($balances['supplementary_remaining'])) ?></dd></div>
</dl></article>
<article class="card adjustment-detail-summary adjustment-detail-summary-total"><h3><?= e(t('adj_v2.total_obligation')) ?></h3><p><?= e(money_vnd($balances['combined'])) ?></p></article>
</div><p class="form-hint"><?= e(t('adj_v2.balance_note')) ?></p></section>
<section class="card adjustment-detail-history"><h2><?= e(t('adj_v2.history')) ?></h2>
<div class="adjustment-detail-table-wrap" tabindex="0" role="region" aria-label="<?= e(t('adj_v2.history')) ?>">
<table class="table"><thead><tr><th><?= e(t('adj_v2.th_request')) ?></th><th><?= e(t('adj_v2.th_status')) ?></th><th><?= e(t('adj_v2.th_by')) ?></th><th><?= e(t('adj_v2.th_debit')) ?></th><th><?= e(t('adj_v2.th_reason')) ?></th></tr></thead><tbody>
<?php foreach ($history as $r): ?><tr><td><a href="<?= e(base_url('/billing-adjustments/'.$r['id'])) ?>">#<?= e($r['id']) ?></a><br><?= e($r['created_at']) ?></td><td><span class="badge <?= e($statusClasses[$r['status']] ?? 'badge--muted') ?>"><?= e(label_t('billing_adjustment.status.' . $r['status'], \App\Services\BillingAdjustmentService::statusLabel($r['status']))) ?></span><?php if ($r['reconciliation_id']): ?><br><?= e(t('adj_v2.rec_n', ['id' => $r['reconciliation_id']])) ?><?php endif; ?></td><td>#<?= e($r['initiated_by']) ?> / <?= e($r['decided_by'] ?? '—') ?><br><?= e($r['decided_at'] ?? '') ?></td><td><?= e(money_vnd($r['amount'])) ?><?php if ($r['debit_id']): ?><br><a href="<?= e(base_url('/supplementary-debits/'.$r['debit_id'])) ?>"><?= e(t('adj_v2.debit_n', ['id' => $r['debit_id']])) ?></a><?php endif; ?></td><td class="adjustment-history-reason"><?= e($r['decision_reason'] ?? $r['explanation']) ?></td></tr><?php endforeach; ?></tbody></table>
</div></section>
</div>
