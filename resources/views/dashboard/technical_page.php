
<?php
/** @var array $d DashboardService::build() @var array $options */
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';

$f = $d['filters'];
$period = $d['period'];
$units = config('pricing.utility_unit');
$selectedUtility = (string) ($f['utility_type'] ?? '');
$utilityWords = config_labels('alerts.utility_word');
$utilityText = static fn(string $key): string =>
    (string) ($utilityWords[$key] ?? ($key === 'dien' ? t('dash_tech.elec_word') : t('dash_tech.water_word')));
$selectedConsumption = $d['consumption'][$selectedUtility] ?? null;

$periods = [];
foreach ($options['periods'] as $p) {
    $periods[(string) $p['id']] = (string) $p['period_code'];
}

$select = static function(
    string $id,
    array $items,
    string $selected,
    string $all = ''
): void {
    echo '<select name="' . e($id) . '" id="techpro-' . e($id) . '">';

    if ($all !== '') {
        echo '<option value="">' . e($all) . '</option>';
    }

    foreach ($items as $value => $label) {
        echo '<option value="' . e((string) $value) . '"'
            . ((string) $value === $selected ? ' selected' : '')
            . '>' . e((string) $label) . '</option>';
    }

    echo '</select>';
};

$acceptsReadings = $period !== null
    && \App\Repositories\BillingPeriodRepository::acceptsReadings($period);
?>

<link rel="stylesheet"
      href="<?= e(asset('css/hybrid-v2-tech-pro.css')) ?>">

<div class="bql-dashboard bql-dashboard--technical techpro" data-techpro>

    <header class="techpro-hero">
        <div class="techpro-hero__title">
            <span class="techpro-hero__mark" aria-hidden="true">
                <?= dss_ui_icon('gauge') ?>
            </span>

            <div>

                <h1><?= e(t('dash_tech.title')) ?></h1>
                <?php if (locale() === 'vi'): ?><p class="techpro-hero__sub">Tổng quan tiêu thụ, cảnh báo và công việc cần xử lý<?= $period !== null ? ' cho kỳ ' . e((string) $period['period_code']) : '' ?>.</p><?php endif; ?>
            </div>
        </div>

        <div class="techpro-hero__links">

            <?php if (can('meter_readings.view')): ?>
                <a class="techpro-button"
                   href="<?= e(url_with('/readings', [
                       'period_id' => $f['period_id'],
                       'building_id' => $f['building_id'],
                       'zone_id' => $f['zone_id'],
                       'utility_type' => $selectedUtility
                   ])) ?>">
                    <?= dss_ui_icon('meter') ?>
                    <?= e(t('dash_tech.reading_lookup')) ?>
                </a>
            <?php endif; ?>

            <?php if (
                can('alerts.update_verification')
                && can('recommendation_actions.update')
            ): ?>
                <a class="techpro-button techpro-button--primary"
                   href="<?= e(url_with('/technical-tasks', [
                       'period_id' => $f['period_id'],
                       'building_id' => $f['building_id'],
                       'zone_id' => $f['zone_id'],
                       'utility_type' => $selectedUtility
                   ])) ?>">
                    <?= dss_ui_icon('clipboard') ?>
                    <?= e(t('dash_tech.my_tasks')) ?>
                </a>
            <?php endif; ?>

        </div>
    </header>

    <form method="get"
          action="<?= e(base_url('/dashboard')) ?>"
          class="techpro-filters no-print"
          aria-label="<?= e(t('dash_tech.filters_aria')) ?>">

        <div>
            <label for="techpro-period_id"><?= e(t('dash_tech.f_period')) ?></label>
            <?php
            $select('period_id', $periods, (string) $f['period_id']);
            ?>
        </div>

        <div>
            <label for="techpro-building_id"><?= e(t('dash_tech.f_building')) ?></label>
            <?php
            $select(
                'building_id',
                array_column($options['buildings'], 'code', 'id'),
                (string) $f['building_id'],
                t('dash_tech.all_buildings')
            );
            ?>
        </div>

        <div>
            <label for="techpro-zone_id"><?= e(t('dash_tech.f_zone')) ?></label>
            <?php
            $select(
                'zone_id',
                array_column($options['zones'], 'name', 'id'),
                (string) $f['zone_id'],
                t('dash_tech.all_zones')
            );
            ?>
        </div>

        <div>
            <label for="techpro-utility_type"><?= e(t('dash_tech.f_utility')) ?></label>
            <?php
            $select(
                'utility_type',
                master_labels('utility_type'),
                $selectedUtility,
                t('dash_tech.both_utilities')
            );
            ?>
        </div>

        <button class="techpro-button techpro-button--primary"
                type="submit">
            <?= dss_ui_icon('filter') ?>
            <?= e(t('dash_tech.apply')) ?>
        </button>
    </form>

    <?php if ($period === null): ?>

        <section class="techpro-surface techpro-empty">
            <?= e(t('dash_tech.no_period')) ?>
        </section>

    <?php else: ?>

        <?php
        require BASE_PATH . '/resources/views/dashboard/technical.php';
        ?>

    <?php endif; ?>

</div>

<script src="<?= e(asset('js/hybrid-v2-tech-pro.js')) ?>"></script>
