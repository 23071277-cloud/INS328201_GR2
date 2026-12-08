<?php

declare(strict_types=1);

/**
 * Phase 2/3 - kiểm thử hồi quy cho các thay đổi đã được duyệt (BA 07/12):
 *   H-05 / BA #2  cảnh báo chỉ số bất thường (ngưỡng tắt mặc định; bật → bắt buộc lý do) - nhập tay, sửa, import
 *   BA #5         quyết định + công việc khuyến nghị ghi được khi kỳ đã khóa, không đổi bản tính phí
 *   BA #7         hạn xử lý trong quá khứ bị từ chối khi TẠO MỚI; sửa hạn việc đã có vẫn như cũ
 *   H-02          xuất CSV chỉ số theo bộ lọc danh sách
 *   C-01, C-02    DB cũ thiếu users.email / inspection_cases.due_at (tiến trình riêng)
 *   L-02          email giao việc: cảnh báo cấp tòa nhà vẫn có mã tòa
 * (BA #1 nằm trong fn01; BA #6 chống chồng kỳ đã có trong fn04.)
 * Chạy trên DATABASE TẠM:  php tests/phase2_service_test.php <db_tam>
 * Không gọi dịch vụ ngoài: chạy với MAIL_DRIVER=log, AI_DRIVER=disabled, ZALO_DRIVER=log.
 */

$testDb = $argv[1] ?? '';
if ($testDb === '' || $testDb === 'energy_dss') {
    fwrite(STDERR, "Cần tên database TẠM (khác energy_dss).\n");
    exit(2);
}

require dirname(__DIR__) . '/bootstrap.php';
require_once __DIR__ . '/support/reading_workflow.php';
$_ENV['DB_DATABASE'] = $testDb;
restore_error_handler();
restore_exception_handler();

use App\Core\Config;
use App\Core\Database;
use App\Core\ValidationException;
use App\Repositories\BillingPeriodRepository;
use App\Services\AlertEvaluationService;
use App\Services\AlertRuleService;
use App\Services\AlertVerificationService;
use App\Services\BillingCalculationService;
use App\Services\BillingPeriodService;
use App\Services\MeterReadingService;
use App\Services\ReadingAnomalyGuard;
use App\Services\ReadingImportService;
use App\Services\RecommendationDecisionService;
use App\Services\RecommendationService;
use App\Support\XlsxWriter;

$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $testDb) {
    fwrite(STDERR, "Không trỏ được sang DB tạm - dừng.\n");
    exit(2);
}
if ((string) config('mail.driver') !== 'log' || (string) config('ai.driver') !== 'disabled') {
    fwrite(STDERR, "Phải tắt dịch vụ ngoài (MAIL_DRIVER=log, AI_DRIVER=disabled).\n");
    exit(2);
}
$_SERVER['REMOTE_ADDR'] = 'phase2-service-test';
const BQL = 1;
const KT = 2;
const KTO = 3;
const JUN = 1;
const JUL = 2;

function actAs(int $id, string $role): void
{
    $_SESSION = ['user_id' => $id, 'user_role' => $role, 'username' => $role, 'full_name' => $role];
}

$results = [];
function check(string $g, string $n, bool $ok, string $d = ''): void
{
    global $results;
    $results[] = [$g, $n, $ok, $d];
}

