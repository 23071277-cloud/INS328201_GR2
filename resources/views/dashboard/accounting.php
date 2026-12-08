<?php
$f = $d['filters'];
$period = $d['period'];
$payments = $d['payments'];
$summary = $payments['summary'] ?? null;
$adjustments = $d['adjustments'];
$periodLabel = $period['period_code'] ?? t('dash_accounting.no_period');
$periodStatusLabel = static fn ($status): string => match ((string) $status) {
    'mo' => t('dash_accounting.st_open'),
    'da_khoa' => t('dash_accounting.st_locked'),
    'mo_lai' => t('dash_accounting.st_reopened'),
    default => t('dash_accounting.st_unknown'),
};
$periodOptions = [];
foreach ($options['periods'] as $optionPeriod) {
    $periodOptions[(int) $optionPeriod['id']] = $optionPeriod['period_code'] . ' · ' . $periodStatusLabel($optionPeriod['status'] ?? null);
}
$select = static function (string $name, array $items, string $current, string $all = ''): string {
    $html = '<select id="' . e($name) . '" name="' . e($name) . '">' . ($all !== '' ? '<option value="">' . e($all) . '</option>' : '');
    foreach ($items as $value => $label) {
        $html .= '<option value="' . e((string) $value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . e($label) . '</option>';
    }

    return $html . '</select>';
};
$billingLink = $period !== null && can('billing.view') ? base_url('/periods/' . $period['id'] . '/billing') : null;
$paymentLink = can('payments.view') ? base_url('/payments') : null;
$paymentReviewLink = can('payments.view') ? base_url('/payments/review') : null;
$adjustmentLink = can('billing_adjustments.view') ? base_url('/billing-adjustments') : null;
$trendPoints = [];
foreach ($d['trend'] as $point) {
    $trendPoints[$point['period_code']] = $point['billed_total'];
}
$statusLabels = ['nhap' => t('dash_accounting.cs_draft'), 'da_tinh' => t('dash_accounting.cs_calculated'), 'da_xac_nhan' => t('dash_accounting.cs_confirmed'), 'da_duyet' => t('dash_accounting.cs_approved')];
?>
<link rel="stylesheet" href="<?= e(asset('css/dashboard.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-dashboard.css')) ?>">
<div class="acct-dashboard">
    <section class="acct-topline">
        <div><span class="acct-eyebrow"><?= e(t('dash_accounting.eyebrow')) ?></span><h1><?= e(t('dash_accounting.page_title')) ?></h1><p><?= e(t('dash_accounting.subtitle')) ?></p></div>
        <div class="acct-actions">
            <?php if ($billingLink !== null): ?><a class="acct-button acct-button--primary" href="<?= e($billingLink) ?>"><?= e(t('dash_accounting.open_period', ['period' => $periodLabel])) ?></a><?php endif; ?>
            <?php if ($paymentLink !== null): ?><a class="acct-button" href="<?= e($paymentLink) ?>"><?= e(t('dash_accounting.reconcile')) ?></a><?php endif; ?>
        </div>
    </section>
    <form method="get" action="<?= e(base_url('/dashboard')) ?>" class="acct-filters no-print">
        <div><label for="period_id"><?= e(t('dash_accounting.f_period')) ?></label><?= $select('period_id', $periodOptions, $f['period_id']) ?></div>
        <div><label for="building_id"><?= e(t('dash_accounting.f_building')) ?></label><?= $select('building_id', array_column($options['buildings'], 'code', 'id'), $f['building_id'], t('dash_accounting.all_buildings')) ?></div>
        <div><label for="zone_id"><?= e(t('dash_accounting.f_zone')) ?></label><?= $select('zone_id', array_column($options['zones'], 'name', 'id'), $f['zone_id'], t('dash_accounting.all_zones')) ?></div>
        <button class="acct-button acct-button--primary" type="submit"><?= e(t('dash_accounting.apply')) ?></button>
        <?php if ($period !== null): ?><span class="acct-period-state"><?= e($periodStatusLabel($period['status'] ?? null)) ?></span><?php endif; ?>
    </form>
    <?php if ($period === null): ?><div class="acct-empty"><?= e(t('dash_accounting.empty_period')) ?></div>
    <?php else: ?>
    <section class="acct-kpis" aria-label="<?= e(t('dash_accounting.kpis_aria')) ?>">
        <?php foreach ([
            [t('dash_accounting.kpi_awaiting'), (string) count($d['awaiting_billing']), t('dash_accounting.kpi_in_scope'), $billingLink],
            [t('dash_accounting.kpi_to_confirm'), (string) (int) $d['charges']['awaiting_confirmation'], t('dash_accounting.kpi_to_confirm_hint'), $billingLink],
            [t('dash_accounting.kpi_billed'), money_vnd($d['charges']['billed_total']), t('dash_accounting.kpi_billed_hint', ['n' => (int) $d['charges']['charge_count']]), $billingLink],
            [t('dash_accounting.kpi_outstanding'), $summary === null ? '—' : money_vnd($summary['totals']['outstanding']), $summary === null ? t('dash_accounting.unavailable') : t('dash_accounting.kpi_unpaid_hint', ['n' => (int) $summary['counts'][\App\Services\PaymentStatusService::UNPAID]]), $paymentLink],
            [t('dash_accounting.kpi_review'), $summary === null ? '—' : (string) (int) $summary['counts'][\App\Services\PaymentStatusService::REVIEW], $summary === null ? t('dash_accounting.unavailable') : t('dash_accounting.kpi_review_hint', ['amount' => money_vnd($summary['totals']['review_amount'])]), $paymentReviewLink],
            [t('dash_accounting.kpi_adjust'), $adjustments['available'] ? (string) (int) $adjustments['total'] : '—', $adjustments['available'] ? t('dash_accounting.kpi_adjust_hint') : t('dash_accounting.unavailable'), $adjustmentLink],
        ] as [$label, $value, $hint, $href]): ?>
            <?php if ($href !== null): ?><a class="acct-kpi-link" href="<?= e($href) ?>"><?php endif; ?>
            <article class="acct-kpi"><span><?= e($label) ?></span><strong><?= e($value) ?></strong><small><?= e($hint) ?></small></article>
            <?php if ($href !== null): ?></a><?php endif; ?>
        <?php endforeach; ?>
    </section>
    <section class="acct-grid">
        <article class="acct-panel acct-chart">
            <header><div><h2><?= e(t('dash_accounting.trend_title')) ?></h2><p><?= e(t('dash_accounting.trend_sub')) ?></p></div></header>
            <?= svg_bars($trendPoints, 'VND', t('dash_accounting.trend_svg'), '#286EA9', 760, 210) ?>
        </article>
        <article class="acct-panel acct-reconcile">
            <header><div><h2><?= e(t('dash_accounting.reconcile')) ?></h2><p><?= e(t('dash_accounting.period_n', ['period' => $periodLabel])) ?></p></div><?php if ($paymentLink !== null): ?><a href="<?= e($paymentLink) ?>"><?= e(t('dash_accounting.open_reconcile')) ?></a><?php endif; ?></header>
            <?php if (!$payments['available']): ?><p class="acct-empty"><?= e(t('dash_accounting.payments_na')) ?></p>
            <?php else: ?>
                <div class="acct-reconcile-total"><span><?= e(t('dash_accounting.collected')) ?></span><strong><?= e(money_vnd($summary['totals']['collected'] ?? '0')) ?></strong></div>
                <dl>
                    <div><dt><?= e(t('dash_accounting.paid')) ?></dt><dd><?= (int) $summary['counts'][\App\Services\PaymentStatusService::PAID] ?></dd></div>
                    <div><dt><?= e(t('dash_accounting.unpaid')) ?></dt><dd><?= (int) $summary['counts'][\App\Services\PaymentStatusService::UNPAID] ?></dd></div>
                    <div><dt><?= e(t('dash_accounting.review')) ?></dt><dd><?= (int) $summary['counts'][\App\Services\PaymentStatusService::REVIEW] ?></dd></div>
                    <div><dt><?= e(t('dash_accounting.unmatched')) ?></dt><dd><?= (int) $summary['counts']['unmatched'] ?></dd></div>
                </dl>
            <?php endif; ?>
        </article>
    </section>
    <section class="acct-grid acct-tables">
        <article class="acct-panel">
            <header><div><h2><?= e(t('dash_accounting.recent_billing')) ?></h2><p><?= e(t('dash_accounting.recent_billing_sub')) ?></p></div><?php if ($billingLink !== null): ?><a href="<?= e($billingLink) ?>"><?= e(t('dash_accounting.open_period_short')) ?></a><?php endif; ?></header>
            <div class="acct-table-wrap"><table><thead><tr><th><?= e(t('dash_accounting.th_apartment')) ?></th><th><?= e(t('dash_accounting.th_building')) ?></th><th><?= e(t('dash_accounting.th_status')) ?></th><th><?= e(t('dash_accounting.th_total')) ?></th><th><?= e(t('dash_accounting.th_updated')) ?></th></tr></thead><tbody>
                <?php if ($d['recent_charges'] === []): ?><tr><td colspan="5" class="acct-empty"><?= e(t('dash_accounting.no_charges')) ?></td></tr>
                <?php else: foreach ($d['recent_charges'] as $charge): ?><tr><td><?= e($charge['apartment_code']) ?></td><td><?= e($charge['building_code']) ?></td><td><?= e($statusLabels[$charge['status']] ?? $charge['status']) ?></td><td><?= e(money_vnd($charge['total_due'])) ?></td><td><?= e(format_datetime($charge['updated_at'])) ?></td></tr><?php endforeach; endif; ?>
            </tbody></table></div>
        </article>
        <article class="acct-panel">
            <header><div><h2><?= e(t('dash_accounting.recent_payments')) ?></h2><p><?= e(t('dash_accounting.recent_payments_sub')) ?></p></div><?php if ($paymentLink !== null): ?><a href="<?= e($paymentLink) ?>"><?= e(t('dash_accounting.view_all')) ?></a><?php endif; ?></header>
            <div class="acct-table-wrap"><table><thead><tr><th><?= e(t('dash_accounting.th_apartment_code')) ?></th><th><?= e(t('dash_accounting.th_amount')) ?></th><th><?= e(t('dash_accounting.th_status')) ?></th><th><?= e(t('dash_accounting.th_time')) ?></th></tr></thead><tbody>
                <?php if (!$payments['available']): ?><tr><td colspan="4" class="acct-empty"><?= e(t('dash_accounting.payments_data_na')) ?></td></tr>
                <?php elseif ($payments['recent'] === []): ?><tr><td colspan="4" class="acct-empty"><?= e(t('dash_accounting.no_transactions')) ?></td></tr>
                <?php else: foreach ($payments['recent'] as $transaction): ?><tr><td><?= e($transaction['apartment_code']) ?></td><td><?= e(money_vnd($transaction['amount'])) ?></td><td><?= e(label_t('payment.match.' . $transaction['match_status'], \App\Services\PaymentStatusService::MATCH_LABELS[$transaction['match_status']] ?? (string) $transaction['match_status'])) ?></td><td><?= e(format_datetime($transaction['received_at'])) ?></td></tr><?php endforeach; endif; ?>
            </tbody></table></div>
        </article>
        <?php if ($adjustments['available']): ?>
        <article class="acct-panel">
            <header><div><h2><?= e(t('dash_accounting.adjust_title')) ?></h2><p><?= e(t('dash_accounting.adjust_sub', ['n' => (int) $adjustments['total']])) ?></p></div><?php if ($adjustmentLink !== null): ?><a href="<?= e($adjustmentLink) ?>"><?= e(t('dash_accounting.open_adjust')) ?></a><?php endif; ?></header>
            <div class="acct-table-wrap"><table><thead><tr><th><?= e(t('dash_accounting.th_apartment')) ?></th><th><?= e(t('dash_accounting.th_period')) ?></th><th><?= e(t('dash_accounting.th_status')) ?></th><th><?= e(t('dash_accounting.th_amount')) ?></th><th></th></tr></thead><tbody>
                <?php if ($adjustments['rows'] === []): ?><tr><td colspan="5" class="acct-empty"><?= e(t('dash_accounting.no_adjust')) ?></td></tr>
                <?php else: foreach ($adjustments['rows'] as $adjustment): ?><tr><td><?= e($adjustment['apartment_code']) ?></td><td><?= e($adjustment['period_code']) ?></td><td><?= e($adjustment['status']) ?></td><td><?= e(money_vnd($adjustment['amount'])) ?></td><td><a href="<?= e(base_url('/billing-adjustments/' . $adjustment['id'])) ?>"><?= e(t('dash_accounting.details')) ?></a></td></tr><?php endforeach; endif; ?>
            </tbody></table></div>
        </article>
        <?php endif; ?>
        <article class="acct-panel acct-links">
            <header><div><h2><?= e(t('dash_accounting.links_title')) ?></h2><p><?= e(t('dash_accounting.links_sub')) ?></p></div></header>
            <nav>
                <?php if ($billingLink !== null): ?><a href="<?= e($billingLink) ?>"><?= e(t('dash_accounting.link_billing')) ?> <span>→</span></a><?php endif; ?>
                <?php if ($paymentLink !== null): ?><a href="<?= e($paymentLink) ?>"><?= e(t('dash_accounting.link_payments')) ?> <span>→</span></a><?php endif; ?>
                <?php if ($adjustmentLink !== null): ?><a href="<?= e($adjustmentLink) ?>"><?= e(t('dash_accounting.link_adjust')) ?> <span>→</span></a><?php endif; ?>
                <?php if (can('tariff_proposals.view')): ?><a href="<?= e(base_url('/tariff-proposals')) ?>"><?= e(t('dash_accounting.link_proposals')) ?> <span>→</span></a><?php endif; ?>
                <?php if (can('reports.view')): ?><a href="<?= e(url_with('/reports/utility', ['period_id' => $f['period_id'], 'building_id' => $f['building_id'], 'zone_id' => $f['zone_id']])) ?>"><?= e(t('dash_accounting.link_reports')) ?> <span>→</span></a><?php endif; ?>
            </nav>
        </article>
    </section>
    <?php endif; ?>
</div>
