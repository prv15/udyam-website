<?php

declare(strict_types=1);
$router->get('/admin', [
    \App\Controllers\Admin\AuthController::class,
    'entry'
]);
$router->get('/admin/login', [
    \App\Controllers\Admin\AuthController::class,
    'login'
]);

$router->post('/admin/login', [
    \App\Controllers\Admin\AuthController::class,
    'authenticate'
]);

$router->get('/admin/dashboard', [
    \App\Controllers\Admin\DashboardController::class,
    'index'
]);
$router->get('/admin/search', [
    \App\Controllers\Admin\GlobalSearchController::class,
    'index'
]);
$router->get('/admin/notification-center', [\App\Controllers\Admin\NotificationCenterController::class, 'index']);
$router->get('/admin/notification-center/feed', [\App\Controllers\Admin\NotificationCenterController::class, 'feed']);
$router->post('/admin/notification-center/send', [\App\Controllers\Admin\NotificationCenterController::class, 'send']);
$router->post('/admin/notification-center/read-all', [\App\Controllers\Admin\NotificationCenterController::class, 'readAll']);
$router->post('/admin/notification-center/{id}/read', [\App\Controllers\Admin\NotificationCenterController::class, 'read']);
$router->post('/admin/notification-center/{id}/delete', [\App\Controllers\Admin\NotificationCenterController::class, 'delete']);
$router->post('/admin/settings/attendance', [\App\Controllers\Admin\HrAttendanceController::class, 'saveSettings']);
$router->post('/admin/settings/attendance/reset', [\App\Controllers\Admin\HrAttendanceController::class, 'resetSettings']);
$router->get('/admin/system/migrations', [\App\Controllers\Admin\SystemMigrationController::class, 'index']);
$router->post('/admin/system/migrations/enterprise-erp', [\App\Controllers\Admin\SystemMigrationController::class, 'applyEnterpriseExtension']);
$router->post('/admin/system/migrations/staff-management', [\App\Controllers\Admin\SystemMigrationController::class, 'applyStaffManagement']);
$router->post('/admin/system/migrations/offers', [\App\Controllers\Admin\SystemMigrationController::class, 'applyOffers']);
$router->post('/admin/system/migrations/reporting', [\App\Controllers\Admin\SystemMigrationController::class, 'applyReporting']);
$router->post('/admin/system/migrations/partner-enhancements', [\App\Controllers\Admin\SystemMigrationController::class, 'applyPartnerEnhancements']);
$router->post('/admin/system/migrations/staff-hr', [\App\Controllers\Admin\SystemMigrationController::class, 'applyStaffHr']);
$router->get('/admin/reports', [\App\Controllers\Admin\ReportsController::class, 'index']);
$router->get('/admin/reports/{key}/export/{format}', [\App\Controllers\Admin\ReportsController::class, 'export']);
$router->get('/admin/reports/{key}', [\App\Controllers\Admin\ReportsController::class, 'show']);

$router->post('/admin/logout', [
    \App\Controllers\Admin\AuthController::class,
    'logout'
]);

$router->get('/admin/pages', [
    \App\Controllers\Admin\PagesController::class,
    'index'
]);

$router->get('/admin/pages/create', [
    \App\Controllers\Admin\PagesController::class,
    'create'
]);

$router->get('/admin/pages/edit/{id}', [
    \App\Controllers\Admin\PagesController::class,
    'edit'
]);

$router->get('/admin/pages/preview/{id}', [
    \App\Controllers\Admin\PagesController::class,
    'preview'
]);
$router->get('/admin/pages/sections/{pageId}', [\App\Controllers\Admin\PageSectionsController::class, 'index']);
$router->get('/admin/pages/sections/{pageId}/edit/{sectionKey}', [\App\Controllers\Admin\PageSectionsController::class, 'edit']);
$router->post('/admin/pages/sections/{pageId}/update/{sectionKey}', [\App\Controllers\Admin\PageSectionsController::class, 'update']);
$router->post('/admin/pages/sections/{pageId}/upload/{sectionKey}', [\App\Controllers\Admin\PageSectionsController::class, 'upload']);
$router->post('/admin/pages/sections/{pageId}/reorder', [\App\Controllers\Admin\PageSectionsController::class, 'reorder']);

$router->get('/admin/media', [
    \App\Controllers\Admin\MediaController::class,
    'index'
]);

