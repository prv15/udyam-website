<?php
$prevMonth = date('Y-m', strtotime($month . '-01 -1 month'));
$nextMonth = date('Y-m', strtotime($month . '-01 +1 month'));
$totalNetSeconds = array_sum(array_map(static fn (array $r): int => (int) ($r['net_seconds'] ?? 0), $rows));
$verifiedCount = count(array_filter($rows, static fn (array $r): bool => in_array((string) ($r['reconciliation']['status'] ?? ''), ['verified', 'locked_for_payroll'], true)));
$onlineNowCount = count(array_filter($rows, static fn (array $r): bool => !empty($r['has_open_session'])));
?>
<div class="page-header">
    <div>
        <span class="staff-eyebrow">Payroll &amp; Timesheets</span>
        <h2>Timesheets &amp; Payroll Reconciliation</h2>
        <p>Inspect staff daily punch timestamps, adjust missed punches, and reconcile monthly hours for payroll (<?= htmlspecialchars(date('F Y', strtotime($month . '-01'))) ?>).</p>
    </div>
    <div class="hr-header-actions">
        <?php if ($canEdit): ?>
            <button type="button" class="btn" data-hr-open-modal="hrAdjustSessionModal"><i data-lucide="plus-circle"></i> Add / Adjust Punch</button>
        <?php endif; ?>
        <?php if ($canExport): ?>
            <a class="btn btn-primary" href="<?= htmlspecialchars(url('/admin/attendance/timesheets/export?month=' . urlencode($month) . '&staff_user_id=' . (int) ($staffId ?? 0) . '&department=' . urlencode($department))) ?>"><i data-lucide="download"></i> Export Payroll CSV</a>
        <?php endif; ?>
    </div>
</div>

<div class="hr-kpi-grid">
    <div class="card hr-kpi-card">
        <span>Staff Tracked</span>
        <strong><?= count($rows) ?></strong>
        <small><?= $onlineNowCount ?> currently online</small>
    </div>
    <div class="card hr-kpi-card">
        <span>Total Team Hours</span>
        <strong><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration($totalNetSeconds)) ?></strong>
        <small>Net reconciled hours (<?= htmlspecialchars(date('M Y', strtotime($month . '-01'))) ?>)</small>
    </div>
    <div class="card hr-kpi-card">
        <span>Payroll Reconciled</span>
        <strong><?= $verifiedCount ?> / <?= count($rows) ?></strong>
        <small>Verified or locked for payroll</small>
    </div>
    <div class="card hr-kpi-card">
        <span>Month Navigator</span>
        <div class="hr-mini-nav">
            <a href="<?= htmlspecialchars(url('/admin/attendance/timesheets?month=' . $prevMonth)) ?>">← <?= htmlspecialchars(date('M', strtotime($prevMonth . '-01'))) ?></a>
            <strong><?= htmlspecialchars(date('M Y', strtotime($month . '-01'))) ?></strong>
            <a href="<?= htmlspecialchars(url('/admin/attendance/timesheets?month=' . $nextMonth)) ?>"><?= htmlspecialchars(date('M', strtotime($nextMonth . '-01'))) ?> →</a>
        </div>
    </div>
</div>

