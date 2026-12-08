<?php
$user = auth_user();
$appPrefix = rtrim((string) parse_url((string) config('app.url', ''), PHP_URL_PATH), '/');
$currentUri = (string) ($_SERVER['REQUEST_URI'] ?? '/dashboard');
$backPath = $appPrefix !== '' && str_starts_with($currentUri, $appPrefix) ? (substr($currentUri, strlen($appPrefix)) ?: '/') : $currentUri;
$headerPath = (string) (parse_url($backPath, PHP_URL_PATH) ?: '/');
$showWorkspaceContext = !preg_match('#^/(?:technical-tasks|periods)(?:/|$)#', $headerPath);

// Avatar: 1-2 chĂ¡Â»Â¯ cÄ‚Â¡i Ă„â€˜Ă¡ÂºÂ§u cĂ¡Â»Â§a full_name
$fullName  = $user['full_name'] ?? '';
$nameParts = array_filter(explode(' ', $fullName));
$initials  = '';
if (count($nameParts) >= 2) {
    $parts    = array_values($nameParts);
    $initials = mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr(end($parts), 0, 1));
} elseif ($nameParts !== []) {
    $initials = mb_strtoupper(mb_substr(array_values($nameParts)[0], 0, 2));
}
if ($initials === '') {
    $initials = '?';
}

