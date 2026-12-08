<div class="adjustment-charge-page">
<div class="page-head"><div><h1 class="page-title"><?= e(t('adj_v2.charge_title', ['id' => $id])) ?></h1></div><div class="page-head__actions"><a class="btn btn--secondary detail-back-link" href="<?= e(base_url('/charges/' . (int) $id)) ?>"><span aria-hidden="true">←</span><span><?= e(t('common.actions.back')) ?></span></a></div></div>
<section class="adjustment-financial"><div class="adjustment-section-head"><h2><?= e(t('adj_v2.original_and_extra')) ?></h2><span class="form-hint"><?= e(t('adj_v2.th_item')) ?></span></div>
<div class="adjustment-summary-grid">
<article class="adjustment-summary-card"><h3><?= e(t('adj_v2.original_kept')) ?></h3><dl>
<div class="adjustment-summary-main"><dt><?= e(t('adj_v2.due')) ?></dt><dd><?= e(money_vnd($balances['original'])) ?></dd></div>
<div><dt><?= e(t('adj_v2.recorded')) ?></dt><dd><?= e(money_vnd($balances['original_paid'])) ?></dd></div>
<div><dt><?= e(t('adj_v2.remaining')) ?></dt><dd><?= e(money_vnd($balances['original_remaining'])) ?></dd></div>
</dl></article>
<article class="adjustment-summary-card"><h3><?= e(t('adj_v2.extra_debit')) ?><?= $balances['debit'] ? ' #'.e($balances['debit']['id']) : '' ?></h3><dl>
<div class="adjustment-summary-main"><dt><?= e(t('adj_v2.due')) ?></dt><dd><?= e(money_vnd($balances['supplementary'])) ?></dd></div>
<div><dt><?= e(t('adj_v2.recorded')) ?></dt><dd>0,00 VND</dd></div>
<div><dt><?= e(t('adj_v2.remaining')) ?></dt><dd><?= e(money_vnd($balances['supplementary_remaining'])) ?></dd></div>
</dl></article>
<article class="adjustment-summary-card adjustment-summary-total"><h3><?= e(t('adj_v2.total_obligation')) ?></h3><p class="adjustment-total-value"><?= e(money_vnd($balances['combined'])) ?></p></article>
</div>
<p class="form-hint adjustment-financial-note"><?= e(t('adj_v2.balance_note')) ?></p></section>
<?php foreach ($form['errors'] as $errors): foreach ($errors as $message): ?><div class="alert alert-danger"><?= e(message_t($message)) ?></div><?php endforeach; endforeach; ?>
<?php if (!$ready): ?><p><?= e(t('adj_v2.no_migration')) ?></p><?php endif; ?>
<?php if ($error): ?><div class="alert alert-warning"><?= e(message_t($error)) ?></div><?php endif; ?>
<?php if ($snapshot): ?>
<section class="card adjustment-proposal-card"><h2><?= e(t('adj_v2.basis', ['period' => $snapshot['period']['period_code']])) ?></h2>
<p class="adjustment-proposal-note"><?= e(t('adj_v2.parking_proposed')) ?> <strong><?= e(money_vnd($snapshot['amount'])) ?></strong>. <?= e(t('adj_v2.date_note')) ?></p>
<div class="table-wrap"><table class="table"><thead><tr><th><?= e(t('adj_v2.th_fee_type')) ?></th><th><?= e(t('adj_v2.th_qty')) ?></th><th><?= e(t('adj_v2.th_unit_price')) ?></th><th><?= e(t('adj_v2.th_version_effective')) ?></th><th><?= e(t('adj_v2.th_current_amount')) ?></th></tr></thead><tbody>
<?php foreach ($snapshot['current']['fees'] as $fee): if ($fee['group'] !== 'parking') continue; ?><tr><td><?= e(config_labels('pricing.fee_type')[$fee['fee_type']]['label'] ?? $fee['fee_type']) ?></td><td><?= e($fee['base_quantity']) ?></td><td><?= e(money_vnd($fee['unit_price'])) ?></td><td>#<?= e($fee['rate_id']) ?> / <?= e($fee['rate_effective_date']) ?></td><td><?= e(money_vnd($fee['amount'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if (can('billing_adjustments.submit')): ?><form class="adjustment-proposal-form" method="post" action="<?= e(base_url('/charges/'.$id.'/adjustments')) ?>">
<?= csrf_field() ?><input type="hidden" name="input_hash" value="<?= e(\App\Services\BillingAdjustmentService::fingerprint($snapshot)) ?>"><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(32))) ?>">
<div class="form-group adjustment-form-wide"><label><?= e(t('adj_v2.effective_date')) ?></label><input class="form-control" type="date" name="effective_date" required value="<?= e($form['old']['effective_date'] ?? '') ?>"></div>
<div class="form-group adjustment-form-wide adjustment-confirm"><label><input type="checkbox" name="full_period" value="1" required> <?= e(t('adj_v2.full_period')) ?></label></div>
<div class="form-group"><label><?= e(t('adj_v2.explanation')) ?></label><textarea class="form-control" name="explanation" maxlength="1000" required><?= e($form['old']['explanation'] ?? '') ?></textarea></div>
<div class="form-group"><label><?= e(t('adj_v2.evidence')) ?></label><textarea class="form-control" name="evidence" maxlength="2000" required><?= e($form['old']['evidence'] ?? '') ?></textarea></div>
<div class="adjustment-form-actions"><button class="btn btn-primary btn--primary"><?= e(t('adj_v2.submit')) ?></button></div></form><?php endif; ?></section><?php endif; ?>
<section class="adjustment-history"><?php require __DIR__.'/history.php'; ?><div class="adjustment-history-empty" aria-hidden="true">—</div></section>
</div>