<section class="card hr-filter-card">
    <form method="get" action="<?= htmlspecialchars(url('/admin/attendance/timesheets')) ?>" class="hr-filter-grid">
        <label>
            <span>Month</span>
            <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($month) ?>" onchange="this.form.submit()">
        </label>
        <label>
            <span>Staff Member</span>
            <select name="staff_user_id" class="form-control" onchange="this.form.submit()">
                <option value="">All Staff Members</option>
                <?php foreach ($staffOptions as $st): ?>
                    <option value="<?= (int) $st['id'] ?>"<?= (int) $staffId === (int) $st['id'] ? ' selected' : '' ?>>
                        <?= htmlspecialchars((string) $st['name']) ?> (<?= htmlspecialchars((string) ($st['employee_code'] ?? '')) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Department</span>
            <select name="department" class="form-control" onchange="this.form.submit()">
                <option value="">All Departments</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?= htmlspecialchars($dept) ?>"<?= $department === $dept ? ' selected' : '' ?>><?= htmlspecialchars($dept) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="hr-filter-actions">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn" href="<?= htmlspecialchars(url('/admin/attendance/timesheets?month=' . urlencode($month))) ?>">Reset</a>
        </div>
    </form>
</section>

<section class="card hr-panel">
    <?php if ($rows === []): ?>
        <div class="hr-empty-state"><i data-lucide="users"></i><strong>No staff records match these filters</strong><span>Try clearing filters or adding staff under People &amp; Staff.</span></div>
    <?php else: ?>
        <div class="hr-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Staff Member</th>
                        <th>Days Worked</th>
                        <th>Roster / Leave</th>
                        <th>Worked Hours</th>
                        <th>Offline / Idle</th>
                        <th>Net Payroll</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $st = $row['staff'];
                        $rec = $row['reconciliation'];
                        $recStatus = (string) ($rec['status'] ?? 'draft');
                        $adjMin = (int) round(((int) $row['adjustment_seconds']) / 60);
                        ?>
                        <tr>
                            <td>
                                <a class="hr-staff-link" href="<?= htmlspecialchars(url('/admin/staff/' . (int) $st['id'])) ?>">
                                    <strong><?= htmlspecialchars((string) $st['name']) ?></strong>
                                    <small><?= htmlspecialchars((string) ($st['employee_code'] ?? '')) ?> · <?= htmlspecialchars((string) ($st['department'] ?? '')) ?></small>
                                </a>
                                <?php if (!empty($row['has_open_session'])): ?>
                                    <span class="hr-badge tone-green">Online Now</span>
                                <?php endif; ?>
                                <?php if (!empty($st['hr_exempt'])): ?>
                                    <span class="hr-badge tone-purple">Exempt</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= (int) $row['days_worked'] ?> days</strong>
                                <small class="table-subtext"><?= count($row['sessions']) ?> punch logs</small>
                            </td>
                            <td>
                                <span><?= (int) $row['scheduled_days'] ?> rostered</span>
                                <small class="table-subtext"><?= number_format((float) $row['leave_days'], 1) ?> approved leave</small>
                            </td>
                            <td><strong><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) $row['worked_seconds'])) ?></strong></td>
                            <td>
                                <?php $offCount = count($row['offline_logs'] ?? []); ?>
                                <strong class="<?= $offCount > 0 ? 'text-amber' : '' ?>"><?= $offCount ?> interval<?= $offCount === 1 ? '' : 's' ?></strong>
                                <small class="table-subtext"><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) ($row['offline_seconds'] ?? 0))) ?> idle</small>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) $row['net_seconds'])) ?></strong>
                                <small class="table-subtext"><?= number_format((float) $row['payable_days'], 1) ?> payable days<?= $adjMin !== 0 ? ' (' . ($adjMin > 0 ? '+' : '') . $adjMin . 'm adj)' : '' ?></small>
                            </td>
                            <td>
                                <span class="hr-badge tone-<?= $recStatus === 'locked_for_payroll' ? 'green' : ($recStatus === 'verified' ? 'blue' : 'slate') ?>">
                                    <?= htmlspecialchars($reconcileStatuses[$recStatus] ?? 'Draft') ?>
                                </span>
                                <?php if (!empty($rec['reconciled_by_name'])): ?>
                                    <small class="table-subtext">By <?= htmlspecialchars((string) $rec['reconciled_by_name']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="hr-row-btns">
                                    <button type="button" class="btn btn-sm" data-hr-toggle="sessions-<?= (int) $st['id'] ?>">Logs (<?= count($row['sessions']) ?>)</button>
                                    <?php if ($canApprove): ?>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-primary"
                                            data-hr-reconcile
                                            data-staff-id="<?= (int) $st['id'] ?>"
                                            data-staff-name="<?= htmlspecialchars((string) $st['name'], ENT_QUOTES) ?>"
                                            data-worked="<?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) $row['worked_seconds']), ENT_QUOTES) ?>"
                                            data-adj="<?= $adjMin ?>"
                                            data-days="<?= htmlspecialchars((string) $row['payable_days'], ENT_QUOTES) ?>"
                                            data-status="<?= htmlspecialchars($recStatus, ENT_QUOTES) ?>"
                                            data-remarks="<?= htmlspecialchars((string) ($rec['remarks'] ?? ''), ENT_QUOTES) ?>"
                                        >Reconcile</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <tr id="sessions-<?= (int) $st['id'] ?>" class="hr-expand-row" hidden>
                            <td colspan="8">
                                <?php if ($row['sessions'] === []): ?>
                                    <p class="staff-muted">No punch sessions recorded in <?= htmlspecialchars($month) ?>.</p>
                                <?php else: ?>
                                    <div class="hr-mini-session-grid">
                                        <?php foreach ($row['sessions'] as $sess): ?>
                                            <div class="hr-mini-session">
                                                <div>
                                                    <strong><?= htmlspecialchars(date('d M (D)', strtotime((string) $sess['work_date']))) ?></strong>
                                                    <span><?= htmlspecialchars(date('h:i A', strtotime((string) $sess['punched_in_at']))) ?> → <?= $sess['punched_out_at'] ? htmlspecialchars(date('h:i A', strtotime((string) $sess['punched_out_at']))) : 'Still Online' ?></span>
                                                    <?php if (!empty($sess['close_reason']) && $sess['close_reason'] !== 'manual'): ?>
                                                        <small class="hr-badge tone-<?= $sess['close_reason'] === 'idle_timeout' ? 'rose' : 'amber' ?>" style="margin-top:4px"><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) $sess['close_reason']))) ?></small>
                                                    <?php endif; ?>
                                                    <?php if (!empty($sess['is_overtime'])): ?>
                                                        <small class="hr-badge tone-purple" style="margin-top:4px">Overtime till <?= htmlspecialchars(date('h:i A', strtotime((string) $sess['overtime_until']))) ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <div>
                                                    <b><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) $sess['effective_seconds'])) ?></b>
                                                    <?php if ($canEdit): ?>
                                                        <button
                                                            type="button"
                                                            class="hr-inline-edit-btn"
                                                            data-hr-edit-session
                                                            data-session-id="<?= (int) $sess['id'] ?>"
                                                            data-staff-id="<?= (int) $st['id'] ?>"
                                                            data-date="<?= htmlspecialchars((string) $sess['work_date'], ENT_QUOTES) ?>"
                                                            data-in="<?= htmlspecialchars(date('H:i', strtotime((string) $sess['punched_in_at'])), ENT_QUOTES) ?>"
                                                            data-out="<?= $sess['punched_out_at'] ? htmlspecialchars(date('H:i', strtotime((string) $sess['punched_out_at'])), ENT_QUOTES) : '' ?>"
                                                            data-mode="<?= htmlspecialchars((string) ($sess['work_mode'] ?? 'office'), ENT_QUOTES) ?>"
                                                        >Edit</button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($row['offline_logs'])): ?>
                                    <div style="margin-top:12px">
                                        <strong style="display:block;font-size:11.5px;color:#b45309;margin-bottom:6px">Offline / Inactivity Intervals (<?= count($row['offline_logs']) ?>)</strong>
                                        <div class="hr-mini-session-grid">
                                            <?php foreach ($row['offline_logs'] as $off): ?>
                                                <div class="hr-mini-session" style="border-color:#fed7aa;background:#fffaf0">
                                                    <div>
                                                        <strong><?= htmlspecialchars(date('d M (D)', strtotime((string) $off['work_date']))) ?></strong>
                                                        <span>Offline <?= htmlspecialchars(date('h:i:s A', strtotime((string) $off['offline_started_at']))) ?> → <?= $off['offline_ended_at'] ? htmlspecialchars(date('h:i:s A', strtotime((string) $off['offline_ended_at']))) : 'Still Offline' ?></span>
                                                    </div>
                                                    <div><b><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) ($off['effective_seconds'] ?? 0))) ?></b></div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($canApprove): ?>
