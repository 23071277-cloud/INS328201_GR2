<?php

declare(strict_types=1);

$testDatabase = $argv[1] ?? '';
if (!preg_match('/^energy_dss_dssq_it_[a-z0-9_]+$/', $testDatabase)) {
    fwrite(STDERR, "Pass the explicitly isolated energy_dss_dssq_it_* database name.\n");
    exit(2);
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\ValidationException;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DssAutomationQueueRepository;
use App\Services\AlertEvaluationService;
use App\Services\BuildingAnomalyEvaluationService;
use App\Services\DashboardService;
use App\Services\DssAutomationService;
use App\Services\MeterReadingService;
use App\Services\ReadingApprovalService;

$db = Database::connection();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $testDatabase) {
    fwrite(STDERR, "Database connection does not match the explicitly isolated test schema.\n");
    exit(2);
}
if ((int) $db->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dss_automation_jobs'"
)->fetchColumn() !== 1) {
    fwrite(STDERR, "The DSS queue migration is not installed in the isolated test database.\n");
    exit(2);
}

$queue = new DssAutomationQueueRepository();
$checks = 0;
$failures = 0;
$check = static function (bool $ok, string $label, string $detail = '') use (&$checks, &$failures): void {
    ++$checks;
    if (!$ok) {
        ++$failures;
    }
    echo ($ok ? 'PASS' : 'FAIL') . " {$label}" . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
};
$scalar = static function (string $sql, array $params = []) use ($db): mixed {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
};
$rowsHash = static function (string $sql, array $params = []) use ($db): string {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return hash('sha256', serialize($stmt->fetchAll(PDO::FETCH_ASSOC)));
};
$actAs = static function (int $id, string $role): void {
    $_SESSION = [
        'user_id' => $id,
        'username' => 'queue-test-' . $role,
        'full_name' => 'DSS queue test',
        'user_role' => $role,
    ];
};
$makePeriod = static function (string $periodCode, string $start, string $end) use ($db): int {
    $stmt = $db->prepare(
        "INSERT INTO billing_periods (period_code, start_date, end_date, status, created_by)
         VALUES (:code, :start, :end, 'mo', 1)"
    );
    $stmt->execute(['code' => $periodCode, 'start' => $start, 'end' => $end]);
    $periodId = (int) $db->lastInsertId();
    $columns = $db->query('SHOW COLUMNS FROM meter_readings')->fetchAll(PDO::FETCH_COLUMN);
    $insertColumns = array_values(array_filter($columns, static fn (string $column): bool => $column !== 'id'));
    $selectExpressions = array_map(
        static fn (string $column): string => $column === 'billing_period_id'
            ? ':target_period'
            : 'source_reading.`' . $column . '`',
        $insertColumns
    );
    $sql = 'INSERT INTO meter_readings (`' . implode('`, `', $insertColumns) . '`) SELECT '
        . implode(', ', $selectExpressions)
        . ' FROM meter_readings source_reading WHERE source_reading.billing_period_id = :source_period';
    $copy = $db->prepare($sql);
    $copy->execute(['target_period' => $periodId, 'source_period' => 32]);
    if ($copy->rowCount() < 1) {
        throw new RuntimeException('Could not create eligible reading fixtures from period 32.');
    }

    return $periodId;
};
$makeDrafts = static function (int $periodId, int $count) use ($db): array {
    $stmt = $db->prepare(
        "SELECT id FROM meter_readings WHERE billing_period_id = :period ORDER BY id LIMIT " . max(1, $count)
    );
    $stmt->execute(['period' => $periodId]);
    $ids = array_map('intval', array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'id'));
    if (count($ids) !== $count) {
        throw new RuntimeException("Expected {$count} copied meter readings for fixture period {$periodId}.");
    }
    $update = $db->prepare(
        "UPDATE meter_readings
         SET status = 'nhap', confirmed_by = NULL, confirmed_at = NULL, updated_at = NOW()
         WHERE id = :id AND billing_period_id = :period"
    );
    foreach ($ids as $id) {
        $update->execute(['id' => $id, 'period' => $periodId]);
    }

    return $ids;
};
$versionTokens = static function (array $readingIds) use ($db): array {
    $tokens = [];
    $stmt = $db->prepare('SELECT * FROM meter_readings WHERE id = :id');
    foreach ($readingIds as $readingId) {
        $stmt->execute(['id' => $readingId]);
        $reading = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$reading) {
            throw new RuntimeException("Missing fixture reading {$readingId}.");
        }
        $tokens[$readingId] = MeterReadingService::versionToken($reading);
    }

    return $tokens;
};
$clearQueue = static function () use ($db): void {
    $db->exec("UPDATE dss_automation_jobs SET status = 'completed', locked_at = NULL, last_error = NULL");
};
$procWorker = static function (string $mode, int $periodId, float $startAt = 0.0) use ($testDatabase): array {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' '
        . escapeshellarg($testDatabase) . ' ' . escapeshellarg($mode) . ' '
        . escapeshellarg((string) $periodId) . ' ' . escapeshellarg((string) $startAt);
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not launch an isolated queue worker process.');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    return ['stdout' => trim((string) $stdout), 'stderr' => trim((string) $stderr), 'exit' => $exitCode];
};
$snapshotPeriod = static function (int $periodId) use ($db, $rowsHash): array {
    $hashes = [];
    foreach ([
        'billing_periods' => 'SELECT * FROM billing_periods WHERE id = :id ORDER BY id',
        'meter_readings' => 'SELECT * FROM meter_readings WHERE billing_period_id = :id ORDER BY id',
        'billing_period_meter_memberships' => 'SELECT * FROM billing_period_meter_memberships WHERE billing_period_id = :id ORDER BY meter_id',
        'apartment_charges' => 'SELECT * FROM apartment_charges WHERE billing_period_id = :id ORDER BY id',
        'alerts' => 'SELECT * FROM alerts WHERE billing_period_id = :id ORDER BY id',
        'recommendations' => 'SELECT r.* FROM recommendations r JOIN alerts a ON a.id = r.alert_id WHERE a.billing_period_id = :id ORDER BY r.id',
        'period_reading_audit' => "SELECT l.* FROM audit_logs l JOIN meter_readings r
            ON l.entity_type = 'meter_reading'
             AND l.entity_id = CAST(r.id AS CHAR) COLLATE utf8mb4_general_ci
            WHERE r.billing_period_id = :id ORDER BY l.id",
    ] as $table => $sql) {
        $hashes[$table] = $rowsHash($sql, ['id' => $periodId]);
    }

    return $hashes;
};