$router->post('/admin/media/upload', [
    \App\Controllers\Admin\MediaController::class,
    'upload'
]);

$router->post('/admin/media/delete/{id}', [
    \App\Controllers\Admin\MediaController::class,
    'delete'
]);

$router->post('/admin/pages/store', [
    \App\Controllers\Admin\PagesController::class,
    'store'
]);

$router->post('/admin/pages/delete/{id}', [
    \App\Controllers\Admin\PagesController::class,
    'destroy'
]);

$router->post('/admin/pages/update/{id}', [
    \App\Controllers\Admin\PagesController::class,
    'update'
]);

$router->get('/admin/users', [\App\Controllers\Admin\UsersController::class, 'index']);
$router->get('/admin/users/export/{format}', [\App\Controllers\Admin\UsersController::class, 'export']);
$router->get('/admin/users/create', [\App\Controllers\Admin\UsersController::class, 'create']);
$router->post('/admin/users/store', [\App\Controllers\Admin\UsersController::class, 'store']);
$router->get('/admin/users/edit/{id}', [\App\Controllers\Admin\UsersController::class, 'edit']);
$router->post('/admin/users/update/{id}', [\App\Controllers\Admin\UsersController::class, 'update']);
$router->post('/admin/users/impersonate/{id}', [\App\Controllers\Admin\UsersController::class, 'impersonate']);
$router->post('/admin/user-impersonation/stop', [\App\Controllers\Admin\UsersController::class, 'stopImpersonation']);
$router->post('/admin/users/delete/{id}', [\App\Controllers\Admin\UsersController::class, 'destroy']);
$router->get('/admin/roles', [\App\Controllers\Admin\RolesController::class, 'index']);
$router->get('/admin/roles/create', [\App\Controllers\Admin\RolesController::class, 'create']);
$router->post('/admin/roles/store', [\App\Controllers\Admin\RolesController::class, 'store']);
$router->get('/admin/roles/{id}/edit', [\App\Controllers\Admin\RolesController::class, 'edit']);
$router->post('/admin/roles/{id}/update', [\App\Controllers\Admin\RolesController::class, 'update']);
$router->post('/admin/roles/{id}/delete', [\App\Controllers\Admin\RolesController::class, 'destroy']);
$router->get('/admin/profile', [\App\Controllers\Admin\AccountController::class, 'profile']);
$router->post('/admin/profile/update', [\App\Controllers\Admin\AccountController::class, 'updateProfile']);
$router->get('/admin/change-password', [\App\Controllers\Admin\AccountController::class, 'password']);
$router->post('/admin/change-password/update', [\App\Controllers\Admin\AccountController::class, 'updatePassword']);

