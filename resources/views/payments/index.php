
<?php
/** @var bool $available @var array $periods @var ?array $summary @var array $recent */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';
$breadcrumbs = [[t('crumbs.payments'), null], [t('crumbs.payment_dashboard'), null]];
require BASE_PATH . '/resources/views/partials/breadcrumb.php';
$periods ??= [];
$recent ??= [];
$summary ??= null;

// Chỉ tính tỷ lệ để hiển thị. Không thay đổi tiền, trạng thái hoặc quy tắc thanh toán.
$payPercent = static function (int $part, int $total): float {
    return $total > 0 ? max(0.0, min(100.0, 100.0 * $part / $total)) : 0.0;
};
$moneyPercent = static function (string $part, string $total): float {
    $dueCents = \App\Services\MoneyCalculator::fromDb($total);
    $partCents = \App\Services\MoneyCalculator::fromDb($part);
    return $dueCents > 0 ? max(0.0, min(100.0, 100.0 * $partCents / $dueCents)) : 0.0;
};
$percentLabel = static fn (float $value): string => number_format($value, $value === floor($value) ? 0 : 1, ',', '.') . '%';
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-payments.css')) ?>">
<div class="hv-payments">
    <section class="hv-pay-header" aria-labelledby="hv-pay-heading">
        
        <?php if ($available): ?>
            <a class="btn btn--ghost hv-pay-header__review" href="<?= e(base_url('/payments/review')) ?>">
                <?= dss_ui_icon('search') ?>
                <?= e(t('ui.transactions_needing_review')) ?><?= (int) ($summary['counts']['unmatched'] ?? 0) ?>)
            </a>
        <?php endif; ?>
    </section>

    <?php if (!$available): ?>
        <div class="notice-box"><?= t('ui.payments_are_not_enabled_on_this') ?> <code>payment_transactions</code> <?= t('ui.is_missing_an_approved_migration_is') ?></div>
    <?php elseif ($periods === []): ?>
        <section class="panel hv-pay-empty"><div class="empty-state"><p><?= e(t('landing.payments.empty_periods')) ?></p></div></section>
    <?php else: ?>
        <section class="hv-pay-period-panel" aria-label="<?= e(t('pay_v2.period_panel')) ?>">
            <form method="get" action="<?= e(base_url('/payments')) ?>" class="hv-pay-period-form">
                <div class="form-group">
                    <label for="period_id"><?= e(t('common.fields.period')) ?></label>
                    <select id="period_id" name="period_id">
                        <?php foreach ($periods as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (int) ($summary['period']['id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['period_code']) ?><?= $p['status'] === 'mo_lai' ? t('lit.reopened') : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn--primary"><?= dss_ui_icon('search') ?> Xem</button>
            </form>
        </section>

        <?php if ($summary !== null):
            $t = $summary['totals'];
            $c = $summary['counts'];
            $chargeCount = (int) $c['charges'];
            $paidCount = (int) $c['PAID'];
            $unpaidCount = (int) $c['UNPAID'];
            $reviewCount = (int) $c['PAYMENT_REVIEW'];
            $paidRate = $payPercent($paidCount, $chargeCount);
            $unpaidRate = $payPercent($unpaidCount, $chargeCount);
            $reviewRate = $payPercent($reviewCount, $chargeCount);
            $collectedRate = $moneyPercent((string) $t['collected'], (string) $t['due']);
            $outstandingRate = $moneyPercent((string) $t['outstanding'], (string) $t['due']);
            $reviewMoneyRate = $moneyPercent((string) $t['review_amount'], (string) $t['due']);
            $apartmentUnit = trim(t('ui.apartments'), " )");
            $reviewApartmentUnit = trim(t('ui.apartments_2'), " ·");
            $transactionUnit = trim(t('ui.transactions'), " )");
        ?>
            <?php if (!$summary['payable']): ?>
                <div class="notice-box hv-pay-notice">
                    <?= e(t('pay_v2.not_payable', ['code' => $summary['period']['period_code']])) ?>
                    <?= e(t('pay_v2.review_via')) ?> <strong><?= e(t('menu.payment_review')) ?></strong>.
                </div>
            <?php endif; ?>

            <section class="hv-pay-kpis" data-payment-kpi aria-label="<?= e(t('pay_v2.kpis_aria')) ?>">
                <?php foreach ([
                    ['due', 'receipt', 'blue', t('ui.total_due'), $chargeCount . ' ' . $apartmentUnit, $t['due'], 100.0, t('pay_v2.hint_due')],
                    ['collected', 'check', 'green', t('ui.collected'), $paidCount . ' ' . $apartmentUnit, $t['collected'], $collectedRate, t('pay_v2.hint_collected')],
                    ['outstanding', 'clock', 'orange', t('ui.not_collected'), $unpaidCount . ' ' . $apartmentUnit, $t['outstanding'], $outstandingRate, t('pay_v2.hint_outstanding')],
                    ['review', 'alert-triangle', 'red', t('ui.needs_review'), $reviewCount . ' ' . $reviewApartmentUnit . ' · ' . (int) $c['unmatched'] . ' ' . $transactionUnit, $t['review_amount'], $reviewMoneyRate, t('pay_v2.hint_review')],
                ] as [$key, $icon, $tone, $label, $countText, $amount, $rate, $hint]): ?>
                    <article class="hv-pay-kpi hv-pay-kpi--<?= e($tone) ?>">
                        <span class="hv-pay-kpi__icon" aria-hidden="true"><?= dss_ui_icon($icon) ?></span>
                        <div class="hv-pay-kpi__main">
                            <h2><?= e(rtrim((string) $label, " (")) ?> <small>(<?= e($countText) ?>)</small></h2>
                            <strong data-kpi="<?= e($key) ?>"><?= e(money_vnd($amount)) ?></strong>
                            <div class="hv-pay-kpi__track" role="img" aria-label="<?= e($hint . ': ' . $percentLabel($rate)) ?>">
                                <span style="width:<?= e((string) round($rate, 2)) ?>%"></span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>

            <div class="hv-pay-analysis">
                <section class="hv-pay-panel hv-pay-status-panel" aria-labelledby="hv-pay-status-title">
                    <div class="hv-pay-panel__head">
                        <h2 id="hv-pay-status-title"><?= dss_ui_icon('target') ?> <?= e(t('pay_v2.status_title')) ?></h2>
                        <span><?= e(t('pay_v2.unit')) ?></span>
                    </div>
                    <?php if ($chargeCount === 0): ?>
                        <div class="hv-pay-panel__empty"><?= e(t('pay_v2.no_eligible')) ?></div>
                    <?php else: ?>
                        <div class="hv-pay-status-bar" role="img" aria-label="<?= e(t('pay_v2.bar_aria', ['paid' => $paidCount, 'unpaid' => $unpaidCount, 'review' => $reviewCount])) ?>">
                            <?php if ($paidCount > 0): ?><span class="is-paid" style="width:<?= e((string) round($paidRate, 2)) ?>%"></span><?php endif; ?>
                            <?php if ($unpaidCount > 0): ?><span class="is-unpaid" style="width:<?= e((string) round($unpaidRate, 2)) ?>%"></span><?php endif; ?>
                            <?php if ($reviewCount > 0): ?><span class="is-review" style="width:<?= e((string) round($reviewRate, 2)) ?>%"></span><?php endif; ?>
                        </div>
                        <div class="hv-pay-legend">
                            <?php foreach ([
                                ['paid', t('pay_v2.paid'), $paidCount, $paidRate],
                                ['unpaid', t('pay_v2.unpaid'), $unpaidCount, $unpaidRate],
                                ['review', t('pay_v2.review'), $reviewCount, $reviewRate],
                            ] as [$tone, $label, $count, $rate]): ?>
                                <div class="hv-pay-legend__item">
                                    <span class="hv-pay-legend__label hv-pay-legend__label--<?= e($tone) ?>"><?= e($label) ?></span>
                                    <strong><?= e(t('pay_v2.n_apartments', ['n' => (int) $count])) ?></strong>
                                    <small><?= e($percentLabel($rate)) ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="hv-pay-panel hv-pay-insight-panel" aria-labelledby="hv-pay-insight-title">
                    <div class="hv-pay-panel__head">
                        <h2 id="hv-pay-insight-title"><?= dss_ui_icon('lightbulb') ?> <?= e(t('pay_v2.insight', ['code' => $summary['period']['period_code']])) ?></h2>
                    </div>
                    <div class="hv-pay-insight">
                        <span class="hv-pay-insight__icon" aria-hidden="true"><?= dss_ui_icon('info') ?></span>
                        <div>
                            <?php if (!$summary['payable']): ?>
                                <strong><?= e(t('pay_v2.i_not_payable')) ?></strong>
                                <p><?= e(t('pay_v2.i_not_payable_p')) ?></p>
                            <?php elseif ($chargeCount === 0): ?>
                                <strong><?= e(t('pay_v2.i_no_charges')) ?></strong>
                                <p><?= e(t('pay_v2.i_no_charges_p')) ?></p>
                            <?php elseif ($reviewCount > 0): ?>
                                <strong><?= e(t('pay_v2.i_review', ['n' => $reviewCount])) ?></strong>
                                <p><?= e(t('pay_v2.i_review_p', ['n' => (int) $c['unmatched']])) ?></p>
                            <?php elseif ($paidCount === 0): ?>
                                <strong><?= e(t('pay_v2.i_none_paid')) ?></strong>
                                <p><?= e(t('pay_v2.i_none_paid_p', ['unpaid' => $unpaidCount, 'total' => $chargeCount])) ?></p>
                            <?php elseif ($unpaidCount === 0): ?>
                                <strong><?= e(t('pay_v2.i_all_paid', ['n' => $paidCount])) ?></strong>
                                <p><?= e(t('pay_v2.i_all_paid_p')) ?></p>
                            <?php else: ?>
                                <strong><?= e(t('pay_v2.i_some_paid', ['paid' => $paidCount, 'total' => $chargeCount])) ?></strong>
                                <p><?= e(t('pay_v2.i_some_paid_p', ['pct' => $percentLabel($collectedRate), 'unpaid' => $unpaidCount])) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            </div>

            <section class="hv-pay-panel hv-pay-list" aria-labelledby="hv-pay-list-title">
                <div class="hv-pay-panel__head hv-pay-list__head">
                    <h2 id="hv-pay-list-title"><?= dss_ui_icon('clipboard') ?> <?= t('ui.payment_status_by_apartment_period') ?> <?= e($summary['period']['period_code']) ?></h2>
                    <?php if ($summary['rows'] !== []): ?>
                        <div class="hv-pay-list__tools" data-pay-filter-tools hidden>
                            <label class="sr-only" for="hv-pay-search"><?= e(t('pay_v2.search_label')) ?></label>
                            <input id="hv-pay-search" type="search" placeholder="<?= e(t('pay_v2.search_ph')) ?>" autocomplete="off" data-pay-search>
                            <label class="sr-only" for="hv-pay-filter"><?= e(t('pay_v2.filter_label')) ?></label>
                            <select id="hv-pay-filter" data-pay-status-filter>
                                <option value=""><?= e(t('pay_v2.all_statuses')) ?></option>
                                <option value="PAID"><?= e(t('pay_v2.st_paid')) ?></option>
                                <option value="UNPAID"><?= e(t('pay_v2.st_unpaid')) ?></option>
                                <option value="PAYMENT_REVIEW"><?= e(t('pay_v2.review')) ?></option>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($summary['rows'] === []): ?>
                    <div class="empty-state"><p><?= e(t('landing.payments.empty_charges')) ?></p></div>
                <?php else: ?>
                    <div class="table-wrap hv-pay-table-wrap">
                        <table class="data-table hv-pay-table">
                            <thead><tr>
                                <th><?= e(t('common.fields.apartment')) ?></th>
                                <th><?= t('ui.payment_reference') ?></th>
                                <th class="num"><?= e(t('common.fields.amount_due')) ?></th>
                                <th class="num"><?= t('ui.recorded') ?></th>
                                <th><?= e(t('common.fields.status')) ?></th>
                                <th><?= t('ui.paid_at') ?></th>
                                <th class="actions"><?= e(t('pay_v2.th_actions')) ?></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($summary['rows'] as $r): ?>
                                <tr data-payment-row="<?= e($r['ref']) ?>" data-pay-row-status="<?= e($r['status']) ?>" data-pay-row-search="<?= e($r['building_code'] . ' ' . $r['apartment_code'] . ' ' . $r['ref']) ?>">
                                    <td class="hv-pay-table__apartment"><?= e($r['building_code'] . ' / ' . $r['apartment_code']) ?></td>
                                    <td><code><?= e($r['ref']) ?></code></td>
                                    <td class="num"><?= e(money_vnd($r['total_due'])) ?></td>
                                    <td class="num"><?= e(money_vnd(\App\Core\Decimal::fromCents($r['recorded']))) ?></td>
                                    <td><?= payment_status_badge($r['status']) ?></td>
                                    <td><?= e($r['last_paid_at'] ?? '—') ?></td>
                                    <td class="actions"><?php if (can('bills.view')): ?><a href="<?= e(base_url('/charges/' . $r['id'] . '/notice')) ?>"><?= t('ui.notice') ?></a><?php endif; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="hv-pay-table-footer">
                        <span data-pay-visible-count><?= count($summary['rows']) ?></span> / <?= count($summary['rows']) ?> <?= e(t('pay_v2.rows_footer')) ?>
                        <p class="hv-pay-filter-empty" data-pay-filter-empty hidden><?= e(t('pay_v2.no_match')) ?></p>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="hv-pay-panel hv-pay-recent" aria-labelledby="hv-pay-recent-title">
            <div class="hv-pay-panel__head"><h2 id="hv-pay-recent-title"><?= dss_ui_icon('clock') ?> <?= t('ui.latest_transactions') ?></h2><small><?= e(t('pay_v2.recent_sub')) ?></small></div>
            <?php if ($recent === []): ?>
                <div class="empty-state"><p><?= e(t('landing.payments.empty_transactions')) ?></p></div>
            <?php else: ?>
                <div class="table-wrap hv-pay-table-wrap"><table class="data-table hv-pay-table">
                    <thead><tr>
                        <th><?= t('ui.time') ?></th><th><?= t('ui.transaction_id') ?></th>
                        <th class="num"><?= t('ui.amount') ?></th><th><?= t('ui.transfer_description') ?></th>
                        <th><?= t('ui.apartment_period') ?></th><th><?= t('ui.reconciliation_result') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($recent as $x): ?>
                        <tr>
                            <td><?= e($x['received_at']) ?></td>
                            <td><code><?= e($x['transaction_id']) ?></code></td>
                            <td class="num"><?= e(money_vnd($x['amount'])) ?></td>
                            <td class="cell-wrap"><?= e($x['transfer_content']) ?></td>
                            <td><?= $x['apartment_code'] !== null ? e($x['building_code'] . ' / ' . $x['apartment_code'] . ' · ' . $x['period_code']) : '—' ?></td>
                            <td><?= payment_match_badge($x['match_status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