if (($argv[2] ?? '') !== '') {
    Config::set('dss_automation.enabled', true);
    if (($argv[2] ?? '') === '--enqueue-worker') {
        echo json_encode(['job_id' => $queue->enqueue((int) $argv[3], 1, 'approval')], JSON_THROW_ON_ERROR);
        exit(0);
    }
    if (($argv[2] ?? '') === '--claim-worker' || ($argv[2] ?? '') === '--crash-worker') {
        $startAt = (float) ($argv[4] ?? 0);
        while ($startAt > 0 && microtime(true) < $startAt) {
            usleep(10000);
        }
        $job = $queue->claimNext();
        echo json_encode(['job_id' => $job === null ? null : (int) $job['id']], JSON_THROW_ON_ERROR);
        if (($argv[2] ?? '') === '--crash-worker' && $job !== null) {
            exit(77);
        }
        exit(0);
    }

    fwrite(STDERR, "Unknown isolated queue worker mode.\n");
    exit(2);
}

if (DssAutomationService::enabled()) {
    fwrite(STDERR, "Automation must be disabled by default; this test enables it only in process memory.\n");
    exit(2);
}
$check(!DssAutomationService::enabled(), 'Automation gate is disabled before test-local override');
Config::set('dss_automation.enabled', true);
$check(DssAutomationService::enabled(), 'Automation is enabled only in this isolated test process');

