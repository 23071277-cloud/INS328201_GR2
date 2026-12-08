<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\BaseService;
use App\Core\ValidationException;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\MeterReadingRepository;

/**
 * FN-04.08 Phê duyệt dữ liệu chỉ số | [TL] 2.3 "Chỉ số công tơ: BQL View, Approve"; 2.4 chỉ dữ liệu
 * đã xác nhận được dùng (BR-11). Duyệt từng bản hoặc theo lô ([ĐX], J-13).
 *
 * An toàn: một transaction, khoá từng bản (SELECT ... FOR UPDATE) - bản nào không hợp lệ thì
 * BỎ QUA kèm lý do (lô có xung đột từng phần), bản khác vẫn duyệt:
 *   - đã được duyệt (2 BQL duyệt cùng lúc / duyệt lại) ;
 *   - đã bị sửa sau khi BQL mở màn hình (version token = hash nội dung) - "duyệt trong lúc sửa";
 *   - không thuộc kỳ / kỳ đã khoá.
 * "Trả lại" được ghi nhận bằng audit action + lý do; không cần thêm cột hoặc thay đổi schema.
 */
class ReadingApprovalService extends BaseService
{
    private MeterReadingRepository $readings;
    private BillingPeriodRepository $periods;

    public function __construct()
    {
        $this->readings = new MeterReadingRepository();
        $this->periods = new BillingPeriodRepository();
    }

    public function drafts(int $periodId, bool $zeroOnly): array
    {
        return array_map(static fn (array $r): array => $r + ['version_token' => MeterReadingService::versionToken($r)],
            $this->readings->draftsOfPeriod($periodId, $zeroOnly));
    }

    /**
     * @param array<int|string, string> $items reading_id => version token lúc BQL xem (MeterReadingService::versionToken)
     * @return array{approved: int[], skipped: array<int, string>}
     */
    public function approve(int $periodId, array $items): array
    {
        if (!can('meter_readings.approve')) {
            throw ValidationException::withMessage('Bạn không có quyền duyệt chỉ số.');
        }
        if ($items === []) {
            throw ValidationException::withMessage('Vui lòng chọn ít nhất một chỉ số để duyệt.');
        }

        $result = $this->transaction($this->readings, function () use ($periodId, $items): array {
            $period = $this->periods->findForUpdate($periodId);
            if ($period === null) {
                throw ValidationException::withMessage('Kỳ ghi chỉ số không tồn tại.');
            }
            if (!BillingPeriodRepository::acceptsReadings($period)) {
                throw ValidationException::withMessage('Kỳ này không ở trạng thái cho phép duyệt chỉ số.');
            }

            $approved = [];
            $skipped = [];
            $now = date('Y-m-d H:i:s');
            ksort($items); // khoá theo thứ tự id cố định -> tránh deadlock giữa 2 lô
            foreach ($items as $id => $token) {
                $id = (int) $id;
                $reading = $this->readings->findForUpdate($id);
                if ($reading === null || (int) $reading['billing_period_id'] !== $periodId) {
                    $skipped[$id] = 'Không tồn tại trong kỳ này.';
                    continue;
                }
                if (!$this->periods->meterEligible((int) $reading['meter_id'], $periodId)) {
                    $skipped[$id] = 'Công tơ không thuộc tập công tơ được phép thay đổi của kỳ này.';
                    continue;
                }
                if ($reading['status'] !== 'nhap') {
                    $skipped[$id] = 'Đã được duyệt trước đó.';
                    continue;
                }
                $workflow = (new \App\Repositories\AuditLogRepository())->latestForEntity('meter_reading', (string) $id, [
                    'CREATE_METER_READING', 'UPDATE_METER_READING', 'SUBMIT_METER_READING', 'RESUBMIT_METER_READING',
                    'APPROVE_METER_READING', 'RETURN_METER_READING',
                ]);
                if (($workflow['action'] ?? '') === 'RETURN_METER_READING') {
                    $skipped[$id] = 'Chỉ số đã được trả lại, cần được kỹ thuật chỉnh sửa và gửi lại trước khi duyệt.';
                    continue;
                }
                $workflowValue = json_decode((string) ($workflow['new_value'] ?? ''), true);
                if (is_array($workflowValue) && ($workflowValue['workflow_state'] ?? '') === 'draft') {
                    $skipped[$id] = 'Chỉ số vẫn ở trạng thái Nháp; Kỹ thuật cần gửi duyệt trước.';
                    continue;
                }
                if ((string) $token !== MeterReadingService::versionToken($reading)) {
                    $skipped[$id] = 'Đã bị sửa sau khi bạn mở màn hình duyệt — vui lòng tải lại để xem số mới.';
                    continue;
                }

                if (!$this->readings->approveDraft($id, $periodId, $this->actorId(), $now)) {
                    $skipped[$id] = 'Đã được duyệt trước đó.';
                    continue;
                }
                $this->audit('APPROVE_METER_READING', 'meter_reading', $id,
                    ['status' => 'nhap'],
                    ['status' => 'da_xac_nhan', 'confirmed_at' => $now, 'current_reading' => $reading['current_reading'], 'consumption' => $reading['consumption']]
                );
                $approved[] = $id;
            }

            return ['approved' => $approved, 'skipped' => $skipped];
        });

        // [BA Proposal J-16] sau khi commit: đánh giá căn khai báo "không phát sinh" có CL đã xác nhận > 0 (lỗi J-16 không làm hỏng duyệt)
        if ($result['approved'] !== []) {
            $result['j16'] = (new NoUsageConsumptionService())->evaluateQuietly($periodId, 'approve_readings');
            try {
                $automation = (new DssAutomationService())->afterReadingsApproved($periodId, $result['approved']);
                if ($automation !== null) {
                    $result['dss_automation'] = $automation;
                }
            } catch (\Throwable $e) {
                error_log('[dss-automation] Post-approval processing failed for period ' . $periodId . ': ' . $e->getMessage());
                $result['dss_automation'] = ['status' => 'failed', 'reason' => $e->getMessage()];
            }
        }

        return $result;
    }

