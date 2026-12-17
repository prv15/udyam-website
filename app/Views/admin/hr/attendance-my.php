<?php
$hrStatus = $hrStatus ?? [];
$isExempt = !empty($hrStatus['is_exempt']);
$isOnline = !empty($hrStatus['is_online']);
$activeSession = $hrStatus['active_session'] ?? null;
$todaySeconds = (int) ($hrStatus['today_total_seconds'] ?? 0);
$daily = $summary['daily'] ?? [];
$sessions = $summary['sessions'] ?? [];
$reconcile = $summary['reconciliation'] ?? null;
$offlineLogs = $summary['offline_logs'] ?? [];
$totalOfflineSeconds = (int) ($summary['total_offline_seconds'] ?? 0);
$hrSettings = $hrSettings ?? \App\Services\AttendanceSettingsService::defaults();
$prevMonth = date('Y-m', strtotime($month . '-01 -1 month'));
$nextMonth = date('Y-m', strtotime($month . '-01 +1 month'));
?>
<div class="page-header">
    <div>
        <span class="staff-eyebrow">Time &amp; Attendance</span>
        <h2>Punch In / Out &amp; My Timesheet</h2>
        <p>Daily session tracking, continuous shift timer, and monthly payroll log for <?= htmlspecialchars(date('F Y', strtotime($month . '-01'))) ?>.</p>
    </div>
    <div class="hr-header-actions">
        <a class="btn" href="<?= htmlspecialchars(url('/admin/attendance/my?month=' . $prevMonth)) ?>">← <?= htmlspecialchars(date('M Y', strtotime($prevMonth . '-01'))) ?></a>
        <a class="btn" href="<?= htmlspecialchars(url('/admin/attendance/my?month=' . date('Y-m'))) ?>">Current Month</a>
        <a class="btn" href="<?= htmlspecialchars(url('/admin/attendance/my?month=' . $nextMonth)) ?>"><?= htmlspecialchars(date('M Y', strtotime($nextMonth . '-01'))) ?> →</a>
    </div>
</div>

<?php if ($isExempt): ?>
    <div class="card hr-hero-card is-exempt">
        <div>
            <span class="hr-status-pill state-exempt"><i data-lucide="shield-check"></i> Administrator · Exempted</span>
            <h3>Your account is exempted from mandatory daily punch-in</h3>
            <p>As an Administrator (or HR-exempt user), you can access the entire system freely without punching in. To reconcile staff payroll hours, open Timesheets &amp; Payroll Reconciliation.</p>
        </div>
        <div class="hr-hero-actions">
            <a class="btn btn-primary" href="<?= htmlspecialchars(url('/admin/attendance/timesheets?month=' . $month)) ?>"><i data-lucide="file-spreadsheet"></i> Open Payroll Reconciliation</a>
        </div>
    </div>
