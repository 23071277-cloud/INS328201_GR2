<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\BaseService;
use App\Core\Decimal;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Repositories\AuditLogRepository;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\MeterReadingRepository;
use App\Repositories\MeterRepository;

/**
 * FN-04.02 Nhập chỉ số thủ công, FN-04.07 Sửa trước khoá kỳ, FN-04.09 Tra cứu.
 * CSĐ do hệ thống xác định (previousReading), CL do server tính - không tin dữ liệu client.
 */
class MeterReadingService extends BaseService
{
    private MeterReadingRepository $readings;
    private BillingPeriodRepository $periods;
    private MeterRepository $meters;
    private MeterReadingValidator $validator;

    public function __construct()
    {
        $this->readings = new MeterReadingRepository();
        $this->periods = new BillingPeriodRepository();
        $this->meters = new MeterRepository();
        $this->validator = new MeterReadingValidator();
    }

    /**
     * CSĐ của công tơ cho kỳ [TL 2.1; SL FN-04.01 "CSĐ = CSC đã xác nhận kỳ trước"]:
     * - chỉ số gần nhất ở kỳ trước ĐÃ XÁC NHẬN -> CSC của nó;
     * - chưa từng có chỉ số -> chỉ số khởi tạo của công tơ ([ĐX] FN-02.05);
     * - chỉ số kỳ trước còn NHÁP -> không xác định được: tài liệu [ĐX] để trống CSĐ + cờ
     *   "cần nhập CSĐ", nhưng schema previous_reading NOT NULL và không có cờ -> BLOCKED B7.
     * @return array{cents:?int,value:?string,source:string,from_period:?string,blocked:?string}
     */
    public function previousReading(array $meter, array $period): array
    {
        $latest = $this->readings->latestBefore((int) $meter['id'], (string) $period['start_date']);

        if ($latest === null) {
            $cents = Decimal::toCents((string) ($meter['initial_reading'] ?? '0')) ?? 0;

            return ['cents' => $cents, 'value' => Decimal::fromCents($cents), 'source' => 'initial', 'from_period' => null, 'blocked' => null];
        }
        if ($latest['status'] !== 'da_xac_nhan') {
            return ['cents' => null, 'value' => null, 'source' => 'blocked', 'from_period' => $latest['period_code'], 'blocked' => sprintf(
                'Chỉ số kỳ %s của công tơ chưa được BQL xác nhận nên chưa xác định được CSĐ. nhưng hệ thống chưa hỗ trợ. Vui lòng duyệt chỉ số kỳ %s trước.',
                $latest['period_code'],
                $latest['period_code']
            )];
        }

        $cents = Decimal::toCents((string) $latest['current_reading']) ?? 0;

        return ['cents' => $cents, 'value' => Decimal::fromCents($cents), 'source' => 'reading', 'from_period' => $latest['period_code'], 'blocked' => null];
    }

    /**
     * Version token chống ghi đè đồng thời (sửa/duyệt): hash nội dung + updated_at.
     * Không dùng riêng updated_at vì độ phân giải giây - 2 thao tác trong cùng giây vẫn phải bị phát hiện.
     */
    public static function versionToken(array $reading): string
    {
        return sha1(json_encode([
            (int) $reading['id'], (string) $reading['current_reading'], (string) $reading['consumption'], (string) $reading['status'],
            (string) ($reading['note'] ?? ''), (string) $reading['source'], (string) ($reading['confirmed_at'] ?? ''), (string) $reading['updated_at'],
        ]));
    }

    /** Thông tin công tơ + CSĐ cho form nhập (FN-04.02, UX: suy ra từ hệ thống). */
    public function entryContext(int $periodId, int $meterId): ?array
    {
        $period = $this->periods->find($periodId);
        $meter = $this->meterWithApartment($meterId);
        if ($period === null || $meter === null) {
            return null;
        }
        if (!$this->periods->meterEligible($meterId, $periodId)) {
            return null;
        }
        $existing = $this->readings->findByMeterPeriod($meterId, $periodId);
        $workflow = $existing === null ? null : $this->workflowState($existing);

        return ['period' => $period, 'meter' => $meter, 'previous' => $this->previousReading($meter, $period),
            'existing_id' => $existing !== null ? true : null,
            'existing_reading' => $existing,
            'existing_state' => $workflow['state'] ?? null,
            'existing_version_token' => $existing !== null ? self::versionToken($existing) : null,
            'return_reason' => $workflow['return_reason'] ?? null];
    }

