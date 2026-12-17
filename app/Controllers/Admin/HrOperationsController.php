<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Services\HrOperationsService;

final class HrOperationsController extends AdminController
{
    public function __construct(private readonly Request $request)
    {
        parent::__construct();
    }

    public function roster(): void
    {
        $user = $this->shared['user'];
        $month = $this->hr->normalizeMonth($this->request->string('month', date('Y-m')));
        $staffId = $this->request->integer('staff_user_id') ?: null;
        $category = trim($this->request->string('work_category'));
        $status = trim($this->request->string('status'));
        $viewMode = $this->request->string('view', 'calendar') === 'list' ? 'list' : 'calendar';

        $data = $this->hr->rosterCalendarData($month, $staffId, $category, $status);

        $this->render('hr/roster', [
            'title' => 'Work Roster & Scheduler',
            'month' => $month,
            'staffId' => $staffId,
            'category' => $category,
            'status' => $status,
            'viewMode' => $viewMode,
            'calendar' => $data,
            'staffOptions' => $this->hr->staffDirectoryOptions(),
            'partnerOptions' => $this->hr->partnerOptions(),
            'categories' => HrOperationsService::WORK_CATEGORIES,
            'workModes' => HrOperationsService::WORK_MODES,
            'priorities' => HrOperationsService::PRIORITIES,
            'statuses' => HrOperationsService::ROSTER_STATUSES,
            'canCreate' => $this->permissions->can($user, 'roster', 'create'),
            'canEdit' => $this->permissions->can($user, 'roster', 'edit'),
            'canDelete' => $this->permissions->can($user, 'roster', 'delete'),
            'currentUserId' => (int) ($user['id'] ?? 0),
        ]);
    }

    public function storeRoster(): never
    {
        $this->requirePermission('roster', 'create');
        $this->csrf();

        $title = trim($this->request->string('title'));
        $month = $this->hr->normalizeMonth(substr($this->request->string('start_date', date('Y-m-d')), 0, 7));
        if ($title === '') {
            $this->redirectError('/admin/operations/roster?month=' . urlencode($month), 'Work title is required for roster assignment.');
        }

        $created = $this->hr->createRosterAssignments([
            'staff_ids' => $this->request->input('staff_ids', []),
            'staff_user_id' => $this->request->integer('staff_user_id'),
            'title' => $title,
            'work_category' => $this->request->string('work_category', 'operations'),
            'customer_record_id' => $this->request->integer('customer_record_id') ?: null,
            'start_date' => $this->request->string('start_date', date('Y-m-d')),
            'end_date' => $this->request->string('end_date', date('Y-m-d')),
            'start_time' => $this->request->string('start_time'),
            'end_time' => $this->request->string('end_time'),
            'work_mode' => $this->request->string('work_mode', 'office'),
            'priority' => $this->request->string('priority', 'medium'),
            'notes' => $this->request->string('notes'),
            'create_todo' => $this->request->boolean('create_todo'),
        ], (int) ($this->shared['user']['id'] ?? 0));

        if ($created === []) {
            $this->redirectError('/admin/operations/roster?month=' . urlencode($month), 'Select at least one staff member to assign.');
        }

        $this->redirectSuccess('/admin/operations/roster?month=' . urlencode($month), count($created) . ' roster assignment(s) scheduled successfully.');
    }

    public function updateRoster(int $id): never
    {
        $this->requirePermission('roster', 'edit');
        $this->csrf();
        $month = $this->hr->normalizeMonth($this->request->string('month', date('Y-m')));

        $ok = $this->hr->updateRosterEntry($id, [
            'title' => $this->request->string('title'),
            'roster_date' => $this->request->string('roster_date'),
            'work_category' => $this->request->string('work_category'),
            'start_time' => $this->request->string('start_time'),
            'end_time' => $this->request->string('end_time'),
            'work_mode' => $this->request->string('work_mode'),
            'priority' => $this->request->string('priority'),
            'status' => $this->request->string('status'),
            'notes' => $this->request->string('notes'),
        ], (int) ($this->shared['user']['id'] ?? 0), true);

        if (!$ok) {
            $this->redirectError('/admin/operations/roster?month=' . urlencode($month), 'Roster item could not be updated.');
        }
        $this->redirectSuccess('/admin/operations/roster?month=' . urlencode($month), 'Roster assignment updated.');
    }

