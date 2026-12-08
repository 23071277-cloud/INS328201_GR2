<!doctype html>
<html lang="<?= e(locale()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= t('ui.404_page_not_found') ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('img/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/hybrid-v2.css')) ?>">
</head>
<body class="error-body hybrid-v2">
<div class="error-card">
    <div class="error-card__code">404</div>
    <p class="error-card__message"><?= t('ui.the_requested_page_was_not_found') ?></p>
    <a href="<?= e(base_url('/')) ?>" class="btn btn--primary"><?= e(t('common.actions.home')) ?></a>
</div>
</body>
</html>
