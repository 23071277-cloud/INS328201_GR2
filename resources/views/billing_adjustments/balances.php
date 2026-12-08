<div class="card"><h2><?= e(t('adj_v2.original_and_extra')) ?></h2>
<table class="table"><thead><tr><th><?= e(t('adj_v2.th_item')) ?></th><th><?= e(t('adj_v2.due')) ?></th><th><?= e(t('adj_v2.recorded')) ?></th><th><?= e(t('adj_v2.remaining')) ?></th></tr></thead><tbody>
<tr><td><?= e(t('adj_v2.original_kept')) ?></td><td><?= e(money_vnd($balances['original'])) ?></td><td><?= e(money_vnd($balances['original_paid'])) ?></td><td><?= e(money_vnd($balances['original_remaining'])) ?></td></tr>
<tr><td><?= e(t('adj_v2.extra_debit')) ?><?= $balances['debit'] ? ' #'.e($balances['debit']['id']) : '' ?></td><td><?= e(money_vnd($balances['supplementary'])) ?></td><td>0,00 VND</td><td><?= e(money_vnd($balances['supplementary_remaining'])) ?></td></tr>
</tbody></table><p><strong><?= e(t('adj_v2.total_obligation')) ?> <?= e(money_vnd($balances['combined'])) ?></strong></p>
<p class="form-hint"><?= e(t('adj_v2.balance_note')) ?></p></div>
