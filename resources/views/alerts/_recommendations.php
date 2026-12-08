<?php /* Khối "Khuyến nghị hỗ trợ quyết định" - dùng chung cho alerts/show.php (biến của view cha) */ ?>
<?php if ($recommendations !== null): ?>
<div class="panel asd-card fn08-recommendations">
    <div class="asd-card__head">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <h2 class="asd-card__title"><?= e(t('alert_show.recommendations')) ?></h2>
        <?php if (can('recommendations.generate') && $status !== 'da_dong' && ($recommendationPreview['actionable'] ?? false) && (!($recommendationPreview['needs_revision'] ?? true) || ($recommendationPreview['revision_storage_ready'] ?? false))): ?>
            <form method="post" action="<?= e(base_url('/alerts/' . $a['id'] . '/recommendations')) ?>" class="inline-form" style="margin-left:auto">
                <?= csrf_field() ?>
                <button type="submit" class="btn asd-gen-btn">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                    <?= e(t('alert_show.generate')) ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($recommendationPreview !== null): $workflow = $recommendationPreview['context']; ?>
        <?php
        $ev = $workflow['evidence'] ?? [];
        $evAlert = $ev['alert'] ?? [];
        $evCase = $ev['case'] ?? null;
        // tiến trình: initial -> pending_recheck -> management_pending -> verified_*/reading_adjusted (closed/unknown: không đánh dấu)
        $stepIndex = ['initial' => 0, 'pending_recheck' => 1, 'management_pending' => 2, 'verified_confirm' => 3, 'verified_other' => 3, 'reading_adjusted' => 3][$workflow['stage']] ?? null;
        $evPct = isset($evAlert['percent_change']) && $evAlert['percent_change'] !== null ? (float) $evAlert['percent_change'] : null;
        $compareBase = $ev['threshold_snapshot']['compare_base'] ?? null;
        ?>
        <link rel="stylesheet" href="<?= e(asset('css/hybrid-v2-alert-reco.css')) ?>">
        <div class="fn08-context reco-ctx">
            <div class="reco-ctx__head">
                <div class="reco-ctx__title">
                    <span class="reco-ctx__icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M12 2a7 7 0 0 0-4 12.7c.6.5 1 1.3 1 2.1V18h6v-1.2c0-.8.4-1.6 1-2.1A7 7 0 0 0 12 2z"/></svg></span>
                    <div><span class="reco-ctx__eyebrow"><?= e(t('reco_ctx.eyebrow')) ?></span><h3><?= e(message_t($workflow['category'])) ?></h3></div>
                </div>
                <span class="reco-ctx__pill"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg><?= e(t('alert_show_v2.contextual')) ?></span>
            </div>

            <?php if ($stepIndex !== null): ?>
                <ol class="reco-steps" aria-label="<?= e(t('reco_ctx.steps_aria')) ?>">
                    <?php foreach (['step_initial', 'step_tech', 'step_bql', 'step_done'] as $i => $stepKey): ?>
                        <li class="<?= $i < $stepIndex || ($i === 3 && $stepIndex === 3) ? 'is-done' : ($i === $stepIndex ? 'is-current' : '') ?>"<?= $i === $stepIndex ? ' aria-current="step"' : '' ?>><?= e(t('reco_ctx.' . $stepKey)) ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <div class="reco-ctx__body">
                <?php if ($recommendationPreview['actionable']): ?>
                    <div class="reco-action">
                        <svg class="reco-action__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M12 5l7 7-7 7"/></svg>
                        <div><span class="reco-action__label"><?= e(t('reco_ctx.action')) ?></span><p class="fn08-context-text"><?= e($workflow['text']) ?></p></div>
                    </div>
                <?php else: ?>
                    <div class="reco-action reco-action--empty">
                        <svg class="reco-action__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 12h8"/></svg>
                        <div><span class="reco-action__label"><?= e(t('reco_ctx.action')) ?></span><p><?= e(t('alert_show_v2.no_action')) ?></p></div>
                    </div>
                <?php endif; ?>

                <div class="reco-why">
                    <div class="reco-why__item">
                        <h4><?= e(t('reco_ctx.why')) ?></h4>
                        <p class="fn08-context-reason"><?= e(message_t($workflow['reason'])) ?></p>
                    </div>
                    <div class="reco-why__item">
                        <h4><?= e(t('reco_ctx.rules')) ?></h4>
                        <?php if ($recommendationPreview['matched_rules'] === []): ?>
                            <p><?= e(t('reco_ctx.no_rules')) ?></p>
                        <?php else: ?>
                            <ul class="reco-chips">
                                <?php foreach ($recommendationPreview['matched_rules'] as $match): ?><li><b>#<?= (int) $match['rule_id'] ?></b><?= e(message_t($match['reason'])) ?></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>

                <details class="fn08-evidence reco-evidence">
                    <summary><?= e(t('alert_show_v2.evidence')) ?></summary>
                    <dl class="reco-evidence__grid">
                        <?php if (isset($evAlert['actual_value']) && $evAlert['actual_value'] !== null): ?><div><dt><?= e(t('reco_ctx.actual')) ?></dt><dd><?= e(format_decimal((string) $evAlert['actual_value']) . ' ' . $unit) ?></dd></div><?php endif; ?>
                        <?php if (isset($evAlert['compare_value']) && $evAlert['compare_value'] !== null): ?><div><dt><?= e(['ky_truoc' => t('reco_ctx.cmp_prev'), 'baseline' => t('reco_ctx.cmp_baseline'), 'gia_tri_tuyet_doi' => t('reco_ctx.cmp_absolute')][$compareBase] ?? t('reco_ctx.compare')) ?></dt><dd><?= e(format_decimal((string) $evAlert['compare_value']) . ' ' . $unit) ?></dd></div><?php endif; ?>
                        <?php if ($evPct !== null): ?><div><dt><?= e(t('reco_ctx.change')) ?></dt><dd class="<?= $evPct > 0 ? 'is-up' : '' ?>"><?= e(pct_text((string) $evPct)) ?></dd></div><?php endif; ?>
                        <?php if (!empty($evAlert['status'])): ?><div><dt><?= e(t('reco_ctx.alert_status')) ?></dt><dd><?= alert_status_badge($evAlert['status']) ?></dd></div><?php endif; ?>
                        <div><dt><?= e(t('reco_ctx.case')) ?></dt><dd><?= $evCase === null ? e(t('reco_ctx.no_case')) : e('#' . (int) ($evCase['id'] ?? 0) . ' · ' . (config_labels('alerts.case_status')[$evCase['status'] ?? ''] ?? ($evCase['status'] ?? ''))) ?></dd></div>
                    </dl>
                    <details class="reco-evidence__raw"><summary><?= e(t('reco_ctx.raw')) ?></summary>
                        <pre><?= e(json_encode($ev, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                    </details>
                </details>
                <?php if (!$recommendationPreview['revision_storage_ready']): ?><p class="fn08-storage-note"><?= e(message_t($recommendationPreview['revision_storage']['message'])) ?></p><?php endif; ?>
            </div>

            <div class="reco-ctx__foot">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                <span><?= e(message_t($recommendationPreview['note'])) ?></span>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($recommendations === []): ?>
        <div class="dash-empty-state">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <p><?= e(t('alert_show.no_recommendations')) ?><?= $status === 'da_dong' ? e(t('alert_show.closed_no_new')) : '' ?>.</p>
        </div>
    <?php else: ?>
        <?php $historyOpen = has_error($form, 'decision_type') || has_error($form, 'reason') || has_error($form, 'content') || has_error($form, 'assigned_to') || has_error($form, 'due_at'); ?><details class="fn08-history reco-history"<?= $historyOpen ? ' open' : '' ?>><summary><span class="reco-history__title"><?= e(t('alert_show_v2.history')) ?></span><span class="reco-history__count"><?= count($recommendations) ?></span><span class="reco-history__toggle" data-show="<?= e(t('reco_history.show')) ?>" data-hide="<?= e(t('reco_history.hide')) ?>"></span></summary><div class="asd-reco-list">
            <?php foreach ($recommendations as $rec): ?>
                <div class="asd-reco-item">
                    <span class="badge <?= ($rec['history_label'] ?? '') === 'Hiện hành' ? 'badge--active' : 'badge--muted' ?>"><?= e(message_t($rec['history_label'] ?? 'Lịch sử khuyến nghị gốc')) ?></span>
                    <div class="asd-reco-item__text"><?= e($rec['recommendation_text']) ?></div>
                    <div class="asd-reco-item__meta">
                        <span><?= e(t('alert_show.rule')) ?>
                            <?php if (can('recommendation_rules.view')): ?>
                                <a href="<?= e(base_url('/recommendation-rules/' . $rec['recommendation_rule_id'])) ?>">#<?= (int) $rec['recommendation_rule_id'] ?></a>
                            <?php else: ?>#<?= (int) $rec['recommendation_rule_id'] ?><?php endif; ?>
                            «<?= e($rec['rule_name']) ?>»
                        </span>
                        <span>· <?= e(t('alert_show.generated_at', ['at' => $rec['created_at']])) ?><?= $rec['why'] && $rec['why']['generated_by'] ? ' ' . e(t('alert_show.by')) . ' ' . e($rec['why']['generated_by']) : '' ?></span>
                        <?= $rec['rule_status'] === 'tat' ? '<span class="tag-note">' . e(t('alert_show.rule_off')) . '</span>' : '' ?>
                        <?= $rec['rule_changed'] ? '<span class="tag-note">' . e(t('alert_show.rule_changed')) . '</span>' : '' ?>
                    </div>
                    <?php if ($rec['why'] !== null): ?>
                        <div class="asd-reco-item__why">
                            "<?= e(rule_condition_t('recommendation', $rec['why']['rule'])) ?>" <?= e(t('alert_show.met')) ?> — <?= e(message_t($rec['why']['reason'])) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (($rec['current'] ?? false) && empty($rec['decision']) && can('recommendations.decide')): ?>
                    <form method="post" action="<?= e(base_url('/recommendations/'.$rec['source_type'].'/'.$rec['source_id'].'/decide')) ?>" class="form-grid"><?= csrf_field() ?><input type="hidden" name="alert_id" value="<?= (int)$a['id'] ?>"><label><?= e(t('reco_decision.decision')) ?><select name="decision_type" required><option value="chap_nhan"><?= e(t('reco_decision.d_chap_nhan')) ?></option><option value="tu_choi"><?= e(t('reco_decision.d_tu_choi')) ?></option><?php if ($can('request_verification') || $can('review')): ?><option value="yeu_cau_kiem_tra"><?= e(t('reco_decision.d_yeu_cau_kiem_tra')) ?></option><?php else: ?><option value="yeu_cau_kiem_tra" disabled><?= e(t('reco_guard.need_review_option')) ?></option><?php endif; ?></select></label><label><?= e(t('reco_decision.reason')) ?><textarea name="reason" maxlength="500"></textarea></label><label><?= e(t('reco_decision.check_content')) ?><textarea name="content" maxlength="500"></textarea></label><label><?= e(t('reco_decision.technician')) ?><select name="assigned_to"><option value=""><?= e(t('reco_decision.choose')) ?></option><?php foreach(($d['technicians']??[]) as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?></select></label><button class="btn btn--primary" type="submit"><?= e(t('reco_decision.save')) ?></button></form>
                    <?php elseif (!empty($rec['decision'])): ?><p><strong><?= e(t('reco_decision.decision_label')) ?></strong> <?= e(['chap_nhan' => t('reco_decision.d_chap_nhan'), 'tu_choi' => t('reco_decision.d_tu_choi'), 'yeu_cau_kiem_tra' => t('reco_decision.d_yeu_cau_kiem_tra')][$rec['decision']['decision_type']] ?? $rec['decision']['decision_type']) ?></p><?php endif; ?>
                    <?php if (($rec['decision']['decision_type']??'')==='chap_nhan' && can('recommendation_actions.create')): $actionIdempotencyKey=sprintf('%04x%04x-%04x-4%03x-%04x-%04x%04x%04x',random_int(0,65535),random_int(0,65535),random_int(0,65535),random_int(0,4095),random_int(0,16383)|0x8000,random_int(0,65535),random_int(0,65535),random_int(0,65535)); ?><form method="post" action="<?= e(base_url('/recommendation-decisions/'.$rec['decision']['id'].'/actions')) ?>" class="form-grid"><?= csrf_field() ?><input type="hidden" name="alert_id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="idempotency_key" value="<?= e($actionIdempotencyKey) ?>"><label><?= e(t('reco_decision.task')) ?><input name="content" maxlength="500" required></label><label><?= e(t('reco_decision.owner')) ?><select name="assigned_to" required><?php foreach(($recommendationAssignees??[]) as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?></select></label><label><?= e(t('reco_decision.due')) ?><input type="datetime-local" name="due_at"></label><button class="btn" type="submit"><?= e(t('reco_decision.add_task')) ?></button></form><?php foreach(($rec['actions']??[]) as $action): ?><p><?= e($action['content']) ?> · <?= e($action['assigned_to_name']) ?> · <?= $action['due_at']?e($action['due_at']):e(t('reco_decision.no_due')) ?> · <?= e(['cho_thuc_hien' => t('reco_decision.st_cho_thuc_hien'), 'dang_thuc_hien' => t('reco_decision.st_dang_thuc_hien'), 'hoan_thanh' => t('reco_decision.st_hoan_thanh'), 'da_huy' => t('reco_decision.st_da_huy')][$action['status']] ?? $action['status']) ?></p><?php endforeach; endif; ?>
                </div>
            <?php endforeach; ?>
        </div></details>
    <?php endif; ?>
</div>
<?php endif; ?>