$router->get('/admin/customers/workspace/{id}', [\App\Controllers\Admin\CustomerBillingController::class,'workspace']);
$router->get('/admin/customers/workspace/{id}/export/{type}/{format}', [\App\Controllers\Admin\CustomerBillingController::class,'exportWorkspace']);
$router->post('/admin/customers/workspace/{id}/invoice', [\App\Controllers\Admin\CustomerBillingController::class,'invoice']);
$router->post('/admin/customers/workspace/{id}/payment', [\App\Controllers\Admin\CustomerBillingController::class,'payment']);
$router->post('/admin/customers/workspace/{id}/activate-subscription', [\App\Controllers\Admin\CustomerBillingController::class,'activateInvoiceSubscription']);
$router->post('/admin/customers/workspace/{id}/documents/upload', [\App\Controllers\Admin\CustomerBillingController::class,'uploadDocument']);
$router->post('/admin/customers/workspace/{id}/documents/{documentId}/update', [\App\Controllers\Admin\CustomerBillingController::class,'updateWorkspaceDocument']);
$router->post('/admin/customers/workspace/{id}/documents/{documentId}/move', [\App\Controllers\Admin\CustomerBillingController::class,'moveDocument']);
$router->post('/admin/customers/workspace/{id}/documents/{documentId}/delete', [\App\Controllers\Admin\CustomerBillingController::class,'deleteWorkspaceDocument']);
$router->post('/admin/customers/workspace/{id}/folders/create', [\App\Controllers\Admin\CustomerBillingController::class,'createFolder']);
$router->post('/admin/customers/workspace/{id}/folders/{folderId}/rename', [\App\Controllers\Admin\CustomerBillingController::class,'renameFolder']);
$router->post('/admin/customers/workspace/{id}/folders/{folderId}/archive', [\App\Controllers\Admin\CustomerBillingController::class,'archiveFolder']);
$router->post('/admin/customers/workspace/{id}/turnover', [\App\Controllers\Admin\CustomerBillingController::class,'saveTurnover']);
$router->post('/admin/customers/workspace/{id}/mou', [\App\Controllers\Admin\CustomerBillingController::class,'saveMou']);
$router->post('/admin/customers/workspace/{id}/reviews', [\App\Controllers\Admin\CustomerBillingController::class,'saveReview']);
$router->get('/admin/customers/workspace/{id}/documents/{documentId}/view', [\App\Controllers\Admin\CustomerBillingController::class,'viewDocument']);
$router->get('/admin/customers/workspace/{id}/documents/{documentId}/download', [\App\Controllers\Admin\CustomerBillingController::class,'downloadDocument']);
$router->get('/admin/subscription-requests', [\App\Controllers\Admin\CustomerBillingController::class,'subscriptionRequests']);
$router->post('/admin/subscription-requests/{id}/review', [\App\Controllers\Admin\CustomerBillingController::class,'reviewSubscriptionRequest']);
$router->get('/admin/subscription-plans', [\App\Controllers\Admin\CustomerBillingController::class,'plans']);
$router->get('/admin/subscription-plans/export/{format}', [\App\Controllers\Admin\CustomerBillingController::class,'exportSubscriptions']);
$router->post('/admin/subscriptions/impersonate/{id}', [\App\Controllers\Admin\CustomerBillingController::class,'impersonate']);
$router->post('/admin/impersonation/stop', [\App\Controllers\Admin\CustomerBillingController::class,'stopImpersonation']);
$router->get('/admin/offers', [\App\Controllers\Admin\OffersController::class,'index']);
$router->get('/admin/offers/export/{format}', [\App\Controllers\Admin\OffersController::class,'export']);
$router->get('/admin/offers/create', [\App\Controllers\Admin\OffersController::class,'form']);
$router->post('/admin/offers/store', [\App\Controllers\Admin\OffersController::class,'store']);
$router->get('/admin/offers/{id}/edit', [\App\Controllers\Admin\OffersController::class,'edit']);
$router->post('/admin/offers/{id}/update', [\App\Controllers\Admin\OffersController::class,'update']);
$router->post('/admin/offers/{id}/archive', [\App\Controllers\Admin\OffersController::class,'archive']);
$router->get('/admin/subscription-plans/create', [\App\Controllers\Admin\CustomerBillingController::class,'planForm']);
$router->post('/admin/subscription-plans/store', [\App\Controllers\Admin\CustomerBillingController::class,'savePlan']);
$router->get('/admin/subscription-plans/edit/{id}', [\App\Controllers\Admin\CustomerBillingController::class,'editPlan']);
$router->post('/admin/subscription-plans/update/{id}', [\App\Controllers\Admin\CustomerBillingController::class,'updatePlan']);
$router->post('/admin/subscription-plans/archive/{id}', [\App\Controllers\Admin\CustomerBillingController::class,'archivePlan']);

// Internal Udyam Ventures team. Keep these ahead of the generic module routes.
$router->get('/admin/staff', [\App\Controllers\Admin\StaffController::class, 'index']);
$router->get('/admin/staff/export/{format}', [\App\Controllers\Admin\StaffController::class, 'export']);
$router->get('/admin/staff/create', [\App\Controllers\Admin\StaffController::class, 'create']);
$router->post('/admin/staff/store', [\App\Controllers\Admin\StaffController::class, 'store']);
$router->get('/admin/staff/{id}', [\App\Controllers\Admin\StaffController::class, 'show']);
$router->get('/admin/staff/{id}/edit', [\App\Controllers\Admin\StaffController::class, 'edit']);
$router->post('/admin/staff/{id}/update', [\App\Controllers\Admin\StaffController::class, 'update']);
$router->post('/admin/staff/{id}/status', [\App\Controllers\Admin\StaffController::class, 'status']);

