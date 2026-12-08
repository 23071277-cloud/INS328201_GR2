<?php

declare(strict_types=1);

$testDb = $argv[1] ?? '';
$transactionalDemoRun = ($argv[2] ?? '') === '--transactional';
if ($testDb === '' || ($testDb === 'energy_dss' && !$transactionalDemoRun)) {
    fwrite(STDERR, "Pass a test database name; energy_dss requires the explicit --transactional option.\n");
    exit(2);
}

require dirname(__DIR__) . '/bootstrap.php';
$_ENV['DB_DATABASE'] = $testDb;
restore_error_handler();
restore_exception_handler();

use App\Core\Database;
use App\Core\ValidationException;
use App\Repositories\ApartmentRepository;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\MeterReadingRepository;
use App\Services\BillingCalculationService;
use App\Services\BillingPeriodService;
use App\Services\ConsumptionService;
use App\Services\MeterReadingService;
use App\Services\MeterService;
use App\Services\PeriodClosingService;
use App\Services\ReadingApprovalService;
use App\Services\ReadingImportService;
use App\Support\XlsxWriter;

$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $testDb) {
    fwrite(STDERR, "Database connection does not match the requested test database.\n");
    exit(2);
}

$results = [];
function check(string $name, bool $ok, string $detail = ''): void
{
    global $results;
    $results[] = [$name, $ok, $detail];
}

