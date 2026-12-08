<?php
$detailBackHref = isset($detailBackHref) && is_string($detailBackHref) ? trim($detailBackHref) : '';
if ($detailBackHref === '') {
    return;
}
?>
<div class="detail-back-row no-print">
    <a class="btn btn--secondary detail-back-link" href="<?= e($detailBackHref) ?>">
        <span aria-hidden="true">←</span>
        <span><?= e(t('common.actions.back')) ?></span>
    </a>
</div>
<?php unset($detailBackHref); ?>