<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Services\HrOperationsService;

final class HrAttendanceController extends AdminController
{
    public function __construct(private readonly Request $request)
    {
        parent::__construct();
    }

    public function my(): void
    {
        $user = $this->shared['user'];
        $userId = (int) ($user['id'] ?? 0);
        $month = $this->hr->normalizeMonth($this->request->string('month', date('Y-m')));
        $summary = $userId > 0 ? $this->hr->staffMonthAttendance($userId, $month) : [
            'month' => $month, 'sessions' => [], 'daily' => [], 'days_worked' => 0, 'total_seconds' => 0, 'reconciliation' => null,
        ];

        $this->render('hr/attendance-my', [
            'title' => 'Punch In / Out & My Log',
            'month' => $month,
            'summary' => $summary,
            'hrStatus' => $this->shared['hrStatus'],
            'workModes' => HrOperationsService::WORK_MODES,
        ]);
    }

    public function punchIn(): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $userId = (int) ($user['id'] ?? 0);
        if (($user['user_type'] ?? '') !== 'staff') {
            $this->redirectInfo($this->safeRedirect(), 'Administrators are exempted from daily punch-in requirements.');
        }

        $workMode = $this->request->string('work_mode', 'office');
        $note = $this->request->string('note');
        $this->hr->punchIn($userId, $workMode, $note);

