<?php
$errors = \App\Core\Flash::get('error');
$infos = array_merge(\App\Core\Flash::get('success'), \App\Core\Flash::get('info'));
$selectedRole = old('role');
if ($selectedRole === '' && in_array($_GET['role'] ?? '', ['bql', 'ky_thuat', 'ke_toan'], true)) {
    $selectedRole = (string) $_GET['role']; // link đăng nhập riêng theo vai trò: /login?role=...
}
$allowedRoles = \App\Services\AuthService::LOGIN_ROLES;
if (!in_array($selectedRole, $allowedRoles, true)) {
    $selectedRole = '';
}
$isVi = locale() === 'vi';
$copy = static function (string $vi, string $en) use ($isVi): string {
    return html_entity_decode($isVi ? $vi : $en, ENT_QUOTES | ENT_HTML5, 'UTF-8');
};
$roles = [
    'bql' => [
        'name' => $copy('Ban qu&#7843;n l&#253;', 'Management'),
        'description' => $copy('Qu&#7843;n l&#253; v&#7853;n h&#224;nh, ph&#234; duy&#7879;t v&#224; ra quy&#7871;t &#273;&#7883;nh.', 'Manage operations, approvals, and decisions.'),
        'icon' => 'building',
    ],
    'ky_thuat' => [
        'name' => $copy('K&#7929; thu&#7853;t', 'Technical'),
        'description' => $copy('Ghi ch&#7881; s&#7889;, ki&#7875;m tra v&#224; x&#7917; l&#253; nhi&#7879;m v&#7909; hi&#7879;n tr&#432;&#7901;ng.', 'Record readings and handle field inspection tasks.'),
        'icon' => 'tool',
    ],
    'ke_toan' => [
        'name' => $copy('K&#7871; to&#225;n', 'Accounting'),
        'description' => $copy('Ki&#7875;m tra chi ph&#237;, h&#243;a &#273;&#417;n v&#224; theo d&#245;i thanh to&#225;n.', 'Review charges, invoices, and payments.'),
        'icon' => 'calculator',
    ],
];
$selectedName = $selectedRole !== '' ? $roles[$selectedRole]['name'] : '';
?>
<div class="login-scene" aria-hidden="true">
    <div class="login-scene__image"></div>
    <div class="login-scene__overlay"></div>
</div>

