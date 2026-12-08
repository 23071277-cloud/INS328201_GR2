<!doctype html>
<html lang="<?= e(locale()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= t('ui.403_session_expired') ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('img/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/hybrid-v2.css')) ?>">
</head>
<body class="error-body hybrid-v2">
<div class="error-card">
    <div class="error-card__code">403</div>
    <p class="error-card__message"><?= t('ui.your_session_has_expired_or_the') ?></p>
    <a href="<?= e(base_url('/login')) ?>" class="btn btn--primary"><?= t('ui.back_to_sign_in') ?></a>
</div>
</body>
</html>
