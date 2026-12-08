<?php

declare(strict_types=1);

if (($argv[1] ?? '') !== '--approved') {
    fwrite(STDERR, "Refusing to apply the DSS queue migration without --approved.\n");
    exit(2);
}

$backupPath = $argv[2] ?? '';
$reportPath = $argv[3] ?? '';
$expectedBackupHash = '83CF4EE74CFC1896DA7C7B5B083091FBB12B019E235EA4CB696D1026A7621FE6';
$migrationPath = dirname(__DIR__) . '/database/migrations/20261028_dss_automation_jobs.sql';
$expectedMigrationHash = 'E8FDBD589E7FF671BA224AFD16C001DF2C00C9EF2770AF040A87AD95710A1554';

if (!is_file($backupPath) || strtoupper((string) hash_file('sha256', $backupPath)) !== $expectedBackupHash) {
    fwrite(STDERR, "The new production backup is missing or its SHA-256 does not match.\n");
    exit(2);
}
if (strtoupper((string) hash_file('sha256', $migrationPath)) !== $expectedMigrationHash) {
    fwrite(STDERR, "The DSS queue migration differs from the verified SQL.\n");
    exit(2);
}
if ($reportPath === '' || !is_dir(dirname($reportPath)) || file_exists($reportPath)) {
    fwrite(STDERR, "Provide a new report path in an existing directory.\n");
    exit(2);
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;

$db = Database::connection();
$lockName = 'energy_dss_dss_automation_jobs_20261027';
$lockAcquired = false;
$originalReadOnly = null;
$readOnlyChanged = false;
$report = [
    'target_database' => null,
    'backup_sha256' => strtoupper((string) hash_file('sha256', $backupPath)),
    'migration_sha256' => strtoupper((string) hash_file('sha256', $migrationPath)),
    'preflight' => [],
    'before_table_count' => null,
    'after_table_count' => null,
    'existing_data_and_schema_unchanged' => false,
    'queue_schema_verified' => false,
    'migration_executed' => false,
];

$scalar = static function (string $sql) use ($db): mixed {
    return $db->query($sql)->fetchColumn();
};
$inventory = static function () use ($db): array {
    $names = $db->query(
        "SELECT TABLE_NAME FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
    )->fetchAll(\PDO::FETCH_COLUMN);
    $snapshot = [];
    foreach ($names as $name) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $name)) {
            throw new \RuntimeException('Unexpected table identifier in target schema.');
        }
        $rows = $db->query('SELECT * FROM `' . $name . '` ORDER BY 1')->fetchAll(\PDO::FETCH_ASSOC);
        $create = $db->query('SHOW CREATE TABLE `' . $name . '`')->fetch(\PDO::FETCH_NUM);
        $snapshot[$name] = [
            'rows' => count($rows),
            'data_sha256' => hash('sha256', serialize($rows)),
            'schema_sha256' => hash('sha256', (string) ($create[1] ?? '')),
        ];
    }

    return $snapshot;
};
$indexColumns = static function (string $indexName) use ($db): ?array {
    $stmt = $db->prepare(
        'SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS column_names,
                MIN(NON_UNIQUE) AS non_unique
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'dss_automation_jobs\' AND INDEX_NAME = :index_name'
    );
    $stmt->execute(['index_name' => $indexName]);
    $row = $stmt->fetch(\PDO::FETCH_ASSOC);

    return $row === false || $row['column_names'] === null
        ? null
        : ['columns' => explode(',', $row['column_names']), 'non_unique' => (int) $row['non_unique']];
};