$periodSnapshots = [
    1 => $snapshotPeriod(1),
    31 => $snapshotPeriod(31),
];
$existingBusinessCounts = [];
foreach (['alerts', 'recommendations', 'recommendation_decisions', 'recommendation_actions', 'apartment_charges', 'payment_transactions', 'email_notifications'] as $table) {
    $existingBusinessCounts[$table] = (int) $scalar('SELECT COUNT(*) FROM `' . $table . '`');
}

$actAs(1, 'bql');
$check(can('meter_readings.approve') && can('alerts.evaluate') && can('recommendations.generate'), 'BQL has approval and DSS evaluation permissions');
$rolePermissions = [];
foreach (['ke_toan' => 3, 'ky_thuat' => 2] as $role => $userId) {
    $actAs($userId, $role);
    $rolePermissions[$role] = !can('meter_readings.approve') && !can('alerts.evaluate');
}
$actAs(1, 'bql');
$check(
    $rolePermissions['ke_toan'] && $rolePermissions['ky_thuat'],
    'Accounting and Technician do not receive BQL approval or DSS write permissions'
);

$basePeriod = (new BillingPeriodRepository())->find(32);
$check(($basePeriod['status'] ?? '') === 'mo', 'Only the open test period is used as the reading fixture source');

$singlePeriod = $makePeriod('07/2026', '2026-07-01', '2026-07-31');
$singleIds = $makeDrafts($singlePeriod, 1);
$singleReading = $singleIds[0];
$beforeApprovalAudit = (int) $scalar(
    "SELECT COUNT(*) FROM audit_logs WHERE action = 'APPROVE_METER_READING' AND entity_id = :id",
    ['id' => (string) $singleReading]
);
$db->exec(
    "CREATE TRIGGER it_fail_approval_audit BEFORE INSERT ON audit_logs FOR EACH ROW
     BEGIN
       IF NEW.action = 'APPROVE_METER_READING' AND NEW.entity_id = '{$singleReading}' THEN
         SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'isolated approval rollback test';
       END IF;
     END"
);
$approvalFailed = false;
try {
    (new ReadingApprovalService())->approve($singlePeriod, $versionTokens($singleIds));
} catch (Throwable) {
    $approvalFailed = true;
}
$db->exec('DROP TRIGGER it_fail_approval_audit');
$check(
    $approvalFailed
    && (string) $scalar('SELECT status FROM meter_readings WHERE id = :id', ['id' => $singleReading]) === 'nhap'
    && (int) $scalar(
        "SELECT COUNT(*) FROM audit_logs WHERE action = 'APPROVE_METER_READING' AND entity_id = :id",
        ['id' => (string) $singleReading]
    ) === $beforeApprovalAudit
    && (int) $scalar('SELECT COUNT(*) FROM dss_automation_jobs WHERE billing_period_id = :period', ['period' => $singlePeriod]) === 0,
    'Approval transaction rollback leaves reading, audit and DSS queue unchanged'
);

$singleResult = (new ReadingApprovalService())->approve($singlePeriod, $versionTokens($singleIds));
$singleJobId = (int) ($singleResult['dss_automation']['job_id'] ?? 0);
$check(
    $singleResult['approved'] === $singleIds
    && ($singleResult['dss_automation']['status'] ?? '') === 'queued'
    && $singleJobId > 0,
    'Single reading approval commits before enqueueing exactly one DSS job'
);
$duplicateSingleJob = $queue->enqueue($singlePeriod, 1);
$check(
    $duplicateSingleJob === $singleJobId
    && (int) $scalar('SELECT COUNT(*) FROM dss_automation_jobs WHERE billing_period_id = :period', ['period' => $singlePeriod]) === 1,
    'Repeated approval event is deduplicated by unique period event key'
);

