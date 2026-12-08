<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/bootstrap.php';

use App\Controllers\ReportController;
use App\Core\Config;
use App\Core\Session;

$port = (int) (getenv('AI_REDIRECT_TEST_PORT') ?: 8137);
Config::set('app.url', 'http://127.0.0.1:' . $port . '/energy-dss/energy-dss/public');
Config::set('database.database', 'energy_dss_ai_redirect_http_test_missing');
Config::set('mail.driver', 'array');
Config::set('ai.driver', 'disabled');

Session::start();
Session::put('user_id', 1);
Session::put('username', 'redirect-test');
Session::put('full_name', 'Redirect Test');
Session::put('user_role', 'bql');

$_POST = [
    'period_id' => '34',
    'building_id' => '6',
    'zone_id' => '',
    'apartment' => '',
    'utility_type' => '',
];

if (isset($_GET['duplicate'])) {
    Session::put('utility_ai_requested_at', time());
} else {
    Session::put('utility_ai_requested_at', 0);
}

(new ReportController())->analyze();
