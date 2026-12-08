<?php
$snapshot = json_decode($d['snapshot'],true);
$parkingCents = 0;
foreach ($snapshot['current']['fees'] as $fee) { if ($fee['group'] === 'parking') $parkingCents += \App\Services\MoneyCalculator::fromDb($fee['amount']); }
?>
<div class="page-head"><h1 class="page-title"><?= e(t('adj_v2.debit_title', ['id' => $d['id']])) ?></h1><a class="btn btn--secondary detail-back-link" href="<?= e(base_url('/billing-adjustments/'.$d['request_id'])) ?>"><span aria-hidden="true">←</span><span><?= e(t('common.actions.back')) ?></span></a></div>
<div class="card"><p><?= e(t('adj_v2.debit_line1', ['charge' => $d['charge_id'], 'apartment' => $snapshot['current']['apartment']['code'], 'period' => $snapshot['period']['period_code']])) ?></p>
<p><?= e(t('adj_v2.debit_line2', ['rec' => $d['reconciliation_id'], 'by' => $d['approved_by'], 'at' => $d['created_at']])) ?></p>
<p><strong><?= e(t('adj_v2.debit_amount', ['amount' => money_vnd($d['amount'])])) ?></strong></p>
<p><?= e(t('adj_v2.debit_parking', ['orig' => money_vnd($snapshot['charge']['parking_fee_amount']), 'rec' => money_vnd($parkingCents,true)])) ?></p>
<table class="table"><thead><tr><th><?= e(t('adj_v2.th_fee_type')) ?></th><th><?= e(t('adj_v2.th_qty')) ?></th><th><?= e(t('adj_v2.th_unit_price')) ?></th><th><?= e(t('adj_v2.th_version_effective')) ?></th><th><?= e(t('adj_v2.th_amount')) ?></th></tr></thead><tbody>
<?php foreach ($snapshot['current']['fees'] as $f): if ($f['group'] !== 'parking') continue; ?><tr><td><?= e(config_labels('pricing.fee_type')[$f['fee_type']]['label'] ?? $f['fee_type']) ?></td><td><?= e($f['base_quantity']) ?></td><td><?= e(money_vnd($f['unit_price'])) ?></td><td>#<?= e($f['rate_id']) ?> / <?= e($f['rate_effective_date']) ?></td><td><?= e(money_vnd($f['amount'])) ?></td></tr><?php endforeach; ?></tbody></table>
<p><?= e(t('adj_v2.debit_note')) ?></p></div>
<?php require __DIR__.'/balances.php'; require __DIR__.'/history.php'; ?>