// Staff Operations: Roster Calendar, To-Do & Daily Work Tracker, Team Activity Logs
$router->get('/admin/operations', [\App\Controllers\Admin\HrOperationsController::class, 'roster']);
$router->get('/admin/operations/roster', [\App\Controllers\Admin\HrOperationsController::class, 'roster']);
$router->post('/admin/operations/roster/store', [\App\Controllers\Admin\HrOperationsController::class, 'storeRoster']);
$router->post('/admin/operations/roster/{id}/update', [\App\Controllers\Admin\HrOperationsController::class, 'updateRoster']);
$router->post('/admin/operations/roster/{id}/status', [\App\Controllers\Admin\HrOperationsController::class, 'updateRosterStatus']);
$router->post('/admin/operations/roster/{id}/delete', [\App\Controllers\Admin\HrOperationsController::class, 'deleteRoster']);
$router->get('/admin/operations/todos', [\App\Controllers\Admin\HrOperationsController::class, 'todos']);
$router->post('/admin/operations/todos/store', [\App\Controllers\Admin\HrOperationsController::class, 'storeTodo']);
$router->post('/admin/operations/todos/{id}/log', [\App\Controllers\Admin\HrOperationsController::class, 'logTodo']);
$router->post('/admin/operations/todos/{id}/status', [\App\Controllers\Admin\HrOperationsController::class, 'updateTodoStatus']);
$router->post('/admin/operations/todos/{id}/extend', [\App\Controllers\Admin\HrOperationsController::class, 'extendTodoDeadline']);
$router->post('/admin/operations/todos/{id}/delete', [\App\Controllers\Admin\HrOperationsController::class, 'deleteTodo']);
$router->get('/admin/operations/activity', [\App\Controllers\Admin\HrOperationsController::class, 'activity']);

// Time & Attendance: Mandatory Punch-In/Out, Continuous Timer & Payroll Reconciliation
$router->get('/admin/attendance', [\App\Controllers\Admin\HrAttendanceController::class, 'my']);
$router->get('/admin/attendance/my', [\App\Controllers\Admin\HrAttendanceController::class, 'my']);
$router->post('/admin/attendance/punch-in', [\App\Controllers\Admin\HrAttendanceController::class, 'punchIn']);
$router->post('/admin/attendance/punch-out', [\App\Controllers\Admin\HrAttendanceController::class, 'punchOut']);
$router->post('/admin/attendance/heartbeat', [\App\Controllers\Admin\HrAttendanceController::class, 'heartbeat']);
$router->post('/admin/attendance/idle-offline', [\App\Controllers\Admin\HrAttendanceController::class, 'idleOffline']);
$router->post('/admin/attendance/sync-policy', [\App\Controllers\Admin\HrAttendanceController::class, 'syncPolicy']);
$router->post('/admin/attendance/overtime', [\App\Controllers\Admin\HrAttendanceController::class, 'declareOvertime']);
$router->get('/admin/attendance/timesheets', [\App\Controllers\Admin\HrAttendanceController::class, 'timesheets']);
$router->get('/admin/attendance/timesheets/export', [\App\Controllers\Admin\HrAttendanceController::class, 'exportTimesheets']);
$router->post('/admin/attendance/sessions/adjust', [\App\Controllers\Admin\HrAttendanceController::class, 'adjustSession']);
$router->post('/admin/attendance/reconcile', [\App\Controllers\Admin\HrAttendanceController::class, 'reconcile']);

// Leave & Unavailability Management
$router->get('/admin/leave', [\App\Controllers\Admin\HrLeaveController::class, 'my']);
$router->get('/admin/leave/my', [\App\Controllers\Admin\HrLeaveController::class, 'my']);
$router->post('/admin/leave/store', [\App\Controllers\Admin\HrLeaveController::class, 'store']);
$router->post('/admin/leave/{id}/cancel', [\App\Controllers\Admin\HrLeaveController::class, 'cancel']);
$router->get('/admin/leave/approvals', [\App\Controllers\Admin\HrLeaveController::class, 'approvals']);
$router->post('/admin/leave/{id}/review', [\App\Controllers\Admin\HrLeaveController::class, 'review']);