<?php elseif ($isOnline && $activeSession): ?>
    <div class="card hr-hero-card is-online">
        <div class="hr-hero-left">
            <span class="hr-status-pill state-online"><span class="hr-pulse-dot"></span> Online · Active Shift Running</span>
            <div class="hr-hero-timer" data-hr-live-clock data-base-seconds="<?= $todaySeconds ?>">
                <?= htmlspecialchars(\App\Services\HrOperationsService::formatClock($todaySeconds)) ?>
            </div>
            <p>
                Punched in at <strong><?= htmlspecialchars(date('h:i A', strtotime((string) $activeSession['punched_in_at']))) ?></strong>
                · Mode: <strong><?= htmlspecialchars($workModes[(string) ($activeSession['work_mode'] ?? 'office')] ?? 'Office') ?></strong>
                <?php if (!empty($activeSession['punch_in_note'])): ?>
                    · Note: &ldquo;<?= htmlspecialchars((string) $activeSession['punch_in_note']) ?>&rdquo;
                <?php endif; ?>
            </p>
        </div>
        <div class="hr-hero-actions">
            <button type="button" class="btn btn-danger hr-punch-cta" data-hr-punchout-open><i data-lucide="square"></i> Punch Out Now</button>
            <?php if (!empty($hrStatus['can_declare_overtime'])): ?>
                <button type="button" class="btn" data-hr-open-modal="hrOvertimeModal"><i data-lucide="clock-plus"></i> Declare Overtime</button>
            <?php endif; ?>
            <a class="btn" href="<?= htmlspecialchars(url('/admin/operations/todos?tab=today')) ?>"><i data-lucide="list-checks"></i> View Today's To-Dos</a>
        </div>
    </div>
    <div class="card hr-policy-banner">
        <div>
            <strong>Shift Rules (Asia/Kolkata):</strong>
            Office Hours <b><?= htmlspecialchars(date('h:i A', strtotime((string) ($hrSettings['office_start'] ?? '09:00')))) ?> – <?= htmlspecialchars(date('h:i A', strtotime((string) ($hrSettings['office_end'] ?? '18:00')))) ?> IST</b>
            · Inactivity Auto-Offline: <b><?= !empty($hrSettings['idle_enabled']) ? ((int) $hrSettings['idle_value'] . ' ' . htmlspecialchars((string) $hrSettings['idle_unit'])) : 'Off' ?></b>
            <?php if (!empty($activeSession['is_overtime']) && !empty($activeSession['overtime_until'])): ?>
                · <span class="hr-badge tone-purple">Overtime approved till <?= htmlspecialchars(date('h:i A', strtotime((string) $activeSession['overtime_until']))) ?> IST</span>
            <?php elseif (!empty($hrSettings['auto_punchout_enabled'])): ?>
                · Auto punch-out at <b><?= htmlspecialchars(date('h:i A', strtotime((string) ($hrSettings['office_end'] ?? '18:00')))) ?> IST</b> unless overtime is declared before <b><?= htmlspecialchars((string) ($hrStatus['overtime_cutoff_label'] ?? '05:30 PM IST')) ?></b>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="card hr-hero-card is-offline">
        <div class="hr-hero-left">
            <span class="hr-status-pill state-offline"><span class="hr-offline-dot"></span> Offline Mode · Punch In Required</span>
            <h3>Start your workday to unlock the workspace</h3>
            <p>Your work hours are recorded continuously from the moment you punch in until you check out. Multiple sessions in the same day are summed automatically.</p>
        </div>
        <form method="post" action="<?= htmlspecialchars(url('/admin/attendance/punch-in')) ?>" class="hr-inline-punch-form">
            <?= csrf_field() ?>
            <input type="hidden" name="redirect_to" value="/admin/attendance/my">
            <select name="work_mode" class="form-control">
                <?php foreach ($workModes as $key => $label): ?>
                    <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="note" class="form-control" maxlength="250" placeholder="What are you starting with today? (optional)">
            <button type="submit" class="btn btn-primary hr-punch-cta"><i data-lucide="play"></i> Punch In &amp; Go Online</button>
        </form>
    </div>
<?php endif; ?>

<div class="hr-kpi-grid">
    <div class="card hr-kpi-card">
        <span>Month Total Hours</span>
        <strong><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) ($summary['total_seconds'] ?? 0))) ?></strong>
        <small><?= htmlspecialchars(date('F Y', strtotime($month . '-01'))) ?></small>
    </div>
    <div class="card hr-kpi-card">
        <span>Days Worked</span>
        <strong><?= (int) ($summary['days_worked'] ?? 0) ?> Days</strong>
        <small><?= count($sessions) ?> recorded session<?= count($sessions) === 1 ? '' : 's' ?></small>
    </div>
    <div class="card hr-kpi-card">
        <span>Today's Roster Items</span>
        <strong><?= count($hrStatus['today_roster'] ?? []) ?></strong>
        <small><a href="<?= htmlspecialchars(url('/admin/operations/roster')) ?>">Open calendar →</a></small>
    </div>
    <div class="card hr-kpi-card">
        <span>Payroll Status</span>
        <strong><?= htmlspecialchars(\App\Services\HrOperationsService::RECONCILE_STATUSES[(string) ($reconcile['status'] ?? 'draft')] ?? 'Pending') ?></strong>
        <small><?= $reconcile ? htmlspecialchars((string) $reconcile['payable_days'] . ' payable days · ' . ($reconcile['reconciled_by_name'] ?? 'Admin')) : 'Awaiting month-end review' ?></small>
    </div>
