<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Services\AccountingDashboardService;
use App\Services\DashboardService;

/**
 * FN-09.01 Dashboard quyết định (BQL; Kế toán, Kỹ thuật xem phần được phép - 2.3). CHỈ ĐỌC.
 * Vai trò không có dashboard.decision (hiện không có - 3 vai trò đều có) thấy trang chào.
 */
class DashboardController extends BaseController
{
    public function index(): void
    {
        $user = auth_user();
        $role = $user['role'] ?? '';
        if ($role === 'ke_toan') {
            $filters = $this->filters(['period_id', 'building_id', 'zone_id']);
            $service = new AccountingDashboardService();
            $data = $service->build($filters);
            $this->view('dashboard.accounting', [
                'title' => t('dash_accounting.page_title'),
                'd' => $data,
                'options' => $service->filterOptions((int) $data['filters']['building_id'] ?: null),
            ]);

            return;
        }

        if ($role === 'ky_thuat' && can('dashboard.decision')) {
            $filters = $this->filters(['period_id', 'building_id', 'zone_id', 'utility_type']);
            $service = new DashboardService();
            $data = $service->build($filters, $user ?? []);
            $this->view('dashboard.technical_page', [
                'title' => t('dash_decision.title_tech'),
                'd' => $data,
                'options' => $service->filterOptions((int) $data['filters']['building_id'] ?: null, $user),
            ]);

            return;
        }

        if ($role !== 'bql' || !can('dashboard.decision')) {
            $this->view('dashboard.index', ['title' => t('page.dashboard_basic')]);

            return;
        }
        $filters = $this->filters(['period_id', 'building_id', 'zone_id', 'utility_type']);
        $service = new DashboardService();
        $data = $service->build($filters, $user ?? []);

        $this->view('dashboard.decision', [
            'title' => t('page.dashboard'),
            'd' => $data,
            'options' => $service->filterOptions((int) $data['filters']['building_id'] ?: null, $user),
        ]);
    }
}
