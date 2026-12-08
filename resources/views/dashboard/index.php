<?php require_once BASE_PATH . '/resources/views/partials/ui_icon.php'; ?>
<?php
$user = auth_user();
$role = $user['role'] ?? '';
$sessionTimeout = (string) \App\Services\SystemParameterService::get('session_timeout_minutes');
$maxFailedLogin = (string) \App\Services\SystemParameterService::get('max_failed_login_attempts');

$roleLabels = [
    'bql'      => ['label' => t('dash_basic.role_bql'), 'icon' => 'building', 'color' => 'primary'],
    'ke_toan'  => ['label' => t('dash_basic.role_ke_toan'), 'icon' => 'credit-card', 'color' => 'success'],
    'ky_thuat' => ['label' => t('dash_basic.role_ky_thuat'), 'icon' => 'settings', 'color' => 'warning'],
];
$roleMeta = $roleLabels[$role] ?? ['label' => ucfirst($role), 'icon' => 'user', 'color' => 'info'];

$quickLinks = [];
if (can('buildings.view'))           $quickLinks[] = ['icon' => 'building', 'label' => t('dash_basic.ql_buildings'), 'url' => base_url('/buildings'), 'desc' => t('dash_basic.ql_buildings_desc')];
if (can('apartments.view'))          $quickLinks[] = ['icon' => 'house', 'label' => t('dash_basic.ql_apartments'), 'url' => base_url('/apartments'), 'desc' => t('dash_basic.ql_apartments_desc')];
if (can('meters.view'))              $quickLinks[] = ['icon' => 'meter', 'label' => t('dash_basic.ql_meters'), 'url' => base_url('/meters'), 'desc' => t('dash_basic.ql_meters_desc')];
if (can('billing_periods.view'))     $quickLinks[] = ['icon' => 'calendar', 'label' => t('dash_basic.ql_periods'), 'url' => base_url('/periods'), 'desc' => t('dash_basic.ql_periods_desc')];
if (can('billing.view'))             $quickLinks[] = ['icon' => 'calculator', 'label' => t('dash_basic.ql_billing'), 'url' => base_url('/periods'), 'desc' => t('dash_basic.ql_billing_desc')];
if (can('alerts.view'))              $quickLinks[] = ['icon' => 'alert', 'label' => t('dash_basic.ql_alerts'), 'url' => base_url('/alerts'), 'desc' => t('dash_basic.ql_alerts_desc')];
if (can('reports.view'))             $quickLinks[] = ['icon' => 'file', 'label' => t('dash_basic.ql_reports'), 'url' => base_url('/reports/utility'), 'desc' => t('dash_basic.ql_reports_desc')];
if (can('users.view'))               $quickLinks[] = ['icon' => 'user', 'label' => t('dash_basic.ql_users'), 'url' => base_url('/users'), 'desc' => t('dash_basic.ql_users_desc')];
if (can('email_notifications.view')) $quickLinks[] = ['icon' => 'mail', 'label' => t('dash_basic.ql_emails'), 'url' => base_url('/email-notifications'), 'desc' => t('dash_basic.ql_emails_desc')];
if (can('payments.view'))            $quickLinks[] = ['icon' => 'credit-card', 'label' => t('dash_basic.ql_payments'), 'url' => base_url('/payments'), 'desc' => t('dash_basic.ql_payments_desc')];
?>

<!-- Welcome Banner -->
<div class="dash-welcome">
    <div class="dash-welcome__body">
        <div class="dash-welcome__avatar"><?= dss_ui_icon($roleMeta['icon']) ?></div>
        <div>
            <h1 class="dash-welcome__name"><?= e(t('dash_basic.hello', ['name' => $user['full_name']])) ?></h1>
            <p class="dash-welcome__sub">
                <span class="badge badge--role"><?= e($roleMeta['label']) ?></span>
                <span class="dash-welcome__hint"><?= e(t('dash_basic.system_name')) ?></span>
            </p>
        </div>
    </div>
    <div class="dash-welcome__stats">
        <div class="dash-welcome__stat">
            <span class="dash-welcome__stat-icon"><?= dss_ui_icon('clock') ?></span>
            <div>
                <div class="dash-welcome__stat-val"><?= e(t('dash_basic.n_minutes', ['n' => $sessionTimeout])) ?></div>
                <div class="dash-welcome__stat-lbl"><?= e(t('dash_basic.session_idle')) ?></div>
            </div>
        </div>
        <div class="dash-welcome__stat">
            <span class="dash-welcome__stat-icon"><?= dss_ui_icon('settings') ?></span>
            <div>
                <div class="dash-welcome__stat-val"><?= e(t('dash_basic.n_times', ['n' => $maxFailedLogin])) ?></div>
                <div class="dash-welcome__stat-lbl"><?= e(t('dash_basic.lock_after')) ?></div>
            </div>
        </div>
        <div class="dash-welcome__stat">
            <span class="dash-welcome__stat-icon"><?= dss_ui_icon('check') ?></span>
            <div>
                <div class="dash-welcome__stat-val"><?= e(t('dash_basic.active')) ?></div>
                <div class="dash-welcome__stat-lbl"><?= e(t('dash_basic.system_status')) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Access -->
<?php if ($quickLinks !== []): ?>
<div class="dash-section">
    <h2 class="dash-section__title">
        <span class="dash-section__icon"><?= dss_ui_icon('bolt') ?></span> <?= e(t('dash_basic.quick_access')) ?>
    </h2>
    <div class="dash-quick-grid">
        <?php foreach ($quickLinks as $ql): ?>
        <a href="<?= e($ql['url']) ?>" class="dash-quick-card">
            <span class="dash-quick-card__icon"><?= dss_ui_icon($ql['icon']) ?></span>
            <div class="dash-quick-card__body">
                <div class="dash-quick-card__label"><?= e($ql['label']) ?></div>
                <div class="dash-quick-card__desc"><?= e($ql['desc']) ?></div>
            </div>
            <svg class="dash-quick-card__arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
        </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Go to full dashboard -->
<?php if (can('reports.view')): ?>
<div class="dash-section">
    <h2 class="dash-section__title">
        <span class="dash-section__icon"><?= dss_ui_icon('chart') ?></span> <?= e(t('dash_basic.analytics_title')) ?>
    </h2>
    <div class="dash-cta-banner">
        <div class="dash-cta-banner__text">
            <strong><?= e(t('dash_basic.analytics_strong')) ?></strong>
            <span><?= e(t('dash_basic.analytics_desc')) ?></span>
        </div>
        <a href="<?= e(base_url('/reports/utility')) /* L-01: /dashboard/decision không có route; khối này chỉ hiện khi có quyền reports.view */ ?>" class="btn btn--primary"><?= e(t('dash_basic.view_analytics')) ?></a>
    </div>
</div>
<?php endif; ?>
