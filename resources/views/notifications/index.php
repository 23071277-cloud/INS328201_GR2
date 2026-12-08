<?php
$notificationsAvailable = (bool) ($notificationsAvailable ?? false);
$typeLabels = [
    'success' => t('notifications.success'),
    'warning' => t('notifications.warning'),
    'error' => t('notifications.error'),
    'info' => t('notifications.info'),
];
?>
<section class="notification-history" aria-labelledby="notificationHistoryTitle">
    <div class="page-head notification-history__head">
        <div>
            <h1 class="page-head__title" id="notificationHistoryTitle"><?= e(t('notifications.title')) ?></h1>
            <p class="page-head__subtitle"><?= e(t('notifications.subtitle')) ?></p>
        </div>
        <?php if ($notificationsAvailable): ?>
            <form method="post" action="<?= e(base_url('/notifications/read-all')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn--secondary" type="submit"><?= e(t('notifications.mark_all_read')) ?></button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$notificationsAvailable): ?>
        <section class="panel notification-history__unavailable" role="status" aria-labelledby="notificationUnavailableTitle">
            <span class="notification-history__unavailable-icon" aria-hidden="true">i</span>
            <div>
                <h2 id="notificationUnavailableTitle"><?= e(t('notifications.unavailable_title')) ?></h2>
                <p><?= e(t('notifications.unavailable_body')) ?></p>
            </div>
        </section>
    <?php else: ?>
        <form class="panel notification-history__filters" method="get" action="<?= e(base_url('/notifications')) ?>">
            <div class="form-group">
                <label for="notificationType"><?= e(t('notifications.type')) ?></label>
                <select id="notificationType" name="type">
                    <option value=""><?= e(t('notifications.all_types')) ?></option>
                    <?php foreach ($typeLabels as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= ($filters['type'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="notificationRead"><?= e(t('notifications.read_status')) ?></label>
                <select id="notificationRead" name="read">
                    <option value=""><?= e(t('notifications.all_statuses')) ?></option>
                    <option value="unread" <?= ($filters['read'] ?? '') === 'unread' ? 'selected' : '' ?>><?= e(t('notifications.unread')) ?></option>
                    <option value="read" <?= ($filters['read'] ?? '') === 'read' ? 'selected' : '' ?>><?= e(t('notifications.read')) ?></option>
                </select>
            </div>
            <button class="btn btn--primary" type="submit"><?= e(t('common.actions.filter')) ?></button>
            <a class="btn btn--secondary" href="<?= e(base_url('/notifications')) ?>"><?= e(t('common.actions.clear_filters')) ?></a>
        </form>

        <div class="panel notification-history__list">
            <?php if (($pager['data'] ?? []) === []): ?>
                <div class="empty-state"><p><?= e(t('notifications.empty')) ?></p></div>
            <?php else: ?>
                <?php foreach ($pager['data'] as $item): ?>
                    <?php $type = in_array($item['type'], array_keys($typeLabels), true) ? $item['type'] : 'info'; ?>
                    <article class="notification-row notification-row--<?= e($type) ?><?= $item['read_at'] === null ? ' is-unread' : '' ?>">
                        <span class="notification-row__icon" aria-hidden="true"><?= $type === 'success' ? '&#10003;' : ($type === 'warning' ? '!' : ($type === 'error' ? '&times;' : 'i')) ?></span>
                        <div class="notification-row__body">
                            <div class="notification-row__meta">
                                <span class="notification-type"><?= e($typeLabels[$type]) ?></span>
                                <time datetime="<?= e(str_replace(' ', 'T', (string) $item['created_at'])) ?>"><?= e((string) $item['created_at']) ?></time>
                                <span><?= e($item['read_at'] === null ? t('notifications.unread') : t('notifications.read')) ?></span>
                            </div>
                            <p><?= e(message_t((string) $item['message'])) ?></p>
                            <?php if (!empty($item['target_path'])): ?>
                                <a href="<?= e(base_url((string) $item['target_path'])) ?>"><?= e(t('notifications.view_detail')) ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ($item['read_at'] === null): ?>
                            <form method="post" action="<?= e(base_url('/notifications/' . $item['id'] . '/read')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn--secondary btn--sm" type="submit"><?= e(t('notifications.mark_read')) ?></button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php $basePath = '/notifications'; require BASE_PATH . '/resources/views/partials/pagination.php'; ?>
        </div>
    <?php endif; ?>
</section>