$bulkPeriod = $makePeriod('08/2026', '2026-08-01', '2026-08-31');
$bulkIds = $makeDrafts($bulkPeriod, 2);
$bulkResult = (new ReadingApprovalService())->approve($bulkPeriod, $versionTokens($bulkIds));
$bulkJobId = (int) ($bulkResult['dss_automation']['job_id'] ?? 0);
$check(
    $bulkResult['approved'] === $bulkIds
    && ($bulkResult['dss_automation']['status'] ?? '') === 'queued'
    && $bulkJobId > 0
    && (int) $scalar('SELECT COUNT(*) FROM dss_automation_jobs WHERE billing_period_id = :period', ['period' => $bulkPeriod]) === 1,
    'Bulk approval commits all valid readings and enqueues once when period becomes complete'
);

$bqlDashboard = new DashboardService();
$dashboardFilters = ['period_id' => (string) $singlePeriod, 'building_id' => '', 'zone_id' => '', 'utility_type' => ''];
$readonlyBefore = [];
foreach (['alerts', 'recommendations', 'audit_logs', 'meter_readings', 'apartment_charges', 'payment_transactions', 'email_notifications'] as $table) {
    $readonlyBefore[$table] = $rowsHash('SELECT * FROM `' . $table . '` ORDER BY 1');
}
$_SESSION = [
    'user_id' => 1, 'user_role' => 'bql', 'username' => 'queue-test-bql', 'full_name' => 'DSS queue test',
];
$bqlData = $bqlDashboard->build($dashboardFilters, ['id' => 1, 'role' => 'bql']);
$check(
    isset($bqlData['dss_automation'])
    && $bqlData['dss_automation']['queue_ready'] === true
    && (int) ($bqlData['dss_automation']['latest_job']['id'] ?? 0) === $singleJobId,
    'BQL Dashboard exposes queue status without requiring a processing action'
);
foreach (['ke_toan', 'ky_thuat'] as $role) {
    $_SESSION = [
        'user_id' => $role === 'ke_toan' ? 3 : 2,
        'user_role' => $role,
        'username' => 'queue-test-' . $role,
        'full_name' => 'DSS queue test',
    ];
    $roleData = $bqlDashboard->build($dashboardFilters, ['id' => $role === 'ke_toan' ? 3 : 2, 'role' => $role]);
    $check(
        !array_key_exists('dss_automation', $roleData)
        && !can('meter_readings.approve')
        && !can('alerts.evaluate'),
        ucfirst($role) . ' Dashboard stays role-separated and cannot invoke approval/DSS writes'
    );
}
$readonlyAfter = [];
foreach (array_keys($readonlyBefore) as $table) {
    $readonlyAfter[$table] = $rowsHash('SELECT * FROM `' . $table . '` ORDER BY 1');
}
$check($readonlyBefore === $readonlyAfter, 'BQL, Accounting and Technician Dashboard GETs perform no writes');

$missingMeterDryRun = (new AlertEvaluationService())->evaluatePeriod(32, null, true);
$missingMeterBaselines = 0;
foreach ($missingMeterDryRun['skipped'] as $reason => $count) {
    if (stripos((string) $reason, 'baseline') !== false) {
        $missingMeterBaselines += (int) $count;
    }
}
$buildingDryRun = (new BuildingAnomalyEvaluationService())->dryRun(32);
$check(
    $missingMeterBaselines > 0 && isset($buildingDryRun['evaluated'], $buildingDryRun['skipped']),
    'Missing baselines are reported as skipped evidence without generating alerts',
    'meter baseline gaps=' . $missingMeterBaselines . '; building evaluated=' . (int) $buildingDryRun['evaluated']
);

