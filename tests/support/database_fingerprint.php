<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/bootstrap.php';

use App\Core\Database;

$db = Database::connection();
$database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
$tables = $db->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
     ORDER BY TABLE_NAME"
)->fetchAll(PDO::FETCH_COLUMN);
$fingerprint = [
    'database' => $database,
    'tables' => [],
];

foreach ($tables as $table) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $table)) {
        throw new RuntimeException('Unexpected table identifier.');
    }
    $rows = $db->query('SELECT * FROM `' . $table . '` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    $create = $db->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM);
    $fingerprint['tables'][$table] = [
        'rows' => count($rows),
        'sha256' => hash('sha256', serialize($rows)),
        'schema_sha256' => hash('sha256', (string) ($create[1] ?? '')),
    ];
}

echo json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
