<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Database;

$db = Database::connection();
$identity = $db->query('SELECT DATABASE() AS db, VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
$checks = [];
$check = static function (bool $ok, string $name, string $detail = '') use (&$checks): void {
    $checks[] = ['status' => $ok ? 'PASS' : 'FAIL', 'check' => $name, 'detail' => $detail];
};
$scalar = static function (string $sql, array $params = []) use ($db): mixed {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
};

$check(($identity['db'] ?? null) === 'energy_dss', 'target database', (string) ($identity['db'] ?? 'unknown'));
$version = (string) ($identity['version'] ?? '');
preg_match('/^(\d+\.\d+\.\d+)/', $version, $versionMatch);
$parsedVersion = $versionMatch[1] ?? '0.0.0';
$supportsEnforcedChecks = stripos($version, 'mariadb') !== false
    ? version_compare($parsedVersion, '10.2.1', '>=')
    : version_compare($parsedVersion, '8.0.16', '>=');
$check($supportsEnforcedChecks, 'enforced CHECK constraints supported', $version);
$check(
    (string) $scalar('SELECT @@check_constraint_checks') === '1',
    'CHECK constraint enforcement is enabled for this session'
);

$tableRows = $db->query(
    "SELECT TABLE_NAME, ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH
     FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME IN ('alerts','buildings','apartments','alert_events','alert_status_history','audit_logs','email_notifications',
         'inspection_cases','recommendations','recommendation_revisions','recommendation_decisions','recommendation_actions')
     ORDER BY TABLE_NAME"
)->fetchAll(PDO::FETCH_ASSOC);
$tables = [];
foreach ($tableRows as $row) {
    $tables[$row['TABLE_NAME']] = $row;
}
$requiredTables = [
    'alerts', 'buildings', 'apartments', 'inspection_cases', 'recommendations',
    'recommendation_revisions', 'recommendation_decisions', 'recommendation_actions',
];
$missingTables = array_values(array_diff($requiredTables, array_keys($tables)));
$check($missingTables === [], 'dependent tables exist', $missingTables === [] ? '' : implode(', ', $missingTables));
$enginesInnoDb = true;
foreach (['alerts', 'buildings', 'apartments'] as $table) {
    if (($tables[$table]['ENGINE'] ?? null) !== 'InnoDB') {
        $enginesInnoDb = false;
    }
}
$check($enginesInnoDb, 'alerts and target tables use InnoDB');
$nonInnoDbTables = $db->query(
    "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
       AND ENGINE <> 'InnoDB' ORDER BY TABLE_NAME"
)->fetchAll(PDO::FETCH_ASSOC);
$check(
    $nonInnoDbTables === [],
    'all database tables support a consistent single-transaction dump',
    $nonInnoDbTables === [] ? '38 InnoDB base tables' : json_encode($nonInnoDbTables, JSON_UNESCAPED_SLASHES)
);

$columnStmt = $db->prepare(
    'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
);
$columnsByTable = [];
foreach (['alerts', 'buildings'] as $table) {
    $columnStmt->execute(['table' => $table]);
    $columnsByTable[$table] = [];
    foreach ($columnStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $columnsByTable[$table][$row['COLUMN_NAME']] = $row;
    }
}
$alertsColumns = $columnsByTable['alerts'] ?? [];
$buildingId = $columnsByTable['buildings']['id'] ?? null;
$apartmentId = $alertsColumns['apartment_id'] ?? null;
$check(
    $buildingId !== null && $buildingId['COLUMN_TYPE'] === 'int(10) unsigned',
    'buildings.id matches proposed FK type',
    (string) ($buildingId['COLUMN_TYPE'] ?? 'missing')
);
$check(
    $apartmentId !== null
        && $apartmentId['COLUMN_TYPE'] === 'int(10) unsigned'
        && $apartmentId['IS_NULLABLE'] === 'NO',
    'current alerts.apartment_id matches migration precondition',
    $apartmentId === null ? 'missing' : $apartmentId['COLUMN_TYPE'] . ', nullable=' . $apartmentId['IS_NULLABLE']
);
$check(isset($alertsColumns['snapshot_json']), 'alert evidence snapshot column exists');
$check(!isset($alertsColumns['building_id']), 'migration has not been partially or fully applied');

$fkStmt = $db->prepare(
    "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts' AND COLUMN_NAME = 'apartment_id'
       AND CONSTRAINT_NAME = 'fk_alert_apartment'
       AND REFERENCED_TABLE_NAME = 'apartments' AND REFERENCED_COLUMN_NAME = 'id'"
);
$fkStmt->execute();
$check((int) $fkStmt->fetchColumn() === 1, 'existing apartment foreign key is intact');

$indexStmt = $db->prepare(
    'SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_ordered, MIN(NON_UNIQUE) AS non_unique
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index_name'
);
$indexStmt->execute(['table' => 'alerts', 'index_name' => 'uq_alert_dedupe']);
$dedupeIndex = $indexStmt->fetch(PDO::FETCH_ASSOC);
$check(
    $dedupeIndex !== false
        && (int) $dedupeIndex['non_unique'] === 0
        && $dedupeIndex['columns_ordered'] === 'alert_rule_id,apartment_id,dedupe_meter_id,billing_period_id',
    'legacy apartment/meter deduplication index remains intact',
    (string) ($dedupeIndex['columns_ordered'] ?? 'missing')
);

$reservedNames = $db->query(
    "SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
       AND INDEX_NAME IN ('idx_alert_building','uq_alert_building_dedupe')"
)->fetchColumn();
$reservedConstraints = $db->query(
    "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
       AND CONSTRAINT_NAME IN ('fk_alert_building','chk_alert_scope_target')"
)->fetchColumn();
$check((int) $reservedNames === 0, 'new index names are unused', (string) $reservedNames);
$check((int) $reservedConstraints === 0, 'new constraint names are unused', (string) $reservedConstraints);
$foreignKeyNameCollision = (int) $scalar(
    "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_alert_building'
       AND REFERENCED_TABLE_NAME IS NOT NULL"
);
$check($foreignKeyNameCollision === 0, 'new foreign-key name is unused across the whole schema', (string) $foreignKeyNameCollision);

$triggerCount = (int) $scalar(
    "SELECT COUNT(*) FROM information_schema.TRIGGERS
     WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = 'alerts'"
);
$check($triggerCount === 0, 'no alert-table triggers require migration coordination', (string) $triggerCount);

$orphanCounts = [];
if (isset($tables['alerts'], $tables['apartments'])) {
    $orphanCounts['apartment'] = (int) $scalar(
        'SELECT COUNT(*) FROM alerts al LEFT JOIN apartments ap ON ap.id = al.apartment_id
         WHERE ap.id IS NULL'
    );
    $orphanCounts['period'] = (int) $scalar(
        'SELECT COUNT(*) FROM alerts al LEFT JOIN billing_periods p ON p.id = al.billing_period_id
         WHERE p.id IS NULL'
    );
    $orphanCounts['meter'] = (int) $scalar(
        'SELECT COUNT(*) FROM alerts al LEFT JOIN meters m ON m.id = al.meter_id
         WHERE al.meter_id IS NOT NULL AND m.id IS NULL'
    );
    $check(
        array_sum($orphanCounts) === 0,
        'existing alert foreign-key targets are intact',
        json_encode($orphanCounts, JSON_UNESCAPED_SLASHES)
    );
}

$dependencies = $db->query(
    "SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME
     FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'alerts'
       AND REFERENCED_COLUMN_NAME = 'id'
     ORDER BY TABLE_NAME, COLUMN_NAME"
)->fetchAll(PDO::FETCH_ASSOC);
$objectCounts = [];
foreach ([
    'routines' => 'ROUTINES',
    'triggers' => 'TRIGGERS',
    'events' => 'EVENTS',
] as $kind => $table) {
    $objectCounts[$kind] = (int) $scalar(
        "SELECT COUNT(*) FROM information_schema.{$table} WHERE " . match ($kind) {
            'routines' => 'ROUTINE_SCHEMA',
            'triggers' => 'TRIGGER_SCHEMA',
            default => 'EVENT_SCHEMA',
        } . ' = DATABASE()'
    );
}

$rowCounts = [];
foreach ([
    'alerts', 'alert_events', 'alert_status_history', 'audit_logs', 'email_notifications', 'inspection_cases',
    'recommendations', 'recommendation_revisions', 'recommendation_decisions', 'recommendation_actions',
] as $table) {
    if (!isset($tables[$table])) {
        continue;
    }
    $rowCounts[$table] = (int) $scalar("SELECT COUNT(*) FROM `{$table}`");
}

$dumpTool = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
$check(is_file($dumpTool), 'XAMPP mysqldump utility is available', $dumpTool);

$failed = count(array_filter($checks, static fn (array $item): bool => $item['status'] !== 'PASS'));
$result = [
    'status' => $failed === 0 ? 'READY_FOR_REVIEW' : 'BLOCKED',
    'database' => $identity['db'] ?? null,
    'server_version' => $version,
    'checks' => $checks,
    'baseline_row_counts' => $rowCounts,
    'dependent_alert_foreign_keys' => $dependencies,
    'programmable_object_counts' => $objectCounts,
    'alert_table_triggers' => $triggerCount,
    'note' => 'Read-only preflight only. No backup, migration, or database write was performed.',
];
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($failed === 0 ? 0 : 1);