try {
    $report['target_database'] = (string) $scalar('SELECT DATABASE()');
    if ($report['target_database'] !== 'energy_dss') {
        throw new \RuntimeException('Connected database is not energy_dss.');
    }
    if (config('dss_automation.enabled', false) !== false) {
        throw new \RuntimeException('DSS automation feature gate is not explicitly disabled.');
    }
    if (strtoupper((string) hash_file('sha256', $backupPath)) !== $expectedBackupHash
        || strtoupper((string) hash_file('sha256', $migrationPath)) !== $expectedMigrationHash) {
        throw new \RuntimeException('Backup or migration checksum changed after preflight.');
    }

    $migration = file_get_contents($migrationPath);
    if ($migration === false) {
        throw new \RuntimeException('Could not read the approved queue migration.');
    }
    $statement = trim((string) preg_replace('/^[ \t]*--[^\r\n]*(?:\r?\n|$)/m', '', $migration));
    if (substr_count($statement, ';') !== 1
        || !preg_match('/^CREATE\s+TABLE\s+dss_automation_jobs\s*\(/i', $statement)
        || !str_ends_with($statement, ';')) {
        throw new \RuntimeException('Migration is not exactly one CREATE TABLE for dss_automation_jobs.');
    }

    $lockAcquired = (int) $scalar('SELECT GET_LOCK(' . $db->quote($lockName) . ', 0)') === 1;
    if (!$lockAcquired) {
        throw new \RuntimeException('Could not acquire the database deployment lock.');
    }

    $ownId = (int) $scalar('SELECT CONNECTION_ID()');
    $otherSessions = array_values(array_filter(
        $db->query('SHOW FULL PROCESSLIST')->fetchAll(\PDO::FETCH_ASSOC),
        static fn (array $row): bool => (int) $row['Id'] !== $ownId && $row['User'] !== 'system user'
    ));
    if ($otherSessions !== []) {
        throw new \RuntimeException('Other database sessions remain; queue migration was not applied.');
    }
    $report['preflight']['no_other_database_sessions'] = true;

    $originalReadOnly = (int) $scalar('SELECT @@global.read_only');
    $db->exec('SET GLOBAL read_only = 1');
    $readOnlyChanged = true;
    if ((int) $scalar('SELECT @@global.read_only') !== 1) {
        throw new \RuntimeException('Could not activate the temporary database write gate.');
    }
    $report['preflight']['temporary_read_only_gate'] = true;

    $requiredTables = $db->query(
        "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('billing_periods', 'users')"
    )->fetchAll(\PDO::FETCH_KEY_PAIR);
    if (($requiredTables['billing_periods'] ?? null) !== 'InnoDB'
        || ($requiredTables['users'] ?? null) !== 'InnoDB') {
        throw new \RuntimeException('Queue foreign-key target tables must both use InnoDB.');
    }
    $report['preflight']['foreign_key_target_engines'] = $requiredTables;

    foreach (['billing_periods', 'users'] as $table) {
        $stmt = $db->prepare(
            'SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = \'id\''
        );
        $stmt->execute(['table' => $table]);
        $column = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($column === false || $column['COLUMN_TYPE'] !== 'int(10) unsigned' || $column['IS_NULLABLE'] !== 'NO') {
            throw new \RuntimeException("Foreign-key target {$table}.id is incompatible.");
        }
    }
    $report['preflight']['foreign_key_target_types'] = true;

    if ((int) $scalar(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dss_automation_jobs'"
    ) !== 0) {
        throw new \RuntimeException('Queue table already exists; refusing to re-run migration.');
    }
    if ((int) $scalar(
        "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND CONSTRAINT_NAME IN ('fk_dss_automation_period', 'fk_dss_automation_requester')"
    ) !== 0) {
        throw new \RuntimeException('Queue foreign-key constraint name collision.');
    }
    if ((int) $scalar(
        "SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND INDEX_NAME IN ('uq_dss_automation_period_event', 'idx_dss_automation_due', 'idx_dss_automation_lease')"
    ) !== 0) {
        throw new \RuntimeException('Queue index name collision.');
    }
    $report['preflight']['queue_names_available'] = true;

    $before = $inventory();
    $report['before_table_count'] = count($before);
    $report['before_row_counts'] = array_map(static fn (array $row): int => $row['rows'], $before);

    $db->exec($statement);
    $report['migration_executed'] = true;

    $after = $inventory();
    $report['after_table_count'] = count($after);
    $expectedTableNames = array_keys($before);
    $expectedTableNames[] = 'dss_automation_jobs';
    $actualTableNames = array_keys($after);
    sort($expectedTableNames, SORT_STRING);
    sort($actualTableNames, SORT_STRING);
    $existingUnchanged = $actualTableNames === $expectedTableNames;
    foreach ($before as $name => $table) {
        $next = $after[$name] ?? null;
        if ($next === null || $next !== $table) {
            $existingUnchanged = false;
        }
    }
    $report['existing_data_and_schema_unchanged'] = $existingUnchanged;
    if (!$existingUnchanged) {
        throw new \RuntimeException('Existing table data or schema changed during queue migration.');
    }

    $queueDdl = (string) $db->query('SHOW CREATE TABLE dss_automation_jobs')->fetch(\PDO::FETCH_NUM)[1];
    $foreignKeys = $db->query(
        "SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
                r.DELETE_RULE
         FROM information_schema.KEY_COLUMN_USAGE k
         JOIN information_schema.REFERENTIAL_CONSTRAINTS r
           ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
         WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'dss_automation_jobs'
           AND k.REFERENCED_TABLE_NAME IS NOT NULL
         ORDER BY k.CONSTRAINT_NAME"
    )->fetchAll(\PDO::FETCH_ASSOC);
    $expectedForeignKeys = [
        [
            'CONSTRAINT_NAME' => 'fk_dss_automation_period',
            'COLUMN_NAME' => 'billing_period_id',
            'REFERENCED_TABLE_NAME' => 'billing_periods',
            'REFERENCED_COLUMN_NAME' => 'id',
            'DELETE_RULE' => 'RESTRICT',
        ],
        [
            'CONSTRAINT_NAME' => 'fk_dss_automation_requester',
            'COLUMN_NAME' => 'requested_by',
            'REFERENCED_TABLE_NAME' => 'users',
            'REFERENCED_COLUMN_NAME' => 'id',
            'DELETE_RULE' => 'SET NULL',
        ],
    ];
    if ($foreignKeys !== $expectedForeignKeys) {
        throw new \RuntimeException('Queue foreign-key definitions or delete rules do not match the migration.');
    }

    $indexes = [
        'uq_dss_automation_period_event' => $indexColumns('uq_dss_automation_period_event'),
        'idx_dss_automation_due' => $indexColumns('idx_dss_automation_due'),
        'idx_dss_automation_lease' => $indexColumns('idx_dss_automation_lease'),
    ];
    if ($indexes['uq_dss_automation_period_event'] !== [
        'columns' => ['billing_period_id', 'event_key'], 'non_unique' => 0,
    ] || $indexes['idx_dss_automation_due'] !== [
        'columns' => ['status', 'available_at', 'id'], 'non_unique' => 1,
    ] || $indexes['idx_dss_automation_lease'] !== [
        'columns' => ['status', 'locked_at'], 'non_unique' => 1,
    ]) {
        throw new \RuntimeException('Queue indexes do not match the reviewed migration.');
    }
    if (!str_contains($queueDdl, 'ENGINE=InnoDB')
        || (int) $scalar('SELECT COUNT(*) FROM dss_automation_jobs') !== 0
        || (int) $scalar(
            "SELECT COUNT(*) FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'dss_automation_jobs'"
        ) !== 0) {
        throw new \RuntimeException('Queue table engine, initial row count, or trigger state is unexpected.');
    }

    $report['queue_foreign_keys'] = $foreignKeys;
    $report['queue_indexes'] = $indexes;
    $report['queue_create_sql'] = $queueDdl;
    $report['queue_rows_after_migration'] = 0;
    $report['queue_schema_verified'] = true;
    $report['status'] = 'PASS';
} catch (\Throwable $e) {
    $report['status'] = 'FAIL';
    $report['error'] = $e->getMessage();
} finally {
    if ($readOnlyChanged && $originalReadOnly !== null) {
        try {
            $db->exec('SET GLOBAL read_only = ' . ($originalReadOnly === 1 ? '1' : '0'));
            $report['read_only_restored'] = (int) $db->query('SELECT @@global.read_only')->fetchColumn() === $originalReadOnly;
        } catch (\Throwable $e) {
            $report['read_only_restore_error'] = $e->getMessage();
            $report['status'] = 'FAIL';
        }
    }
    if ($lockAcquired) {
        try {
            $db->query('SELECT RELEASE_LOCK(' . $db->quote($lockName) . ')')->fetchColumn();
        } catch (\Throwable $e) {
            $report['lock_release_error'] = $e->getMessage();
            $report['status'] = 'FAIL';
        }
    }
    if ($reportPath !== '') {
        file_put_contents(
            $reportPath,
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
    }
}

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit(($report['status'] ?? '') === 'PASS' ? 0 : 1);
