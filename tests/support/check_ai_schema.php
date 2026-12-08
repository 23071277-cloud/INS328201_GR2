<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Database;

echo 'database=' . (string) Config::get('database.database') . PHP_EOL;
$sql = 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ' . chr(39) . 'ai_utility_reports' . chr(39);
$statement = Database::connection()->query($sql);
echo 'table=' . ((int) $statement->fetchColumn() > 0 ? 'yes' : 'no') . PHP_EOL;
