<div class="page-header">
    <div>
        <span class="staff-eyebrow">Admin Operations Oversight</span>
        <h2>Team Activity &amp; Work Logs</h2>
        <p>Live audit stream across staff punch-ins/outs, roster updates, daily to-do logs, deadline extensions, and leave requests.</p>
    </div>
    <div class="hr-header-actions">
        <a class="btn" href="<?= htmlspecialchars(url('/admin/operations/todos?scope=all')) ?>"><i data-lucide="list-checks"></i> View Team To-Dos</a>
        <a class="btn btn-primary" href="<?= htmlspecialchars(url('/admin/attendance/timesheets')) ?>"><i data-lucide="clock-3"></i> Timesheets</a>
    </div>
</div>

<section class="card hr-filter-card">
    <form method="get" action="<?= htmlspecialchars(url('/admin/operations/activity')) ?>" class="hr-filter-grid">
        <label>
            <span>Staff Member</span>
            <select name="staff_user_id" class="form-control" onchange="this.form.submit()">
                <option value="">All Staff Members</option>
                <?php foreach ($staffOptions as $st): ?>
                    <option value="<?= (int) $st['id'] ?>"<?= (int) ($filters['staff_user_id'] ?? 0) === (int) $st['id'] ? ' selected' : '' ?>>
                        <?= htmlspecialchars((string) $st['name']) ?> (<?= htmlspecialchars((string) ($st['employee_code'] ?? '')) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Category</span>
            <select name="action" class="form-control" onchange="this.form.submit()">
                <option value="">All Events</option>
                <option value="punch_"<?= ($filters['action'] ?? '') === 'punch_' ? ' selected' : '' ?>>Punch In / Punch Out</option>
                <option value="todo_"<?= ($filters['action'] ?? '') === 'todo_' ? ' selected' : '' ?>>To-Do &amp; Work Logs</option>
                <option value="roster_"<?= ($filters['action'] ?? '') === 'roster_' ? ' selected' : '' ?>>Roster Schedule</option>
                <option value="leave_"<?= ($filters['action'] ?? '') === 'leave_' ? ' selected' : '' ?>>Leave &amp; Unavailability</option>
                <option value="timesheet_"<?= ($filters['action'] ?? '') === 'timesheet_' ? ' selected' : '' ?>>Timesheet Adjustments</option>
            </select>
        </label>
        <label>
            <span>From Date</span>
            <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars((string) ($filters['date_from'] ?? '')) ?>">
        </label>
        <label>
            <span>To Date</span>
            <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars((string) ($filters['date_to'] ?? '')) ?>">
        </label>
        <label>
            <span>Keyword</span>
            <input type="text" name="q" class="form-control" value="<?= htmlspecialchars((string) ($filters['q'] ?? '')) ?>" placeholder="Search activity description...">
        </label>
        <div class="hr-filter-actions">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn" href="<?= htmlspecialchars(url('/admin/operations/activity')) ?>">Reset</a>
        </div>
    </form>
</section>

<section class="card hr-panel">
    <?php if ($logs === []): ?>
        <div class="hr-empty-state"><i data-lucide="activity"></i><strong>No activity records match these filters</strong><span>Activity events appear automatically as staff log in, punch in/out, update tasks, or apply leave.</span></div>
    <?php else: ?>
        <div class="hr-table-wrap">
            <table class="data-table">
                <thead><tr><th>Timestamp</th><th>Staff Member</th><th>Event</th><th>Details</th><th>Actor</th></tr></thead>
                <tbody>
                    <?php foreach ($logs as $row): ?>
                        <?php
                        $act = (string) ($row['action'] ?? '');
                        $tone = str_starts_with($act, 'punch_in') || str_contains($act, 'completed') || str_contains($act, 'approved')
                            ? 'green'
                            : (str_contains($act, 'extended') || str_contains($act, 'adjusted') ? 'amber'
                            : (str_contains($act, 'rejected') || str_contains($act, 'punch_out') ? 'rose' : 'blue'));
                        ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $row['created_at']))) ?></td>
                            <td>
                                <a class="hr-staff-link" href="<?= htmlspecialchars(url('/admin/staff/' . (int) $row['staff_user_id'])) ?>">
                                    <strong><?= htmlspecialchars((string) ($row['staff_name'] ?? '')) ?></strong>
                                    <small><?= htmlspecialchars((string) ($row['employee_code'] ?? '')) ?></small>
                                </a>
                            </td>
                            <td><span class="hr-badge tone-<?= $tone ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $act))) ?></span></td>
                            <td><?= htmlspecialchars((string) ($row['description'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($row['actor_name'] ?? 'System')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
