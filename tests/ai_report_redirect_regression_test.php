<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
};

$appUrl = 'http://localhost/energy-dss/energy-dss/public';
Config::set('app.url', $appUrl);
$filters = [
    'period_id' => '34',
    'building_id' => '6',
    'zone_id' => '',
    'apartment' => '',
    'utility_type' => '',
];

$relative = path_with('/reports/utility', $filters);
$check(
    $relative === '/reports/utility?period_id=34&building_id=6',
    'path_with returns a relative path and preserves non-empty filters'
);
$check(
    base_url($relative) === $appUrl . '/reports/utility?period_id=34&building_id=6',
    'redirect contract adds the subdirectory base URL exactly once'
);
$check(
    base_url(path_with('/reports/utility', $filters, ['ai_report_id' => 91]))
        === $appUrl . '/reports/utility?period_id=34&building_id=6&ai_report_id=91',
    'successful AI redirect preserves filters and report id'
);

$controller = file_get_contents(BASE_PATH . '/app/Controllers/ReportController.php');
$view = file_get_contents(BASE_PATH . '/resources/views/reports/_ai_analysis.php');
$javascript = file_get_contents(BASE_PATH . '/public/assets/js/hybrid-v2-reports.js');

$check(substr_count($controller, '$this->redirect(path_with(') === 3, 'all three AI response branches use relative paths');
$check(!str_contains($controller, '$this->redirect(url_with('), 'no absolute url_with result is passed to redirect');
$formActionCall = 'base_url(' . chr(39) . '/reports/utility/ai-analysis' . chr(39) . ')';
$check(str_contains($view, $formActionCall), 'AI form posts to the absolute application endpoint once');
$check(!str_contains($javascript, '.action=') && !str_contains($javascript, 'setAttribute(\'action\''), 'presentation JavaScript does not rewrite the form action');

exit($failures === 0 ? 0 : 1);