    public function updateRosterStatus(int $id): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $month = $this->hr->normalizeMonth($this->request->string('month', date('Y-m')));
        $canManage = $this->permissions->can($user, 'roster', 'edit');

        $ok = $this->hr->updateRosterEntry($id, [
            'status' => $this->request->string('status', 'in_progress'),
        ], (int) ($user['id'] ?? 0), $canManage);

        if (!$ok) {
            $this->redirectError('/admin/operations/roster?month=' . urlencode($month), 'Unable to update that roster status.');
        }
        $this->redirectSuccess('/admin/operations/roster?month=' . urlencode($month), 'Roster status updated.');
    }

    public function deleteRoster(int $id): never
    {
        $this->requirePermission('roster', 'delete');
        $this->csrf();
        $month = $this->hr->normalizeMonth($this->request->string('month', date('Y-m')));

        if (!$this->hr->deleteRosterEntry($id, (int) ($this->shared['user']['id'] ?? 0))) {
            $this->redirectError('/admin/operations/roster?month=' . urlencode($month), 'Roster item not found.');
        }
        $this->redirectSuccess('/admin/operations/roster?month=' . urlencode($month), 'Roster assignment removed.');
    }

    public function todos(): void
    {
        $user = $this->shared['user'];
        $userId = (int) ($user['id'] ?? 0);
        $canViewTeam = $this->permissions->can($user, 'todos', 'view_team') || ($user['user_type'] ?? '') === 'admin';
        $canAssignOthers = true;

        $scope = $this->request->string('scope', $canViewTeam ? 'all' : 'mine');
        if (!$canViewTeam) {
            $scope = 'mine';
        }
        $tab = $this->request->string('tab', 'active');
        $filters = [
            'scope' => $scope,
            'tab' => $tab,
            'staff_user_id' => $this->request->integer('staff_user_id') ?: null,
            'status' => $this->request->string('status'),
            'priority' => $this->request->string('priority'),
            'q' => $this->request->string('q'),
        ];

        $this->render('hr/todos', [
            'title' => 'My To-Do & Daily Work Tracker',
            'todos' => $this->hr->listTodos($filters, $userId, $canViewTeam),
            'summary' => $this->hr->todoSummary($userId, $scope === 'all' && $canViewTeam),
            'filters' => $filters,
            'canViewTeam' => $canViewTeam,
            'canAssignOthers' => $canAssignOthers,
            'staffOptions' => $this->hr->staffDirectoryOptions(),
            'assignableUsers' => $this->hr->assignableUserOptions(),
            'partnerOptions' => $this->hr->partnerOptions(),
            'categories' => HrOperationsService::WORK_CATEGORIES,
            'priorities' => HrOperationsService::PRIORITIES,
            'statuses' => HrOperationsService::TODO_STATUSES,
            'currentUserId' => $userId,
        ]);
    }

    public function storeTodo(): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $actorId = (int) ($user['id'] ?? 0);

        $title = trim($this->request->string('title'));
        if ($title === '') {
            $this->redirectError('/admin/operations/todos', 'Task title is required.');
        }

        $requestedTarget = $this->request->integer('staff_user_id');
        $validUserIds = array_map(static fn (array $u): int => (int) $u['id'], $this->hr->assignableUserOptions());
        $targetStaffId = ($requestedTarget > 0 && in_array($requestedTarget, $validUserIds, true)) ? $requestedTarget : $actorId;

        $this->hr->createTodo([
            'staff_user_id' => $targetStaffId,
            'customer_record_id' => $this->request->integer('customer_record_id') ?: null,
            'title' => $title,
            'description' => $this->request->string('description'),
            'work_category' => $this->request->string('work_category', 'general'),
            'priority' => $this->request->string('priority', 'medium'),
            'status' => $this->request->string('status', 'pending'),
            'work_date' => $this->request->string('work_date', date('Y-m-d')),
            'due_date' => $this->request->string('due_date', date('Y-m-d')),
        ], $actorId);

        $msg = $targetStaffId !== $actorId
            ? 'Task assigned and real-time notification sent.'
            : 'To-do task added cleanly.';
        $this->redirectSuccess('/admin/operations/todos' . ($targetStaffId !== $actorId ? '?tab=delegated' : ''), $msg);
    }

    public function logTodo(int $id): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $actorId = (int) ($user['id'] ?? 0);
        $allowTeam = ($user['user_type'] ?? '') === 'admin' || $this->permissions->can($user, 'todos', 'view_team');
        $note = trim($this->request->string('note'));
        $minutes = max(0, $this->request->integer('minutes_spent', 0));
        $newStatus = trim($this->request->string('new_status'));

        if ($note === '') {
            $this->redirectError('/admin/operations/todos', 'Please enter a work log note.');
        }

        if (!$this->hr->addTodoWorkLog($id, $actorId, $note, $minutes, $newStatus !== '' ? $newStatus : null, $allowTeam)) {
            $this->redirectError('/admin/operations/todos', 'Could not add log to that task.');
        }
        $this->redirectSuccess('/admin/operations/todos', 'Work log saved.');
    }

    public function updateTodoStatus(int $id): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $actorId = (int) ($user['id'] ?? 0);
        $allowTeam = ($user['user_type'] ?? '') === 'admin' || $this->permissions->can($user, 'todos', 'view_team');
        $status = $this->request->string('status', 'in_progress');
        $note = $this->request->string('note');

        if (!$this->hr->updateTodoStatus($id, $status, $actorId, $note, $allowTeam)) {
            $this->redirectError('/admin/operations/todos', 'Unable to update task status.');
        }
        $this->redirectSuccess('/admin/operations/todos', $status === 'completed' ? 'Task marked completed.' : 'Task status updated.');
    }

    public function extendTodoDeadline(int $id): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $actorId = (int) ($user['id'] ?? 0);
        $allowTeam = ($user['user_type'] ?? '') === 'admin' || $this->permissions->can($user, 'todos', 'view_team');

        $err = $this->hr->extendTodoDeadline(
            $id,
            $this->request->string('new_due_date'),
            $this->request->string('reason'),
            $actorId,
            $allowTeam
        );
        if ($err !== null) {
            $this->redirectError('/admin/operations/todos', $err);
        }
        $this->redirectSuccess('/admin/operations/todos', 'Task deadline updated and logged.');
    }

    public function deleteTodo(int $id): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $actorId = (int) ($user['id'] ?? 0);
        $allowTeam = ($user['user_type'] ?? '') === 'admin' || $this->permissions->can($user, 'todos', 'delete');

        if (!$this->hr->deleteTodo($id, $actorId, $allowTeam)) {
            $this->redirectError('/admin/operations/todos', 'Task could not be removed.');
        }
        $this->redirectSuccess('/admin/operations/todos', 'Task removed.');
    }

    public function activity(): void
    {
        $this->requirePermission('hr_activity', 'view');
        $filters = [
            'staff_user_id' => $this->request->integer('staff_user_id') ?: null,
            'action' => trim($this->request->string('action')),
            'date_from' => trim($this->request->string('date_from')),
            'date_to' => trim($this->request->string('date_to')),
            'q' => trim($this->request->string('q')),
        ];

        $this->render('hr/activity', [
            'title' => 'Team Activity & Work Logs',
            'logs' => $this->hr->teamActivityLogs($filters),
            'filters' => $filters,
            'staffOptions' => $this->hr->staffDirectoryOptions(),
        ]);
    }

    private function csrf(): void
    {
        if (!csrf_validate()) {
            http_response_code(419);
            exit('Your session expired.');
        }
    }
}