$router->get('/admin/digital-business-cards', [\App\Controllers\Admin\DigitalBusinessCardsController::class, 'index']);
$router->get('/admin/digital-business-cards/{id}/edit', [\App\Controllers\Admin\DigitalBusinessCardsController::class, 'edit']);
$router->post('/admin/digital-business-cards/{id}/update', [\App\Controllers\Admin\DigitalBusinessCardsController::class, 'update']);
$router->post('/admin/digital-business-cards/{id}/toggle', [\App\Controllers\Admin\DigitalBusinessCardsController::class, 'toggle']);
$router->post('/admin/digital-business-cards/{id}/regenerate', [\App\Controllers\Admin\DigitalBusinessCardsController::class, 'regenerate']);
$router->get('/admin/digital-business-cards/{id}/qr', [\App\Controllers\Admin\DigitalBusinessCardsController::class, 'qr']);
$router->get('/admin/digital-business-cards/{id}/vcard', [\App\Controllers\Admin\DigitalBusinessCardsController::class, 'vcard']);

$router->get('/admin/documents', [\App\Controllers\Admin\PartnerDocumentsController::class, 'index']);
$router->get('/admin/documents/upload', [\App\Controllers\Admin\PartnerDocumentsController::class, 'create']);
$router->post('/admin/documents/upload', [\App\Controllers\Admin\PartnerDocumentsController::class, 'store']);
$router->get('/admin/documents/export/{format}', [\App\Controllers\Admin\PartnerDocumentsController::class, 'export']);
$router->get('/admin/documents/{id}/edit', [\App\Controllers\Admin\PartnerDocumentsController::class, 'edit']);
$router->post('/admin/documents/{id}/update', [\App\Controllers\Admin\PartnerDocumentsController::class, 'update']);
$router->post('/admin/documents/{id}/verify', [\App\Controllers\Admin\PartnerDocumentsController::class, 'verify']);
$router->post('/admin/documents/{id}/delete', [\App\Controllers\Admin\PartnerDocumentsController::class, 'delete']);
$router->get('/admin/documents/{id}/view', [\App\Controllers\Admin\PartnerDocumentsController::class, 'viewDocument']);
$router->get('/admin/documents/{id}/download', [\App\Controllers\Admin\PartnerDocumentsController::class, 'download']);

$router->get('/admin/announcements', [\App\Controllers\Admin\AnnouncementsController::class, 'index']);
$router->get('/admin/announcements/create', [\App\Controllers\Admin\AnnouncementsController::class, 'create']);
$router->post('/admin/announcements/store', [\App\Controllers\Admin\AnnouncementsController::class, 'store']);
$router->get('/admin/announcements/edit/{id}', [\App\Controllers\Admin\AnnouncementsController::class, 'edit']);
$router->post('/admin/announcements/update/{id}', [\App\Controllers\Admin\AnnouncementsController::class, 'update']);
$router->post('/admin/announcements/{id}/status', [\App\Controllers\Admin\AnnouncementsController::class, 'status']);
$router->post('/admin/announcements/delete/{id}', [\App\Controllers\Admin\AnnouncementsController::class, 'destroy']);
$router->post('/admin/announcements/settings', [\App\Controllers\Admin\AnnouncementsController::class, 'saveSettings']);

$router->get('/admin/tenders/import', [\App\Controllers\Admin\ModulesController::class, 'importForm']);
$router->get('/admin/tenders/import-template', [\App\Controllers\Admin\ModulesController::class, 'importTemplate']);
$router->post('/admin/tenders/import', [\App\Controllers\Admin\ModulesController::class, 'import']);
$router->get('/admin/{module}/export/{format}', [\App\Controllers\Admin\ModulesController::class, 'exportModule']);
$router->post('/admin/{module}/bulk-delete', [\App\Controllers\Admin\ModulesController::class, 'bulkDelete']);

$router->get('/admin/{module}', [
    \App\Controllers\Admin\ModulesController::class,
    'index'
]);
$router->get('/admin/{module}/create', [
    \App\Controllers\Admin\ModulesController::class,
    'create'
]);
$router->post('/admin/{module}/store', [
    \App\Controllers\Admin\ModulesController::class,
    'store'
]);
$router->get('/admin/{module}/edit/{id}', [
    \App\Controllers\Admin\ModulesController::class,
    'edit'
]);
$router->post('/admin/{module}/update/{id}', [
    \App\Controllers\Admin\ModulesController::class,
    'update'
]);
$router->post('/admin/{module}/delete/{id}', [
    \App\Controllers\Admin\ModulesController::class,
    'destroy'
]);