<div class="hr-modal-backdrop" id="hrReconcileModal" hidden>
    <div class="hr-modal-card" role="dialog" aria-modal="true">
        <div class="hr-modal-head">
            <div><span class="staff-eyebrow">Payroll Approval</span><h3 id="recTitle">Reconcile Timesheet</h3></div>
            <button type="button" class="hr-modal-close" data-hr-close-modal="hrReconcileModal"><i data-lucide="x"></i></button>
        </div>
        <p class="hr-modal-sub">Tracked worked time for <strong id="recStaffName"></strong>: <strong id="recWorked"></strong></p>
        <form method="post" action="<?= htmlspecialchars(url('/admin/attendance/reconcile')) ?>" class="admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="staff_user_id" id="recStaffId">
            <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>">
            <div class="hr-form-two">
                <label>Time Adjustment (minutes, +/-)
                    <input type="number" name="adjustment_minutes" id="recAdj" value="0">
                </label>
                <label>Payable Days
                    <input type="number" step="0.5" min="0" max="31" name="payable_days" id="recDays" required>
                </label>
            </div>
            <label>Reconciliation Status
                <select name="status" id="recStatus">
                    <?php foreach ($reconcileStatuses as $k => $v): ?>
                        <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Payroll Remarks
                <textarea name="remarks" id="recRemarks" rows="3" placeholder="Overtime, approved compensation, deduction notes..."></textarea>
            </label>
            <div class="hr-modal-actions">
                <button type="button" class="btn" data-hr-close-modal="hrReconcileModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Reconciliation</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canEdit): ?>