$processBusinessRecords = static function (int $periodId, int $jobId) use ($db, $queue, $scalar, $check): array {
    $_SESSION = [
        'user_id' => 1, 'user_role' => 'bql', 'username' => 'queue-test-bql', 'full_name' => 'DSS queue test',
    ];
    $alertsBefore = (int) $scalar('SELECT COUNT(*) FROM alerts WHERE billing_period_id = :period', ['period' => $periodId]);
    $recommendationsBefore = (int) $scalar(
        'SELECT COUNT(*) FROM recommendations r JOIN alerts a ON a.id = r.alert_id WHERE a.billing_period_id = :period',
        ['period' => $periodId]
    );
    $claimedJob = $queue->claimNext();
    $check(
        $claimedJob !== null && (int) $claimedJob['id'] === $jobId,
        'Queue worker claims the period job before invoking DSS processing'
    );
    $automation = new DssAutomationService();
    $first = $automation->processQueuedPeriod($periodId);
    $alertsAfterFirst = (int) $scalar('SELECT COUNT(*) FROM alerts WHERE billing_period_id = :period', ['period' => $periodId]);
    $recommendationsAfterFirst = (int) $scalar(
        'SELECT COUNT(*) FROM recommendations r JOIN alerts a ON a.id = r.alert_id WHERE a.billing_period_id = :period',
        ['period' => $periodId]
    );
    $second = $automation->processQueuedPeriod($periodId);
    $alertsAfterSecond = (int) $scalar('SELECT COUNT(*) FROM alerts WHERE billing_period_id = :period', ['period' => $periodId]);
    $recommendationsAfterSecond = (int) $scalar(
        'SELECT COUNT(*) FROM recommendations r JOIN alerts a ON a.id = r.alert_id WHERE a.billing_period_id = :period',
        ['period' => $periodId]
    );
    $apartmentAlertDuplicates = (int) $scalar(
        "SELECT COUNT(*) FROM (
            SELECT alert_rule_id, apartment_id, dedupe_meter_id, billing_period_id, COUNT(*) n
            FROM alerts WHERE billing_period_id = :period
            GROUP BY alert_rule_id, apartment_id, dedupe_meter_id, billing_period_id HAVING COUNT(*) > 1
        ) duplicates",
        ['period' => $periodId]
    );
    $buildingAlertDuplicates = (int) $scalar(
        "SELECT COUNT(*) FROM (
            SELECT alert_rule_id, building_id, billing_period_id, COUNT(*) n
            FROM alerts WHERE billing_period_id = :period AND building_id IS NOT NULL
            GROUP BY alert_rule_id, building_id, billing_period_id HAVING COUNT(*) > 1
        ) duplicates",
        ['period' => $periodId]
    );
    $recommendationDuplicates = (int) $scalar(
        'SELECT COUNT(*) FROM (
            SELECT alert_id, recommendation_rule_id FROM recommendations
            WHERE alert_id IN (SELECT id FROM alerts WHERE billing_period_id = :period)
            GROUP BY alert_id, recommendation_rule_id HAVING COUNT(*) > 1
        ) duplicates',
        ['period' => $periodId]
    );
    $check(
        ($first['status'] ?? '') === 'completed' && ($second['status'] ?? '') === 'completed'
        && $alertsAfterSecond === $alertsAfterFirst
        && $recommendationsAfterSecond === $recommendationsAfterFirst
        && $apartmentAlertDuplicates === 0 && $buildingAlertDuplicates === 0
        && $recommendationDuplicates === 0,
        'Anomaly and recommendation retries create each business record exactly once',
        'alerts=' . ($alertsAfterFirst - $alertsBefore) . '; recommendations=' . ($recommendationsAfterFirst - $recommendationsBefore)
    );
    $queue->markCompleted($jobId, $first);

    return $first;
};
$singleProcessResult = $processBusinessRecords($singlePeriod, $singleJobId);
$bulkProcessResult = $processBusinessRecords($bulkPeriod, $bulkJobId);
$check(
    (string) $scalar('SELECT status FROM meter_readings WHERE billing_period_id = :period AND status <> \'da_xac_nhan\' LIMIT 1', ['period' => $singlePeriod]) === '',
    'Confirmed single-approval readings remain confirmed after DSS processing'
);

