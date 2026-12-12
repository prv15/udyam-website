<?php
$cc = $commandCenter ?? [];
$roster = $cc['roster'] ?? ['today_count' => 0, 'month_count' => 0, 'completed_today' => 0, 'today_entries' => []];
$todos = $cc['todos'] ?? ['active' => 0, 'today' => 0, 'overdue' => 0, 'early' => 0, 'items' => []];
$staff = $cc['staff'] ?? ['online_now' => 0, 'total' => 0, 'online_list' => [], 'on_leave_today' => [], 'pending_leaves' => []];
$hrActivity = $cc['hr_activity'] ?? [];
$mouFollowups = $cc['mou']['pending_followups'] ?? [];
$todayDate = date('Y-m-d');
$canRoster = !empty($dashPerms['roster']);
$canLeave = !empty($dashPerms['leave']);
$canActivity = !empty($dashPerms['hr_activity']);
$canTodosTeam = !empty($dashPerms['todos']);
?>
<section class="dash-ops-hub" aria-label="Staff Operations, Roster, To-Dos and Live Logs">
    <!-- 1. Today's Work Roster -->
    <div class="panel dash-ops-panel">
        <div class="widget-header">
            <div class="widget-title-group">
                <span class="widget-label">WORKFORCE SCHEDULER</span>
                <h3>Today&rsquo;s Work Roster</h3>
                <p><?= (int) $roster['today_count'] ?> scheduled today · <?= (int) $roster['completed_today'] ?> completed · <?= (int) $roster['month_count'] ?> this month</p>
            </div>
            <div class="dash-ops-head-links">
                <a class="text-link" href="<?= htmlspecialchars(url('/admin/operations/roster?view=calendar')) ?>">Calendar →</a>
            </div>
        </div>

        <?php if (!empty($staff['on_leave_today'])): ?>
            <div class="dash-leave-banner">
                <i data-lucide="calendar-off"></i>
                <span>
                    <strong>On Leave Today:</strong>
                    <?= htmlspecialchars(implode(', ', array_map(static fn (array $lv): string => (string) $lv['staff_name'], $staff['on_leave_today']))) ?>
                </span>
            </div>
        <?php endif; ?>

        <?php if (empty($roster['today_entries'])): ?>
            <div class="dashboard-empty dash-empty-ops">
                <i data-lucide="calendar-days"></i>
                <strong>No roster shifts assigned for today</strong>
                <span>Assign staff duties across projects or partner work from the calendar.</span>
                <?php if ($canRoster): ?>
                    <a class="btn btn-sm btn-primary" href="<?= htmlspecialchars(url('/admin/operations/roster')) ?>"><i data-lucide="plus"></i> Assign Roster</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="dash-ops-list">
                <?php foreach ($roster['today_entries'] as $entry): ?>
                    <?php
                    $st = (string) ($entry['status'] ?? 'scheduled');
                    $badgeTone = $st === 'completed' ? 'green' : ($st === 'in_progress' ? 'amber' : 'blue');
                    $shiftTime = !empty($entry['start_time'])
                        ? date('g:i A', strtotime((string) $entry['start_time'])) . (!empty($entry['end_time']) ? ' – ' . date('g:i A', strtotime((string) $entry['end_time'])) : '')
                        : 'Flexible hours';
                    ?>
                    <a href="<?= htmlspecialchars(url('/admin/operations/roster')) ?>" class="dash-ops-row">
                        <span class="dash-ops-avatar"><?= htmlspecialchars(strtoupper(mb_substr((string) ($entry['staff_name'] ?? 'S'), 0, 2))) ?></span>
                        <div class="dash-ops-body">
                            <strong><?= htmlspecialchars((string) $entry['title']) ?></strong>
                            <small>
                                <?= htmlspecialchars((string) $entry['staff_name']) ?> · <?= htmlspecialchars($shiftTime) ?>
                                · <?= htmlspecialchars(ucfirst((string) ($entry['work_mode'] ?? 'office'))) ?>
                                <?php if (!empty($entry['partner_name'])): ?>
                                    · <?= htmlspecialchars((string) $entry['partner_name']) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                        <span class="hr-badge tone-<?= $badgeTone ?>"><?= htmlspecialchars(\App\Services\HrOperationsService::ROSTER_STATUSES[$st] ?? ucfirst($st)) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- 2. To-Do Execution & Deadlines -->
    <div class="panel dash-ops-panel">
        <div class="widget-header">
            <div class="widget-title-group">
                <span class="widget-label">DAILY EXECUTION</span>
                <h3><?= $canTodosTeam ? 'Team To-Do Tracker' : 'My To-Do Tracker' ?></h3>
                <p>Prioritized active tasks, deadline extensions &amp; progress logs</p>
            </div>
            <a class="text-link" href="<?= htmlspecialchars(url('/admin/operations/todos' . ($canTodosTeam ? '?scope=all' : ''))) ?>">Manage →</a>
        </div>

        <div class="dash-mini-kpis">
            <a href="<?= htmlspecialchars(url('/admin/operations/todos?tab=today' . ($canTodosTeam ? '&scope=all' : ''))) ?>"><span>Doing Today</span><strong><?= (int) $todos['today'] ?></strong></a>
            <a href="<?= htmlspecialchars(url('/admin/operations/todos?tab=overdue' . ($canTodosTeam ? '&scope=all' : ''))) ?>" class="<?= (int) $todos['overdue'] > 0 ? 'is-danger' : '' ?>"><span>Overdue</span><strong><?= (int) $todos['overdue'] ?></strong></a>
            <a href="<?= htmlspecialchars(url('/admin/operations/todos?tab=completed_early' . ($canTodosTeam ? '&scope=all' : ''))) ?>" class="is-good"><span>Closed Early</span><strong><?= (int) $todos['early'] ?></strong></a>
        </div>

        <?php if (empty($todos['items'])): ?>
            <div class="dashboard-empty dash-empty-ops">
                <i data-lucide="list-checks"></i>
                <strong>No pending to-do tasks</strong>
                <span>Create daily tasks with deadlines and track progress logs.</span>
                <a class="btn btn-sm btn-primary" href="<?= htmlspecialchars(url('/admin/operations/todos')) ?>"><i data-lucide="plus"></i> Open To-Do List</a>
            </div>
        <?php else: ?>
            <div class="dash-ops-list">
                <?php foreach ($todos['items'] as $todo): ?>
                    <?php
                    $dueDate = (string) ($todo['due_date'] ?? $todayDate);
                    $isOverdue = $dueDate < $todayDate;
                    $prio = (string) ($todo['priority'] ?? 'medium');
                    $prioTone = $prio === 'urgent' ? 'rose' : ($prio === 'high' ? 'amber' : 'slate');
                    ?>
                    <a href="<?= htmlspecialchars(url('/admin/operations/todos' . ($canTodosTeam ? '?scope=all' : ''))) ?>" class="dash-ops-row">
                        <span class="dash-ops-dot is-<?= $isOverdue ? 'rose' : ($todo['status'] === 'in_progress' ? 'amber' : 'indigo') ?>"></span>
                        <div class="dash-ops-body">
                            <strong><?= htmlspecialchars((string) $todo['title']) ?></strong>
                            <small>
                                <?= htmlspecialchars((string) $todo['staff_name']) ?>
                                · Due <?= htmlspecialchars(date('d M', strtotime($dueDate))) ?>
                                <?php if ((int) ($todo['deadline_extensions_count'] ?? 0) > 0): ?>
                                    · Extended <?= (int) $todo['deadline_extensions_count'] ?>×
                                <?php endif; ?>
                                <?php if ((int) ($todo['logs_count'] ?? 0) > 0): ?>
                                    · <?= (int) $todo['logs_count'] ?> log<?= (int) $todo['logs_count'] === 1 ? '' : 's' ?>
                                <?php endif; ?>
                            </small>
                        </div>
                        <span class="hr-badge tone-<?= $isOverdue ? 'rose' : $prioTone ?>"><?= $isOverdue ? 'Overdue' : htmlspecialchars(ucfirst($prio)) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- 3. Real-Time Staff Activity & Work Logs -->
    <div class="panel dash-ops-panel">
        <div class="widget-header">
            <div class="widget-title-group">
                <span class="widget-label">LIVE AUDIT STREAM</span>
                <h3>Staff Activity &amp; Work Logs</h3>
                <p>Punch-ins, shift completions, to-do logs &amp; deadline updates</p>
            </div>
            <?php if ($canActivity): ?>
                <a class="text-link" href="<?= htmlspecialchars(url('/admin/operations/activity')) ?>">Full Logs →</a>
            <?php endif; ?>
        </div>

        <?php if (empty($hrActivity)): ?>
            <div class="dashboard-empty dash-empty-ops">
                <i data-lucide="activity"></i>
                <strong>No staff activity recorded yet</strong>
                <span>Events appear live whenever team members punch in, update tasks, or apply leave.</span>
            </div>
        <?php else: ?>
            <div class="dash-log-timeline">
                <?php foreach ($hrActivity as $log): ?>
                    <?php
                    $act = (string) ($log['action'] ?? '');
                    $tone = str_starts_with($act, 'punch_in') || str_contains($act, 'completed') || str_contains($act, 'approved')
                        ? 'green'
                        : (str_contains($act, 'extended') || str_contains($act, 'adjusted') ? 'amber'
                        : (str_contains($act, 'rejected') || str_contains($act, 'punch_out') ? 'rose' : 'blue'));
                    ?>
                    <div class="dash-log-item">
                        <span class="dash-log-line" aria-hidden="true"></span>
                        <div class="dash-log-top">
                            <strong><?= htmlspecialchars((string) ($log['staff_name'] ?? 'Staff')) ?></strong>
                            <span class="hr-badge tone-<?= $tone ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $act))) ?></span>
                            <time><?= htmlspecialchars(date('d M, h:i A', strtotime((string) $log['created_at']))) ?></time>
                        </div>
                        <p><?= htmlspecialchars((string) ($log['description'] ?? '')) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- 4. Live Online Team, Leave Queue & Pending MOU Follow-Ups -->
    <div class="panel dash-ops-panel">
        <div class="widget-header">
            <div class="widget-title-group">
                <span class="widget-label">LIVE ATTENDANCE &amp; FOLLOW-UPS</span>
                <h3>Online Staff, Leaves &amp; MOUs</h3>
                <p>Active shifts, pending leave approvals &amp; MOU follow-ups due</p>
            </div>
            <a class="text-link" href="<?= htmlspecialchars(url($canLeave ? '/admin/leave/approvals' : '/admin/leave/my')) ?>">Leave Queue →</a>
        </div>

        <div class="dash-watch-block">
            <div class="dash-watch-head">
                <span><i class="hr-pulse-dot"></i> Currently Punched In (<?= count($staff['online_list'] ?? []) ?>)</span>
                <a href="<?= htmlspecialchars(url(!empty($dashPerms['attendance']) ? '/admin/attendance/timesheets' : '/admin/attendance/my')) ?>">Timesheets</a>
            </div>
            <?php if (empty($staff['online_list'])): ?>
                <p class="dash-watch-empty">No active shifts running at this moment.</p>
            <?php else: ?>
                <div class="dash-online-chips">
                    <?php foreach ($staff['online_list'] as $on): ?>
                        <a href="<?= htmlspecialchars(url('/admin/staff/' . (int) $on['staff_user_id'])) ?>" class="dash-online-chip" title="<?= htmlspecialchars((string) ($on['punch_in_note'] ?: 'Active shift')) ?>">
                            <span class="hr-pulse-dot"></span>
                            <strong><?= htmlspecialchars((string) $on['name']) ?></strong>
                            <small><?= htmlspecialchars(date('h:i A', strtotime((string) $on['punched_in_at']))) ?> · <?= htmlspecialchars(ucfirst((string) ($on['work_mode'] ?? 'office'))) ?></small>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="dash-watch-block">
            <div class="dash-watch-head">
                <span>Pending Leave Requests (<?= (int) ($staff['pending_leaves_count'] ?? 0) ?>)</span>
                <a href="<?= htmlspecialchars(url($canLeave ? '/admin/leave/approvals?status=pending' : '/admin/leave/my')) ?>">Review</a>
            </div>
            <?php if (empty($staff['pending_leaves'])): ?>
                <p class="dash-watch-empty">Zero pending leave requests.</p>
            <?php else: ?>
                <div class="dash-compact-rows">
                    <?php foreach (array_slice($staff['pending_leaves'], 0, 3) as $lv): ?>
                        <a href="<?= htmlspecialchars(url($canLeave ? '/admin/leave/approvals?status=pending' : '/admin/leave/my')) ?>" class="dash-compact-row">
                            <div>
                                <strong><?= htmlspecialchars((string) $lv['staff_name']) ?></strong>
                                <small><?= htmlspecialchars(date('d M', strtotime((string) $lv['start_date']))) ?><?= $lv['end_date'] !== $lv['start_date'] ? '–' . htmlspecialchars(date('d M', strtotime((string) $lv['end_date']))) : '' ?> · <?= htmlspecialchars((string) $lv['total_days']) ?>d</small>
                            </div>
                            <span class="hr-badge tone-amber">Pending</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="dash-watch-block">
            <div class="dash-watch-head">
                <span>Pending MOU Follow-Ups (<?= (int) ($cc['mou']['pending'] ?? 0) ?>)</span>
                <a href="<?= htmlspecialchars(url('/admin/customers?mou_status=pending')) ?>">Partners</a>
            </div>
            <?php if (empty($mouFollowups)): ?>
                <p class="dash-watch-empty">No pending MOU follow-ups queued.</p>
            <?php else: ?>
                <div class="dash-compact-rows">
                    <?php foreach (array_slice($mouFollowups, 0, 3) as $mf): ?>
                        <a href="<?= htmlspecialchars(!empty($mf['customer_record_id']) ? url('/admin/customers/workspace/' . (int) $mf['customer_record_id'] . '?tab=mou') : url('/admin/customers')) ?>" class="dash-compact-row">
                            <div>
                                <strong><?= htmlspecialchars((string) ($mf['company_name'] ?: 'Partner')) ?></strong>
                                <small>With: <?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) ($mf['mou_pending_with'] ?: 'Unassigned')))) ?><?= !empty($mf['mou_next_followup_date']) ? ' · Next: ' . htmlspecialchars(date('d M', strtotime((string) $mf['mou_next_followup_date']))) : '' ?></small>
                            </div>
                            <span class="hr-badge tone-amber">MOU Pending</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
