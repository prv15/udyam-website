<?php
$monthStart = (string) ($calendar['month_start'] ?? date('Y-m-01'));
$monthEnd = (string) ($calendar['month_end'] ?? date('Y-m-t'));
$entries = $calendar['entries'] ?? [];
$byDate = $calendar['by_date'] ?? [];
$leavesByDate = $calendar['leaves_by_date'] ?? [];

$prevMonth = date('Y-m', strtotime($monthStart . ' -1 month'));
$nextMonth = date('Y-m', strtotime($monthStart . ' +1 month'));
$firstWeekday = (int) date('N', strtotime($monthStart)); // 1 (Mon) .. 7 (Sun)
$daysInMonth = (int) date('t', strtotime($monthStart));
$today = date('Y-m-d');
?>
<div class="page-header">
    <div>
        <span class="staff-eyebrow">Operations &amp; Work</span>
        <h2>Work Roster &amp; Shift Calendar</h2>
        <p>Schedule staff across projects, partner accounts, and daily operational duties with full calendar visibility.</p>
    </div>
    <div class="hr-header-actions">
        <a class="btn<?= $viewMode === 'calendar' ? ' btn-primary' : '' ?>" href="<?= htmlspecialchars(url('/admin/operations/roster?month=' . urlencode($month) . '&view=calendar&staff_user_id=' . (int) ($staffId ?? 0))) ?>"><i data-lucide="calendar-days"></i> Calendar View</a>
        <a class="btn<?= $viewMode === 'list' ? ' btn-primary' : '' ?>" href="<?= htmlspecialchars(url('/admin/operations/roster?month=' . urlencode($month) . '&view=list&staff_user_id=' . (int) ($staffId ?? 0))) ?>"><i data-lucide="list"></i> List View</a>
        <?php if ($canCreate): ?>
            <button type="button" class="btn btn-primary" data-hr-open-roster><i data-lucide="plus"></i> Assign Roster Work</button>
        <?php endif; ?>
    </div>
</div>