<main class="login-wrap">
    <section class="login-card login-card--role-flow" aria-labelledby="loginTitle" data-login-flow>
        <div class="login-card__logo" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>
        </div>
        <h1 class="login-card__title" id="loginTitle"><?= e(config('app.name')) ?></h1>

        <div class="login-role-step" data-role-step<?= $selectedRole !== '' ? ' hidden' : '' ?>>
            <p class="login-card__subtitle login-card__subtitle--step"><?= e($copy('Ch&#7885;n vai tr&#242; &#273;&#7875; ti&#7871;p t&#7909;c', 'Choose a role to continue')) ?></p>
            <div class="login-role-grid" aria-label="<?= e($copy('Ch&#7885;n vai tr&#242; &#273;&#259;ng nh&#7853;p', 'Choose sign-in role')) ?>">
                <?php foreach ($roles as $code => $role): ?>
                    <button type="button" class="login-role-card" data-role-choice="<?= e($code) ?>" data-role-name="<?= e($role['name']) ?>">
                        <span class="login-role-card__icon" aria-hidden="true">
                            <?php if ($role['icon'] === 'building'): ?><svg viewBox="0 0 24 24"><path d="M4 21V5l8-3 8 3v16M8 8h.01M8 12h.01M8 16h.01M16 8h.01M16 12h.01M16 16h.01M10 21v-3h4v3"/></svg><?php endif; ?>
                            <?php if ($role['icon'] === 'tool'): ?><svg viewBox="0 0 24 24"><path d="M14.7 6.3a4 4 0 0 0-5-5l2.1 2.1-2.8 2.8-2.1-2.1a4 4 0 0 0 5 5L20 17.2a2 2 0 0 1-2.8 2.8l-8.1-8.1"/></svg><?php endif; ?>
                            <?php if ($role['icon'] === 'calculator'): ?><svg viewBox="0 0 24 24"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 6h8v4H8zM8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01M16 18h.01"/></svg><?php endif; ?>
                        </span>
                        <span class="login-role-card__body"><strong><?= e($role['name']) ?></strong><small><?= e($role['description']) ?></small></span>
                        <span class="login-role-card__arrow" aria-hidden="true">&#8594;</span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="login-form-step" data-form-step<?= $selectedRole === '' ? ' hidden' : '' ?>>
            <div class="login-form-heading">
                <div>
                    <p class="login-card__subtitle login-card__subtitle--form" data-login-heading><?= e($copy('&#272;&#259;ng nh&#7853;p ', 'Sign in as ')) ?><span data-selected-role-name><?= e($selectedName) ?></span></p>
                    <span class="login-role-chip" data-role-chip><?= e($selectedName) ?></span>
                </div>
                <button type="button" class="login-change-role" data-change-role><?= e($copy('&#272;&#7893;i vai tr&#242;', 'Change role')) ?></button>
            </div>

            <div class="login-alert" data-login-alert role="alert" aria-live="assertive"<?= $errors === [] ? ' hidden' : '' ?>>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                <span data-login-alert-text><?= e(implode(' ', $errors)) ?></span>
            </div>
            <?php foreach ($infos as $msg): ?><div class="login-note" role="status"><?= e(message_t($msg)) ?></div><?php endforeach; ?>

            <form method="post" action="<?= e(base_url('/login')) ?>" novalidate class="login-form" data-login-form>
                <?= csrf_field() ?>
                <input type="hidden" name="role" value="<?= e($selectedRole) ?>" data-selected-role>
                <div class="login-field">
                    <label for="username"><?= t('ui.username') ?> <span class="required">*</span></label>
                    <div class="login-input"><svg class="login-input__icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg><input type="text" id="username" name="username" value="<?= old('username') ?>" required<?= $selectedRole !== '' ? ' autofocus' : '' ?> autocomplete="username" placeholder="<?= t('ui.enter_username') ?>"></div>
                </div>
                <div class="login-field">
                    <label for="password"><?= t('ui.password') ?> <span class="required">*</span></label>
                    <div class="login-input"><svg class="login-input__icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><input type="password" id="password" name="password" required autocomplete="current-password" placeholder="<?= t('ui.enter_password') ?>"><button type="button" class="login-input__toggle" data-toggle-password aria-controls="password" aria-pressed="false" aria-label="<?= t('js.show_password') ?>" hidden><svg class="icon-eye" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><svg class="icon-eye-off" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 3l18 18M6.6 6.6A17 17 0 0 0 2 12s3.6 7 10 7a9.6 9.6 0 0 0 5.4-1.6"/></svg></button></div>
                </div>
                <button type="submit" class="login-submit" data-login-submit><svg class="login-submit__icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg><span class="login-submit__spinner" aria-hidden="true"></span><span data-login-submit-text><?= t('js.login') ?></span></button>
            </form>
            <?php if ((new \App\Services\GoogleAuthService())->enabled()): ?>
                <div class="login-divider" aria-hidden="true"><span>hoặc</span></div>
                <form method="get" action="<?= e(base_url('/auth/google')) ?>" class="login-google" data-google-form>
                    <input type="hidden" name="role" value="<?= e($selectedRole) ?>" data-google-role>
                    <button type="submit" class="login-google__btn"><svg viewBox="0 0 48 48" width="18" height="18" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg><span>Đăng nhập bằng Google</span></button>
                </form>
                <script>
                (function () {
                    var g = document.querySelector('[data-google-form]');
                    if (!g) return;
                    g.addEventListener('submit', function () {
                        var r = document.querySelector('[data-login-form] [data-selected-role]');
                        if (r) g.querySelector('[data-google-role]').value = r.value;
                    });
                })();
                </script>
            <?php endif; ?>
        </div>
    </section>
</main>