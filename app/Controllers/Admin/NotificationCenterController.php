<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Services\HrOperationsService;
use App\Services\NotificationService;

final class NotificationCenterController extends AdminController
{
    public function __construct(private readonly NotificationService $notifications, private readonly Request $request)
    {
        parent::__construct();
    }

    public function index(): void
    {
        $user = $this->shared['user'];
        $category = trim($this->request->string('category', 'all'));
        $unreadOnly = $category === 'unread' || $this->request->string('unread') === '1';
        $q = trim($this->request->string('q'));

        $items = $this->notifications->inboxForUser($user, $this->permissions, 100, $unreadOnly, $category, $q);
        $unreadCount = $this->notifications->unreadCountForUser($user, $this->permissions);

        $this->render('notifications/index', [
            'title' => 'Notification Center',
            'notifications' => $items,
            'unreadCount' => $unreadCount,
            'category' => $category,
            'q' => $q,
            'recipientUsers' => $this->hr->assignableUserOptions(),
            'canBroadcast' => ($user['user_type'] ?? '') === 'admin' || $this->permissions->can($user, 'notifications', 'manage'),
            'permissionModules' => [
                'self_notifications' => 'All Staff Members',
                'todos' => 'To-Do & Tasks Role',
                'roster' => 'Work Roster Role',
                'attendance' => 'Attendance & Payroll Role',
                'leave' => 'Leave Approvers Role',
                'customers' => 'Partner Portal Role',
            ],
        ]);
    }

    public function feed(): never
    {
        $user = $this->shared['user'];
        $sinceId = max(0, $this->request->integer('since_id', 0));
        $items = $this->notifications->inboxForUser($user, $this->permissions, 20, false, 'all', '');
        $count = $this->notifications->unreadCountForUser($user, $this->permissions);

        $fresh = [];
        $latestId = 0;
        foreach ($items as &$item) {
            $id = (int) ($item['id'] ?? 0);
            if ($id > $latestId) {
                $latestId = $id;
            }
            $item['action_url'] = !empty($item['action_url']) ? url((string) $item['action_url']) : url('/admin/notification-center');
            $item['is_unread'] = empty($item['read_at']);
            if ($sinceId > 0 && $id > $sinceId && empty($item['read_at']) && (int) ($item['actor_user_id'] ?? 0) !== (int) ($user['id'] ?? 0)) {
                $fresh[] = $item;
            }
        }
        unset($item);

        $this->json([
            'count' => $count,
            'latest_id' => $latestId,
            'notifications' => array_slice($items, 0, 12),
            'fresh' => array_slice(array_reverse($fresh), 0, 5),
        ]);
    }

    public function send(): never
    {
        $this->csrfRedirect('/admin/notification-center');
        $user = $this->shared['user'];
        $actorId = (int) ($user['id'] ?? 0);
        $title = trim($this->request->string('title'));
        $message = trim($this->request->string('message'));
        $target = trim($this->request->string('target', ''));
        $actionUrl = trim($this->request->string('action_url', ''));

        if ($title === '' || $message === '') {
            $this->redirectError('/admin/notification-center', 'Notification title and message are required.');
        }

        if ($actionUrl !== '' && !str_starts_with($actionUrl, '/admin')) {
            $actionUrl = '/admin/notification-center';
        }
        $finalUrl = $actionUrl !== '' ? $actionUrl : '/admin/notification-center';

        if (str_starts_with($target, 'user:')) {
            $recipientId = (int) substr($target, 5);
            if ($recipientId < 1) {
                $this->redirectError('/admin/notification-center', 'Select a valid recipient.');
            }
            $this->notifications->notifyUser(
                $recipientId,
                'direct_message',
                $title,
                $message,
                $finalUrl,
                $actorId,
                'direct_notice',
                null,
                'self_notifications'
            );
            $this->redirectSuccess('/admin/notification-center', 'Notification delivered in real time to recipient.');
        }

        if (str_starts_with($target, 'role:')) {
            $isAdminOrMgr = ($user['user_type'] ?? '') === 'admin' || $this->permissions->can($user, 'notifications', 'manage');
            if (!$isAdminOrMgr) {
                $this->redirectError('/admin/notification-center', 'Only Admin or Notification Managers can broadcast to role groups.');
            }
            $moduleKey = substr($target, 5) ?: 'self_notifications';
            $this->notifications->notifyRoleModule(
                $moduleKey,
                'broadcast',
                $title,
                $message,
                $finalUrl,
                'view',
                $actorId,
                'broadcast',
                null
            );
            $this->redirectSuccess('/admin/notification-center', 'Role-targeted notification broadcast sent.');
        }

        $this->redirectError('/admin/notification-center', 'Choose a recipient or group.');
    }

    public function read(int $id): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $this->notifications->markReadForUser($id, $user);
        $this->json(['ok' => true, 'count' => $this->notifications->unreadCountForUser($user, $this->permissions)]);
    }

    public function readAll(): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $this->notifications->markAllReadForUser($user, $this->permissions);
        $this->json(['ok' => true, 'count' => 0]);
    }

    public function delete(int $id): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $this->notifications->deleteForUser($id, $user);
        $this->json(['ok' => true, 'count' => $this->notifications->unreadCountForUser($user, $this->permissions)]);
    }

    private function csrf(): void
    {
        if (!csrf_validate()) {
            $this->json(['ok' => false, 'message' => 'Session expired.'], 419);
        }
    }

    private function csrfRedirect(string $fallback): void
    {
        if (!csrf_validate()) {
            $this->redirectError($fallback, 'Your session expired. Please refresh and try again.');
        }
    }
}