// MÄ‚Â u avatar theo vai trÄ‚Â²
$avatarColors = [
    'bql'      => '#2b59c3',
    'ke_toan'  => '#067647',
    'ky_thuat' => '#b54708',
];
$avatarBg = $avatarColors[$user['role'] ?? ''] ?? '#475467';
?>
<header class="app-header">
    <button class="app-header__toggle" type="button" id="sidebarToggle" aria-label="<?= e(t('topbar.toggle_menu')) ?>"><?= dss_ui_icon('menu') ?></button>

    <?php if ($showWorkspaceContext): ?><div class="hybrid-header-context"><span class="hybrid-header-location">WORKSPACE <span aria-hidden="true">/</span> <strong><?= e(message_t($title ?? t('menu.dashboard'))) ?></strong></span></div><?php endif; ?>

    <div class="app-header__user">
        <div class="hdr-tools no-print">
            <a class="help-link" href="<?= e(base_url('/help')) ?>" title="<?= e(t('a11y.help_title')) ?>"><span aria-hidden="true"><?= dss_ui_icon('help') ?></span><span><?= e(t('a11y.help')) ?></span></a>
        </div>
        <!-- Ă„ÂĂ¡Â»â€¢i ngÄ‚Â´n ngĂ¡Â»Â¯ -->
        <details class="lang-switch" data-lang-switch>
            <summary class="lang-switch__toggle" aria-label="<?= e(t('lang.switch')) ?>" title="<?= e(t('lang.label')) ?>">
                <span class="lang-switch__globe" aria-hidden="true"><?= dss_ui_icon('globe') ?></span>
                <span class="lang-switch__code"><?= e(strtoupper(locale())) ?></span>
                <span class="lang-switch__caret" aria-hidden="true">▾</span>
            </summary>
            <form method="post" action="<?= e(base_url('/locale')) ?>" class="lang-switch__menu">
                <?= csrf_field() ?>
                <input type="hidden" name="back" value="<?= e($backPath) ?>">
                <?php foreach (\App\Core\Lang::SUPPORTED as $code): ?>
                    <button type="submit" name="locale" value="<?= e($code) ?>" lang="<?= e($code) ?>"
                        class="lang-switch__option<?= locale() === $code ? ' is-active' : '' ?>"
                        <?= locale() === $code ? 'aria-current="true"' : '' ?>>
                        <span class="lang-switch__option-code"><?= e(strtoupper($code)) ?></span> <?= e(t('lang.' . $code)) ?>
                    </button>
                <?php endforeach; ?>
            </form>
        </details>

        <?php
        $notificationHeader = ['available' => false, 'unread' => 0, 'items' => []];
        try {
            $notificationHeader = (new \App\Services\UserNotificationService())->headerForUser((int) ($user['id'] ?? 0));
        } catch (\Throwable $notificationError) {
            error_log('[USER NOTIFICATION VIEW] ' . get_class($notificationError) . ' code=' . $notificationError->getCode());
        }
        $notificationsAvailable = (bool) ($notificationHeader['available'] ?? false);
        $notificationLabels = [
            'success' => t('notifications.success'),
            'warning' => t('notifications.warning'),
            'error' => t('notifications.error'),
            'info' => t('notifications.info'),
        ];
        ?>
        <details class="notification-bell no-print" data-notification-bell>
            <summary class="notification-bell__toggle" aria-label="<?= e(t('notifications.open_panel')) ?>">
                <span aria-hidden="true"><?= dss_ui_icon('alert') ?></span>
                <span class="notification-bell__badge" data-notification-count <?= (int) $notificationHeader['unread'] === 0 ? 'hidden' : '' ?>><?= (int) $notificationHeader['unread'] ?></span>
            </summary>
            <div class="notification-panel" aria-label="<?= e(t('notifications.recent')) ?>">
                <div class="notification-panel__head">
                    <strong><?= e(t('notifications.recent')) ?></strong>
                    <?php if ($notificationsAvailable): ?><form method="post" action="<?= e(base_url('/notifications/read-all')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="back" value="<?= e($backPath) ?>">
                        <button type="submit" class="notification-panel__read-all"><?= e(t('notifications.mark_all_read')) ?></button>
                    </form>
                    <?php endif; ?>
                </div>
                <div class="notification-panel__list">
                    <?php if (!$notificationsAvailable): ?>
                        <p class="notification-panel__empty" role="status"><?= e(t('notifications.unavailable_short')) ?></p>
                    <?php elseif ($notificationHeader['items'] === []): ?>
                        <p class="notification-panel__empty"><?= e(t('notifications.empty')) ?></p>
                    <?php else: ?>
                        <?php foreach ($notificationHeader['items'] as $notice): ?>
                            <?php $noticeType = isset($notificationLabels[$notice['type']]) ? $notice['type'] : 'info'; ?>
                            <div class="notification-panel__item notification-panel__item--<?= e($noticeType) ?><?= $notice['read_at'] === null ? ' is-unread' : '' ?>">
                                <span class="notification-panel__icon" aria-hidden="true"><?= $noticeType === 'success' ? '&#10003;' : ($noticeType === 'warning' ? '!' : ($noticeType === 'error' ? '&times;' : 'i')) ?></span>
                                <div>
                                    <span class="notification-panel__type"><?= e($notificationLabels[$noticeType]) ?></span>
                                    <p><?= e(message_t((string) $notice['message'])) ?></p>
                                    <time datetime="<?= e(str_replace(' ', 'T', (string) $notice['created_at'])) ?>"><?= e((string) $notice['created_at']) ?></time>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <a class="notification-panel__all" href="<?= e(base_url('/notifications')) ?>"><?= e(t('notifications.view_all')) ?></a>
            </div>
        </details>
        <!-- User pill: avatar + tÄ‚Âªn + role + logout -->
        <div class="hdr-user">
            <span class="hdr-user__avatar" style="background:<?= e($avatarBg) ?>" aria-hidden="true"><?= e($initials) ?></span>
            <div class="hdr-user__info">
                <span class="hdr-user__name"><?= e($fullName) ?></span>
                <span class="hdr-user__role"><?= e(isset($user['role']) ? label_of('user_role', $user['role']) : '') ?></span>
            </div>
            <form method="post" action="<?= e(base_url('/logout')) ?>" class="hdr-user__logout">
                <?= csrf_field() ?>
                <button type="submit" class="hdr-user__logout-btn" title="<?= e(t('topbar.logout')) ?>">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                        <polyline points="16 17 21 12 16 7"/>
                        <line x1="21" y1="12" x2="9" y2="12"/>
                    </svg>
                    <span class="hdr-user__logout-label"><?= e(t('topbar.logout')) ?></span>
                </button>
            </form>
        </div>
    </div>
</header>
