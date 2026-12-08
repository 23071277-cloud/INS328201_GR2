<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Services\DashboardService;
use App\Services\TechnicianTaskService;

final class TechnicianTaskController extends BaseController
{
    public function index(): void
    {
        $filters = $this->filters(['period_id','building_id','zone_id','utility_type','overdue_only']);
        $dashboard = new DashboardService();
        $data = $dashboard->build($filters, auth_user());
        $scope = (new TechnicianTaskService())->scope((int)$data['filters']['period_id'], $data['filters']['building_id'] === '' ? null : (int)$data['filters']['building_id'], $data['filters']['zone_id'] === '' ? null : (int)$data['filters']['zone_id'], (string)$data['filters']['utility_type'], (int)auth_user()['id'], 100);
        $overdueOnly = ($filters['overdue_only'] ?? '') === '1';
        if ($overdueOnly) {
            $scope['rows'] = array_values(array_filter($scope['rows'], static fn (array $task): bool =>
                in_array($task['status'], ['cho_thuc_hien', 'dang_thuc_hien'], true)
                && !empty($task['due_at'])
                && strtotime($task['due_at']) < time()
            ));
            $scope['total'] = (int) ($scope['overdue'] ?? count($scope['rows']));
        }
        $this->view('technical_tasks.index', [
            'title'=>'Công việc kỹ thuật',
            'd'=>$data,
            'tasks'=>$scope,
            'overdueOnly'=>$overdueOnly,
            'options'=>$dashboard->filterOptions((int)($data['filters']['building_id'] ?? 0) ?: null, auth_user()),
        ]);
    }
}