    public function pendingMeters(int $periodId): array
    {
        return $this->periods->pendingMeters($periodId);
    }

    public function draftCountForPeriod(int $periodId): int
    {
        $count = 0;
        foreach ($this->readings->submissionCandidatesForPeriod($periodId) as $reading) {
            if (($reading['status'] ?? '') === 'nhap'
                && $this->workflowState($reading)['state'] === 'draft') {
                $count++;
            }
        }

        return $count;
    }



    
/**
 * Danh sách công tơ và trạng thái nhập chỉ số
 * trong một kỳ thu phí.
 *
 * Chỉ đọc dữ liệu, không thay đổi database.
 */
public function worklist(array $period): array
{
    $rows = [];

    foreach (
        $this->readings->worklistOfPeriod(
            (int) $period['id']
        ) as $row
    ) {
        if ($row['reading_id'] !== null) {
            $row['version_token'] = self::versionToken([
                'id' => $row['reading_id'],
                'current_reading' => $row['current_reading'],
                'consumption' => $row['consumption'],
                'status' => $row['reading_status'],
                'note' => $row['reading_note'],
                'source' => $row['reading_source'],
                'confirmed_at' => $row['reading_confirmed_at'],
                'updated_at' => $row['reading_updated_at'],
            ]);

            $row += $this->workflowState($row);

            $row['previous'] = [
                'value' => \App\Core\Decimal::fromCents(
                    \App\Core\Decimal::toCents(
                        (string) $row['previous_reading']
                    ) ?? 0
                ),
                'source' => 'saved',
                'from_period' => null,
                'blocked' => null,
            ];
        } else {
            $row['state'] = 'chua_ghi';
            $row['return_reason'] = null;
            $row['previous'] = $this->previousReading(
                $row,
                $period
            );
        }

        $rows[] = $row;
    }

    return $rows;
}


    /**
     * Worklist màn Nhập chỉ số (UX, chỉ đọc): mỗi công tơ kèm trạng thái ghi số của kỳ.
     * Trạng thái suy ra từ dữ liệu hiện có, KHÔNG thêm trạng thái nghiệp vụ mới:
     *   chua_ghi    - chưa có chỉ số trong kỳ (CSĐ do previousReading xác định; có thể bị chặn B7)
     *   draft       - đã lưu Nháp, chưa gửi BQL
     *   nhap        - đã gửi, đang chờ BQL duyệt (legacy nháp được xem là đã gửi)
     *   da_xac_nhan - BQL đã duyệt
     * @return list<array<string,mixed>>
     */
    
public function list(array $filters, int $page, ?int $perPage = null, string $sort = 'period_desc'): array
{
    foreach (['period_id', 'building_id', 'zone_id'] as $key) {
        $value = $filters[$key] ?? '';
        $filters[$key] = $this->isPositiveInt($value) ? $value : '';
    }

    $filters['utility_type'] = array_key_exists(
        $filters['utility_type'],
        config('master_data.utility_type')
    ) ? $filters['utility_type'] : '';

    $filters['status'] = in_array(
        $filters['status'],
        ['action', 'draft', 'nhap', 'returned', 'da_xac_nhan'],
        true
    ) ? $filters['status'] : '';

    $filters['source'] = array_key_exists(
        $filters['source'],
        config('readings.reading_source')
    ) ? $filters['source'] : '';

    return $this->readings->search(
        $filters,
        $page,
        $perPage ?? (int) config('master_data.per_page', 20),
        $sort
    );
}