function expectError(string $g, string $n, string $field, callable $fn, string $contains = ''): void
{
    try {
        $fn();
        check($g, $n, false, 'không có lỗi');
    } catch (ValidationException $e) {
        $msg = json_encode($e->errors(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ok = isset($e->errors()[$field]) && ($contains === '' || str_contains($msg, $contains));
        check($g, $n, $ok, $ok ? '' : $msg);
    }
}

function expectOk(string $g, string $n, callable $fn)
{
    try {
        $r = $fn();
        check($g, $n, true);

        return $r;
    } catch (ValidationException $e) {
        check($g, $n, false, json_encode($e->errors(), JSON_UNESCAPED_UNICODE));

        return null;
    }
}

function q(PDO $pdo, string $sql, array $p = [])
{
    $s = $pdo->prepare($sql);
    $s->execute($p);

    return $s->fetchColumn();
}

function lastAuditValue(PDO $pdo, string $action, int $entityId): array
{
    return json_decode((string) q($pdo, 'SELECT new_value FROM audit_logs WHERE action = ? AND entity_id = ? ORDER BY id DESC LIMIT 1', [$action, (string) $entityId]), true) ?? [];
}

function chargesFingerprint(PDO $pdo, int $periodId): string
{
    $s = $pdo->prepare('SELECT * FROM apartment_charges WHERE billing_period_id = ? ORDER BY id');
    $s->execute([$periodId]);

    return sha1(json_encode($s->fetchAll(PDO::FETCH_ASSOC)));
}

function anomalyConfig(array $max, $ratio): void
{
    Config::set('readings.anomaly', ['max_consumption' => $max, 'max_ratio_to_previous' => $ratio,
        'import_reason_headers' => ['dien' => 'Lý do vượt ngưỡng điện', 'nuoc' => 'Lý do vượt ngưỡng nước']]);
}

$readings = new MeterReadingService();
$approval = new SubmittingReadingApprovalService();

// =========================================================== H-05: NGƯỠNG TẮT (mặc định)
$G = 'H05-OFF';
check($G, 'cấu hình giao kèm: mọi ngưỡng = null → cơ chế tắt', ReadingAnomalyGuard::enabled() === false
    && config('readings.anomaly.max_consumption') === ['dien' => null, 'nuoc' => null] && config('readings.anomaly.max_ratio_to_previous') === null);
check($G, 'ngưỡng tắt → không có cảnh báo dù tiêu thụ rất lớn', ReadingAnomalyGuard::warning('nuoc', 66642100, 100) === null);

// Fixture kỳ 07/2024: nhập + duyệt đủ 8 công tơ (ngưỡng tắt → như cũ, không cần lý do)
$jul = [];
foreach ([1 => '1800', 2 => '232', 3 => '800', 4 => '160', 5 => '600', 6 => '74', 7 => '0', 8 => '0'] as $meter => $csc) {
    actAs(KT, 'ky_thuat');
    $r = $readings->create(JUL, $meter, ['current_reading' => $csc, 'note' => '']);
    $jul[$meter] = (int) $r['id'];
}
$row1 = $readings->find($jul[1]);
check($G, 'ngưỡng tắt: nhập 457 kWh không cần lý do, ghi chú giữ trống, audit không có "anomaly"',
    $row1['note'] === null && $row1['consumption'] === '457.00' && !array_key_exists('anomaly', lastAuditValue($pdo, 'CREATE_METER_READING', $jul[1])));
actAs(BQL, 'bql');
foreach ($jul as $id) {
    $approval->approve(JUL, [$id => MeterReadingService::versionToken($readings->find($id))]);
}
check($G, 'fixture: 8 chỉ số 07/2024 đã duyệt', (int) q($pdo, "SELECT COUNT(*) FROM meter_readings WHERE billing_period_id = ? AND status = 'da_xac_nhan'", [JUL]) === 8);

// =========================================================== BA #5 + BA #7: KHUYẾN NGHỊ SAU KHÓA KỲ
$G = 'BA5-BA7';
actAs(BQL, 'bql');
$ruleId = (new AlertRuleService())->create(['name' => 'Điện > 90 kWh', 'measure_type' => 'tieu_thu', 'utility_type' => 'dien', 'compare_base' => 'gia_tri_tuyet_doi',
    'operator' => 'gt', 'threshold_value' => '90', 'scope_type' => 'toan_toa', 'scope_value' => '', 'priority_level' => 'cao']);
(new AlertEvaluationService())->evaluatePeriod(JUL, $ruleId);
$aBt1 = (int) q($pdo, 'SELECT id FROM alerts WHERE alert_rule_id = ? AND meter_id = 1 AND billing_period_id = ?', [$ruleId, JUL]);
$aS01 = (int) q($pdo, 'SELECT id FROM alerts WHERE alert_rule_id = ? AND meter_id = 3 AND billing_period_id = ?', [$ruleId, JUL]);
$aCc = (int) q($pdo, 'SELECT id FROM alerts WHERE alert_rule_id = ? AND meter_id = 5 AND billing_period_id = ?', [$ruleId, JUL]);
check($G, 'fixture: cảnh báo 07/2024 cho BT1, S01, CC2305', $aBt1 > 0 && $aS01 > 0 && $aCc > 0);
$recs = new RecommendationService();
$recs->generateForAlert($aBt1);
$recs->generateForAlert($aS01);
$current = static function (int $alertId) use ($recs): ?array {
    foreach ($recs->forAlert($alertId) as $r) {
        if (($r['current'] ?? false) && empty($r['decision'])) {
            return $r;
        }
    }

    return null;
};
$recBt1 = $current($aBt1);
$recS01 = $current($aS01);
check($G, 'fixture: có khuyến nghị hiện hành chưa quyết định cho BT1 và S01', $recBt1 !== null && $recS01 !== null);

actAs(KTO, 'ke_toan');
$calc = (new BillingCalculationService())->calculatePeriod(JUL);
$chargeCount = (int) q($pdo, 'SELECT COUNT(*) FROM apartment_charges WHERE billing_period_id = ?', [JUL]);
check($G, 'fixture: đã tính phí kỳ 07/2024', $chargeCount > 0, json_encode($calc, JSON_UNESCAPED_UNICODE));
$pdo->exec("UPDATE billing_periods SET status = 'da_khoa', locked_by = 1, locked_at = NOW() WHERE id = " . JUL);
captureLockedPeriodSnapshots(JUL);
check($G, 'fixture: kỳ 07/2024 đã khóa', (new BillingPeriodRepository())->find(JUL)['status'] === 'da_khoa');
$before = chargesFingerprint($pdo, JUL);

actAs(BQL, 'bql');
$svc = new RecommendationDecisionService();
$decisionId = expectOk($G, 'BA #5: kỳ đã khóa → BQL vẫn ghi được quyết định CHẤP NHẬN', fn () => $svc->decide($recBt1['source_type'], (int) $recBt1['source_id'], 'chap_nhan', []));
$future = (new DateTimeImmutable('+2 days'))->format('Y-m-d\TH:i');
$past = (new DateTimeImmutable('-1 day'))->format('Y-m-d\TH:i');
$uuid = static fn (): string => sprintf('%04x%04x-%04x-4%03x-%04x-%04x%04x%04x', random_int(0, 65535), random_int(0, 65535), random_int(0, 65535), random_int(0, 4095),
    random_int(0, 16383) | 0x8000, random_int(0, 65535), random_int(0, 65535), random_int(0, 65535));
if ($decisionId !== null) {
    expectError($G, 'BA #7: tạo công việc với hạn trong quá khứ → từ chối', 'due_at',
        fn () => $svc->createAction((int) $decisionId, ['content' => 'Kiểm tra công tơ', 'assigned_to' => (string) KT, 'idempotency_key' => $uuid(), 'due_at' => $past]), 'quá khứ');
    $actionId = expectOk($G, 'BA #5 + #7: kỳ đã khóa, hạn tương lai → tạo công việc được',
        fn () => $svc->createAction((int) $decisionId, ['content' => 'Kiểm tra công tơ', 'assigned_to' => (string) KT, 'idempotency_key' => $uuid(), 'due_at' => $future]));
    $noDue = expectOk($G, 'BA #7: để trống hạn → vẫn hợp lệ',
        fn () => $svc->createAction((int) $decisionId, ['content' => 'Đối chiếu ảnh công tơ', 'assigned_to' => (string) KT, 'idempotency_key' => $uuid(), 'due_at' => '']));
    if ($actionId !== null) {
        expectOk($G, 'BA #7: sửa hạn việc ĐÃ CÓ sang quá khứ → vẫn như cũ (cho phép)', fn () => $svc->updateAction((int) $actionId, 'reschedule', $past));
        actAs(KT, 'ky_thuat');
        expectOk($G, 'BA #5: kỳ đã khóa → Kỹ thuật được giao bắt đầu công việc', fn () => $svc->updateAction((int) $actionId, 'start'));
        expectOk($G, 'BA #5: kỳ đã khóa → hoàn thành công việc', fn () => $svc->updateAction((int) $actionId, 'complete'));
        check($G, '… trạng thái công việc = hoàn thành, có audit', q($pdo, 'SELECT status FROM recommendation_actions WHERE id = ?', [$actionId]) === 'hoan_thanh'
            && (int) q($pdo, "SELECT COUNT(*) FROM audit_logs WHERE action = 'COMPLETE_RECOMMENDATION_ACTION' AND entity_id = ?", [(string) $actionId]) === 1);
        actAs(BQL, 'bql');
    }
    if ($noDue !== null) {
        expectOk($G, 'BA #5: kỳ đã khóa → hủy công việc', fn () => $svc->updateAction((int) $noDue, 'cancel'));
    }
}
$caseDecision = expectOk($G, 'BA #5: kỳ đã khóa → quyết định YÊU CẦU KIỂM TRA (tạo case cho Kỹ thuật)',
    fn () => $svc->decide($recS01['source_type'], (int) $recS01['source_id'], 'yeu_cau_kiem_tra', ['reason' => 'Đối chiếu hiện trường', 'content' => 'Chụp ảnh công tơ S01', 'assigned_to' => (string) KT]));
$caseId = (int) q($pdo, "SELECT id FROM inspection_cases WHERE alert_id = ? AND status = 'da_giao'", [$aS01]);
check($G, '… có case Đã giao cho cảnh báo S01', $caseDecision !== null && $caseId > 0);
expectError($G, 'BA #7: yêu cầu kiểm tra TẠO MỚI với hạn quá khứ → từ chối', 'due_at',
    fn () => (new AlertVerificationService())->request($aCc, 'Kiểm tra CC2305', (string) KT, 'token-khong-dung-den', $past), 'quá khứ');
expectOk($G, 'BA #7: sửa hạn case ĐANG MỞ sang quá khứ → vẫn như cũ (cho phép)', fn () => (new AlertVerificationService())->updateDueAt($aS01, $past));
check($G, 'BA #5: apartment_charges kỳ đã khóa KHÔNG đổi (so trước/sau)', chargesFingerprint($pdo, JUL) === $before
    && (int) q($pdo, 'SELECT COUNT(*) FROM apartment_charges WHERE billing_period_id = ?', [JUL]) === $chargeCount);
check($G, 'BA #5: kỳ vẫn Đã khóa; chỉ số kỳ khóa không đổi', (new BillingPeriodRepository())->find(JUL)['status'] === 'da_khoa'
    && (int) q($pdo, "SELECT COUNT(*) FROM meter_readings WHERE billing_period_id = ? AND status = 'da_xac_nhan'", [JUL]) === 8);
expectError($G, 'kỳ đã khóa: chỉ số vẫn không sửa được (không nới khóa kỳ)', '_',
    fn () => $readings->update($jul[1], ['current_reading' => '1801', 'note' => 'thử', 'version_token' => MeterReadingService::versionToken($readings->find($jul[1]))]), 'Kỳ đã khóa');

// =========================================================== L-02
$G = 'L02';
$task = (new App\Repositories\InspectionAssignmentNotificationRepository())->inspectionTask($caseId);
check($G, 'email giao việc (cảnh báo căn hộ): có mã căn + mã tòa', ($task['apartment_code'] ?? '') !== '' && ($task['building_code'] ?? '') === 'CHUNGCU-A', json_encode($task, JSON_UNESCAPED_UNICODE));
$newAlertId = (int) q($pdo, 'SELECT MAX(id) + 1 FROM alerts');
$pdo->exec('CREATE TEMPORARY TABLE tmp_alert AS SELECT * FROM alerts WHERE id = ' . $aCc);
$pdo->exec("UPDATE tmp_alert SET id = {$newAlertId}, apartment_id = NULL, meter_id = NULL, building_id = 1, alert_rule_id = NULL");
$cols = implode(', ', array_map(static fn ($c) => '`' . $c . '`', $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts' AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN)));
$pdo->exec("INSERT INTO alerts ({$cols}) SELECT {$cols} FROM tmp_alert");
$pdo->exec('DROP TEMPORARY TABLE tmp_alert');
$pdo->prepare("INSERT INTO inspection_cases (alert_id, content, assigned_to, status, created_by) VALUES (?, 'Kiểm tra toàn tòa', ?, 'da_giao', ?)")->execute([$newAlertId, KT, BQL]);
$bCase = (int) $pdo->lastInsertId();
$task = (new App\Repositories\InspectionAssignmentNotificationRepository())->inspectionTask($bCase);
check($G, 'L-02: cảnh báo cấp tòa (không có căn) → email vẫn có mã tòa', ($task['building_code'] ?? '') === 'CHUNGCU-A' && $task['apartment_code'] === null, json_encode($task, JSON_UNESCAPED_UNICODE));

// =========================================================== H-02: XUẤT CSV
$G = 'H02';
$base = ['period_id' => (string) JUL, 'building_id' => '', 'zone_id' => '', 'q' => '', 'meter_code' => '', 'utility_type' => '', 'status' => '', 'source' => '', 'sort' => 'period_desc', 'per_page' => '20'];
foreach ([[BQL, 'bql'], [KT, 'ky_thuat'], [KTO, 'ke_toan']] as [$uid, $role]) {
    actAs($uid, $role);
    $export = $readings->exportCsv($base);
    $lines = array_values(array_filter(explode("\r\n", substr($export['csv'], 3)), static fn ($l) => $l !== ''));
    $listed = $readings->list($base, 1, 500)['total'];
    check($G, "{$role}: CSV kỳ 07/2024 = đúng số dòng trang danh sách ({$listed}), có BOM + tiêu đề", str_starts_with($export['csv'], "\xEF\xBB\xBF")
        && array_slice(str_getcsv($lines[0]), 0, 5) === ['Kỳ', 'Tòa', 'Khu', 'Căn hộ', 'Công tơ'] && count($lines) - 1 === (int) $listed && $export['rows'] === (int) $listed && $export['truncated'] === false);
}
actAs(BQL, 'bql');
$export = $readings->exportCsv(['utility_type' => 'nuoc', 'period_id' => (string) JUL] + $base);
check($G, 'bộ lọc tiện ích = nước → chỉ dòng công tơ nước (4)', $export['rows'] === 4 && !str_contains($export['csv'], '-DIEN'));
$pdo->prepare("UPDATE meter_readings SET note = '=HYPERLINK(\"x\")' WHERE id = ?")->execute([$jul[2]]);
$export = $readings->exportCsv($base);
check($G, 'ô ghi chú bắt đầu bằng "=" được vô hiệu (chống chèn công thức)', str_contains($export['csv'], "'=HYPERLINK") && !preg_match('/(^|,)=HYPERLINK/m', $export['csv']));
$routes = (string) file_get_contents(dirname(__DIR__) . '/routes/web.php');
check($G, 'route /readings/export đứng trước /readings/{id} và không còn route /readings trùng',
    strpos($routes, "'/readings/export'") !== false && strpos($routes, "'/readings/export'") < strpos($routes, "'/readings/{id}'")
    && substr_count($routes, "get('/readings', [") + substr_count($routes, "'/readings',\n") === 1);

// =========================================================== H-05: NGƯỠNG BẬT (giá trị thử, KHÔNG phải ngưỡng BA)
$G = 'H05-ON';
actAs(BQL, 'bql');
$aug = (new BillingPeriodService())->create(['month' => '8', 'year' => '2024', 'start_date' => '', 'end_date' => '', 'reading_due_date' => '']);
$AUG = (int) ($aug['id'] ?? q($pdo, "SELECT id FROM billing_periods WHERE period_code = '08/2024'"));
check($G, 'fixture: tạo kỳ 08/2024 đang Mở', $AUG > 0);
anomalyConfig(['dien' => '400', 'nuoc' => null], null);
check($G, 'bật ngưỡng tuyệt đối điện 400 kWh (giá trị thử) → enabled', ReadingAnomalyGuard::enabled());
actAs(KT, 'ky_thuat');
expectError($G, 'nhập tay: S01 điện 550 kWh > 400, thiếu lý do → yêu cầu lý do (không lưu)', ReadingAnomalyGuard::REASON_FIELD,
    fn () => $readings->create($AUG, 3, ['current_reading' => '1350', 'note' => '']), 'vượt ngưỡng 400');
check($G, '… không có dòng nào được lưu', (int) q($pdo, 'SELECT COUNT(*) FROM meter_readings WHERE billing_period_id = ? AND meter_id = 3', [$AUG]) === 0);
$r = expectOk($G, 'nhập tay: có lý do → lưu được', fn () => $readings->create($AUG, 3, ['current_reading' => '1350', 'note' => 'Mở thêm quầy', 'anomaly_reason' => 'Cửa hàng chạy máy lạnh cả tháng']));
if ($r !== null) {
    $saved = $readings->find((int) $r['id']);
    $audit = lastAuditValue($pdo, 'CREATE_METER_READING', (int) $r['id']);
    check($G, '… lý do nối vào ghi chú + audit có cảnh báo và lý do', $saved['note'] === 'Mở thêm quầy | [Vượt ngưỡng] Cửa hàng chạy máy lạnh cả tháng'
        && ($audit['anomaly']['reason'] ?? '') === 'Cửa hàng chạy máy lạnh cả tháng' && str_contains((string) ($audit['anomaly']['warning'] ?? ''), '550.00'), json_encode($audit['anomaly'] ?? null, JSON_UNESCAPED_UNICODE));
}
$r1 = expectOk($G, 'nhập tay dưới ngưỡng (BT1 300 kWh) → không cần lý do, ghi chú giữ nguyên', fn () => $readings->create($AUG, 1, ['current_reading' => '2100', 'note' => '']));
if ($r1 !== null) {
    check($G, '… ghi chú trống, audit không có "anomaly"', $readings->find((int) $r1['id'])['note'] === null && !array_key_exists('anomaly', lastAuditValue($pdo, 'CREATE_METER_READING', (int) $r1['id'])));
    $tok = MeterReadingService::versionToken($readings->find((int) $r1['id']));
    expectError($G, 'sửa: lên 900 kWh > 400, thiếu lý do vượt ngưỡng → từ chối', ReadingAnomalyGuard::REASON_FIELD,
        fn () => $readings->update((int) $r1['id'], ['current_reading' => '2700', 'note' => 'Đọc lại', 'version_token' => $tok]), 'vượt ngưỡng');
    expectOk($G, 'sửa: có lý do → lưu', fn () => $readings->update((int) $r1['id'], ['current_reading' => '2700', 'note' => 'Đọc lại', 'anomaly_reason' => 'Đã xác minh ảnh', 'version_token' => $tok]));
    check($G, '… ghi chú = lý do sửa | [Vượt ngưỡng] lý do; audit UPDATE có anomaly', $readings->find((int) $r1['id'])['note'] === 'Đọc lại | [Vượt ngưỡng] Đã xác minh ảnh'
        && (lastAuditValue($pdo, 'UPDATE_METER_READING', (int) $r1['id'])['anomaly']['reason'] ?? '') === 'Đã xác minh ảnh');
}
anomalyConfig(['dien' => null, 'nuoc' => null], '3');
expectError($G, 'ngưỡng tỉ lệ ×3 kỳ trước: CC-2305 điện 07=150 → 08=1000 kWh (> 450), thiếu lý do → yêu cầu lý do', ReadingAnomalyGuard::REASON_FIELD,
    fn () => $readings->create($AUG, 5, ['current_reading' => '1600', 'note' => '']), 'lần kỳ trước');
expectOk($G, 'ngưỡng tỉ lệ ×3: 08 = 400 kWh (≤ 450) → không cần lý do', fn () => $readings->create($AUG, 5, ['current_reading' => '1000', 'note' => '']));
check($G, 'chỉ số đã lưu trước khi bật ngưỡng không bị kiểm tra lại (07/2024 giữ nguyên ghi chú)', q($pdo, 'SELECT note FROM meter_readings WHERE id = ?', [$jul[1]]) === null);

// Import: cột tùy chọn "Lý do vượt ngưỡng điện"
anomalyConfig(['dien' => '400', 'nuoc' => null], null);
$cc2306 = (string) q($pdo, 'SELECT current_reading FROM meter_readings WHERE meter_id = 7 AND billing_period_id = ?', [JUL]);
$cc2306w = (string) q($pdo, 'SELECT current_reading FROM meter_readings WHERE meter_id = 8 AND billing_period_id = ?', [JUL]);
$s01w = (string) q($pdo, 'SELECT current_reading FROM meter_readings WHERE meter_id = 4 AND billing_period_id = ?', [JUL]);
$mkXlsx = static function (array $rows, bool $withReason): string {
    $path = tempnam(sys_get_temp_dir(), 'p2imp') . '.xlsx';
    $headers = config('readings.import.headers');
    if ($withReason) {
        $headers[] = 'Lý do vượt ngưỡng điện';
    }
    XlsxWriter::write($path, array_merge([$headers], $rows));

    return $path;
};
$upload = static fn (int $periodId, string $path): int => (new ReadingImportService())->upload($periodId, ['name' => 'chi_so.xlsx', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)]);
$csd7 = rtrim(rtrim($cc2306, '0'), '.');
$csc7 = (string) ((float) $cc2306 + 500);
$csd8 = rtrim(rtrim($cc2306w, '0'), '.');
$csd4 = rtrim(rtrim($s01w, '0'), '.');
actAs(KT, 'ky_thuat');
try {
    $batch = $upload($AUG, $mkXlsx([
        ['1', 'CC-2306', '', $csd7 === '' ? '0' : $csd7, $csc7, '', $csd8 === '' ? '0' : $csd8, (string) ((float) $cc2306w + 5), ''],
        ['2', 'S01', '', '', '', '', $csd4, (string) ((float) $s01w + 10), ''],
    ], false));
    $errs = implode(' | ', array_merge(...array_map(static fn ($r) => $r['errors'], (new ReadingImportService())->preview($batch)['analysis']['rows'])));
    check($G, 'import không có cột lý do: dòng điện vượt ngưỡng → lỗi dòng, chỉ ra cột cần ghi', str_contains($errs, 'vượt ngưỡng 400') && str_contains($errs, 'Lý do vượt ngưỡng điện'), $errs);
    (new ReadingImportService())->cancel($batch);
} catch (ValidationException $e) {
    check($G, 'import không có cột lý do: dòng điện vượt ngưỡng → lỗi dòng', false, json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
}
try {
    $batch = $upload($AUG, $mkXlsx([
        ['1', 'CC-2306', '', $csd7 === '' ? '0' : $csd7, $csc7, '', $csd8 === '' ? '0' : $csd8, (string) ((float) $cc2306w + 5), '', 'Thay đồng hồ tổng, đã xác minh'],
    ], true));
    $res = (new ReadingImportService())->confirm($batch, false);
    $note7 = q($pdo, 'SELECT note FROM meter_readings WHERE meter_id = 7 AND billing_period_id = ?', [$AUG]);
    $note8 = q($pdo, 'SELECT note FROM meter_readings WHERE meter_id = 8 AND billing_period_id = ?', [$AUG]);
    $imp = lastAuditValue($pdo, 'IMPORT_METER_READINGS', $batch);
    check($G, 'import có cột lý do → lưu; ghi chú điện = [Vượt ngưỡng] lý do; nước (không vượt) giữ trống; audit có anomalies',
        $res['saved'] === 2 && $note7 === '[Vượt ngưỡng] Thay đồng hồ tổng, đã xác minh' && $note8 === null && count($imp['anomalies'] ?? []) === 1,
        json_encode([$res, $note7, $note8, $imp['anomalies'] ?? null], JSON_UNESCAPED_UNICODE));
} catch (ValidationException $e) {
    check($G, 'import có cột lý do → lưu', false, json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
}
anomalyConfig(['dien' => null, 'nuoc' => null], null);
check($G, 'tắt lại ngưỡng → enabled = false', ReadingAnomalyGuard::enabled() === false);

// =========================================================== C-01 / C-02 (tiến trình riêng; DB tạm bị DROP cột ở cuối)
$G = 'C01-C02';
$worker = static function (string ...$args) use ($testDb): array {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/support/phase2_worker.php') . ' ' . escapeshellarg($testDb) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $raw = shell_exec($cmd . ' 2>&1');

    return json_decode((string) $raw, true) ?? ['ok' => false, 'raw' => $raw];
};
$o = $worker('c02', (string) $aCc);
check($G, 'C-02: DB thiếu inspection_cases.due_at → tạo yêu cầu kiểm tra vẫn chạy (không ghi hạn)', ($o['checks']['request'] ?? '') === 'ok', json_encode($o, JSON_UNESCAPED_UNICODE));
check($G, 'C-02: … sửa hạn → báo rõ "chưa hỗ trợ hạn xử lý" (không lỗi SQL)', str_contains((string) ($o['checks']['updateDueAt'] ?? ''), 'chưa hỗ trợ hạn xử lý'), json_encode($o, JSON_UNESCAPED_UNICODE));
$o = $worker('c01');
check($G, 'C-01: DB thiếu users.email → danh sách / chi tiết / sửa người dùng vẫn chạy', ($o['checks'] ?? []) === ['findPublic' => 'ok', 'search' => 'ok', 'update' => 'ok'], json_encode($o, JSON_UNESCAPED_UNICODE));

// ===========================================================
$pass = 0;
$current = '';
foreach ($results as [$g, $n, $ok, $d]) {
    if ($g !== $current) {
        echo "\n[{$g}]\n";
        $current = $g;
    }
    echo ($ok ? '  PASS ' : '  FAIL ') . $n . ($ok || $d === '' ? '' : "  -> {$d}") . "\n";
    $pass += $ok ? 1 : 0;
}
$total = count($results);
echo "\n{$pass}/{$total} PASS (phase 2 service test, db={$testDb})\n";
exit($pass === $total ? 0 : 1);