    public function returnDraft(int $periodId, int $readingId, string $reason, string $versionToken): void
    {
        if (!can('meter_readings.approve')) {
            throw ValidationException::withMessage('Bạn không có quyền trả lại chỉ số.');
        }
        $reason = trim($reason);
        $validator = new \App\Core\Validator(['reason' => $reason]);
        $validator->required('reason', 'Vui lòng nhập lý do trả lại.')
            ->maxLength('reason', 500, 'Lý do trả lại tối đa 500 ký tự.')
            ->throwIfFails();

        $this->transaction($this->readings, function () use ($periodId, $readingId, $reason, $versionToken): void {
            $period = $this->periods->findForUpdate($periodId);
            if ($period === null || !BillingPeriodRepository::acceptsReadings($period)) {
                throw ValidationException::withMessage('Kỳ này không cho phép trả lại chỉ số.');
            }
            $reading = $this->readings->findForUpdate($readingId);
            if ($reading === null || (int) $reading['billing_period_id'] !== $periodId) {
                throw ValidationException::withMessage('Chỉ số không tồn tại trong kỳ đã chọn.');
            }
            if ($reading['status'] !== 'nhap') {
                throw ValidationException::withMessage('Chỉ có thể trả lại chỉ số đang chờ duyệt.');
            }
            if (!$this->periods->meterEligible((int) $reading['meter_id'], $periodId)) {
                throw ValidationException::withMessage('Công tơ không thuộc tập công tơ đủ điều kiện của kỳ.');
            }
            if ($versionToken !== MeterReadingService::versionToken($reading)) {
                throw ValidationException::withMessage('Chỉ số đã thay đổi. Vui lòng tải lại trang trước khi trả lại.');
            }
            $latest = (new \App\Repositories\AuditLogRepository())->latestForEntity(
                'meter_reading',
                (string) $readingId,
                ['CREATE_METER_READING', 'UPDATE_METER_READING', 'SUBMIT_METER_READING', 'RESUBMIT_METER_READING', 'APPROVE_METER_READING', 'RETURN_METER_READING']
            );
            $workflowValue = json_decode((string) ($latest['new_value'] ?? ''), true);
            if (is_array($workflowValue) && ($workflowValue['workflow_state'] ?? '') === 'draft') {
                throw ValidationException::withMessage('Chỉ số vẫn ở trạng thái Nháp; Kỹ thuật cần gửi duyệt trước khi trả lại.');
            }
            if (($latest['action'] ?? '') === 'RETURN_METER_READING') {
                throw ValidationException::withMessage('Chỉ số này đã được trả lại, chờ kỹ thuật chỉnh sửa và gửi lại.');
            }

            $this->audit('RETURN_METER_READING', 'meter_reading', $readingId, [
                'status' => 'nhap',
                'current_reading' => $reading['current_reading'],
            ], [
                'status' => 'returned',
                'reason' => $reason,
                'returned_at' => date('Y-m-d H:i:s'),
            ]);
        });
    }
}