        $this->redirectSuccess($this->safeRedirect(), 'Punched in cleanly. Your continuous workday timer is now running.');
    }

    public function punchOut(): never
    {
        $this->csrf();
        $user = $this->shared['user'];
        $userId = (int) ($user['id'] ?? 0);
        if (($user['user_type'] ?? '') !== 'staff') {
            $this->redirectInfo($this->safeRedirect(), 'Administrators are exempted from punch-out tracking.');
        }

        $closed = $this->hr->punchOut($userId, $this->request->string('note'));
        if ($closed === null) {
            $this->redirectError('/admin/attendance/my', 'No active punch-in session was found.');
        }

        $this->redirectSuccess(
            '/admin/attendance/my',
            'Punched out and saved (' . HrOperationsService::formatDuration((int) ($closed['duration_seconds'] ?? 0)) . ' recorded for this session).'
        );
    }

    public function timesheets(): void
    {
        $this->requirePermission('attendance', 'view');
        $user = $this->shared['user'];
        $month = $this->hr->normalizeMonth($this->request->string('month', date('Y-m')));
        $staffId = $this->request->integer('staff_user_id') ?: null;
        $department = trim($this->request->string('department'));

        $rows = $this->hr->adminMonthlyTimesheets($month, $staffId, $department);
        $staffOptions = $this->hr->staffDirectoryOptions();
        $departments = array_values(array_unique(array_filter(array_column($staffOptions, 'department'))));
        sort($departments);

        $this->render('hr/timesheets', [
            'title' => 'Timesheets & Payroll Reconciliation',
            'month' => $month,
            'staffId' => $staffId,
            'department' => $department,
            'departments' => $departments,
            'staffOptions' => $staffOptions,
            'rows' => $rows,
            'canEdit' => $this->permissions->can($user, 'attendance', 'edit'),
            'canApprove' => $this->permissions->can($user, 'attendance', 'approve'),
            'canExport' => $this->permissions->can($user, 'attendance', 'export'),
            'workModes' => HrOperationsService::WORK_MODES,
            'reconcileStatuses' => HrOperationsService::RECONCILE_STATUSES,
        ]);
    }

    public function adjustSession(): never
    {
        $this->requirePermission('attendance', 'edit');
        $this->csrf();

        $staffId = $this->request->integer('staff_user_id');
        $workDate = $this->request->string('work_date');
        $inTime = $this->request->string('in_time');
        $outTime = $this->request->string('out_time');
        $workMode = $this->request->string('work_mode', 'office');
        $note = $this->request->string('note');
        $sessionId = $this->request->integer('session_id') ?: null;
        $month = $this->hr->normalizeMonth($this->request->string('month', substr($workDate, 0, 7)));

        if ($staffId < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate) || $inTime === '') {
            $this->redirectError('/admin/attendance/timesheets?month=' . urlencode($month), 'Staff member, work date, and punch-in time are required.');
        }

        $actorId = (int) ($this->shared['user']['id'] ?? 0);
        $this->hr->adjustAttendanceSession($staffId, $workDate, $inTime, $outTime !== '' ? $outTime : null, $workMode, $note, $actorId, $sessionId);

        $this->redirectSuccess('/admin/attendance/timesheets?month=' . urlencode($month) . '&staff_user_id=' . $staffId, 'Attendance session saved and audit-logged.');
    }

    public function reconcile(): never
    {
        $this->requirePermission('attendance', 'approve');
        $this->csrf();

        $staffId = $this->request->integer('staff_user_id');
        $month = $this->hr->normalizeMonth($this->request->string('month', date('Y-m')));
        $adjMinutes = (int) $this->request->input('adjustment_minutes', 0);
        $payableDays = max(0.0, min(31.0, (float) $this->request->input('payable_days', 0)));
        $status = $this->request->string('status', 'verified');
        $remarks = $this->request->string('remarks');

        if ($staffId < 1) {
            $this->redirectError('/admin/attendance/timesheets?month=' . urlencode($month), 'Invalid staff member.');
        }

        $actorId = (int) ($this->shared['user']['id'] ?? 0);
        $this->hr->reconcileMonth($staffId, $month, $adjMinutes, $payableDays, $status, $remarks, $actorId);

        $this->redirectSuccess('/admin/attendance/timesheets?month=' . urlencode($month), 'Monthly payroll reconciliation saved.');
    }

    public function exportTimesheets(): never
    {
        $this->requirePermission('attendance', 'export');
        $month = $this->hr->normalizeMonth($this->request->string('month', date('Y-m')));
        $staffId = $this->request->integer('staff_user_id') ?: null;
        $department = trim($this->request->string('department'));

        $rows = $this->hr->adminMonthlyTimesheets($month, $staffId, $department);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="udyam-payroll-timesheet-' . $month . '.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Month', 'Employee Code', 'Staff Name', 'Department', 'Designation',
            'Days Worked', 'Scheduled Roster Days', 'Approved Leave Days',
            'Worked Hours (HH:MM)', 'Adjustment (Mins)', 'Net Payroll Hours (HH:MM)',
            'Payable Days', 'Reconciliation Status', 'Verified By', 'Remarks',
        ]);
        foreach ($rows as $row) {
            $st = $row['staff'];
            $rec = $row['reconciliation'];
            fputcsv($out, [
                $month,
                $st['employee_code'] ?? '',
                $st['name'] ?? '',
                $st['department'] ?? '',
                $st['designation'] ?? '',
                $row['days_worked'],
                $row['scheduled_days'],
                $row['leave_days'],
                HrOperationsService::formatDuration((int) $row['worked_seconds']),
                (int) round(((int) $row['adjustment_seconds']) / 60),
                HrOperationsService::formatDuration((int) $row['net_seconds']),
                number_format((float) $row['payable_days'], 1),
                HrOperationsService::RECONCILE_STATUSES[(string) ($rec['status'] ?? 'draft')] ?? 'Draft',
                $rec['reconciled_by_name'] ?? '',
                $rec['remarks'] ?? '',
            ]);
        }
        fclose($out);
        exit;
    }

    private function safeRedirect(): string
    {
        $target = trim($this->request->string('redirect_to', '/admin/attendance/my'));
        if ($target === '' || !str_starts_with($target, '/admin')) {
            return '/admin/attendance/my';
        }
        return $target;
    }

    private function csrf(): void
    {
        if (!csrf_validate()) {
            http_response_code(419);
            exit('Your session expired.');
        }
    }
}