$failedDssPeriod = $makePeriod('09/2026', '2026-09-01', '2026-09-30');
$failedDssIds = $makeDrafts($failedDssPeriod, 1);
$failedDssApproval = (new ReadingApprovalService())->approve($failedDssPeriod, $versionTokens($failedDssIds));
$failedDssJobId = (int) ($failedDssApproval['dss_automation']['job_id'] ?? 0);
$claimedFailureJob = $queue->claimNext();
$check(
    $claimedFailureJob !== null && (int) $claimedFailureJob['id'] === $failedDssJobId,
    'Worker claims the expected isolated DSS failure job'
);
$db->exec(
    "CREATE TRIGGER it_fail_dss_audit BEFORE INSERT ON audit_logs FOR EACH ROW
     BEGIN
       IF NEW.action = 'EVALUATE_ALERT_RULES' THEN
         SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'isolated DSS analysis failure';
       END IF;
     END"
);
$_SESSION = [
    'user_id' => 1, 'user_role' => 'bql', 'username' => 'queue-test-bql', 'full_name' => 'DSS queue test',
];
$failedDssResult = (new DssAutomationService())->processQueuedPeriod($failedDssPeriod);
$db->exec('DROP TRIGGER it_fail_dss_audit');
$queue->markFailed((int) $claimedFailureJob['id'], (int) $claimedFailureJob['attempt_count'], 'Injected isolated DSS failure.');
$check(
    ($failedDssResult['status'] ?? '') === 'partial'
    && (string) $scalar('SELECT status FROM meter_readings WHERE id = :id', ['id' => $failedDssIds[0]]) === 'da_xac_nhan'
    && (string) $scalar('SELECT status FROM dss_automation_jobs WHERE id = :id', ['id' => $failedDssJobId]) === 'failed',
    'DSS analysis failure is recorded for retry without rolling back approved readings'
);
$failedAvailableAt = (string) $scalar('SELECT available_at FROM dss_automation_jobs WHERE id = :id', ['id' => $failedDssJobId]);
$check(
    strtotime($failedAvailableAt) >= time() + 20 && strtotime($failedAvailableAt) <= time() + 35,
    'First retry uses approximately 30-second exponential backoff',
    $failedAvailableAt
);
$db->prepare('UPDATE dss_automation_jobs SET available_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE id = :id')
    ->execute(['id' => $failedDssJobId]);
$retryJob = $queue->claimNext();
$check(
    $retryJob !== null && (int) $retryJob['id'] === $failedDssJobId && (int) $retryJob['attempt_count'] === 2,
    'Failed DSS job is claimable again and increments its attempt count'
);
$retryResult = (new DssAutomationService())->processQueuedPeriod($failedDssPeriod);
$queue->markCompleted((int) $retryJob['id'], $retryResult);
$check(($retryResult['status'] ?? '') === 'completed', 'Retry succeeds after the injected analysis fault is removed');

$concurrentPeriod = $makePeriod('10/2026', '2026-10-01', '2026-10-31');
$clearQueue();
$startAt = microtime(true) + 1.0;
$enqueueWorkers = [
    $procWorker('--enqueue-worker', $concurrentPeriod, $startAt),
    $procWorker('--enqueue-worker', $concurrentPeriod, $startAt),
];
$enqueueIds = [];
foreach ($enqueueWorkers as $worker) {
    $decoded = json_decode($worker['stdout'], true);
    if ($worker['exit'] !== 0 || !is_array($decoded)) {
        throw new RuntimeException('Concurrent enqueue worker failed: ' . json_encode($worker));
    }
    $enqueueIds[] = (int) ($decoded['job_id'] ?? 0);
}
$check(
    $enqueueIds[0] > 0 && $enqueueIds[0] === $enqueueIds[1]
    && (int) $scalar('SELECT COUNT(*) FROM dss_automation_jobs WHERE billing_period_id = :period', ['period' => $concurrentPeriod]) === 1,
    'Concurrent single/bulk completion events collapse to one unique period job'
);
$startAt = microtime(true) + 1.0;
$claimWorkers = [
    $procWorker('--claim-worker', $concurrentPeriod, $startAt),
    $procWorker('--claim-worker', $concurrentPeriod, $startAt),
];
$claims = [];
foreach ($claimWorkers as $worker) {
    if ($worker['exit'] !== 0) {
        throw new RuntimeException('Concurrent claim worker failed: ' . json_encode($worker));
    }
    $claims[] = json_decode($worker['stdout'], true)['job_id'] ?? null;
}
$check(
    count(array_filter($claims, static fn ($id): bool => $id !== null)) === 1,
    'Concurrent workers cannot claim the same pending queue job'
);
$db->prepare("UPDATE dss_automation_jobs SET status = 'completed', locked_at = NULL WHERE id = :id")
    ->execute(['id' => $enqueueIds[0]]);

