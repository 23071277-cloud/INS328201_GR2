<?php

declare(strict_types=1);

define('RESTORE_REHEARSAL_LIBRARY_ONLY', true);
require __DIR__ . '/restore_rehearsal_20261013.php';

use App\Core\Database;

$backupPath = $argv[1] ?? '';
$targetSchema = $argv[2] ?? '';
if (!is_file($backupPath) || !preg_match('/^energy_dss_restore_verify_[0-9]{8}_[0-9]{6}$/', $targetSchema)) {
    fwrite(STDERR, "Usage: php verify_building_alert_restore.php <backup.sql> <isolated_schema>\n");
    exit(2);
}

$source = Database::connection();
if ($source->query('SELECT DATABASE()')->fetchColumn() !== 'energy_dss') {
    fwrite(STDERR, "Refusing to verify: application connection is not energy_dss.\n");
    exit(2);
}
$config = config('database');
$destination = new PDO(
    'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';dbname=' . $targetSchema . ';charset=utf8mb4',
    $config['username'],
    $config['password'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
    ]
);
if ($destination->query('SELECT DATABASE()')->fetchColumn() !== $targetSchema) {
    fwrite(STDERR, "Refusing to verify: restore connection is not isolated target schema.\n");
    exit(2);
}

$normalizedObjects = static function (PDO $db, string $schema): array {
    $objects = objects($db, $schema);
    $stmt = $db->prepare(
        'SELECT * FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY TRIGGER_NAME'
    );
    $stmt->execute([$schema]);
    $objects['triggers'] = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        unset($row['TRIGGER_SCHEMA'], $row['EVENT_OBJECT_SCHEMA'], $row['CREATED']);
        foreach ($row as &$value) {
            if (is_string($value)) {
                $value = str_replace(["\r\n", "\r"], "\n", $value);
            }
        }
        unset($value);
        $objects['triggers'][$row['TRIGGER_NAME']] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
    }

    return $objects;
};

$source->exec('SET TRANSACTION READ ONLY');
$source->beginTransaction();
try {
    $originalTables = inventory($source, 'energy_dss');
    $originalObjects = $normalizedObjects($source, 'energy_dss');
    $originalForeignKeys = foreignKeys($source, 'energy_dss');
} finally {
    $source->rollBack();
}
$restoredTables = inventory($destination, $targetSchema);
$restoredObjects = $normalizedObjects($destination, $targetSchema);
$restoredForeignKeys = foreignKeys($destination, $targetSchema);

$tableNamesMatch = array_keys($originalTables) === array_keys($restoredTables);
$tableResults = [];
$allRowCountsMatch = $tableNamesMatch;
$allDataMatch = $tableNamesMatch;
$allSchemasMatch = $tableNamesMatch;
foreach ($originalTables as $name => $original) {
    $restored = $restoredTables[$name] ?? null;
    $result = [
        'source_rows' => $original['rows'],
        'restored_rows' => $restored['rows'] ?? null,
        'row_count_match' => $restored !== null && $original['rows'] === $restored['rows'],
        'data_sha256_match' => $restored !== null && $original['data_sha256'] === $restored['data_sha256'],
        'schema_sha256_match' => $restored !== null && $original['schema_sha256'] === $restored['schema_sha256'],
    ];
    $tableResults[$name] = $result;
    $allRowCountsMatch = $allRowCountsMatch && $result['row_count_match'];
    $allDataMatch = $allDataMatch && $result['data_sha256_match'];
    $allSchemasMatch = $allSchemasMatch && $result['schema_sha256_match'];
}

$objectsMatch = $originalObjects === $restoredObjects;
$foreignKeysMatch = array_keys($originalForeignKeys) === array_keys($restoredForeignKeys)
    && array_sum($originalForeignKeys) === 0
    && array_sum($restoredForeignKeys) === 0;
$backupHash = hash_file('sha256', $backupPath);
$backupSize = filesize($backupPath);
$backupText = file_get_contents($backupPath);
$completionMarker = preg_match('/-- Dump completed on ([^\r\n]+)\s*$/', $backupText, $marker) === 1;
$useTargets = [];
if (preg_match_all('/^USE\s+`([^`]+)`\s*;/mi', $backupText, $matches)) {
    $useTargets = array_values(array_unique($matches[1]));
}
$dumpTableCount = preg_match_all('/^CREATE TABLE `[^`]+`/mi', $backupText);
$dumpTriggerCount = preg_match_all('/\bTRIGGER\s+`?[A-Za-z_][A-Za-z0-9_]*`?/i', $backupText);
$dumpRoutineCount = preg_match_all('/\bCREATE\s+DEFINER=.*?\bPROCEDURE\s+`?[A-Za-z_][A-Za-z0-9_]*`?/i', $backupText);
$dumpEventCount = preg_match_all('/\bCREATE\s+DEFINER=.*?\bEVENT\s+`?[A-Za-z_][A-Za-z0-9_]*`?/i', $backupText);

$checks = [
    '38 source/restored tables match' => count($originalTables) === 38 && $tableNamesMatch,
    'all row counts match' => $allRowCountsMatch,
    'all table data fingerprints match' => $allDataMatch,
    'all table definitions, indexes and foreign keys match' => $allSchemasMatch,
    'all stored routine, trigger and event definitions match' => $objectsMatch,
    'foreign key integrity has no orphans and matches' => $foreignKeysMatch,
    'dump completion marker exists' => $completionMarker,
    'backup names only source schema' => $useTargets === ['energy_dss'],
    'dump has complete table, trigger and routine coverage' => $dumpTableCount === 38
        && $dumpTriggerCount === count($originalObjects['triggers'])
        && $dumpRoutineCount === count($originalObjects['routines'])
        && $dumpEventCount === count($originalObjects['events']),
    'backup is nonempty and SHA-256 calculated' => $backupSize > 0 && is_string($backupHash),
];
$failed = array_filter($checks, static fn (bool $passed): bool => !$passed);
$report = [
    'result' => $failed === [] ? 'PASS' : 'FAIL',
    'source_schema' => 'energy_dss',
    'isolated_restore_schema' => $targetSchema,
    'backup' => [
        'path' => $backupPath,
        'bytes' => $backupSize,
        'sha256' => $backupHash,
        'dump_completed_at' => $completionMarker ? $marker[1] : null,
        'use_targets' => $useTargets,
        'dump_object_counts' => [
            'tables' => $dumpTableCount,
            'triggers' => $dumpTriggerCount,
            'routines' => $dumpRoutineCount,
            'events' => $dumpEventCount,
        ],
    ],
    'checks' => array_map(static fn (bool $passed): string => $passed ? 'PASS' : 'FAIL', $checks),
    'source_object_counts' => array_map('count', $originalObjects),
    'source_foreign_key_count' => count($originalForeignKeys),
    'tables' => $tableResults,
    'source_row_counts' => array_map(static fn (array $table): int => $table['rows'], $originalTables),
    'warning' => 'Stored routines were restored as definitions only; none were invoked.',
];
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($failed === [] ? 0 : 1);
