
<?php
/** @var array $period @var array $rows @var ?array $blockers @var ?array $billEmail */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';
$periodId = (int) $period['id'];
$locked = $period['status'] === 'da_khoa';
$canCalculate = !$locked && can('billing.calculate');
$readiness ??= null;
$billEmail ??= null;
$emailDone = $billEmail !== null && \App\Services\PeriodBillEmailService::isComplete($billEmail);
$sum = ['total_arising' => 0, 'total_due' => 0, 'charged' => 0];
$buildingOptions = []; $zoneOptions = [];
foreach ($rows as $row) {
    $a = $row['apartment'];
    $buildingOptions[$a['building_code']] = $a['building_code'];
    if (($a['zone_code'] ?? '') !== '') $zoneOptions[$a['zone_code']] = $a['zone_code'];
    if ($row['charge'] === null) continue;
    $sum['charged']++;
    $sum['total_arising'] += \App\Services\MoneyCalculator::fromDb($row['charge']['total_arising']);
    $sum['total_due'] += \App\Services\MoneyCalculator::fromDb($row['charge']['total_due']);
}
ksort($buildingOptions); ksort($zoneOptions);
$stateCount = array_count_values(array_column($rows, 'state'));
$errorCount = ($stateCount['stale'] ?? 0) + ($stateCount['stale_error'] ?? 0) + ($stateCount['error'] ?? 0);
$money = static fn ($value): string => money_vnd($value);
$moneySum = static fn ($value): string => money_vnd($value, true);
?>
<link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-billing-period.css')) ?>">
<div class="hv-billing" data-hv-billing data-period="<?= $periodId ?>">
  <header class="hv-billing-hero">
    <div class="hv-billing-hero__main">
      <span class="hv-billing-hero__icon" aria-hidden="true"><?= dss_ui_icon('calculator') ?></span>
      <div>
        <h1><?= e(t('billing_v2.title', ['code' => $period['period_code']])) ?></h1>
        <div class="hv-billing-hero__meta">
          <span><?= dss_ui_icon('calendar') ?> <?= e(t('billing_v2.period')) ?> <strong><?= e(format_date($period['start_date'])) ?> – <?= e(format_date($period['end_date'])) ?></strong></span>
          <span><?= dss_ui_icon('clock') ?> <?= e(t('billing_v2.created')) ?> <strong><?= e(format_datetime($period['created_at'] ?? null)) ?></strong></span>
          <span><?= e(t('billing_v2.status')) ?> <?= period_badge($period['status']) ?></span>
        </div>
      </div>
    </div>
    <div class="hv-billing-hero__actions no-print">
      <a class="hv-billing-btn hv-billing-btn--outline" href="<?= e(base_url('/periods/' . $periodId)) ?>"><?= e(t('billing_v2.back')) ?></a>
      <?php if (!$locked && can('billing.approve')): ?>
        <a class="hv-billing-btn hv-billing-btn--outline" href="<?= e(base_url('/periods/' . $periodId . '/billing/approvals')) ?>"><?= dss_ui_icon('check') ?> <?= e(t('billing_v2.bql_approve')) ?></a>
      <?php endif; ?>
      <?php if (can('bills.view')): ?>
        <a class="hv-billing-btn hv-billing-btn--outline" href="<?= e(base_url('/periods/' . $periodId . '/notices')) ?>"><?= dss_ui_icon('file') ?> <?= e(t('billing_v2.print_all')) ?></a>
      <?php endif; ?>
      <?php if (can('cost_allocation.view')): ?>
        <a class="hv-billing-btn hv-billing-btn--primary" href="<?= e(base_url('/periods/' . $periodId . '/cost-allocation')) ?>"><?= dss_ui_icon('chart-bars') ?> <?= e(t('billing_v2.cost_summary')) ?></a>
      <?php endif; ?>
    </div>
  </header>

  <nav class="hv-billing-tabs no-print" aria-label="<?= e(t('billing_v2.tabs_aria')) ?>">
    <a href="#billing-table" class="is-active"><?= dss_ui_icon('house') ?> <?= e(t('billing_v2.tab_apartments')) ?></a>
    <?php if (can('tariffs.view')): ?><a href="<?= e(base_url('/tariffs')) ?>"><?= dss_ui_icon('settings') ?> <?= e(t('billing_v2.tab_tariffs')) ?></a><?php endif; ?>
    <?php if (can('fees.view')): ?><a href="<?= e(base_url('/fees')) ?>"><?= dss_ui_icon('calculator') ?> <?= e(t('billing_v2.tab_fees')) ?></a><?php endif; ?>
    <?php if (can('billing_adjustments.view')): ?><a href="<?= e(base_url('/billing-adjustments')) ?>"><?= dss_ui_icon('edit') ?> <?= e(t('billing_v2.tab_adjust')) ?></a><?php endif; ?>
    <?php if (can('audit_logs.view')): ?><a href="<?= e(url_with('/audit-logs', ['entity_type' => 'billing_period', 'entity_id' => (string) $periodId])) ?>"><?= dss_ui_icon('clock') ?> <?= e(t('billing_v2.tab_history')) ?></a><?php endif; ?>
    <?php if (can('billing_periods.view')): ?><a href="<?= e(base_url('/periods/' . $periodId)) ?>"><?= dss_ui_icon('file') ?> <?= e(t('billing_v2.tab_imports')) ?></a><?php endif; ?>
  </nav>

  <?php if ($locked): ?><div class="notice-box hv-billing-notice"><?= e(t('ui.period_locked_bills_are_historical_data')) ?></div><?php endif; ?>

  <section class="hv-billing-tools no-print" aria-label="<?= e(t('billing_v2.tools_aria')) ?>">
    <div class="hv-billing-field"><label for="hv-bill-building"><?= e(t('billing_v2.f_building')) ?></label>
      <select id="hv-bill-building" data-bill-building><option value=""><?= e(t('billing_v2.all_buildings')) ?></option>
        <?php foreach ($buildingOptions as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div class="hv-billing-field"><label for="hv-bill-zone"><?= e(t('billing_v2.f_zone')) ?></label>
      <select id="hv-bill-zone" data-bill-zone><option value=""><?= e(t('billing_v2.all_zones')) ?></option>
        <?php foreach ($zoneOptions as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div class="hv-billing-field"><label for="hv-bill-state"><?= e(t('billing_v2.f_state')) ?></label>
      <select id="hv-bill-state" data-bill-state><option value=""><?= e(t('billing_v2.all')) ?></option>
        <option value="not_calculated,missing"><?= e(t('billing_v2.st_not_calculated')) ?></option><option value="current"><?= e(t('billing_v2.st_current')) ?></option>
        <option value="stale,stale_error,error"><?= e(t('billing_v2.st_stale')) ?></option>
      </select></div>
    <div class="hv-billing-field hv-billing-field--search"><label for="hv-bill-search"><?= e(t('billing_v2.f_search')) ?></label>
      <input id="hv-bill-search" type="search" data-bill-search placeholder="<?= e(t('billing_v2.search_ph')) ?>" autocomplete="off"></div>
    <button class="hv-billing-btn hv-billing-btn--primary" type="button" data-bill-apply><?= dss_ui_icon('search') ?> <?= e(t('billing_v2.filter')) ?></button>
    <button class="hv-billing-btn hv-billing-btn--outline" type="button" data-bill-clear><?= e(t('billing_v2.clear')) ?></button>
  </section>

  <section class="hv-billing-stats" aria-label="<?= e(t('billing_v2.stats_aria')) ?>">
    <h2><?= dss_ui_icon('info') ?> <?= e(t('billing_v2.stats_title')) ?></h2>
    <div class="hv-billing-stat-grid">
      <?php foreach ([
        [t('billing_v2.stat_billed'), count($rows), 'house', 'blue'],
        [t('billing_v2.stat_charged'), $sum['charged'], 'file-check', 'blue'],
        [t('billing_v2.stat_errors'), $errorCount, 'alert-triangle', 'red'],
        [t('billing_v2.stat_arising'), $moneySum($sum['total_arising']), 'credit-card', 'green'],
      ] as [$label, $value, $icon, $tone]): ?>
        <div class="hv-billing-stat hv-billing-stat--<?= e($tone) ?>">
          <span class="hv-billing-stat__icon" aria-hidden="true"><?= dss_ui_icon($icon) ?></span>
          <div><span><?= e($label) ?></span><strong><?= e((string) $value) ?></strong></div>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="hv-billing-stat-note"><?= e(t('billing_v2.stat_note')) ?></p>
  </section>

  <section class="hv-billing-panel" id="billing-table" aria-labelledby="hv-billing-table-title">
    <div class="hv-billing-panel__head">
      <h2 id="hv-billing-table-title"><?= dss_ui_icon('clipboard') ?> <?= e(t('billing_v2.table_title')) ?> <span class="hv-billing-count"><?= count($rows) ?></span></h2>
      <div class="hv-billing-panel__actions no-print">
        <?php if ($canCalculate): ?>
          <form method="post" action="<?= e(base_url('/periods/' . $periodId . '/billing/calculate')) ?>" class="inline-form js-confirm"
                data-confirm-title="<?= e(t('ui.bill_the_whole_period')) ?>"
                data-confirm-message="<?= e(t('ui.bill_every_apartment_in_the_period')) ?>"
                data-confirm-button="<?= e(t('billing_show.crumb_billing')) ?>">
            <?= csrf_field() ?><button class="hv-billing-btn hv-billing-btn--primary" type="submit"><?= dss_ui_icon('calculator') ?> <?= e(t('billing_v2.calc_all')) ?></button>
          </form>
        <?php endif; ?>
        <?php if (!$locked && can('billing.confirm')): ?>
          <a class="hv-billing-btn hv-billing-btn--outline" href="<?= e(base_url('/periods/' . $periodId . '/billing/review')) ?>"><?= e(t('billing_v2.acct_confirm')) ?></a>
        <?php endif; ?>
        <details class="hv-billing-columns" data-bill-columns>
          <summary class="hv-billing-btn hv-billing-btn--outline"><?= dss_ui_icon('settings') ?> <?= e(t('billing_v2.columns')) ?></summary>
          <div class="hv-billing-columns__menu" aria-label="<?= e(t('billing_v2.columns_aria')) ?>">
            <?php foreach (['zone'=>t('billing_v2.col_zone'),'electric'=>t('billing_v2.col_electric'),'electric_money'=>t('billing_v2.col_electric_money'),'water'=>t('billing_v2.col_water'),'water_money'=>t('billing_v2.col_water_money'),'fee'=>t('billing_v2.col_fee'),'arising'=>t('billing_v2.col_arising'),'debt'=>t('billing_v2.col_debt'),'due'=>t('billing_v2.col_due'),'status'=>t('billing_v2.col_status'),'consistency'=>t('billing_v2.col_consistency')] as $key => $label): ?>
              <label><input type="checkbox" value="<?= e($key) ?>" data-bill-column checked> <?= e($label) ?></label>
            <?php endforeach; ?>
          </div>
        </details>
        <button type="button" class="hv-billing-btn hv-billing-btn--outline" data-bill-export><?= dss_ui_icon('download') ?> <?= e(t('billing_v2.export_csv')) ?></button>
      </div>
    </div>

    <?php if ($rows === []): ?>
      <div class="empty-state"><p><?= e(t('ui.no_apartments_to_bill')) ?></p></div>
    <?php else: ?>
      <div class="hv-billing-selection no-print">
        <label><input type="checkbox" data-bill-all> <?= e(t('billing_v2.select_visible')) ?></label>
        <span data-bill-selected><?= e(t('billing_v2.selected_0')) ?></span>
        <button type="button" data-bill-copy disabled class="hv-billing-btn hv-billing-btn--outline"><?= e(t('billing_v2.copy_codes')) ?></button>
        <span data-bill-feedback role="status" aria-live="polite"></span>
        <label for="hv-billing-sort" class="hv-billing-sort-label"><?= e(t('billing_v2.sort')) ?></label>
        <select id="hv-billing-sort" data-bill-sort>
          <option value="original"><?= e(t('billing_v2.sort_default')) ?></option><option value="apartment"><?= e(t('billing_v2.sort_apartment')) ?></option>
          <option value="due"><?= e(t('billing_v2.sort_due')) ?></option><option value="consumption"><?= e(t('billing_v2.sort_consumption')) ?></option>
        </select>
      </div>
      <div class="hv-billing-table-scroll">
        <table class="data-table hv-billing-table" data-bill-table>
          <thead><tr>
            <th class="no-print hv-billing-check"><?= e(t('billing_v2.th_select')) ?></th>
            <th><?= e(t('billing_v2.th_no')) ?></th><th><?= e(t('billing_v2.th_apartment')) ?></th><th data-bill-col="zone"><?= e(t('billing_v2.col_zone')) ?></th>
            <th class="num" data-bill-col="electric"><?= e(t('billing_v2.th_electric')) ?></th>
            <th class="num" data-bill-col="electric_money"><?= e(t('billing_v2.th_electric_money')) ?></th>
            <th class="num" data-bill-col="water"><?= e(t('billing_v2.th_water')) ?></th>
            <th class="num" data-bill-col="water_money"><?= e(t('billing_v2.th_water_money')) ?></th>
            <th class="num" data-bill-col="fee"><?= e(t('billing_v2.col_fee')) ?></th>
            <th class="num" data-bill-col="arising"><?= e(t('billing_v2.col_arising')) ?></th>
            <th class="num" data-bill-col="debt"><?= e(t('billing_v2.col_debt')) ?></th>
            <th class="num" data-bill-col="due"><?= e(t('billing_v2.th_due')) ?></th>
            <th data-bill-col="status"><?= e(t('billing_v2.col_status')) ?></th><th data-bill-col="consistency"><?= e(t('billing_v2.col_consistency')) ?></th>
            <th class="no-print"><?= e(t('billing_v2.th_actions')) ?></th>
          </tr></thead>
          <tbody data-bill-body>
          <?php foreach ($rows as $i => $row):
            $a = $row['apartment']; $c = $row['charge']; $state = (string) $row['state'];
            $apartmentCode = $a['building_code'] . ' / ' . $a['code'];
            $chargeDue = $c === null ? '' : (string) \App\Services\MoneyCalculator::fromDb($c['total_due']);
            $consumption = $c === null ? '' : (string) $c['electricity_consumption'];
          ?>
            <tr data-bill-row data-bill-code="<?= e($apartmentCode) ?>"
                data-bill-building="<?= e($a['building_code']) ?>"
                data-bill-zone="<?= e($a['zone_code'] ?? '') ?>"
                data-bill-state="<?= e($state) ?>"
                data-bill-due="<?= e($chargeDue) ?>"
                data-bill-consumption="<?= e($consumption) ?>"
                data-bill-search-text="<?= e($apartmentCode . ' ' . ($a['zone_code'] ?? '')) ?>">
              <td class="no-print hv-billing-check"><input type="checkbox" data-bill-check aria-label="<?= e(t('billing_v2.select_row', ['code' => $apartmentCode])) ?>"></td>
              <td data-bill-seq><?= $i + 1 ?></td>
              <td class="hv-billing-apartment"><strong><?= e($apartmentCode) ?></strong></td>
              <td data-bill-col="zone"><?= e($a['zone_code'] ?? '—') ?></td>
              <?php if ($c !== null): ?>
                <td class="num" data-bill-col="electric"><?= e(format_decimal($c['electricity_consumption'])) ?></td>
                <td class="num" data-bill-col="electric_money"><?= e($moneySum(\App\Services\MoneyCalculator::fromDb($c['electricity_amount']) + \App\Services\MoneyCalculator::fromDb($c['electricity_vat_amount']))) ?></td>
                <td class="num" data-bill-col="water"><?= e(format_decimal($c['water_consumption'])) ?></td>
                <td class="num" data-bill-col="water_money"><?= e($money($c['water_amount'])) ?></td>
                <td class="num" data-bill-col="fee"><?= e($moneySum(\App\Services\MoneyCalculator::fromDb($c['service_fee_amount']) + \App\Services\MoneyCalculator::fromDb($c['fire_insurance_amount']) + \App\Services\MoneyCalculator::fromDb($c['parking_fee_amount']))) ?></td>
                <td class="num hv-billing-emphasis" data-bill-col="arising"><?= e($money($c['total_arising'])) ?></td>
                <td class="num" data-bill-col="debt"><?= e($money($c['old_debt_amount'])) ?></td>
                <td class="num hv-billing-emphasis" data-bill-col="due"><?= e($money($c['total_due'])) ?></td>
                <td data-bill-col="status"><?= charge_badge($c['status']) ?></td>
              <?php else: ?>
                <?php foreach (['electric','electric_money','water','water_money','fee','arising','debt','due'] as $col): ?>
                  <td class="num hv-billing-empty-money" data-bill-col="<?= e($col) ?>">—</td>
                <?php endforeach; ?>
                <td data-bill-col="status"><span class="badge badge--muted"><?= e(t('billing_v2.st_not_calculated')) ?></span></td>
              <?php endif; ?>
              <td data-bill-col="consistency">
                <?= consistency_badge($state) ?>
                <?php foreach (array_slice($row['reasons'], 0, 3) as $reason): ?><small class="hv-billing-reason"><?= e(message_t($reason)) ?></small><?php endforeach; ?>
                <?php foreach ($row['warnings'] as $warning): ?><small class="hv-billing-reason"><?= e(message_t($warning)) ?></small><?php endforeach; ?>
              </td>
              <td class="no-print hv-billing-actions">
                <?php if ($c !== null): ?><a href="<?= e(base_url('/charges/' . $c['id'])) ?>"><?= dss_ui_icon('file') ?> <?= e(t('billing_v2.details')) ?></a><?php endif; ?>
                <?php if ($canCalculate && $state !== 'current' && ($c === null || in_array($c['status'], config('billing.recalculable_statuses'), true))): ?>
                  <form method="post" action="<?= e(base_url('/periods/' . $periodId . '/billing/calculate')) ?>" class="inline-form">
                    <?= csrf_field() ?><input type="hidden" name="apartment_id" value="<?= (int) $a['id'] ?>">
                    <button class="hv-billing-calculate" type="submit"><?= e($c === null ? t('billing_v2.calculate') : t('billing_v2.recalculate')) ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <footer class="hv-billing-table-footer no-print">
        <label for="hv-bill-size"><?= e(t('billing_v2.show')) ?></label>
        <select id="hv-bill-size" data-bill-size><option value="10" selected>10</option><option value="20">20</option><option value="50">50</option></select>
        <span><?= e(t('billing_v2.per_page')) ?></span>
        <span data-bill-counter aria-live="polite"></span>
        <nav class="hv-billing-pager" aria-label="<?= e(t('billing_v2.pager_aria')) ?>">
          <button type="button" data-bill-prev aria-label="<?= e(t('billing_v2.prev')) ?>">‹</button>
          <span data-bill-pages></span>
          <button type="button" data-bill-next aria-label="<?= e(t('billing_v2.next')) ?>">›</button>
        </nav>
      </footer>
      <p class="hv-billing-footnote"><?= e(t('billing_v2.footnote')) ?></p>
    <?php endif; ?>
  </section>

  <?php if ($blockers !== null): ?>
    <details class="hv-billing-readiness">
      <summary><?= dss_ui_icon('alert-triangle') ?> <?= e(t('billing_v2.checklist', ['n' => count($blockers)])) ?></summary>
      <?php if (!empty($readiness['checks'])): ?>
        <ul class="closing-checklist">
          <?php foreach ($readiness['checks'] as $check): ?>
            <li class="<?= $check['ready'] ? 'is-ready' : 'is-blocked' ?>">
              <strong><?= e($check['ready'] ? t('billing_v2.ok') : t('billing_v2.not_ok')) ?> — <?= e(message_t($check['label'])) ?></strong>
              <span><?= e(message_sentences_t($check['detail'])) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($blockers === []): ?>
        <p><?= t('billing_v2.ready_html', ['url' => e(base_url('/periods/' . $periodId))]) ?></p>
      <?php else: ?>
        <ul><?php foreach ($blockers as $reason): ?><li><?= e(message_t($reason)) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </details>
  <?php endif; ?>

  <?php if ($billEmail !== null): ?>
    <section class="hv-billing-panel hv-billing-mail">
      <h2><?= dss_ui_icon('mail') ?> <?= e(t('billing_v2.send_notices')) ?></h2>
      <div class="hv-billing-mail__actions">
        <?php if ($emailDone): ?><span class="badge badge--active" data-bill-email-done><?= e(t('period_show.gmail_done')) ?></span>
        <?php elseif ((int) $billEmail['pending'] > 0 && can('email_notifications.send')): ?>
          <form method="post" action="<?= e(base_url('/periods/' . $periodId . '/bill-emails/send')) ?>" class="inline-form js-confirm"
                data-bill-email-send data-confirm-title="<?= e(t('period_show.gmail_send')) ?>"
                data-confirm-message="<?= e(t('period_show.gmail_confirm', ['code' => $period['period_code']])) ?>"
                data-confirm-button="<?= e(t('period_show.gmail_send_short')) ?>">
            <?= csrf_field() ?><input type="hidden" name="back" value="billing">
            <button class="hv-billing-btn hv-billing-btn--primary" type="submit"><?= e(t('period_show.gmail_send')) ?></button>
          </form>
        <?php endif; ?>
        <?php if ($billEmail['failed'] > 0 && can('email_notifications.send')): ?>
          <form method="post" action="<?= e(base_url('/periods/' . $periodId . '/bill-emails/retry-failed')) ?>" class="inline-form" data-bill-email-retry>
            <?= csrf_field() ?><input type="hidden" name="back" value="billing">
            <button class="hv-billing-btn hv-billing-btn--danger" type="submit"><?= e(t('period_show.gmail_retry_failed')) ?> (<?= (int) $billEmail['failed'] ?>)</button>
          </form>
        <?php endif; ?>
        <?php if (can('email_notifications.view')): ?><a class="hv-billing-btn hv-billing-btn--outline" href="<?= e(base_url('/periods/' . $periodId . '/bill-emails')) ?>"><?= e(t('period_show.period_outbox')) ?></a><?php endif; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
<script src="<?= e(asset('js/hybrid-v2-billing-period.js')) ?>"></script>
