<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{BaseController,Flash,Request,ValidationException};
use App\Services\{InspectionAssignmentEmailService,RecommendationDecisionService};

final class RecommendationDecisionController extends BaseController
{
    public function decide(string $type, string $id): void
    {
        try {
            $service = new RecommendationDecisionService();
            $decisionId = $service->decide($type, $this->routeId($id), Request::postString('decision_type'), [
                'reason'=>Request::postString('reason'), 'content'=>Request::postString('content'),
                'assigned_to'=>Request::postString('assigned_to'),
            ]);
            $caseId = $service->assignmentCaseId($decisionId);
            if ($caseId !== null && (new InspectionAssignmentEmailService())->sendInspection($caseId)['status'] === 'failed') {
                Flash::error('Đã giao kiểm tra, nhưng chưa gửi được email thông báo');
            }
            Flash::success('Đã lưu quyết định khuyến nghị.');
        } catch (ValidationException $e) { Flash::error($e->getMessage()); }
        $this->redirect('/alerts/' . Request::postString('alert_id'));
    }

    public function createAction(string $id): void
    {
        try {
            $actionId = (new RecommendationDecisionService())->createAction($this->routeId($id), [
                'content'=>Request::postString('content'), 'assigned_to'=>Request::postString('assigned_to'),
                'due_at'=>Request::postString('due_at'), 'idempotency_key'=>Request::postString('idempotency_key'),
            ]);
            if ((new InspectionAssignmentEmailService())->sendRecommendationAction($actionId)['status'] === 'failed') {
                Flash::error('Đã giao kiểm tra, nhưng chưa gửi được email thông báo');
            }
            Flash::success('Đã tạo công việc.');
        } catch (ValidationException $e) { Flash::error($e->getMessage()); }
        $this->redirect('/alerts/' . Request::postString('alert_id'));
    }

    public function action(string $id, string $operation): void
    {
        try {
            (new RecommendationDecisionService())->updateAction($this->routeId($id), $operation, Request::postString('due_at'));
            Flash::success('Đã cập nhật công việc.');
        } catch (ValidationException $e) { Flash::error($e->getMessage()); }
        $this->redirect('/dashboard');
    }
}