function createPeriod(PDO $pdo, string $code, string $start, string $end, int $userId): int
{
    $stmt = $pdo->prepare("INSERT INTO billing_periods (period_code, start_date, end_date, status, created_by)
                           VALUES (?, ?, ?, 'mo', ?)");
    $stmt->execute([$code, $start, $end, $userId]);

    return (int) $pdo->lastInsertId();
}

function periodAmounts(PDO $pdo, int $periodId): array
{
    $stmt = $pdo->prepare(
        'SELECT
            (SELECT COUNT(*) FROM meter_readings WHERE billing_period_id = :reading_period) AS reading_count,
            (SELECT COALESCE(SUM(consumption), 0) FROM meter_readings WHERE billing_period_id = :consumption_period) AS consumption,
            (SELECT COUNT(*) FROM apartment_charges WHERE billing_period_id = :charge_period) AS charge_count,
            (SELECT COALESCE(SUM(total_due), 0) FROM apartment_charges WHERE billing_period_id = :amount_period) AS total_due'
    );
    $stmt->execute([
        'reading_period' => $periodId, 'consumption_period' => $periodId,
        'charge_period' => $periodId, 'amount_period' => $periodId,
    ]);

    return $stmt->fetch();
}

$_SERVER['REMOTE_ADDR'] = 'billing-period-eligibility-test';
$userId = (int) $pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
if ($userId < 1) {
    fwrite(STDERR, "The test schema must contain at least one user for audit foreign keys.\n");
    exit(2);
}
$_SESSION = ['user_id' => $userId, 'user_role' => 'bql', 'username' => 'test', 'full_name' => 'Test'];

$batchId = null;
$testFile = null;
$pdo->beginTransaction();
register_shutdown_function(static function () use ($pdo): void {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
});

try {
    $hasEffectiveDate = (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'meters' AND COLUMN_NAME = 'effective_from'"
    )->fetchColumn() === 1;
    $hasSnapshotTables = (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME IN ('billing_period_meter_snapshots', 'billing_period_meter_memberships')"
    )->fetchColumn() === 2;
    check('eligibility migration schema is installed', $hasEffectiveDate && $hasSnapshotTables);
    check('Oct 27, 2026 registration resolves to Nov 1', MeterService::effectiveFrom(
        new DateTimeImmutable('2026-10-27 14:00:00', new DateTimeZone((string) config('app.timezone')))
    ) === '2026-11-01');
    check('empty period status is not writable', !BillingPeriodRepository::acceptsReadings(['status' => '']));

    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $sepId = createPeriod($pdo, "ELIG-09-{$suffix}", '2026-09-01', '2026-09-30', $userId);
    $octId = createPeriod($pdo, "ELIG-10-{$suffix}", '2026-10-01', '2026-10-31', $userId);
    $novId = createPeriod($pdo, "ELIG-11-{$suffix}", '2026-11-01', '2026-11-30', $userId);
    $frozenId = createPeriod($pdo, "ELIG-FROZEN-{$suffix}", '2026-09-01', '2026-09-30', $userId);
    $periods = new BillingPeriodRepository();

    $baselineStats = [
        $sepId => $periods->stats($sepId),
        $octId => $periods->stats($octId),
        $frozenId => $periods->stats($frozenId),
    ];

    $legacy = $pdo->query("SELECT m.id meter_id, m.apartment_id, a.building_id
                           FROM meters m JOIN apartments a ON a.id = m.apartment_id
                           WHERE m.status = 'hoat_dong' AND a.status = 'hoat_dong'
                           ORDER BY m.id LIMIT 1")->fetch();
    if (!$legacy) {
        throw new RuntimeException('An active legacy meter is required for historical preservation checks.');
    }
    $pdo->prepare(
        "INSERT INTO meter_readings
            (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, entered_by, confirmed_by, confirmed_at)
         VALUES (?, ?, 0, 1, 1, 'da_xac_nhan', 'thu_cong', ?, ?, '2026-09-30 12:00:00')"
    )->execute([$legacy['meter_id'], $frozenId, $userId, $userId]);
    $historicalReadingId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO apartment_charges
            (apartment_id, billing_period_id, electricity_consumption, electricity_amount, total_arising, total_due, status)
         VALUES (?, ?, 1, 123, 123, 123, 'da_tinh')"
    )->execute([$legacy['apartment_id'], $frozenId]);
    $historicalChargeId = (int) $pdo->lastInsertId();
    $historicalRows = [];
    foreach ([
        ['meter_readings', $historicalReadingId],
        ['apartment_charges', $historicalChargeId],
    ] as [$table, $recordId]) {
        $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ?");
        $stmt->execute([$recordId]);
        $historicalRows[$table] = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    $periods->captureMeterSnapshot($frozenId);
    $pdo->prepare("UPDATE billing_periods SET status = 'da_khoa' WHERE id = ?")->execute([$frozenId]);
    $lockedMembership = $periods->meterIds($frozenId);
    $lockedStats = $periods->stats($frozenId);
    $lockedAmounts = periodAmounts($pdo, $frozenId);
    $pdo->prepare("UPDATE billing_periods SET status = 'mo_lai' WHERE id = ?")->execute([$frozenId]);
    $reopenedMembership = $periods->meterIds($frozenId);

    $buildingCode = "ELIG-{$suffix}";
    $apartmentCode = "APT-{$suffix}";
    $pdo->prepare("INSERT INTO buildings (code, name, status) VALUES (?, 'Eligibility test building', 'hoat_dong')")->execute([$buildingCode]);
    $buildingId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO zones (building_id, code, name, zone_type, status) VALUES (?, 'ZONE-1', 'Eligibility zone', 'chung_cu', 'hoat_dong')")
        ->execute([$buildingId]);
    $zoneId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO apartments (building_id, zone_id, code, area, occupancy_status, status) VALUES (?, ?, ?, 50, 'co_o', 'hoat_dong')")
        ->execute([$buildingId, $zoneId, $apartmentCode]);
    $apartmentId = (int) $pdo->lastInsertId();

    check('new building, zone, and apartment do not change old-period counts',
        $baselineStats[$sepId] === $periods->stats($sepId)
        && $baselineStats[$octId] === $periods->stats($octId)
        && $lockedStats === $periods->stats($frozenId));

    $fixedRegistrationTime = new DateTimeImmutable('2026-10-27 14:00:00', new DateTimeZone((string) config('app.timezone')));
    $meterService = new MeterService($fixedRegistrationTime);
    $electricCode = "{$buildingCode}-ELEC";
    $waterCode = "{$buildingCode}-WATER";
    $electricId = $meterService->create([
        'apartment_id' => (string) $apartmentId, 'meter_code' => $electricCode, 'utility_type' => 'dien',
        'usage_type' => 'sinh_hoat', 'display_label' => '', 'initial_reading' => '0',
    ]);
    $waterId = $meterService->create([
        'apartment_id' => (string) $apartmentId, 'meter_code' => $waterCode, 'utility_type' => 'nuoc',
        'usage_type' => 'sinh_hoat', 'display_label' => '', 'initial_reading' => '0',
    ]);
    $dates = array_column(
        $pdo->query("SELECT id, effective_from FROM meters WHERE id IN ({$electricId}, {$waterId})")->fetchAll(PDO::FETCH_ASSOC),
        'effective_from',
        'id'
    );
    check('new electricity and water meters default to next month',
        ($dates[$electricId] ?? null) === '2026-11-01' && ($dates[$waterId] ?? null) === '2026-11-01');

    check('new meters are absent from September and October and present in November',
        !$periods->meterEligible($electricId, $sepId) && !$periods->meterEligible($waterId, $sepId)
        && !$periods->meterEligible($electricId, $octId) && !$periods->meterEligible($waterId, $octId)
        && $periods->meterEligible($electricId, $novId) && $periods->meterEligible($waterId, $novId));
    check('existing November period includes meters automatically',
        in_array($electricId, $periods->meterIds($novId), true) && in_array($waterId, $periods->meterIds($novId), true));
    $initialConsumption = (new ConsumptionService())->billableReadings($apartmentId, $novId);
    $initialCalculation = (new BillingCalculationService())->compute(
        $periods->find($novId),
        (new ApartmentRepository())->find($apartmentId),
        0
    );
    check('billing calculation rejects incomplete electricity and water readings',
        !$initialCalculation['ok']
        && count(array_filter($initialConsumption['errors'], static fn (string $error): bool =>
            str_contains($error, $electricCode) || str_contains($error, $waterCode))) === 2);
    check('period closing blocks when required readings are missing',
        count(array_filter((new PeriodClosingService())->lockBlockers($novId), static fn (string $reason): bool =>
            str_contains($reason, 'chưa có chỉ số'))) > 0);
    check('locked and reopened populations remain frozen',
        $lockedMembership === $periods->meterIds($frozenId)
        && $reopenedMembership === $periods->meterIds($frozenId)
        && !in_array($electricId, $reopenedMembership, true)
        && $lockedStats === $periods->stats($frozenId));

    try {
        $readings = new MeterReadingService();
        $readings->create($frozenId, $electricId, ['current_reading' => '1']);
        check('ineligible manual reading is rejected', false, 'service accepted the request');
    } catch (ValidationException $e) {
        check('ineligible manual reading is rejected',
            str_contains(json_encode($e->errors(), JSON_UNESCAPED_UNICODE), 'chưa đủ điều kiện'));
    }

    $readings = new MeterReadingService();
    $reading = $readings->create($novId, $electricId, ['current_reading' => '1']);
    $readingRow = $readings->find($reading['id']);
    $pdo->prepare("UPDATE meters SET effective_from = '2027-01-01' WHERE id = ?")->execute([$electricId]);
    try {
        $readings->update($reading['id'], [
            'current_reading' => '2', 'note' => 'Eligibility guard test', 'version_token' => $readingRow['version_token'],
        ]);
        check('ineligible reading update is rejected', false, 'service accepted the request');
    } catch (ValidationException $e) {
        check('ineligible reading update is rejected',
            str_contains(json_encode($e->errors(), JSON_UNESCAPED_UNICODE), 'không thuộc tập'));
    }

    $headers = array_merge(config('readings.import.headers'), array_values(config('readings.import.meter_code_headers')));
    $testFile = tempnam(sys_get_temp_dir(), 'meter-eligibility-');
    if ($testFile === false) {
        throw new RuntimeException('Could not create temporary import file.');
    }
    unlink($testFile);
    $testFile .= '.xlsx';
    XlsxWriter::write($testFile, [
        $headers,
        [1, $apartmentCode, '', 0, 1, 1, 0, 1, 1, $electricCode, $waterCode],
    ]);
    $imports = new ReadingImportService();
    $batchId = $imports->upload($frozenId, [
        'name' => 'ineligible-meter.xlsx', 'tmp_name' => $testFile,
        'error' => UPLOAD_ERR_OK, 'size' => filesize($testFile),
    ]);
    $importResult = $imports->confirm($batchId, true);
    check('ineligible reading import saves no readings', $importResult['saved'] === 0
        && (int) $pdo->query("SELECT COUNT(*) FROM meter_readings WHERE billing_period_id = {$frozenId} AND meter_id IN ({$electricId}, {$waterId})")->fetchColumn() === 0);

    $approvals = new ReadingApprovalService();
    check('zero drafts produce an empty approval list', $approvals->drafts($sepId, false) === []);
    $period = $periods->find($sepId);
    $drafts = [];
    $zeroOnly = false;
    $approvalAllowed = true;
    ob_start();
    require dirname(__DIR__) . '/resources/views/approvals/index.php';
    $emptyApprovalHtml = (string) ob_get_clean();
    check('empty approval page remains renderable with a clear message',
        str_contains($emptyApprovalHtml, t('ui.no_draft_readings_awaiting_approval'))
        && !str_contains($emptyApprovalHtml, 'name="reading_ids[]"'));
    unset($period, $drafts, $zeroOnly, $approvalAllowed);

    $insertDraft = static function (int $meterId, int $periodId) use ($pdo, $userId): int {
        $stmt = $pdo->prepare(
            "INSERT INTO meter_readings
                (meter_id, billing_period_id, previous_reading, current_reading, consumption, status, source, entered_by)
             VALUES (?, ?, 0, 1, 1, 'nhap', 'thu_cong', ?)"
        );
        $stmt->execute([$meterId, $periodId, $userId]);

        return (int) $pdo->lastInsertId();
    };
    $partialDraftId = $insertDraft($waterId, $novId);
    $partialDrafts = $approvals->drafts($novId, false);
    check('partial drafts show an accurate count despite missing meters', count($partialDrafts) === 1
        && $periods->stats($novId)['draft'] === 1 && $periods->stats($novId)['pending'] > 0);
    $partialCalculation = (new BillingCalculationService())->compute(
        $periods->find($novId),
        (new ApartmentRepository())->find($apartmentId),
        0
    );
    check('draft readings are not silently included in billing calculation',
        !$partialCalculation['ok']
        && count(array_filter($partialCalculation['errors'], static fn (string $error): bool => str_contains($error, 'Nháp'))) > 0);
    $partialToken = null;
    foreach ($partialDrafts as $draft) {
        if ((int) $draft['id'] === $partialDraftId) {
            $partialToken = $draft['version_token'];
            break;
        }
    }
    if ($partialToken === null) {
        throw new RuntimeException('Partial draft was not available to approve.');
    }
    $approved = $approvals->approve($novId, [$partialDraftId => $partialToken]);
    check('BQL can approve one valid draft without entering every meter',
        $approved['approved'] === [$partialDraftId] && $periods->stats($novId)['pending'] > 0);
    $approvalAudit = $pdo->prepare(
        "SELECT COUNT(*) FROM audit_logs
         WHERE action = 'APPROVE_METER_READING' AND entity_type = 'meter_reading' AND entity_id = ?"
    );
    $approvalAudit->execute([(string) $partialDraftId]);
    check('approval writes retain the audit record', (int) $approvalAudit->fetchColumn() === 1);
    check('confirmed readings no longer appear in approval drafts',
        $approvals->drafts($novId, false) === []
        && $periods->stats($novId)['confirmed'] === 1);
    $duplicateApproval = $approvals->approve($novId, [$partialDraftId => $partialToken]);
    check('duplicate approval is rejected without changing the confirmed reading',
        $duplicateApproval['approved'] === [] && isset($duplicateApproval['skipped'][$partialDraftId]));

    $reopenedMeterId = null;
    foreach ($reopenedMembership as $memberId) {
        if ((int) $memberId === (int) $legacy['meter_id']) {
            continue;
        }
        $exists = $pdo->prepare('SELECT COUNT(*) FROM meter_readings WHERE meter_id = ? AND billing_period_id = ?');
        $exists->execute([$memberId, $frozenId]);
        if ((int) $exists->fetchColumn() === 0) {
            $reopenedMeterId = (int) $memberId;
            break;
        }
    }
    if ($reopenedMeterId === null) {
        throw new RuntimeException('No unused frozen meter available for the reopened-period approval check.');
    }
    $reopenedDraftId = $insertDraft($reopenedMeterId, $frozenId);
    $reopenedDraft = $approvals->drafts($frozenId, false)[0] ?? null;
    $reopenedResult = $approvals->approve($frozenId, [$reopenedDraftId => $reopenedDraft['version_token']]);
    check('reopened periods permit approval for their frozen meter population',
        $reopenedResult['approved'] === [$reopenedDraftId]);

    $ineligibleDraftId = $insertDraft($electricId, $frozenId);
    $ineligibleRow = (new MeterReadingRepository())->findDetailed($ineligibleDraftId);
    $ineligibleResult = $approvals->approve($frozenId, [
        $ineligibleDraftId => MeterReadingService::versionToken($ineligibleRow),
    ]);
    check('ineligible meter drafts are hidden and cannot be approved',
        !in_array($ineligibleDraftId, array_map('intval', array_column($approvals->drafts($frozenId, false), 'id')), true)
        && $ineligibleResult['approved'] === []
        && isset($ineligibleResult['skipped'][$ineligibleDraftId]));
    $ineligibleCalculation = (new BillingCalculationService())->compute(
        $periods->find($frozenId),
        (new ApartmentRepository())->find($apartmentId),
        0
    );
    check('billing calculation rejects readings from ineligible meters',
        !$ineligibleCalculation['ok']
        && count(array_filter($ineligibleCalculation['errors'], static fn (string $error): bool =>
            str_contains($error, 'không thuộc tập công tơ đủ điều kiện'))) > 0);

    $lockedMeterId = null;
    foreach ($periods->meterIds($novId) as $memberId) {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM meter_readings WHERE meter_id = ? AND billing_period_id = ?');
        $exists->execute([$memberId, $novId]);
        if ((int) $exists->fetchColumn() === 0) {
            $lockedMeterId = (int) $memberId;
            break;
        }
    }
    if ($lockedMeterId === null) {
        throw new RuntimeException('No unused eligible meter available for the locked-period approval check.');
    }
    $lockedDraftId = $insertDraft($lockedMeterId, $novId);
    $lockedDraft = (new MeterReadingRepository())->findDetailed($lockedDraftId);
    $periods->captureMeterSnapshot($novId);
    $pdo->prepare("UPDATE billing_periods SET status = 'da_khoa' WHERE id = ?")->execute([$novId]);
    try {
        $approvals->approve($novId, [$lockedDraftId => MeterReadingService::versionToken($lockedDraft)]);
        check('locked periods reject approvals', false, 'service accepted the request');
    } catch (ValidationException $e) {
        check('locked periods reject approvals', true);
    }
    check('unknown period statuses do not permit approvals',
        !BillingPeriodRepository::acceptsReadings(['status' => 'unknown']));

    $detail = (new BillingPeriodService())->detail($frozenId);
    check('period detail matches snapshot and statistics',
        $detail['meter_total'] === $periods->stats($frozenId)['active_meters']
        && $detail['meter_total'] === count($reopenedMembership)
        && $detail['eligibility_evidence']['verified']);
    $dashboard = new DashboardRepository();
    $dashboardUnread = 0;
    foreach ($pdo->query('SELECT id FROM buildings')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $dashboardUnread += $dashboard->unreadMeterCount($frozenId, (int) $id, null);
    }
    check('dashboard unread count matches detail pending count',
        $dashboardUnread === $periods->stats($frozenId)['pending']);
    $preservedHistoricalRows = [];
    foreach ([
        ['meter_readings', $historicalReadingId],
        ['apartment_charges', $historicalChargeId],
    ] as [$table, $recordId]) {
        $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ?");
        $stmt->execute([$recordId]);
        $preservedHistoricalRows[$table] = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    check('historical readings and charges are preserved',
        $historicalRows === $preservedHistoricalRows
        && $lockedAmounts['charge_count'] === periodAmounts($pdo, $frozenId)['charge_count']);
} catch (Throwable $e) {
    check('test execution completed', false, $e->getMessage());
} finally {
    if ($batchId !== null && is_file(ReadingImportService::storedPath($batchId))) {
        unlink(ReadingImportService::storedPath($batchId));
    }
    if ($testFile !== null && is_file($testFile)) {
        unlink($testFile);
    }
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

$failed = 0;
foreach ($results as [$name, $ok, $detail]) {
    echo ($ok ? 'PASS' : 'FAIL') . " {$name}" . ($detail !== '' ? ": {$detail}" : '') . PHP_EOL;
    $failed += $ok ? 0 : 1;
}
echo count($results) . ' checks, ' . $failed . " failures (all database changes rolled back)." . PHP_EOL;
exit($failed === 0 ? 0 : 1);