    /**
     * H-02: CSV danh sách chỉ số theo đúng bộ lọc trang danh sách (dùng lại list(), không thêm quyền xem mới).
     * Giới hạn EXPORT_MAX_ROWS dòng; vượt thì cắt và báo truncated = true.
     * @return array{csv:string, rows:int, truncated:bool}
     */
    public const EXPORT_MAX_ROWS = 20000;

    public function exportCsv(array $filters, string $sort = 'period_desc'): array
    {
        $status = config('readings.worklist_status');
        $sources = config('readings.reading_source');
        $utilities = config('master_data.utility_type');
        $lines = [];
        $truncated = false;
        $page = 1;
        do {
            $pager = $this->list($filters, $page, 500, $sort);
            foreach ($pager['data'] as $r) {
                if (count($lines) >= self::EXPORT_MAX_ROWS) {
                    $truncated = true;
                    break 2;
                }
                $lines[] = [
                    \App\Support\CsvWriter::text($r['period_code']),
                    \App\Support\CsvWriter::text($r['building_code']),
                    \App\Support\CsvWriter::text($r['zone_code'] ?? ''),
                    \App\Support\CsvWriter::text($r['apartment_code']),
                    \App\Support\CsvWriter::text($r['meter_code']),
                    \App\Support\CsvWriter::text((string) ($utilities[$r['utility_type']] ?? $r['utility_type'])),
                    \App\Support\CsvWriter::number($r['previous_reading']),
                    \App\Support\CsvWriter::number($r['current_reading']),
                    \App\Support\CsvWriter::number($r['consumption']),
                    \App\Support\CsvWriter::text((string) ($status[self::exportState($r)] ?? '')),
                    \App\Support\CsvWriter::text((string) ($sources[$r['source']] ?? $r['source'])),
                    \App\Support\CsvWriter::text($r['entered_by_name'] ?? ''),
                    \App\Support\CsvWriter::text((string) $r['created_at']),
                    \App\Support\CsvWriter::text($r['note'] ?? ''),
                ];
            }
            $page++;
        } while ($page <= (int) $pager['last_page']);

        $header = ['Kỳ', 'Tòa', 'Khu', 'Căn hộ', 'Công tơ', 'Tiện ích', 'CSĐ', 'CSC', 'CL', 'Trạng thái', 'Nguồn', 'Người nhập', 'Thời điểm nhập', 'Ghi chú'];

        return ['csv' => \App\Support\CsvWriter::build($header, $lines), 'rows' => count($lines), 'truncated' => $truncated];
    }

    /** Trạng thái quy trình suy ra như màn hình danh sách: da_xac_nhan / returned / draft / nhap (chờ duyệt). */
    private static function exportState(array $r): string
    {
        if ($r['status'] === 'da_xac_nhan') {
            return 'da_xac_nhan';
        }
        if (($r['workflow_action'] ?? '') === 'RETURN_METER_READING') {
            return 'returned';
        }
        $wf = json_decode((string) ($r['workflow_value'] ?? ''), true);

        return is_array($wf) && ($wf['workflow_state'] ?? '') === 'draft' ? 'draft' : 'nhap';
    }

    /** Công tơ "Chưa ghi" nhập được (không bị chặn B7) kế tiếp sau $afterMeterId theo thứ tự worklist; quay vòng; null nếu hết. */
    public function nextPendingMeterId(array $period, int $afterMeterId): ?int
    {
        $worklist = $this->worklist($period);
        $candidates = array_values(array_filter($worklist, static fn (array $r): bool => $r['state'] === 'chua_ghi' && $r['previous']['blocked'] === null));
        if ($candidates === []) {
            return null;
        }
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $worklist);
        $position = array_search($afterMeterId, $ids, true);
        foreach ($candidates as $c) {
            if ($position === false || array_search((int) $c['id'], $ids, true) > $position) {
                return (int) $c['id'];
            }
        }