$crashPeriod = $makePeriod('11/2026', '2026-11-01', '2026-11-30');
$crashJobId = $queue->enqueue($crashPeriod, 1);
$crashedWorker = $procWorker('--crash-worker', $crashPeriod);
$crashPayload = json_decode($crashedWorker['stdout'], true);
$check(
    $crashedWorker['exit'] === 77
    && (int) ($crashPayload['job_id'] ?? 0) === $crashJobId
    && (string) $scalar('SELECT status FROM dss_automation_jobs WHERE id = :id', ['id' => $crashJobId]) === 'processing',
    'Abrupt worker exit leaves a leased processing job recoverable by the next worker'
);
$db->prepare("UPDATE dss_automation_jobs SET locked_at = DATE_SUB(NOW(), INTERVAL 11 MINUTE) WHERE id = :id")
    ->execute(['id' => $crashJobId]);
$reclaimedCrashJob = $queue->claimNext();
$check(
    $reclaimedCrashJob !== null && (int) $reclaimedCrashJob['id'] === $crashJobId
    && (int) $reclaimedCrashJob['attempt_count'] === 2,
    'Expired worker lease is reclaimed with an incremented attempt count'
);
$queue->markCompleted($crashJobId, ['status' => 'completed', 'recovered_after_crash' => true]);

$backoffPeriod = $makePeriod('12/2026', '2026-12-01', '2026-12-31');
$backoffJobId = $queue->enqueue($backoffPeriod, 1);
$backoffClaim = $queue->claimNext();
$check($backoffClaim !== null && (int) $backoffClaim['id'] === $backoffJobId, 'Backoff fixture is initially claimable');
$queue->markFailed($backoffJobId, (int) $backoffClaim['attempt_count'], 'Test scheduled retry.');
$check($queue->claimNext() === null, 'A failed job is not retried before its available_at deadline');
$db->prepare('UPDATE dss_automation_jobs SET available_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE id = :id')
    ->execute(['id' => $backoffJobId]);
$backoffRetry = $queue->claimNext();
$check(
    $backoffRetry !== null && (int) $backoffRetry['id'] === $backoffJobId
    && (int) $backoffRetry['attempt_count'] === 2,
    'Backoff job becomes eligible after its due time'
);
$queue->markCompleted($backoffJobId, ['status' => 'completed']);