</div>

<div class="hr-two-col">
    <section class="card hr-panel">
        <div class="hr-panel-head">
            <div>
                <h3>Daily Attendance Summary</h3>
                <p>First punch-in, last punch-out, and net hours per day for <?= htmlspecialchars(date('M Y', strtotime($month . '-01'))) ?>.</p>
            </div>
        </div>
        <?php if ($daily === []): ?>
            <div class="hr-empty-state"><i data-lucide="clock"></i><strong>No attendance logs in <?= htmlspecialchars(date('M Y', strtotime($month . '-01'))) ?></strong><span>Punch in to begin recording daily hours.</span></div>
        <?php else: ?>
            <div class="hr-table-wrap">
                <table class="data-table">
                    <thead><tr><th>Date</th><th>First In</th><th>Last Out</th><th>Sessions</th><th>Worked</th></tr></thead>
                    <tbody>
                        <?php foreach ($daily as $d): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars(date('D, d M Y', strtotime((string) $d['date']))) ?></strong></td>
                                <td><?= htmlspecialchars(date('h:i A', strtotime((string) $d['first_in']))) ?></td>
                                <td><?= !empty($d['has_open']) ? '<span class="hr-badge tone-green">Currently Online</span>' : ($d['last_out'] ? htmlspecialchars(date('h:i A', strtotime((string) $d['last_out']))) : '—') ?></td>
                                <td><?= (int) $d['sessions_count'] ?></td>
                                <td><strong><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) $d['seconds'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card hr-panel">
        <div class="hr-panel-head">
            <div>
                <h3>Individual Punch Sessions</h3>
                <p>Exact server timestamps stored for payroll audit.</p>
            </div>
        </div>
        <?php if ($sessions === []): ?>
            <div class="hr-empty-state"><i data-lucide="history"></i><strong>No sessions yet</strong><span>Every punch in and punch out appears here.</span></div>
        <?php else: ?>
            <div class="hr-session-list">
                <?php foreach ($sessions as $sess): ?>
                    <article class="hr-session-item<?= $sess['punched_out_at'] === null ? ' is-open' : '' ?>">
                        <div class="hr-session-top">
                            <strong><?= htmlspecialchars(date('d M Y', strtotime((string) $sess['work_date']))) ?> · <?= htmlspecialchars($workModes[(string) ($sess['work_mode'] ?? 'office')] ?? 'Office') ?></strong>
                            <span class="hr-badge <?= $sess['punched_out_at'] === null ? 'tone-green' : 'tone-slate' ?>">
                                <?= $sess['punched_out_at'] === null ? 'Running Live' : htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) $sess['effective_seconds'])) ?>
                            </span>
                        </div>
                        <div class="hr-session-times">
                            <span>In: <?= htmlspecialchars(date('h:i:s A', strtotime((string) $sess['punched_in_at']))) ?></span>
                            <span>Out: <?= $sess['punched_out_at'] ? htmlspecialchars(date('h:i:s A', strtotime((string) $sess['punched_out_at']))) : 'Active now' ?></span>
                            <?php if (($sess['source'] ?? 'self') === 'admin_adjustment'): ?><span class="hr-badge tone-amber">Admin Adjusted</span><?php endif; ?>
                        </div>
                        <?php if (!empty($sess['punch_in_note']) || !empty($sess['punch_out_note'])): ?>
                            <p class="hr-session-note">
                                <?php if (!empty($sess['punch_in_note'])): ?>Start: <?= htmlspecialchars((string) $sess['punch_in_note']) ?><?php endif; ?>
                                <?php if (!empty($sess['punch_in_note']) && !empty($sess['punch_out_note'])): ?> · <?php endif; ?>
                                <?php if (!empty($sess['punch_out_note'])): ?>End: <?= htmlspecialchars((string) $sess['punch_out_note']) ?><?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card hr-panel" style="margin-top:18px">
    <div class="hr-panel-head">
        <div>
            <h3>Inactivity &amp; Offline Period Logs</h3>
            <p>Recorded automatically whenever a staff member is inactive beyond the configured idle timeout (Total offline in <?= htmlspecialchars(date('M Y', strtotime($month . '-01'))) ?>: <strong><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration($totalOfflineSeconds)) ?></strong>).</p>
        </div>
    </div>
    <?php if ($offlineLogs === []): ?>
        <div class="hr-empty-state"><i data-lucide="shield-check"></i><strong>No inactivity offline periods recorded</strong><span>All tracked sessions stayed active within the idle threshold.</span></div>
    <?php else: ?>
        <div class="hr-table-wrap">
            <table class="data-table">
                <thead><tr><th>Date</th><th>Offline From</th><th>Back Online</th><th>Offline Duration</th><th>Note</th></tr></thead>
                <tbody>
                    <?php foreach ($offlineLogs as $off): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars(date('d M Y', strtotime((string) $off['work_date']))) ?></strong></td>
                            <td><?= htmlspecialchars(date('h:i:s A', strtotime((string) $off['offline_started_at']))) ?> IST</td>
                            <td><?= $off['offline_ended_at'] ? htmlspecialchars(date('h:i:s A', strtotime((string) $off['offline_ended_at']))) . ' IST' : '<span class="hr-badge tone-rose">Still Offline</span>' ?></td>
                            <td><strong><?= htmlspecialchars(\App\Services\HrOperationsService::formatDuration((int) ($off['effective_seconds'] ?? 0))) ?></strong></td>
                            <td><?= htmlspecialchars((string) ($off['note'] ?? 'Inactivity timeout')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if (!empty($hrStatus['can_declare_overtime'])): ?>
<div class="hr-modal-backdrop" id="hrOvertimeModal" hidden>
    <div class="hr-modal-card" role="dialog" aria-modal="true">
        <div class="hr-modal-head">
            <div><span class="staff-eyebrow">Overtime Extension</span><h3>Declare Today's Overtime</h3></div>
            <button type="button" class="hr-modal-close" data-hr-close-modal="hrOvertimeModal"><i data-lucide="x"></i></button>
        </div>
        <p class="hr-modal-sub">Must be submitted at least <?= (int) ($hrSettings['overtime_cutoff_minutes'] ?? 30) ?> mins before office closing time (by <strong><?= htmlspecialchars((string) ($hrStatus['overtime_cutoff_label'] ?? '05:30 PM IST')) ?></strong>).</p>
        <form method="post" action="<?= htmlspecialchars(url('/admin/attendance/overtime')) ?>" class="admin-form">
            <?= csrf_field() ?>
            <label>Overtime End Time (IST) *
                <input type="time" name="overtime_until" value="20:00" required>
            </label>
            <label>Overtime Task / Reason *
                <textarea name="overtime_reason" rows="3" required maxlength="400" placeholder="Mention the deliverable or client call requiring extra hours..."></textarea>
            </label>
            <div class="hr-modal-actions">
                <button type="button" class="btn" data-hr-close-modal="hrOvertimeModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Overtime Shift</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-hr-open-modal="hrOvertimeModal"]').forEach((b) => b.addEventListener('click', () => { const m = document.getElementById('hrOvertimeModal'); if (m) m.hidden = false; }));
    document.querySelectorAll('[data-hr-close-modal="hrOvertimeModal"]').forEach((b) => b.addEventListener('click', () => { const m = document.getElementById('hrOvertimeModal'); if (m) m.hidden = true; }));
});
</script>
<?php endif; ?>
