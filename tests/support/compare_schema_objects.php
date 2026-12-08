<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/bootstrap.php';

use App\Core\Config;

$source = $argv[1] ?? '';
$restore = $argv[2] ?? '';
if (!preg_match('/^[a-z0-9_]+$/', $source) || !preg_match('/^[a-z0-9_]+$/', $restore)) {
    fwrite(STDERR, "Pass valid source and isolated restore database names.\n");
    exit(2);
}
$config = Config::get('database');
$connect = static function (string $database) use ($config): PDO {
    $dsn = sprintf(
        '%s:host=%s;port=%s;dbname=%s;charset=%s',
        $config['driver'],
        $config['host'],
        $config['port'],
        $database,
        $config['charset']
    );

    return new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
};
$querySets = [
    'triggers' => "SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING, EVENT_OBJECT_TABLE,
                          ACTION_STATEMENT, DEFINER
                   FROM information_schema.TRIGGERS
                   WHERE TRIGGER_SCHEMA = :schema ORDER BY TRIGGER_NAME",
    'routines' => "SELECT ROUTINE_NAME, ROUTINE_TYPE, ROUTINE_DEFINITION, DEFINER,
                          SQL_DATA_ACCESS, IS_DETERMINISTIC, SECURITY_TYPE
                   FROM information_schema.ROUTINES
                   WHERE ROUTINE_SCHEMA = :schema ORDER BY ROUTINE_NAME",
    'events' => "SELECT EVENT_NAME, DEFINER, TIME_ZONE, EVENT_DEFINITION, STATUS, ON_COMPLETION
                 FROM information_schema.EVENTS
                 WHERE EVENT_SCHEMA = :schema ORDER BY EVENT_NAME",
];
$sourceDb = $connect($source);
$restoreDb = $connect($restore);
$report = ['source' => $source, 'restore' => $restore, 'objects' => []];
$allMatch = true;
foreach ($querySets as $type => $sql) {
    $read = static function (PDO $db, string $schema) use ($sql): array {
        $stmt = $db->prepare($sql);
        $stmt->execute(['schema' => $schema]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            foreach ($row as &$value) {
                if (is_string($value)) {
                    $value = str_replace(["\r\n", "\r"], "\n", $value);
                }
            }
            unset($value);
        }
        unset($row);

        return $rows;
    };
    $sourceRows = $read($sourceDb, $source);
    $restoreRows = $read($restoreDb, $restore);
    $same = $sourceRows === $restoreRows;
    $allMatch = $allMatch && $same;
    $report['objects'][$type] = [
        'source_count' => count($sourceRows),
        'restore_count' => count($restoreRows),
        'definitions_match' => $same,
    ];
    if (!$same) {
        $sourceByName = [];
        $restoreByName = [];
        foreach ($sourceRows as $row) {
            $sourceByName[(string) reset($row)] = $row;
        }
        foreach ($restoreRows as $row) {
            $restoreByName[(string) reset($row)] = $row;
        }
        $report['objects'][$type]['differences'] = [];
        foreach (array_unique(array_merge(array_keys($sourceByName), array_keys($restoreByName))) as $name) {
            if (($sourceByName[$name] ?? null) !== ($restoreByName[$name] ?? null)) {
                $report['objects'][$type]['differences'][$name] = [
                    'source' => $sourceByName[$name] ?? null,
                    'restore' => $restoreByName[$name] ?? null,
                ];
            }
        }
    }
}
$report['all_definitions_match'] = $allMatch;
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($allMatch ? 0 : 1);