<div class="hr-modal-backdrop" id="hrAdjustSessionModal" hidden>
    <div class="hr-modal-card" role="dialog" aria-modal="true">
        <div class="hr-modal-head">
            <div><span class="staff-eyebrow">Attendance Correction</span><h3 id="adjTitle">Add / Edit Punch Session</h3></div>
            <button type="button" class="hr-modal-close" data-hr-close-modal="hrAdjustSessionModal"><i data-lucide="x"></i></button>
        </div>
        <form method="post" action="<?= htmlspecialchars(url('/admin/attendance/sessions/adjust')) ?>" class="admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="session_id" id="adjSessionId">
            <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>">
            <label>Staff Member
                <select name="staff_user_id" id="adjStaffId" required>
                    <?php foreach ($staffOptions as $st): ?>
                        <option value="<?= (int) $st['id'] ?>"><?= htmlspecialchars((string) $st['name']) ?> (<?= htmlspecialchars((string) ($st['employee_code'] ?? '')) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="hr-form-two">
                <label>Work Date <input type="date" name="work_date" id="adjDate" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required></label>
                <label>Work Mode
                    <select name="work_mode" id="adjMode">
                        <?php foreach ($workModes as $k => $v): ?><option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="hr-form-two">
                <label>Punch In Time <input type="time" name="in_time" id="adjIn" value="09:30" required></label>
                <label>Punch Out Time (leave empty if still running) <input type="time" name="out_time" id="adjOut" value="18:30"></label>
            </div>
            <label>Audit Reason / Note
                <input type="text" name="note" maxlength="300" placeholder="e.g. Missed punch-out on field visit">
            </label>
            <div class="hr-modal-actions">
                <button type="button" class="btn" data-hr-close-modal="hrAdjustSessionModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Attendance Log</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-hr-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.getAttribute('data-hr-toggle'));
            if (target) target.hidden = !target.hidden;
        });
    });
    document.querySelectorAll('[data-hr-open-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-hr-open-modal');
            const m = document.getElementById(id);
            if (id === 'hrAdjustSessionModal') {
                document.getElementById('adjTitle').textContent = 'Add Punch Session';
                document.getElementById('adjSessionId').value = '';
            }
            if (m) m.hidden = false;
        });
    });
    document.querySelectorAll('[data-hr-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const m = document.getElementById(btn.getAttribute('data-hr-close-modal'));
            if (m) m.hidden = true;
        });
    });
    document.querySelectorAll('[data-hr-reconcile]').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('recStaffId').value = btn.dataset.staffId;
            document.getElementById('recStaffName').textContent = btn.dataset.staffName;
            document.getElementById('recWorked').textContent = btn.dataset.worked;
            document.getElementById('recAdj').value = btn.dataset.adj;
            document.getElementById('recDays').value = btn.dataset.days;
            document.getElementById('recStatus').value = btn.dataset.status;
            document.getElementById('recRemarks').value = btn.dataset.remarks || '';
            document.getElementById('hrReconcileModal').hidden = false;
        });
    });
    document.querySelectorAll('[data-hr-edit-session]').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('adjTitle').textContent = 'Edit Punch Session';
            document.getElementById('adjSessionId').value = btn.dataset.sessionId;
            document.getElementById('adjStaffId').value = btn.dataset.staffId;
            document.getElementById('adjDate').value = btn.dataset.date;
            document.getElementById('adjIn').value = btn.dataset.in;
            document.getElementById('adjOut').value = btn.dataset.out || '';
            document.getElementById('adjMode').value = btn.dataset.mode || 'office';
            document.getElementById('hrAdjustSessionModal').hidden = false;
        });
    });
});
</script>
