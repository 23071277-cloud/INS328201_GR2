<?php

declare(strict_types=1);

if (($argv[1] ?? '') !== '--approved') {
    fwrite(STDERR, "Refusing to apply migration without the explicit --approved flag.\n");
    exit(2);
}

$backupPath = $argv[2] ?? '';
$expectedBackupHash = 'C96335DC26FB64208D8239FDFDE080A16390FB8CA7C59CFE2043268D9E2B7F0B';
$expectedMigrationHash = 'E3AF8D4D4B268CD38B5C8605D5E0533F9CAF565CD3F56DB032282EFC208BF2E3';
$migrationPath = dirname(__DIR__) . '/database/migrations/20261027_building_alert_scope.sql';

if (!is_file($backupPath) || strtoupper((string) hash_file('sha256', $backupPath)) !== $expectedBackupHash) {
    fwrite(STDERR, "Backup is missing or its SHA-256 does not match the reviewed backup.\n");
    exit(2);
}
if (strtoupper((string) hash_file('sha256', $migrationPath)) !== $expectedMigrationHash) {
    fwrite(STDERR, "Migration file does not match the reviewed SQL.\n");
    exit(2);
}

define('RESTORE_REHEARSAL_LIBRARY_ONLY', true);
require __DIR__ . '/restore_rehearsal_20261013.php';

use App\Core\Database;

$db = Database::connection();
$lockName = 'energy_dss_building_alert_scope_20261027';
$lockAcquired = false;
$changedReadOnly = false;
$originalReadOnly = null;
$report = [
    'target' => 'energy_dss',
    'migration_sha256' => strtoupper((string) hash_file('sha256', $migrationPath)),
    'backup_sha256' => strtoupper((string) hash_file('sha256', $backupPath)),
];

