<?php
/** @var array $reading (kèm history) */
$breadcrumbs = [[t('menu.groups.readings'), null], [t('menu.readings'), '/readings'], ['#' . $reading['id'], null]];
require BASE_PATH . '/resources/views/partials/breadcrumb.php';
$unit = config('pricing.utility_unit')[$reading['utility_type']] ?? '';
$locked = !\App\Repositories\BillingPeriodRepository::acceptsReadings(['status' => $reading['period_status'] ?? null]);
$returned = !empty($reading['is_returned']);
$draft = ($reading['state'] ?? '') === 'draft';
$auditFieldLabels = [
    'previous_reading' => t('rd_show.f_previous_reading'),
    'current_reading' => t('rd_show.f_current_reading'),
    'consumption' => t('rd_show.f_consumption'),
    'status' => t('rd_show.f_status'),
    'source' => t('rd_show.f_source'),
    'note' => t('rd_show.f_note'),
    'confirmed_by' => t('rd_show.f_confirmed_by'),
    'confirmed_at' => t('rd_show.f_confirmed_at'),
    'entered_by' => t('rd_show.f_entered_by'),
    'updated_at' => t('rd_show.f_updated_at'),
    'meter_id' => t('rd_show.f_meter_id'),
    'billing_period_id' => t('rd_show.f_billing_period_id'),
    'id' => t('rd_show.f_id'),
    'created_at' => t('rd_show.f_created_at'),
    'import_batch_id' => t('rd_show.f_import_batch_id'),
    'is_meter_changed' => t('rd_show.f_is_meter_changed'),
    'old_meter_id' => t('rd_show.f_old_meter_id'),
    'needs_correction' => t('rd_show.f_needs_correction'),
    'correction_reason' => t('rd_show.f_correction_reason'),
    'returned_by' => t('rd_show.f_returned_by'),
    'returned_at' => t('rd_show.f_returned_at'),
];
$auditActionLabels = [
    'CREATE_METER_READING' => t('rd_show.a_create_meter_reading'),
    'UPDATE_METER_READING' => t('rd_show.a_update_meter_reading'),
    'APPROVE_METER_READING' => t('rd_show.a_approve_meter_reading'),
    'SUBMIT_METER_READING' => t('rd_show.a_submit_meter_reading'),
    'RETURN_METER_READING' => t('rd_show.a_return_meter_reading'),
    'RESUBMIT_METER_READING' => t('rd_show.a_resubmit_meter_reading'),
];
$decodeAudit = static function ($json): array {
    if ($json === null || trim((string) $json) === '') return [];
    $decoded = json_decode((string) $json, true);
    return is_array($decoded) ? $decoded : ['value' => (string) $json];
};
$prettyAudit = static function ($json): ?string {
    if ($json === null) return null;
    $decoded = json_decode((string) $json, true);
    if (json_last_error() !== JSON_ERROR_NONE) return (string) $json;
    $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $pretty === false ? (string) $json : $pretty;
};
$displayAuditValue = static function ($value, string $field) use ($unit): string {
    if ($value === null) return t('rd_show.empty_value');
    if ($value === '') return t('rd_show.empty_string');
    if (is_bool($value) || in_array($field, ['is_meter_changed', 'needs_correction'], true)) return (bool) $value ? t('rd_show.yes') : t('rd_show.no');
    if (is_array($value)) return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($field === 'status') {
        return ['nhap' => t('rd_show.st_draft'), 'da_xac_nhan' => t('rd_show.st_confirmed')][(string) $value]
            ?? config_labels('readings.status')[(string) $value] ?? (string) $value;
    }
    if ($field === 'source') return config_labels('readings.reading_source')[(string) $value] ?? (string) $value;
    if (in_array($field, ['previous_reading', 'current_reading', 'consumption'], true) && is_numeric($value)) {
        return format_decimal($value) . ($unit !== '' ? ' ' . $unit : '');
    }
    return (string) $value;
};
$formatAuditTimestamp = static function (?string $value): string {
    if ($value === null || $value === '') return '—';
    $time = strtotime($value);
    return $time === false ? $value : date('d/m/Y H:i:s', $time);
};
$auditChange = static function (string $field, array $oldData, array $newData) use ($displayAuditValue): array {
    $hasOld = array_key_exists($field, $oldData);
    $hasNew = array_key_exists($field, $newData);
    if ($hasOld && $hasNew) return ['change', $displayAuditValue($oldData[$field], $field), $displayAuditValue($newData[$field], $field)];
    if ($hasNew) return ['recorded', '', $displayAuditValue($newData[$field], $field)];
    if ($hasOld) return ['previous_only', $displayAuditValue($oldData[$field], $field), ''];
    return ['absent', '', ''];
};
?>
<div class="reading-detail-page">
<?php
$detailBackHref = base_url('/readings');
require BASE_PATH . '/resources/views/partials/detail_back.php';
?>
<div class="page-head">
    <div>
        <h1 class="page-title"><?= t('ui.reading') ?><?= (int) $reading['id'] ?> — <?= e($reading['meter_code']) ?><?= t('ui.period_2') ?> <?= e($reading['period_code']) ?></h1>
        <p class="page-subtitle"><?php if ($returned): ?><span class="badge badge--danger"><?= e(t('rd_show.returned')) ?></span><?php elseif ($draft): ?><span class="badge badge--muted"><?= e(t('rd_show.st_draft')) ?></span><?php elseif ($reading['status'] === 'nhap'): ?><span class="badge badge--warning"><?= e(t('rd_show.pending')) ?></span><?php else: ?><?= reading_badge($reading['status']) ?><?php endif; ?> <?= e(config_labels('readings.reading_source')[$reading['source']] ?? $reading['source']) ?></p>
    </div>
    <div class="page-head__actions">
        <?php if (!$locked && can('meter_readings.update') && ($reading['status'] !== 'da_xac_nhan' || (auth_user()['role'] ?? '') === 'bql')): ?>
            <a class="action-edit btn btn--ghost" href="<?= e(base_url('/readings/' . $reading['id'] . '/edit')) ?>"><?= t('ui.edit_reading') ?></a>
        <?php endif; ?>
        <?php if (!$locked && !$returned && $reading['status'] === 'nhap' && can('meter_readings.approve')): ?>
            <?php if (($reading['state'] ?? '') === 'nhap'): ?>
            <form method="post" action="<?= e(base_url('/periods/' . $reading['billing_period_id'] . '/approvals')) ?>" class="inline-form js-confirm"
                  data-confirm-title="<?= e(t('lit.approve_reading_title')) ?>" data-confirm-message="<?= e(t('lit.approve_reading_message', ['value' => format_decimal($reading['current_reading']), 'cl' => format_decimal($reading['consumption']), 'unit' => $unit])) ?>" data-confirm-button="<?= t('common.actions.approve') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="reading_ids[]" value="<?= (int) $reading['id'] ?>">
                <input type="hidden" name="token_<?= (int) $reading['id'] ?>" value="<?= e($reading['version_token']) ?>">
                <input type="hidden" name="back" value="reading">
                <button type="submit" class="btn btn--primary"><?= e(t('common.actions.approve')) ?></button>
            </form>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!$locked && $draft && can('meter_readings.create')): ?>
            <form method="post" action="<?= e(base_url('/readings/' . $reading['id'] . '/submit')) ?>" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="version_token" value="<?= e($reading['version_token']) ?>">
                <button type="submit" class="btn btn--primary"><?= e(t('rd_show.submit')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <dl class="detail-grid">
        <div><dt><?= t('menu.apartments') ?></dt><dd><?= e($reading['building_code'] . ' / ' . $reading['apartment_code']) ?><?= $reading['zone_code'] ? e(t('rd_show.zone_n', ['code' => $reading['zone_code']])) : '' ?></dd></div>
        <div><dt><?= t('menu.meters') ?></dt><dd><?= e($reading['meter_code']) ?> — <?= e(label_of('utility_type', $reading['utility_type'])) ?>, <?= e(label_of('usage_type', $reading['usage_type'])) ?></dd></div>
        <div><dt><?= t('common.fields.prev_reading') ?></dt><dd><?= e(format_decimal($reading['previous_reading'])) ?> <?= e($unit) ?></dd></div>
        <div><dt><?= e(t('rd_show.curr')) ?></dt><dd><?= e(format_decimal($reading['current_reading'])) ?> <?= e($unit) ?></dd></div>
        <div><dt><?= t('ui.consumption_current_previous') ?></dt><dd class="price-big"><?= e(format_decimal($reading['consumption'])) ?> <?= e($unit) ?></dd></div>
        <div><dt><?= t('ui.entered_by_at') ?></dt><dd><?= e(($reading['entered_by_name'] ?? '—') . ' · ' . $reading['created_at']) ?></dd></div>
        <div><dt><?= t('ui.approved_by_at') ?></dt><dd><?= e(($reading['confirmed_by_name'] ?? '—') . ($reading['confirmed_at'] ? ' · ' . $reading['confirmed_at'] : '')) ?></dd></div>
        <div><dt><?= t('period_show.imports') ?></dt><dd><?php if ($reading['import_batch_id']): ?><a href="<?= e(base_url('/imports/' . $reading['import_batch_id'])) ?>">#<?= (int) $reading['import_batch_id'] ?> — <?= e($reading['import_file_name']) ?></a><?php else: ?><?= t('ui.manual_entry') ?><?php endif; ?></dd></div>
        <?php if ($returned): ?><div style="grid-column: 1 / -1"><dt><?= e(t('rd_show.return_reason')) ?></dt><dd><?= e($reading['return_reason'] ?? t('rd_show.no_reason')) ?></dd></div><?php endif; ?>
        <div style="grid-column: 1 / -1"><dt><?= t('alert_show.adjust_note') ?></dt><dd><?= e($reading['note'] ?? '—') ?></dd></div>
    </dl>
</div>

<div class="panel reading-history-panel">
    <div class="panel__head"><h2 class="panel__title"><?= t('ui.change_history_audit') ?></h2></div>
    <?php if ($reading['history'] === []): ?>
        <div class="empty-state"><p><?= t('ui.no_audit_records_for_this_reading') ?><?= $reading['import_batch_id'] ? t('lit.imported_readings_are_audited_per_batch') : '' ?>.</p></div>
    <?php else: ?>
        <div class="table-wrap reading-history-wrap">
            <table class="data-table reading-history-table">
                <colgroup><col class="history-col-time"><col class="history-col-person"><col class="history-col-event"><col class="history-col-toggle"></colgroup>
                <thead><tr><th><?= e(t('common.fields.time')) ?></th><th><?= e(t('common.fields.person')) ?></th><th><?= e(t('rd_show.th_event')) ?></th><th><?= e(t('rd_show.th_detail')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($reading['history'] as $h):
                    $oldData = $decodeAudit($h['old_value']);
                    $newData = $decodeAudit($h['new_value']);
                    $allFields = array_values(array_unique(array_merge(array_keys($oldData), array_keys($newData))));
                    $summaryOrder = match ($h['action']) {
                        'CREATE_METER_READING' => ['previous_reading', 'current_reading', 'consumption'],
                        'APPROVE_METER_READING' => ['status'],
                        default => ['previous_reading', 'current_reading', 'consumption', 'status', 'note'],
                    };
                    $summaryFields = array_values(array_filter($summaryOrder, static fn ($field) => array_key_exists($field, $oldData) || array_key_exists($field, $newData)));
                    if ($summaryFields === []) $summaryFields = array_slice($allFields, 0, 2);
                    $oldPretty = $prettyAudit($h['old_value']);
                    $newPretty = $prettyAudit($h['new_value']);
                    $hasOldPayload = $h['old_value'] !== null && trim((string) $h['old_value']) !== '';
                    $hasNewPayload = $h['new_value'] !== null && trim((string) $h['new_value']) !== '';
                    $isCreation = $h['action'] === 'CREATE_METER_READING';
                    $detailId = 'reading-history-detail-' . (int) $h['id'];
                ?>
                    <tr class="history-event-row">
                        <td data-label="<?= e(t('common.fields.time')) ?>"><time datetime="<?= e($h['created_at']) ?>"><?= e($formatAuditTimestamp($h['created_at'])) ?></time></td>
                        <td data-label="<?= e(t('common.fields.person')) ?>"><strong class="history-actor"><?= e($h['user_name'] ?? t('crumbs.system')) ?></strong></td>
                        <td data-label="<?= e(t('rd_show.th_event')) ?>">
                            <div class="history-event">
                                <strong class="history-event__name"><?= e($auditActionLabels[$h['action']] ?? $h['action']) ?></strong>
                                <?php if ($isCreation): ?><p class="history-event__note"><?= e(t('rd_show.created_note')) ?></p><?php endif; ?>
                                <?php if ($summaryFields === []): ?><span class="history-empty"><?= e(t('rd_show.no_fields')) ?></span>
                                <?php else: ?><dl class="history-summary">
                                <?php foreach ($summaryFields as $field): $change = $auditChange($field, $oldData, $newData); ?><div><dt><?= e($auditFieldLabels[$field] ?? $field) ?></dt><dd>
                                    <?php if ($change[0] === 'change'): ?><span><?= e($change[1]) ?></span><b aria-label="<?= e(t('rd_show.becomes')) ?>">→</b><span><?= e($change[2]) ?></span>
                                    <?php elseif ($change[0] === 'recorded'): ?><span><?= e($change[2]) ?></span>
                                    <?php elseif ($change[0] === 'previous_only'): ?><span><?= e($change[1]) ?></span><?php endif; ?>
                                </dd></div><?php endforeach; ?>
                                </dl><?php endif; ?>
                            </div>
                        </td>
                        <td data-label="<?= e(t('rd_show.th_detail')) ?>" class="history-toggle-cell"><button type="button" class="history-toggle" aria-expanded="false" aria-controls="<?= e($detailId) ?>" data-label-show="<?= e(t('rd_show.show_detail')) ?>" data-label-hide="<?= e(t('rd_show.hide_detail')) ?>"><?= e(t('rd_show.show_detail')) ?></button></td>
                    </tr>
                    <tr class="history-detail-row" id="<?= e($detailId) ?>" hidden>
                        <td colspan="4">
                            <div class="history-detail">
                                <section class="history-detail__business" aria-labelledby="<?= e($detailId) ?>-business">
                                    <h3 id="<?= e($detailId) ?>-business"><?= e(t('rd_show.business_info')) ?></h3>
                                    <?php if ($allFields === []): ?><p class="history-empty"><?= e(t('rd_show.no_fields')) ?></p>
                                    <?php else: ?><dl class="history-changes">
                                    <?php foreach ($allFields as $field): $change = $auditChange($field, $oldData, $newData); ?><div><dt><?= e($auditFieldLabels[$field] ?? $field) ?></dt><dd class="history-change history-change--<?= e($change[0]) ?>">
                                        <?php if ($change[0] === 'change'): ?><span><?= e($change[1]) ?></span><b aria-label="<?= e(t('rd_show.becomes')) ?>">→</b><span><?= e($change[2]) ?></span>
                                        <?php elseif ($change[0] === 'recorded'): ?><span class="history-recorded"><?= e($change[2]) ?></span><?php if (!$isCreation): ?><small><?= e(t('rd_show.no_previous')) ?></small><?php endif; ?>
                                        <?php elseif ($change[0] === 'previous_only'): ?><span class="history-recorded"><?= e($change[1]) ?></span><small><?= e(t('rd_show.no_new')) ?></small><?php endif; ?>
                                    </dd></div><?php endforeach; ?>
                                    </dl><?php endif; ?>
                                </section>
                                <section class="history-detail__raw">
                                    <h3><?= e(t('rd_show.tech_log')) ?></h3>
                                    <details class="history-json"><summary><?= e(t('rd_show.view_json')) ?></summary><div class="history-json__grid<?= $hasOldPayload && $hasNewPayload ? ' history-json__grid--two' : '' ?>">
                                        <?php if ($hasOldPayload): ?><section><h4><?= e($hasNewPayload ? t('rd_show.old_value') : t('rd_show.recorded_data')) ?></h4><pre><?= e($oldPretty ?? '') ?></pre></section><?php endif; ?>
                                        <?php if ($hasNewPayload): ?><section><h4><?= e($isCreation ? t('rd_show.created_data') : ($hasOldPayload ? t('rd_show.new_value') : t('rd_show.recorded_data'))) ?></h4><pre><?= e($newPretty ?? '') ?></pre></section><?php endif; ?>
                                    </div></details>
                                </section>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</div>
<script>
document.addEventListener('click', function (event) {
    const button = event.target.closest('.history-toggle');
    if (!button) return;
    const detail = document.getElementById(button.getAttribute('aria-controls'));
    if (!detail) return;
    const expanded = button.getAttribute('aria-expanded') === 'true';
    button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
    button.textContent = expanded ? (button.dataset.labelShow || 'Xem chi tiết') : (button.dataset.labelHide || 'Ẩn chi tiết');
    detail.hidden = expanded;
});
</script>