        return (int) $candidates[0]['id'];
    }

    /** FN-04.02: lưu chỉ số Nháp, nguồn thủ công. @return array{id:int,consumption:string} */
    public function create(int $periodId, int $meterId, array $input): array
    {
        if (!can('meter_readings.create')) {
            throw ValidationException::withMessage('Bạn không có quyền nhập chỉ số.');
        }
        $note = (string) ($input['note'] ?? '');
        (new Validator(['note' => $note]))->maxLength('note', 500, 'Ghi chú tối đa 500 ký tự.')->throwIfFails();

        return $this->transaction($this->readings, function () use ($periodId, $meterId, $input, $note): array {
            $period = $this->periods->findForUpdate($periodId); // tuần tự hoá với khoá kỳ (FN-05)
            if ($period === null) {
                throw ValidationException::withMessage('Kỳ ghi chỉ số không tồn tại.');
            }
            if (!BillingPeriodRepository::acceptsReadings($period)) {
                $message = $period['status'] === 'da_khoa'
                    ? 'Kỳ đã khóa, không thể thay đổi chỉ số.'
                    : 'Kỳ này không ở trạng thái cho phép thay đổi chỉ số.';
                throw ValidationException::withMessage($message);
            }
            $meter = $this->meterWithApartment($meterId);
            if ($meter === null) {
                throw ValidationException::withMessage('Công tơ không tồn tại.');
            }
            if (!$this->periods->meterEligible($meterId, $periodId)) {
                throw ValidationException::withMessage('Công tơ chưa đủ điều kiện ghi nhận trong kỳ này.');
            }

            $previous = $this->previousReading($meter, $period);
            $result = $this->validator->validate([
                'period' => $period, 'meter' => $meter, 'current_raw' => $input['current_reading'] ?? null,
                'previous_cents' => $previous['cents'], 'previous_blocked' => $previous['blocked'],
                'duplicate' => $this->readings->existsFor($meterId, $periodId),
            ]);
            $this->throwFirst($result['errors']);
            // H-05 / BA #2: vượt ngưỡng (nếu đã bật) → bắt buộc lý do; lý do nối vào ghi chú + audit
            $anomaly = ReadingAnomalyGuard::resolve(
                $this->anomalyWarning($meter, $period, (int) $result['consumption_cents']),
                (string) ($input[ReadingAnomalyGuard::REASON_FIELD] ?? ''),
                $this->nullIfEmpty($note)
            );

            $id = $this->readings->insertUnlessDuplicate([
                'meter_id' => $meterId,
                'billing_period_id' => $periodId,
                'previous_reading' => $previous['value'],
                'current_reading' => Decimal::fromCents($result['current_cents']),
                'consumption' => Decimal::fromCents($result['consumption_cents']),
                'status' => 'nhap',
                'source' => 'thu_cong',
                'import_batch_id' => null,
                'note' => $anomaly['note'],
                'entered_by' => $this->actorId(),
            ]);
            if ($id === null) {
                // 2 request đồng thời cùng công tơ/kỳ: UNIQUE (meter_id, billing_period_id) chặn bản thứ 2
                throw new ValidationException(['_' => ['Đã có chỉ số của công tơ này trong kỳ.']]);
            }

            $created = $this->readings->find($id);
            $created['workflow_state'] = 'draft';
            if ($anomaly['audit'] !== null) {
                $created['anomaly'] = $anomaly['audit'];
            }
            $this->audit('CREATE_METER_READING', 'meter_reading', $id, null, $created);

            return ['id' => $id, 'consumption' => Decimal::fromCents($result['consumption_cents'])];
        });
    }

    /**
     * FN-04.07 Sửa chỉ số trước khoá kỳ: CSC mới + lý do bắt buộc (VAL-04.15, lưu vào `note` theo COMMENT schema),
     * validate lại, tính lại CL, nguồn 'dieu_chinh'. Bản Đã xác nhận -> về Nháp chờ duyệt lại
     * ([ĐX] BR-41, [ASSUMPTION J-13]). Chống ghi đè đồng thời bằng version token.
     */
    public function update(int $id, array $input): bool
    {
        if (!can('meter_readings.update')) {
            throw ValidationException::withMessage('Bạn không có quyền cập nhật chỉ số.');
        }
        $reason = (string) ($input['note'] ?? '');
        $v = new Validator(['note' => $reason]);
        $v->required('note', 'Vui lòng nhập lý do điều chỉnh.')->maxLength('note', 500, 'Lý do tối đa 500 ký tự.')->throwIfFails();

        return $this->transaction($this->readings, function () use ($id, $input, $reason): bool {
            // Thứ tự khoá thống nhất: KỲ trước, CHỈ SỐ sau (như nhập/duyệt/import và tính phí FN-05).
            // Khoá ngược thứ tự gây deadlock với tính phí (ghi charge_tier_details lấy khoá S trên chỉ số qua FK).
            $plain = $this->readings->find($id);
            if ($plain === null) {
                throw ValidationException::withMessage('Chỉ số không tồn tại.');
            }
            $period = $this->periods->findForUpdate((int) $plain['billing_period_id']);
            $current = $this->readings->findForUpdate($id);
            if ($period === null || !BillingPeriodRepository::acceptsReadings($period)) {
                $message = ($period['status'] ?? '') === 'da_khoa'
                    ? 'Kỳ đã khóa, không thể thay đổi chỉ số.'
                    : 'Kỳ này không ở trạng thái cho phép thay đổi chỉ số.';
                throw ValidationException::withMessage($message);
            }
            if (($input['version_token'] ?? '') !== self::versionToken($current)) {
                throw ValidationException::withMessage('Dữ liệu đã bị người khác thay đổi sau khi bạn mở form. Vui lòng tải lại trang và nhập lại.');
            }
            if ($current['status'] === 'da_xac_nhan' && (auth_user()['role'] ?? '') !== 'bql') {
                throw ValidationException::withMessage('Chỉ BQL được điều chỉnh chỉ số đã duyệt.');
            }
            $meter = $this->meterWithApartment((int) $current['meter_id']);
            if (!$this->periods->meterEligible((int) $current['meter_id'], (int) $period['id'])) {
                throw ValidationException::withMessage('Công tơ không thuộc tập công tơ được phép thay đổi của kỳ này.');
            }

            $previousCents = Decimal::toCents((string) $current['previous_reading']);
            $result = $this->validator->validate([
                'period' => $period, 'meter' => $meter, 'current_raw' => $input['current_reading'] ?? null,
                'previous_cents' => $previousCents, 'previous_blocked' => null, 'duplicate' => false,
            ]);
            $this->throwFirst($result['errors']);
            $anomaly = ReadingAnomalyGuard::resolve( // H-05 / BA #2
                $this->anomalyWarning($meter, $period, (int) $result['consumption_cents']),
                (string) ($input[ReadingAnomalyGuard::REASON_FIELD] ?? ''),
                $reason
            );

            $changes = [
                'current_reading' => Decimal::fromCents($result['current_cents']),
                'consumption' => Decimal::fromCents($result['consumption_cents']),
                'note' => (string) $anomaly['note'],
            ];
            $workflow = (new AuditLogRepository())->latestForEntity('meter_reading', (string) $id, [
                'CREATE_METER_READING', 'UPDATE_METER_READING', 'SUBMIT_METER_READING', 'RESUBMIT_METER_READING',
                'APPROVE_METER_READING', 'RETURN_METER_READING',
            ]);
            $resubmitting = ($workflow['action'] ?? '') === 'RETURN_METER_READING';
            $workflowPayload = json_decode((string) ($workflow['new_value'] ?? ''), true);
            $preserveDraft = !$resubmitting && is_array($workflowPayload) && ($workflowPayload['workflow_state'] ?? '') === 'draft';
            if ($this->diff($current, $changes) === []) {
                if ($resubmitting) {
                    $this->audit('RESUBMIT_METER_READING', 'meter_reading', $id, ['status' => 'returned'], [
                        'status' => 'nhap',
                        'reason' => $reason,
                        'current_reading' => $current['current_reading'],
                        'consumption' => $current['consumption'],
                        'workflow_state' => 'pending',
                    ]);
                    return true;
                }
                return false;
            }
            $changes['source'] = 'dieu_chinh';
            if ($current['status'] === 'da_xac_nhan') {
                $changes += ['status' => 'nhap', 'confirmed_by' => null, 'confirmed_at' => null]; // BR-41 [ĐX]
            }

            $this->readings->updateById($id, $changes);
            $changes['workflow_state'] = $resubmitting ? 'pending' : ($preserveDraft ? 'draft' : 'pending');
            if ($anomaly['audit'] !== null) {
                $changes['anomaly'] = $anomaly['audit'];
            }
            $this->audit($resubmitting ? 'RESUBMIT_METER_READING' : 'UPDATE_METER_READING',
                'meter_reading', $id, array_intersect_key($current, $changes), $changes);

            return true;
        });
    }

    public function submit(int $id, string $versionToken): void
    {
        if (!can('meter_readings.create')) {
            throw ValidationException::withMessage('Bạn không có quyền gửi chỉ số để duyệt.');
        }
        $this->transaction($this->readings, function () use ($id, $versionToken): void {
            $plain = $this->readings->find($id);
            if ($plain === null) {
                throw ValidationException::withMessage('Chỉ số không tồn tại.');
            }
            $period = $this->periods->findForUpdate((int) $plain['billing_period_id']);
            $reading = $this->readings->findForUpdate($id);
            if ($period === null || !BillingPeriodRepository::acceptsReadings($period)) {
                throw ValidationException::withMessage('Kỳ này không cho phép gửi chỉ số để duyệt.');
            }
            if ($reading === null || (int) $reading['billing_period_id'] !== (int) $period['id']) {
                throw ValidationException::withMessage('Chỉ số không tồn tại trong kỳ.');
            }
            if ($reading['status'] !== 'nhap' || $this->workflowState($reading)['state'] !== 'draft') {
                throw ValidationException::withMessage('Chỉ số không còn ở trạng thái Nháp để gửi duyệt.');
            }
            if (!$this->periods->meterEligible((int) $reading['meter_id'], (int) $period['id'])) {
                throw ValidationException::withMessage('Công tơ không thuộc tập công tơ đủ điều kiện của kỳ.');
            }
            if ($versionToken !== self::versionToken($reading)) {
                throw ValidationException::withMessage('Chỉ số đã thay đổi. Vui lòng tải lại trước khi gửi duyệt.');
            }

            $this->audit('SUBMIT_METER_READING', 'meter_reading', $id,
                ['status' => 'nhap', 'workflow_state' => 'draft'],
                ['status' => 'nhap', 'workflow_state' => 'pending', 'submitted_at' => date('Y-m-d H:i:s')]
            );
        });
    }

    /**
     * Submit every currently valid draft for one period in one transaction.
     * Invalid and non-draft entries are reported without blocking other drafts.
     *
     * @return array{submitted:int,skipped:int,failed:int,details:list<array{meter:string,result:string,reason:string}>}
     */
    public function submitAllDrafts(int $periodId): array
    {
        if (!can('meter_readings.create')) {
            throw ValidationException::withMessage('Bạn không có quyền gửi chỉ số để duyệt.');
        }

        return $this->transaction($this->readings, function () use ($periodId): array {
            $period = $this->periods->findForUpdate($periodId);
            if ($period === null) {
                throw ValidationException::withMessage('Kỳ ghi chỉ số không tồn tại.');
            }
            if (!BillingPeriodRepository::acceptsReadings($period)) {
                throw ValidationException::withMessage('Kỳ này không cho phép gửi chỉ số để duyệt.');
            }

            $result = ['submitted' => 0, 'skipped' => 0, 'failed' => 0, 'details' => []];
            foreach ($this->readings->submissionCandidatesForPeriod($periodId) as $candidate) {
                $meterLabel = (string) ($candidate['meter_code'] ?? ('#' . $candidate['meter_id']));
                $status = (string) ($candidate['status'] ?? '');
                if ($status === 'da_xac_nhan') {
                    $this->recordSubmitAllSkip($result, $meterLabel, 'Chỉ số đã được BQL duyệt.');
                    continue;
                }
                if ($status !== 'nhap') {
                    $this->recordSubmitAllFailure($result, $meterLabel, 'Trạng thái chỉ số không hợp lệ.');
                    continue;
                }
                $state = $this->workflowState($candidate)['state'];
                if ($state === 'returned') {
                    $this->recordSubmitAllSkip($result, $meterLabel, 'Chỉ số đã bị trả lại; cần sửa và gửi lại riêng.');
                    continue;
                }
                if ($state !== 'draft') {
                    $this->recordSubmitAllSkip($result, $meterLabel, 'Chỉ số không còn ở trạng thái Nháp (có thể đã gửi BQL duyệt).');
                    continue;
                }

                $lockedReading = $this->readings->findForUpdate((int) $candidate['id']);
                $reading = $lockedReading === null ? null : $this->readings->findDetailed((int) $candidate['id']);
                if ($reading === null || (int) $reading['billing_period_id'] !== $periodId) {
                    $this->recordSubmitAllFailure($result, $meterLabel, 'Không tìm thấy chỉ số thuộc kỳ này.');
                    continue;
                }
                if (($reading['status'] ?? '') !== 'nhap' || $this->workflowState($reading)['state'] !== 'draft') {
                    $this->recordSubmitAllSkip($result, $meterLabel, 'Chỉ số đã thay đổi trạng thái; không gửi trùng.');
                    continue;
                }

                $meterId = (int) $reading['meter_id'];
                if (!$this->periods->meterEligible($meterId, $periodId)) {
                    $this->recordSubmitAllFailure($result, $meterLabel, 'Công tơ không đủ điều kiện trong kỳ này.');
                    continue;
                }
                $meter = $this->meterWithApartment($meterId);
                if ($meter === null) {
                    $this->recordSubmitAllFailure($result, $meterLabel, 'Không tìm thấy công tơ hoặc căn hộ.');
                    continue;
                }

                $previousCents = Decimal::toCents((string) ($reading['previous_reading'] ?? ''));
                $validated = $this->validator->validate([
                    'period' => $period,
                    'meter' => $meter,
                    'current_raw' => isset($reading['current_reading']) ? (string) $reading['current_reading'] : null,
                    'previous_cents' => $previousCents,
                    'previous_blocked' => $previousCents === null ? 'Không xác định được chỉ số đầu của bản ghi.' : null,
                    'duplicate' => false,
                ]);
                $errors = array_column($validated['errors'], 'message');
                if ($errors === [] && Decimal::toCents((string) ($reading['consumption'] ?? '')) !== $validated['consumption_cents']) {
                    $errors[] = 'Sản lượng lưu không khớp với chỉ số đầu/cuối; cần kiểm tra và sửa bản ghi.';
                }
                if ($errors !== []) {
                    $this->recordSubmitAllFailure($result, $meterLabel, implode(' ', $errors));
                    continue;
                }

                $this->audit('SUBMIT_METER_READING', 'meter_reading', (int) $reading['id'],
                    ['status' => 'nhap', 'workflow_state' => 'draft'],
                    ['status' => 'nhap', 'workflow_state' => 'pending', 'submitted_at' => date('Y-m-d H:i:s')]
                );
                $result['submitted']++;
                $result['details'][] = ['meter' => $meterLabel, 'result' => 'submitted', 'reason' => 'Đã gửi BQL duyệt.'];
            }

            return $result;
        });
    }

    private function recordSubmitAllSkip(array &$result, string $meter, string $reason): void
    {
        $result['skipped']++;
        $result['details'][] = ['meter' => $meter, 'result' => 'skipped', 'reason' => $reason];
    }

    private function recordSubmitAllFailure(array &$result, string $meter, string $reason): void
    {
        $result['failed']++;
        $result['details'][] = ['meter' => $meter, 'result' => 'failed', 'reason' => $reason];
    }

    public function find(int $id): ?array
    {
        $reading = $this->readings->findDetailed($id);
        if ($reading !== null) {
            $reading['version_token'] = self::versionToken($reading);
            $reading += $this->workflowState($reading);
        }

        return $reading;
    }

    public function canEdit(array $reading): bool
    {
        return BillingPeriodRepository::acceptsReadings(['status' => $reading['period_status'] ?? null])
            && can('meter_readings.update')
            && ($reading['status'] !== 'da_xac_nhan' || (auth_user()['role'] ?? '') === 'bql');
    }

    public function detail(int $id): ?array
    {
        $reading = $this->find($id);
        if ($reading !== null) {
            $reading['history'] = (new AuditLogRepository())->forEntity('meter_reading', (string) $id);
        }

        return $reading;
    }

    /** Công tơ kèm trạng thái căn hộ (VAL-04.05). */
    public function meterWithApartment(int $meterId): ?array
    {
        $meter = $this->meters->findDetailed($meterId);

        return $meter;
    }

    /**
     * H-05: câu cảnh báo vượt ngưỡng cho CL mới (null khi ngưỡng tắt / không vượt).
     * CL kỳ trước = CL của chỉ số gần nhất trước kỳ này của cùng công tơ. Không đọc DB khi ngưỡng đang tắt.
     */
    public function anomalyWarning(array $meter, array $period, int $consumptionCents): ?string
    {
        if (!ReadingAnomalyGuard::enabled()) {
            return null;
        }
        $latest = $this->readings->latestBefore((int) $meter['id'], (string) $period['start_date']);
        $previous = $latest !== null && $latest['consumption'] !== null ? Decimal::toCents((string) $latest['consumption']) : null;

        return ReadingAnomalyGuard::warning((string) $meter['utility_type'], $consumptionCents, $previous);
    }

    /** Lỗi đầu tiên -> ValidationException; lỗi CSC < CSĐ kèm khoá 'meter_reset' cho giao diện FN-04.06. */
    private function throwFirst(array $errors): void
    {
        if ($errors === []) {
            return;
        }
        $first = $errors[0];
        $payload = [$first['field'] => [$first['message']]];
        if ($first['meter_reset']) {
            $payload['meter_reset'] = ['1'];
        }

        throw new ValidationException($payload);
    }

    /** The persisted reading enum remains unchanged; return state is represented in immutable audit history. */
    private function workflowState(array $reading): array
    {
        $status = $reading['status'] ?? $reading['reading_status'] ?? null;
        if (!in_array($status, ['nhap', 'da_xac_nhan'], true)) {
            throw ValidationException::withMessage('Không xác định được trạng thái chỉ số.', 'status');
        }
        if (!array_key_exists('workflow_action', $reading) && isset($reading['id'])) {
            $latest = (new AuditLogRepository())->latestForEntity('meter_reading', (string) $reading['id'], [
                'CREATE_METER_READING', 'UPDATE_METER_READING', 'SUBMIT_METER_READING',
                'RESUBMIT_METER_READING', 'APPROVE_METER_READING', 'RETURN_METER_READING',
            ]);
            $reading['workflow_action'] = $latest['action'] ?? null;
            $reading['workflow_value'] = $latest['new_value'] ?? null;
        }
        $isReturned = $status === 'nhap'
            && ($reading['workflow_action'] ?? '') === 'RETURN_METER_READING';
        if ($status === 'da_xac_nhan') {
            $state = 'da_xac_nhan';
        } elseif ($isReturned) {
            $state = 'returned';
        } elseif (($reading['workflow_action'] ?? '') === 'CREATE_METER_READING'
            || in_array(($reading['workflow_action'] ?? ''), ['UPDATE_METER_READING', 'RESUBMIT_METER_READING'], true)) {
            $payload = json_decode((string) ($reading['workflow_value'] ?? ''), true);
            $state = is_array($payload) && ($payload['workflow_state'] ?? '') === 'draft' ? 'draft' : 'nhap';
        } else {
            $state = 'nhap';
        }
        $payload = json_decode((string) ($reading['workflow_value'] ?? ''), true);

        return [
            'state' => $state,
            'is_returned' => $isReturned,
            'return_reason' => $isReturned && is_array($payload) ? (string) ($payload['reason'] ?? '') : null,
        ];
    }
}
