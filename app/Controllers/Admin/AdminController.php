<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\AdminRecord;
use App\Config\Database;
use App\Services\HrOperationsService;
use App\Services\NotificationService;
use App\Models\Role;
use App\Services\PermissionService;

abstract class AdminController extends Controller
{
    protected array $shared = [];
    protected PermissionService $permissions;
    protected HrOperationsService $hr;

    public function __construct()
    {
        (new AuthMiddleware())->handle(true);

        $permissionService = new PermissionService(new Role());
        $this->permissions = $permissionService;
        $permissionService->authorizeCurrentRequest();

        $currentUser = Session::get('user');
        $menu = require CONFIG_PATH . '/admin-menu.php';

        $db = Database::connection();
        $notifications = new NotificationService($db);
        $this->hr = new HrOperationsService($db, new \App\Services\AuditService($db), $notifications);
        if (is_array($currentUser)) {
            $policySync = $this->hr->enforceActiveSessionPolicies($currentUser);
            if (!empty($policySync['auto_closed']) && !empty($policySync['message'])) {
                Session::flash('info', (string) $policySync['message']);
            }
        }
        $hrStatus = $this->hr->topbarStatus($currentUser);
        $hrSettings = $this->hr->attendanceSettings();

        $requestPath = strtolower(rtrim((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH) ?: '/admin'), '/') ?: '/');
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $isOfflineStaff = !$hrStatus['is_exempt'] && !$hrStatus['is_online'];
        $allowedOfflinePaths = [
            '/admin/logout',
            '/admin/attendance/punch-in',
            '/admin/attendance/my',
            '/admin/attendance',
            '/admin/attendance/idle-offline',
            '/admin/attendance/sync-policy',
            '/admin/user-impersonation/stop',
        ];

        if ($isOfflineStaff && $method === 'POST' && !in_array($requestPath, $allowedOfflinePaths, true)) {
            $this->redirectError('/admin/attendance/my', 'You are currently in Offline Mode. Please Punch In first to begin your workday.');
        }

        $isAttendanceScreen = in_array($requestPath, ['/admin/attendance/my', '/admin/attendance'], true);
        $unreadContacts = is_array($currentUser) && $permissionService->can($currentUser, 'contact_messages', 'view')
            ? (new AdminRecord())->countByStatuses('contact-messages', ['new', 'active'])
            : 0;

        $this->shared = [

            'title' => 'Udyam CMS',

            'user' => $currentUser,

            'adminMenu' => $permissionService->filterMenu($menu, $currentUser),
            'permissionService' => $permissionService,

            'unreadContactCount' => $unreadContacts,
            'adminNotificationCount' => is_array($currentUser) ? $notifications->unreadCountForUser($currentUser, $permissionService) : 0,
            'hrStatus' => $hrStatus,
            'hrAttendanceSettings' => $hrSettings,
            'hrOfflineLocked' => $isOfflineStaff && !$isAttendanceScreen,

        ];
    }

    protected function requirePermission(string $module,string $action='view'):void
    {
        $user=Session::get('user');if(!is_array($user)||!$this->permissions->can($user,$module,$action)){http_response_code(403);exit('403 - Your account does not permit this action.');}
    }

    protected function render(string $view, array $data = []): void
    {
        $this->adminView(
            $view,
            array_merge($this->shared, $data)
        );
    }
}
