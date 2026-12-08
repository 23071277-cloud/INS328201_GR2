<?php
/** Energy AI Assistant – sidebar phải. Chỉ hiển thị khi bật AI_AGENT_ENABLED và có quyền assistant.use. */
if (!can('assistant.use') || !config('ai.agent.enabled')) {
    return;
}
$assistantRole = ['bql' => 'BQL', 'ky_thuat' => 'Kỹ thuật', 'ke_toan' => 'Kế toán'][auth_user()['role'] ?? ''] ?? '';
$assistantSuggest = [
    'bql' => ['Tổng quan kỳ gần nhất', 'Căn nào tăng điện mạnh nhất?', 'Cảnh báo ưu tiên cao đang mở', 'Mục tiêu nào chưa đạt?'],
    'ky_thuat' => ['Việc của tôi tháng này', 'Cảnh báo cần kiểm tra lại', 'Xu hướng nước 6 kỳ'],
    'ke_toan' => ['Chi phí kỳ gần nhất', 'Căn có hóa đơn cao nhất', 'So với kỳ trước thế nào?'],
][auth_user()['role'] ?? ''] ?? [];
?>
<link rel="stylesheet" href="<?= e(asset('css/assistant.css')) ?>">
<button type="button" class="ea-launch" id="eaLaunch" aria-controls="eaPanel" aria-expanded="false" title="Energy AI Assistant (Alt+A)">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/><path d="M18.5 15l.9 2.1 2.1.9-2.1.9-.9 2.1-.9-2.1-2.1-.9 2.1-.9z"/></svg>
    <span>AI</span>
</button>
<aside class="ea-panel" id="eaPanel" aria-label="Energy AI Assistant" hidden
       data-chat="<?= e(base_url('/assistant/chat')) ?>" data-history="<?= e(base_url('/assistant/history')) ?>" data-reset="<?= e(base_url('/assistant/reset')) ?>" data-csrf="<?= e(csrf_token()) ?>">
    <header class="ea-head">
        <span class="ea-head__mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/></svg></span>
        <div class="ea-head__txt"><strong>Energy AI</strong><small>Dữ liệu thật · chỉ đọc · <?= e($assistantRole) ?></small></div>
        <button type="button" class="ea-icon-btn" id="eaNew" title="Hội thoại mới" aria-label="Hội thoại mới"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></button>
        <button type="button" class="ea-icon-btn" id="eaClose" title="Đóng (Esc)" aria-label="Đóng"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
    </header>
    <div class="ea-body" id="eaLog" role="log" aria-live="polite">
        <div class="ea-empty" id="eaEmpty">
            <div class="ea-empty__orb" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/></svg></div>
            <strong>Hỏi gì về điện, nước?</strong>
            <span>Tiêu thụ · Baseline · Mục tiêu · Cảnh báo · Chi phí · Công việc</span>
            <div class="ea-chips">
                <?php foreach ($assistantSuggest as $s): ?>
                    <button type="button" class="ea-chip" data-ask="<?= e($s) ?>"><?= e($s) ?></button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <form class="ea-input" id="eaForm" autocomplete="off">
        <textarea id="eaText" rows="1" maxlength="1500" placeholder="Hỏi Energy AI…" aria-label="Câu hỏi"></textarea>
        <button type="submit" class="ea-send" id="eaSend" aria-label="Gửi"><svg viewBox="0 0 24 24"><path d="M4 12l16-8-6 16-2.5-6.5z"/></svg></button>
    </form>
    <p class="ea-foot">AI có thể sai — đối chiếu tại trang nguồn trước khi quyết định.</p>
</aside>
<script src="<?= e(asset('js/assistant.js')) ?>" defer></script>