<section class="card hr-filter-card">
    <form method="get" action="<?= htmlspecialchars(url('/admin/operations/roster')) ?>" class="hr-filter-grid">
        <input type="hidden" name="view" value="<?= htmlspecialchars($viewMode) ?>">
        <label>
            <span>Month</span>
            <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($month) ?>" onchange="this.form.submit()">
        </label>
        <label>
            <span>Staff Member</span>
            <select name="staff_user_id" class="form-control" onchange="this.form.submit()">
                <option value="">All Team Members</option>
                <?php foreach ($staffOptions as $st): ?>
                    <option value="<?= (int) $st['id'] ?>"<?= (int) $staffId === (int) $st['id'] ? ' selected' : '' ?>><?= htmlspecialchars((string) $st['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Work Category</span>
            <select name="work_category" class="form-control" onchange="this.form.submit()">
                <option value="">All Categories</option>
                <?php foreach ($categories as $k => $v): ?>
                    <option value="<?= htmlspecialchars($k) ?>"<?= $category === $k ? ' selected' : '' ?>><?= htmlspecialchars($v) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Status</span>
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                <?php foreach ($statuses as $k => $v): ?>
                    <option value="<?= htmlspecialchars($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= htmlspecialchars($v) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="hr-filter-actions">
            <a class="btn" href="<?= htmlspecialchars(url('/admin/operations/roster?month=' . $prevMonth . '&view=' . $viewMode)) ?>">← <?= htmlspecialchars(date('M', strtotime($prevMonth . '-01'))) ?></a>
            <a class="btn" href="<?= htmlspecialchars(url('/admin/operations/roster?month=' . date('Y-m') . '&view=' . $viewMode)) ?>">Today</a>
            <a class="btn" href="<?= htmlspecialchars(url('/admin/operations/roster?month=' . $nextMonth . '&view=' . $viewMode)) ?>"><?= htmlspecialchars(date('M', strtotime($nextMonth . '-01'))) ?> →</a>
        </div>
    </form>
</section>

<?php if ($viewMode === 'calendar'): ?>
    <section class="card hr-calendar-card">
        <div class="hr-calendar-header">
            <h3><?= htmlspecialchars(date('F Y', strtotime($monthStart))) ?></h3>
            <div class="hr-calendar-legend">
                <span><i class="dot tone-blue"></i> Scheduled</span>
                <span><i class="dot tone-amber"></i> In Progress</span>
                <span><i class="dot tone-green"></i> Completed</span>
                <span><i class="dot tone-rose"></i> Approved Leave</span>
            </div>
        </div>
        <div class="hr-calendar-grid">
            <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $wd): ?>
                <div class="hr-cal-weekday"><?= $wd ?></div>
            <?php endforeach; ?>
            <?php for ($pad = 1; $pad < $firstWeekday; $pad++): ?>
                <div class="hr-cal-day is-empty"></div>
            <?php endfor; ?>
            <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                <?php
                $dateStr = sprintf('%s-%02d', $month, $day);
                $dayEntries = $byDate[$dateStr] ?? [];
                $dayLeaves = $leavesByDate[$dateStr] ?? [];
                $isToday = $dateStr === $today;
                ?>
                <div class="hr-cal-day<?= $isToday ? ' is-today' : '' ?>">
                    <div class="hr-cal-day-top">
                        <span><?= $day ?></span>
                        <?php if ($canCreate): ?>
                            <button type="button" class="hr-cal-add" data-hr-open-roster data-date="<?= htmlspecialchars($dateStr) ?>" title="Assign work on <?= htmlspecialchars($dateStr) ?>">+</button>
                        <?php endif; ?>
                    </div>
                    <div class="hr-cal-items">
                        <?php foreach ($dayLeaves as $lv): ?>
                            <div class="hr-cal-leave-pill" title="Approved <?= htmlspecialchars($lv['leave_type']) ?>: <?= htmlspecialchars($lv['staff_name']) ?>">
                                Off · <?= htmlspecialchars((string) $lv['staff_name']) ?>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach ($dayEntries as $entry): ?>
                            <?php
                            $tone = match ((string) ($entry['status'] ?? 'scheduled')) {
                                'completed' => 'tone-green',
                                'in_progress' => 'tone-amber',
                                'cancelled' => 'tone-slate',
                                default => 'tone-blue',
                            };
                            $timeLabel = !empty($entry['start_time']) ? date('H:i', strtotime((string) $entry['start_time'])) . ' ' : '';
                            ?>
                            <button
                                type="button"
                                class="hr-cal-event <?= $tone ?>"
                                data-hr-inspect-roster
                                data-id="<?= (int) $entry['id'] ?>"
                                data-title="<?= htmlspecialchars((string) $entry['title'], ENT_QUOTES) ?>"
                                data-staff-id="<?= (int) $entry['staff_user_id'] ?>"
                                data-staff-name="<?= htmlspecialchars((string) $entry['staff_name'], ENT_QUOTES) ?>"
                                data-date="<?= htmlspecialchars((string) $entry['roster_date'], ENT_QUOTES) ?>"
                                data-category="<?= htmlspecialchars((string) $entry['work_category'], ENT_QUOTES) ?>"
                                data-mode="<?= htmlspecialchars((string) $entry['work_mode'], ENT_QUOTES) ?>"
                                data-priority="<?= htmlspecialchars((string) $entry['priority'], ENT_QUOTES) ?>"
                                data-status="<?= htmlspecialchars((string) $entry['status'], ENT_QUOTES) ?>"
                                data-start-time="<?= htmlspecialchars((string) ($entry['start_time'] ?? ''), ENT_QUOTES) ?>"
                                data-end-time="<?= htmlspecialchars((string) ($entry['end_time'] ?? ''), ENT_QUOTES) ?>"
                                data-notes="<?= htmlspecialchars((string) ($entry['notes'] ?? ''), ENT_QUOTES) ?>"
                            >
                                <strong><?= htmlspecialchars($timeLabel . (string) $entry['staff_name']) ?></strong>
                                <span><?= htmlspecialchars((string) $entry['title']) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endfor; ?>
        </div>
    </section>
<?php else: ?>
    <section class="card hr-panel">
        <?php if ($entries === []): ?>
            <div class="hr-empty-state"><i data-lucide="calendar-x"></i><strong>No roster assignments for <?= htmlspecialchars(date('M Y', strtotime($monthStart))) ?></strong><span>Assign staff work duties using the Assign Roster Work button.</span></div>
        <?php else: ?>
            <div class="hr-table-wrap">
                <table class="data-table">
                    <thead><tr><th>Date</th><th>Staff Member</th><th>Work Assignment</th><th>Shift / Mode</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($entries as $entry): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars(date('D, d M Y', strtotime((string) $entry['roster_date']))) ?></strong></td>
                                <td><strong><?= htmlspecialchars((string) $entry['staff_name']) ?></strong><small class="table-subtext"><?= htmlspecialchars((string) ($entry['employee_code'] ?? '')) ?></small></td>
                                <td>
                                    <strong><?= htmlspecialchars((string) $entry['title']) ?></strong>
                                    <small class="table-subtext"><?= htmlspecialchars($categories[(string) $entry['work_category']] ?? 'Operations') ?><?= !empty($entry['partner_name']) ? ' · Partner: ' . htmlspecialchars((string) $entry['partner_name']) : '' ?></small>
                                </td>
                                <td>
                                    <span><?= !empty($entry['start_time']) ? htmlspecialchars(date('g:i A', strtotime((string) $entry['start_time'])) . (!empty($entry['end_time']) ? ' – ' . date('g:i A', strtotime((string) $entry['end_time'])) : '')) : 'Flexible' ?></span>
                                    <small class="table-subtext"><?= htmlspecialchars($workModes[(string) $entry['work_mode']] ?? 'Office') ?></small>
                                </td>
                                <td><span class="hr-badge tone-<?= $entry['status'] === 'completed' ? 'green' : ($entry['status'] === 'in_progress' ? 'amber' : 'blue') ?>"><?= htmlspecialchars($statuses[(string) $entry['status']] ?? 'Scheduled') ?></span></td>
                                <td>
                                    <?php if ($canEdit || (int) $entry['staff_user_id'] === $currentUserId): ?>
                                        <form method="post" action="<?= htmlspecialchars(url('/admin/operations/roster/' . (int) $entry['id'] . '/status')) ?>" class="hr-inline-status">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>">
                                            <select name="status" class="form-control" onchange="this.form.submit()">
                                                <?php foreach ($statuses as $sk => $sv): ?>
                                                    <option value="<?= htmlspecialchars($sk) ?>"<?= $entry['status'] === $sk ? ' selected' : '' ?>><?= htmlspecialchars($sv) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($canCreate): ?>
<div class="hr-modal-backdrop" id="hrAssignRosterModal" hidden>
    <div class="hr-modal-card is-wide" role="dialog" aria-modal="true">
        <div class="hr-modal-head">
            <div><span class="staff-eyebrow">Scheduler</span><h3>Assign Staff Roster Work</h3></div>
            <button type="button" class="hr-modal-close" data-hr-close-modal="hrAssignRosterModal"><i data-lucide="x"></i></button>
        </div>
        <form method="post" action="<?= htmlspecialchars(url('/admin/operations/roster/store')) ?>" class="admin-form">
            <?= csrf_field() ?>
            <label>Work Title / Duty *
                <input type="text" name="title" required maxlength="255" placeholder="e.g. Partner KYC Review · PM-SETU Tender Proposal">
            </label>
            <div class="hr-form-two">
                <label>Start Date * <input type="date" name="start_date" id="rosterStartDate" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required></label>
                <label>End Date <input type="date" name="end_date" id="rosterEndDate" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required></label>
            </div>
            <div class="hr-form-two">
                <label>Shift Start <input type="time" name="start_time" value="09:30"></label>
                <label>Shift End <input type="time" name="end_time" value="18:30"></label>
            </div>
            <div class="hr-form-two">
                <label>Category
                    <select name="work_category">
                        <?php foreach ($categories as $k => $v): ?><option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>Work Mode
                    <select name="work_mode">
                        <?php foreach ($workModes as $k => $v): ?><option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="hr-form-two">
                <label>Priority
                    <select name="priority">
                        <?php foreach ($priorities as $k => $v): ?><option value="<?= htmlspecialchars($k) ?>"<?= $k === 'medium' ? ' selected' : '' ?>><?= htmlspecialchars($v) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>Related Partner (Optional)
                    <select name="customer_record_id">
                        <option value="">None / Internal</option>
                        <?php foreach ($partnerOptions as $pt): ?><option value="<?= (int) $pt['id'] ?>"><?= htmlspecialchars((string) $pt['title']) ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="hr-staff-picker">
                <span>Assign to Staff Members *</span>
                <div class="hr-checkbox-grid">
                    <?php foreach ($staffOptions as $st): ?>
                        <label class="hr-check-pill">
                            <input type="checkbox" name="staff_ids[]" value="<?= (int) $st['id'] ?>">
                            <span><?= htmlspecialchars((string) $st['name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <label>Instructions / Notes
                <textarea name="notes" rows="2" placeholder="Deliverables, links, or site coordinates..."></textarea>
            </label>
            <label class="hr-switch-inline">
                <input type="checkbox" name="create_todo" value="1" checked>
                <span>Also add directly to each assigned staff member's To-Do list</span>
            </label>
            <div class="hr-modal-actions">
                <button type="button" class="btn" data-hr-close-modal="hrAssignRosterModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Schedule Assignment</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="hr-modal-backdrop" id="hrInspectRosterModal" hidden>
    <div class="hr-modal-card" role="dialog" aria-modal="true">
        <div class="hr-modal-head">
            <div><span class="staff-eyebrow">Roster Detail</span><h3 id="insTitle"></h3></div>
            <button type="button" class="hr-modal-close" data-hr-close-modal="hrInspectRosterModal"><i data-lucide="x"></i></button>
        </div>
        <p class="hr-modal-sub">Assigned to <strong id="insStaff"></strong> on <strong id="insDate"></strong></p>
        <p id="insNotes" class="hr-inspect-notes"></p>
        <form id="insStatusForm" method="post" action="" class="admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>">
            <label>Update Status
                <select name="status" id="insStatus">
                    <?php foreach ($statuses as $k => $v): ?><option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option><?php endforeach; ?>
                </select>
            </label>
            <div class="hr-modal-actions">
                <button type="submit" class="btn btn-primary">Save Status</button>
            </div>
        </form>
        <?php if ($canDelete): ?>
            <form id="insDeleteForm" method="post" action="" onsubmit="return confirm('Remove this roster assignment?');" style="margin-top:10px;text-align:right">
                <?= csrf_field() ?>
                <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>">
                <button type="submit" class="btn btn-sm btn-danger">Remove Assignment</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const assignModal = document.getElementById('hrAssignRosterModal');
    const inspectModal = document.getElementById('hrInspectRosterModal');
    const currentUserId = <?= (int) $currentUserId ?>;
    const canEditAll = <?= $canEdit ? 'true' : 'false' ?>;
    const baseStatusUrl = <?= json_encode(url('/admin/operations/roster/__ID__/status')) ?>;
    const baseDeleteUrl = <?= json_encode(url('/admin/operations/roster/__ID__/delete')) ?>;

    document.querySelectorAll('[data-hr-open-roster]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const d = btn.dataset.date;
            if (d) {
                document.getElementById('rosterStartDate').value = d;
                document.getElementById('rosterEndDate').value = d;
            }
            if (assignModal) assignModal.hidden = false;
        });
    });

    document.querySelectorAll('[data-hr-inspect-roster]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            const ownerId = Number(btn.dataset.staffId || 0);
            document.getElementById('insTitle').textContent = btn.dataset.title;
            document.getElementById('insStaff').textContent = btn.dataset.staffName;
            document.getElementById('insDate').textContent = btn.dataset.date + (btn.dataset.startTime ? ` (${btn.dataset.startTime.slice(0,5)} - ${(btn.dataset.endTime||'').slice(0,5)})` : '');
            document.getElementById('insNotes').textContent = btn.dataset.notes || 'No additional instructions.';
            document.getElementById('insStatus').value = btn.dataset.status;

            const statusForm = document.getElementById('insStatusForm');
            statusForm.action = baseStatusUrl.replace('__ID__', id);
            statusForm.hidden = !(canEditAll || ownerId === currentUserId);

            const delForm = document.getElementById('insDeleteForm');
            if (delForm) delForm.action = baseDeleteUrl.replace('__ID__', id);

            if (inspectModal) inspectModal.hidden = false;
        });
    });

    document.querySelectorAll('[data-hr-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const m = document.getElementById(btn.getAttribute('data-hr-close-modal'));
            if (m) m.hidden = true;
        });
    });
});
</script>
