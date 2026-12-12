<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Services\HrOperationsService;

final class HrLeaveController extends AdminController
{
    public function __construct(private readonly Request $request)
    {
        parent::__construct();
    }

    public function my(): void
    {
        $user = $this->shared['user'];
        $userId = (int) ($user['id'] ?? 0);

        $this->render('hr/leave-my', [
            'title' => 'My Leave & Unavailability',
            'requests' => $userId > 0 ? $this->hr->listLeaveRequests(['staff_user_id' => $userId]) : [],
            'leaveTypes' => HrOperationsService::LEAVE_TYPES,
        ]);
    }

    public function store(): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $userId = (int) ($user['id'] ?? 0);
        $targetStaffId = ($user['user_type'] ?? '') === 'admin' && $this->request->integer('staff_user_id') > 0
            ? $this->request->integer('staff_user_id')
            : $userId;

        $err = $this->hr->createLeaveRequest($targetStaffId, [
            'leave_type' => $this->request->string('leave_type', 'unavailability'),
            'start_date' => $this->request->string('start_date'),
            'end_date' => $this->request->string('end_date'),
            'day_part' => $this->request->string('day_part', 'full'),
            'reason' => $this->request->string('reason'),
        ]);

        if ($err !== null) {
            $this->redirectError('/admin/leave/my', $err);
        }
        $this->redirectSuccess('/admin/leave/my', 'Leave / unavailability request submitted for admin approval.');
    }

    public function cancel(int $id): never
    {
        $this->csrf();
        $userId = (int) ($this->shared['user']['id'] ?? 0);
        if (!$this->hr->cancelLeaveRequest($id, $userId)) {
            $this->redirectError('/admin/leave/my', 'Only pending requests can be cancelled.');
        }
        $this->redirectSuccess('/admin/leave/my', 'Leave request cancelled.');
    }

    public function approvals(): void
    {
        $this->requirePermission('leave', 'view');
        $user = $this->shared['user'];
        $month = trim($this->request->string('month'));
        if ($month !== '') {
            $month = $this->hr->normalizeMonth($month);
        }
        $filters = [
            'staff_user_id' => $this->request->integer('staff_user_id') ?: null,
            'status' => trim($this->request->string('status', 'pending')),
            'leave_type' => trim($this->request->string('leave_type')),
            'month' => $month,
        ];

        $this->render('hr/leave-approvals', [
            'title' => 'Leave Approvals & Availability',
            'requests' => $this->hr->listLeaveRequests($filters),
            'stats' => $this->hr->leaveDashboardStats(),
            'filters' => $filters,
            'staffOptions' => $this->hr->staffDirectoryOptions(),
            'leaveTypes' => HrOperationsService::LEAVE_TYPES,
            'canApprove' => $this->permissions->can($user, 'leave', 'approve'),
        ]);
    }

    public function review(int $id): never
    {
        $this->requirePermission('leave', 'approve');
        $this->csrf();
        $decision = $this->request->string('decision');
        $note = $this->request->string('review_note');
        $actorId = (int) ($this->shared['user']['id'] ?? 0);

        if (!$this->hr->reviewLeaveRequest($id, $decision, $note, $actorId)) {
            $this->redirectError('/admin/leave/approvals', 'Unable to process leave review.');
        }

        $this->redirectSuccess(
            '/admin/leave/approvals',
            $decision === 'approved' ? 'Leave / unavailability request approved.' : 'Leave / unavailability request rejected.'
        );
    }

    private function csrf(): void
    {
        if (!csrf_validate()) {
            http_response_code(419);
            exit('Your session expired.');
        }
    }
}
