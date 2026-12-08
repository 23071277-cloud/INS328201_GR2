<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Services\UserNotificationService;

final class UserNotificationController extends BaseController
{
    private UserNotificationService $service;

    public function __construct()
    {
        $this->service = new UserNotificationService();
    }

    public function index(): void
    {
        $user = auth_user();
        $filters = $this->filters(['type', 'read']);
        $pager = $this->service->search((int) $user['id'], $filters, $this->currentPage());
        $this->view('notifications.index', [
            'title' => t('notifications.title'),
            'filters' => $filters,
            'pager' => $pager,
            'notificationsAvailable' => UserNotificationService::tableAvailable(),
        ]);
    }

    public function read(string $id): void
    {
        $user = auth_user();
        $this->service->markRead($this->routeId($id), (int) $user['id']);
        $this->redirect('/notifications');
    }

    public function readAll(): void
    {
        $user = auth_user();
        $this->service->markAllRead((int) $user['id']);
        $back = UserNotificationService::safeTargetPath($this->input('back', '/notifications')) ?? '/notifications';
        $this->redirect($back);
    }
}
