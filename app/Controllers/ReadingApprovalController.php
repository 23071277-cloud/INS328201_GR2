<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Flash;
use App\Core\Request;
use App\Core\ValidationException;
use App\Repositories\BillingPeriodRepository;
use App\Services\BillingPeriodService;
use App\Services\ReadingApprovalService;

/** FN-04.08 Phê duyệt hoặc trả lại chỉ số theo từng bản hoặc theo lô. */
class ReadingApprovalController extends BaseController
{
    private ReadingApprovalService $service;
    private BillingPeriodService $periods;

    public function __construct()
    {
        $this->service = new ReadingApprovalService();
        $this->periods = new BillingPeriodService();
    }

    public function index(string $id): void
    {
        $period = $this->periods->find($this->routeId($id)) ?? $this->notFound();
        $zeroOnly = $this->filters(['flag'])['flag'] === 'cl0';
        $approvalAllowed = BillingPeriodRepository::acceptsReadings($period);

        $this->view('approvals.index', [
            'title' => 'Duyệt chỉ số — kỳ ' . $period['period_code'],
            'period' => $period,
            'zeroOnly' => $zeroOnly,
            'approvalAllowed' => $approvalAllowed,
            'drafts' => $approvalAllowed ? $this->service->drafts((int) $period['id'], $zeroOnly) : [],
        ]);
    }

    public function selectPeriod(): void
    {
        $query = $this->filters(['period_id']);
        $preferredId = ctype_digit($query['period_id']) ? (int) $query['period_id'] : null;
        $period = $this->periods->approvalNavigationPeriod($preferredId);
        if ($period !== null) {
            $this->redirect('/periods/' . (int) $period['id'] . '/approvals');
        }

        $this->view('approvals.select_period', [
            'title' => 'Chọn kỳ duyệt chỉ số',
            'choices' => $this->periods->approvalPeriodChoices(),
        ]);
    }

    /** POST reading_ids[] + token_<id> (version token lúc xem) -> duyệt; bản xung đột bị bỏ qua kèm lý do. */
    public function store(string $id): void
    {
        $periodId = $this->routeId($id);
        $items = [];
        foreach (Request::postList('reading_ids') as $readingId) {
            if (ctype_digit($readingId)) {
                $items[(int) $readingId] = Request::postString('token_' . $readingId);
            }
        }
        $this->approveAndReport($periodId, $items);
        $this->redirect(Request::postString('back') === 'reading' && count($items) === 1
            ? '/readings/' . array_key_first($items) : "/periods/{$periodId}/approvals");
    }

    public function returnReading(string $id, string $readingId): void
    {
        $periodId = $this->routeId($id);
        $readingId = $this->routeId($readingId);
        try {
            $this->service->returnDraft(
                $periodId,
                $readingId,
                Request::postString('reason'),
                Request::postString('version_token')
            );
            Flash::success('Đã trả lại chỉ số cho Kỹ thuật kèm lý do chỉnh sửa.');
        } catch (ValidationException $e) {
            Flash::error($e->getMessage());
        }
        $this->redirect("/periods/{$periodId}/approvals");
    }

    private function approveAndReport(int $periodId, array $items): void
    {
        try {
            $result = $this->service->approve($periodId, $items);
        } catch (ValidationException $e) {
            Flash::error($e->getMessage());

            return;
        }
        if ($result['approved'] !== []) {
            Flash::success('Đã duyệt ' . count($result['approved']) . ' chỉ số (Đã xác nhận).');
        }
        foreach ($result['skipped'] as $readingId => $reason) {
            Flash::error("Chỉ số #{$readingId} không được duyệt: {$reason}");
        }
    }
}