$recoveryPeriod = $makePeriod('01/2027', '2027-01-01', '2027-01-31');
$recoveryReading = (int) $scalar('SELECT MIN(id) FROM meter_readings WHERE billing_period_id = :period', ['period' => $recoveryPeriod]);
$audit = $db->prepare(
    "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_value, new_value, ip_address, created_at)
     VALUES (1, 'APPROVE_METER_READING', 'meter_reading', :reading, NULL, NULL, 'dss-queue-recovery-test', NOW())"
);
$audit->execute(['reading' => (string) $recoveryReading]);
$approvedAfter = date('Y-m-d H:i:s', time() - 60);
$recoverable = $queue->recoverableApprovalEvents($approvedAfter);
$recoveryEvent = null;
foreach ($recoverable as $event) {
    if ((int) $event['period_id'] === $recoveryPeriod) {
        $recoveryEvent = $event;
        break;
    }
}
$recoveryStats = (new BillingPeriodRepository())->stats($recoveryPeriod);
if ($recoveryEvent !== null && (int) $recoveryEvent['actor_id'] > 0 && DssAutomationService::readingsComplete($recoveryStats)) {
    $recoveryJobId = $queue->enqueue($recoveryPeriod, (int) $recoveryEvent['actor_id'], 'recovery');
} else {
    $recoveryJobId = 0;
}
$check(
    $recoveryEvent !== null && DssAutomationService::readingsComplete($recoveryStats)
    && $recoveryJobId > 0
    && (string) $scalar('SELECT source FROM dss_automation_jobs WHERE id = :id', ['id' => $recoveryJobId]) === 'recovery',
    'Reconciliation finds a fully approved period missed by the post-commit enqueue hook'
);
$check(
    $queue->enqueue($recoveryPeriod, 1, 'recovery') === $recoveryJobId
    && (int) $scalar('SELECT COUNT(*) FROM dss_automation_jobs WHERE billing_period_id = :period', ['period' => $recoveryPeriod]) === 1,
    'Repeated reconciliation does not create another period job'
);

$unauthorizedPeriod = $makePeriod('02/2027', '2027-02-01', '2027-02-28');
$unauthorizedIds = $makeDrafts($unauthorizedPeriod, 1);
$actAs(2, 'ky_thuat');
$unauthorizedRejected = false;
try {
    (new ReadingApprovalService())->approve($unauthorizedPeriod, $versionTokens($unauthorizedIds));
} catch (ValidationException) {
    $unauthorizedRejected = true;
}
$check(
    $unauthorizedRejected
    && (string) $scalar('SELECT status FROM meter_readings WHERE id = :id', ['id' => $unauthorizedIds[0]]) === 'nhap'
    && (int) $scalar('SELECT COUNT(*) FROM dss_automation_jobs WHERE billing_period_id = :period', ['period' => $unauthorizedPeriod]) === 0,
    'Technician cannot approve readings or enqueue DSS work'
);

$membershipBefore = $rowsHash(
    'SELECT * FROM billing_period_meter_memberships WHERE billing_period_id IN (1, 31) ORDER BY billing_period_id, meter_id'
);
$periodStatusBefore = $rowsHash("SELECT id,status,locked_at,locked_by FROM billing_periods WHERE id IN (1,31) ORDER BY id");
$periodSnapshotsAfter = [
    1 => $snapshotPeriod(1),
    31 => $snapshotPeriod(31),
];
$check(
    $periodSnapshots[1] === $periodSnapshotsAfter[1]
    && $periodSnapshots[31] === $periodSnapshotsAfter[31]
    && $membershipBefore === $rowsHash(
        'SELECT * FROM billing_period_meter_memberships WHERE billing_period_id IN (1, 31) ORDER BY billing_period_id, meter_id'
    )
    && $periodStatusBefore === $rowsHash("SELECT id,status,locked_at,locked_by FROM billing_periods WHERE id IN (1,31) ORDER BY id"),
    'Locked-period meter snapshots, readings, charges, alerts and history remain unchanged'
);
$check(
    $existingBusinessCounts['payment_transactions'] === (int) $scalar('SELECT COUNT(*) FROM payment_transactions')
    && $existingBusinessCounts['email_notifications'] === (int) $scalar('SELECT COUNT(*) FROM email_notifications')
    && $existingBusinessCounts['apartment_charges'] === (int) $scalar('SELECT COUNT(*) FROM apartment_charges'),
    'DSS queue tests do not alter payment, email or existing locked billing data'
);

$uniqueQueueIndex = (int) $scalar(
    "SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dss_automation_jobs'
       AND INDEX_NAME = 'uq_dss_automation_period_event' AND NON_UNIQUE = 0"
);
$check($uniqueQueueIndex === 2, 'Queue migration unique index covers the period/event pair');

echo ($checks - $failures) . "/{$checks} isolated DSS queue integration checks passed\n";
exit($failures === 0 ? 0 : 1);