try {
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'energy_dss') {
        throw new RuntimeException('Unexpected target database.');
    }

    $migration = file_get_contents($migrationPath);
    if ($migration === false) {
        throw new RuntimeException('Could not read the reviewed migration.');
    }
    $statement = preg_replace('/^[ \t]*--[^\r\n]*(?:\r?\n|$)/m', '', $migration);
    $statement = trim((string) $statement);
    if (substr_count($statement, ';') !== 1
        || !preg_match('/^ALTER\s+TABLE\s+alerts\b/is', $statement)
        || !str_ends_with($statement, ';')) {
        throw new RuntimeException('Migration is not exactly one reviewed ALTER TABLE statement.');
    }

    $lockAcquired = (int) $db->query('SELECT GET_LOCK(' . $db->quote($lockName) . ', 0)')->fetchColumn() === 1;
    if (!$lockAcquired) {
        throw new RuntimeException('Could not acquire the database deployment lock.');
    }

    $ownId = (int) $db->query('SELECT CONNECTION_ID()')->fetchColumn();
    $otherSessions = array_values(array_filter(
        $db->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC),
        static fn (array $row): bool => (int) $row['Id'] !== $ownId && $row['User'] !== 'system user'
    ));
    if ($otherSessions !== []) {
        throw new RuntimeException('Other database sessions remain; migration was not applied.');
    }

    $originalReadOnly = (int) $db->query('SELECT @@global.read_only')->fetchColumn();
    $db->exec('SET GLOBAL read_only = 1');
    $changedReadOnly = true;
    if ((int) $db->query('SELECT @@global.read_only')->fetchColumn() !== 1) {
        throw new RuntimeException('Could not activate the database write gate.');
    }

    $preflight = $db->query(
        "SELECT
            (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
               AND COLUMN_NAME = 'apartment_id' AND COLUMN_TYPE = 'int(10) unsigned' AND IS_NULLABLE = 'NO') AS apartment_column,
            (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts' AND COLUMN_NAME = 'building_id') AS building_column,
            (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
               AND CONSTRAINT_NAME = 'fk_alert_apartment' AND COLUMN_NAME = 'apartment_id'
               AND REFERENCED_TABLE_NAME = 'apartments' AND REFERENCED_COLUMN_NAME = 'id') AS apartment_fk,
            (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
               AND INDEX_NAME = 'uq_alert_building_dedupe') AS building_index"
    )->fetch(PDO::FETCH_ASSOC);
    if ((int) $preflight['apartment_column'] !== 1
        || (int) $preflight['building_column'] !== 0
        || (int) $preflight['apartment_fk'] !== 1
        || (int) $preflight['building_index'] !== 0) {
        throw new RuntimeException('Database schema no longer matches the final preflight; migration was not applied.');
    }

    $db->exec('SET TRANSACTION READ ONLY');
    $db->beginTransaction();
    try {
        $before = inventory($db, 'energy_dss');
    } finally {
        $db->rollBack();
    }
    $report['before_table_count'] = count($before);
    $report['before_row_counts'] = array_map(static fn (array $table): int => $table['rows'], $before);

    $db->exec($statement);
    $report['alter_executed'] = true;

    $db->exec('SET TRANSACTION READ ONLY');
    $db->beginTransaction();
    try {
        $after = inventory($db, 'energy_dss');
    } finally {
        $db->rollBack();
    }

    $dataPreserved = array_keys($before) === array_keys($after);
    $onlyAlertsSchemaChanged = $dataPreserved;
    $rowCounts = [];
    foreach ($before as $tableName => $beforeTable) {
        $afterTable = $after[$tableName] ?? null;
        $sameData = $afterTable !== null
            && $beforeTable['rows'] === $afterTable['rows']
            && $beforeTable['data_sha256'] === $afterTable['data_sha256'];
        $rowCounts[$tableName] = [
            'before' => $beforeTable['rows'],
            'after' => $afterTable['rows'] ?? null,
            'data_unchanged' => $sameData,
        ];
        $dataPreserved = $dataPreserved && $sameData;
        if ($tableName !== 'alerts'
            && ($afterTable === null || $beforeTable['schema_sha256'] !== $afterTable['schema_sha256'])) {
            $onlyAlertsSchemaChanged = false;
        }
    }

    $columns = $db->query(
        "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
           AND COLUMN_NAME IN ('apartment_id', 'building_id')
         ORDER BY COLUMN_NAME"
    )->fetchAll(PDO::FETCH_ASSOC);
    $buildingForeignKey = (int) $db->query(
        "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
           AND CONSTRAINT_NAME = 'fk_alert_building' AND COLUMN_NAME = 'building_id'
           AND REFERENCED_TABLE_NAME = 'buildings' AND REFERENCED_COLUMN_NAME = 'id'"
    )->fetchColumn();
    $scopeCheck = (int) $db->query(
        "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
           AND CONSTRAINT_NAME = 'chk_alert_scope_target' AND CONSTRAINT_TYPE = 'CHECK'"
    )->fetchColumn();
    $buildingUnique = $db->query(
        "SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_ordered,
                MIN(NON_UNIQUE) AS non_unique
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
           AND INDEX_NAME = 'uq_alert_building_dedupe'"
    )->fetch(PDO::FETCH_ASSOC);
    $legacyUnique = $db->query(
        "SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_ordered,
                MIN(NON_UNIQUE) AS non_unique
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
           AND INDEX_NAME = 'uq_alert_dedupe'"
    )->fetch(PDO::FETCH_ASSOC);
    $alertDdl = $db->query('SHOW CREATE TABLE alerts')->fetch(PDO::FETCH_NUM)[1];
    $buildingIndex = (int) $db->query(
        "SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
           AND INDEX_NAME = 'idx_alert_building' AND COLUMN_NAME = 'building_id'"
    )->fetchColumn();

    $buildingUniqueValid = $buildingUnique['columns_ordered'] === 'alert_rule_id,building_id,billing_period_id'
        && (int) $buildingUnique['non_unique'] === 0;
    $legacyUniqueValid = $legacyUnique['columns_ordered'] === 'alert_rule_id,apartment_id,dedupe_meter_id,billing_period_id'
        && (int) $legacyUnique['non_unique'] === 0;
    $report['schema_verification'] = [
        'columns' => $columns,
        'building_foreign_key_count' => $buildingForeignKey,
        'scope_check_count' => $scopeCheck,
        'scope_check_in_ddl' => str_contains($alertDdl, 'chk_alert_scope_target'),
        'building_index_count' => $buildingIndex,
        'building_unique_index' => $buildingUnique,
        'building_unique_index_valid' => $buildingUniqueValid,
        'legacy_unique_index' => $legacyUnique,
        'legacy_unique_index_valid' => $legacyUniqueValid,
        'check_constraint_checks' => (int) $db->query('SELECT @@check_constraint_checks')->fetchColumn(),
    ];
    $report['data_preserved'] = $dataPreserved;
    $report['only_alerts_schema_changed'] = $onlyAlertsSchemaChanged;
    $report['post_row_counts'] = $rowCounts;
    $report['result'] = $dataPreserved
        && $onlyAlertsSchemaChanged
        && count($columns) === 2
        && $buildingForeignKey === 1
        && $scopeCheck === 1
        && $buildingIndex === 1
        && $buildingUniqueValid
        && $legacyUniqueValid
        && str_contains($alertDdl, 'chk_alert_scope_target')
        && (int) $db->query('SELECT @@check_constraint_checks')->fetchColumn() === 1
            ? 'PASS'
            : 'FAIL';
} finally {
    if ($changedReadOnly && $originalReadOnly !== null) {
        $db->exec('SET GLOBAL read_only = ' . (int) $originalReadOnly);
    }
    if ($lockAcquired) {
        $db->query('SELECT RELEASE_LOCK(' . $db->quote($lockName) . ')')->fetchColumn();
    }
}

$report['global_read_only_after'] = (int) $db->query('SELECT @@global.read_only')->fetchColumn();
if ($report['global_read_only_after'] !== $originalReadOnly) {
    $report['result'] = 'FAIL';
    throw new RuntimeException('Global read_only was not restored to its original state.');
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
if (($report['result'] ?? '') !== 'PASS') {
    exit(1);
}
