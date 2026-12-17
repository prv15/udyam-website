<?php
$tab = (string) ($filters['tab'] ?? 'active');
$scope = (string) ($filters['scope'] ?? 'mine');
$today = date('Y-m-d');

$tabUrl = static function (array $overrides) use ($filters): string {
    return url('/admin/operations/todos?' . http_build_query(array_filter(array_merge($filters, $overrides), static fn ($v) => $v !== '' && $v !== null)));
};
?>
<div class="page-header">
    <div>
        <span class="staff-eyebrow">Daily Execution</span>
        <h2>To-Do List &amp; Work Logs</h2>
        <p>Plan what you are working on today, track deadlines, post work progress logs, extend deadlines with reasons, or close early.</p>
    </div>
    <div class="hr-header-actions">
        <?php if ($canViewTeam): ?>
            <a class="btn<?= $scope === 'mine' ? ' btn-primary' : '' ?>" href="<?= htmlspecialchars($tabUrl(['scope' => 'mine'])) ?>">My Tasks</a>
            <a class="btn<?= $scope === 'all' ? ' btn-primary' : '' ?>" href="<?= htmlspecialchars($tabUrl(['scope' => 'all'])) ?>">All Staff Tasks</a>
        <?php endif; ?>
        <button type="button" class="btn btn-primary" data-hr-open-modal="hrCreateTodoModal"><i data-lucide="plus"></i> Add To-Do Task</button>
    </div>
</div>

<div class="hr-kpi-grid is-6">
    <a class="card hr-kpi-card<?= $tab === 'active' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars($tabUrl(['tab' => 'active'])) ?>">
        <span>Active Tasks</span><strong><?= (int) ($summary['active'] ?? 0) ?></strong><small>Pending / In Progress</small>
    </a>
    <a class="card hr-kpi-card<?= $tab === 'today' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars($tabUrl(['tab' => 'today'])) ?>">
        <span>Doing Today</span><strong><?= (int) ($summary['today'] ?? 0) ?></strong><small>Scheduled or due today</small>
    </a>
    <a class="card hr-kpi-card<?= $tab === 'overdue' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars($tabUrl(['tab' => 'overdue'])) ?>">
        <span>Overdue</span><strong class="text-danger"><?= (int) ($summary['overdue'] ?? 0) ?></strong><small>Past deadline</small>
    </a>
    <a class="card hr-kpi-card<?= $tab === 'delegated' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars($tabUrl(['tab' => 'delegated'])) ?>">
        <span>Assigned by Me</span><strong><?= (int) ($summary['delegated'] ?? 0) ?></strong><small>Delegated to team/Admin</small>
    </a>
    <a class="card hr-kpi-card<?= $tab === 'completed_early' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars($tabUrl(['tab' => 'completed_early'])) ?>">
        <span>Closed Early</span><strong class="text-success"><?= (int) ($summary['early'] ?? 0) ?></strong><small>Finished ahead of deadline</small>
    </a>
    <a class="card hr-kpi-card<?= $tab === 'completed' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars($tabUrl(['tab' => 'completed'])) ?>">
        <span>All Completed</span><strong><?= (int) ($summary['completed'] ?? 0) ?></strong><small>Total finished</small>
    </a>
</div>

<section class="card hr-filter-card">
    <form method="get" action="<?= htmlspecialchars(url('/admin/operations/todos')) ?>" class="hr-filter-grid">
        <input type="hidden" name="scope" value="<?= htmlspecialchars($scope) ?>">
        <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
        <label>
            <span>Search</span>
            <input type="text" name="q" class="form-control" value="<?= htmlspecialchars((string) ($filters['q'] ?? '')) ?>" placeholder="Search task title or notes...">
        </label>
        <?php if ($canViewTeam && $scope === 'all'): ?>
            <label>
                <span>Staff Member</span>
                <select name="staff_user_id" class="form-control" onchange="this.form.submit()">
                    <option value="">All Staff</option>
                    <?php foreach ($staffOptions as $st): ?>
                        <option value="<?= (int) $st['id'] ?>"<?= (int) ($filters['staff_user_id'] ?? 0) === (int) $st['id'] ? ' selected' : '' ?>><?= htmlspecialchars((string) $st['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <label>
            <span>Priority</span>
            <select name="priority" class="form-control" onchange="this.form.submit()">
                <option value="">All Priorities</option>
                <?php foreach ($priorities as $pk => $pv): ?>
                    <option value="<?= htmlspecialchars($pk) ?>"<?= ($filters['priority'] ?? '') === $pk ? ' selected' : '' ?>><?= htmlspecialchars($pv) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="hr-filter-actions">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn" href="<?= htmlspecialchars(url('/admin/operations/todos?scope=' . $scope)) ?>">Reset</a>
        </div>
    </form>
</section>

<?php if ($todos === []): ?>
    <section class="card hr-panel">
        <div class="hr-empty-state"><i data-lucide="list-checks"></i><strong>No to-do items in this view</strong><span>Click &ldquo;Add To-Do Task&rdquo; to log today&rsquo;s work and deadline.</span></div>
    </section>
<?php else: ?>
    <div class="hr-todo-list">
        <?php foreach ($todos as $todo): ?>
            <?php
            $tId = (int) $todo['id'];
            $tStatus = (string) $todo['status'];
            $isDone = $tStatus === 'completed';
            $isOverdue = !$isDone && $tStatus !== 'cancelled' && (string) $todo['due_date'] < $today;
            $logs = $todo['logs'] ?? [];
            ?>
            <article class="card hr-todo-card<?= $isOverdue ? ' is-overdue' : ($isDone ? ' is-done' : '') ?>">
                <div class="hr-todo-main">
                    <div class="hr-todo-badges">
                        <span class="hr-badge tone-<?= $todo['priority'] === 'urgent' ? 'rose' : ($todo['priority'] === 'high' ? 'amber' : 'slate') ?>"><?= htmlspecialchars($priorities[(string) $todo['priority']] ?? 'Medium') ?></span>
                        <span class="hr-badge tone-<?= $isDone ? 'green' : ($tStatus === 'blocked' ? 'rose' : ($tStatus === 'in_progress' ? 'blue' : 'slate')) ?>"><?= htmlspecialchars($statuses[$tStatus] ?? 'Pending') ?></span>
                        <span class="hr-badge tone-purple"><?= htmlspecialchars($categories[(string) $todo['work_category']] ?? 'General') ?></span>
                        <?php if (!empty($todo['created_by']) && (int) $todo['created_by'] !== (int) $todo['staff_user_id']): ?>
                            <span class="hr-badge tone-blue">Assigned by <?= htmlspecialchars((string) ($todo['assigned_by_name'] ?: 'Team')) ?></span>
                        <?php endif; ?>
                        <?php if ($isOverdue): ?><span class="hr-badge tone-rose">Overdue</span><?php endif; ?>
                        <?php if (!empty($todo['closed_early'])): ?><span class="hr-badge tone-green">Closed Early</span><?php endif; ?>
                        <?php if ((int) ($todo['deadline_extensions_count'] ?? 0) > 0): ?>
                            <span class="hr-badge tone-amber">Extended <?= (int) $todo['deadline_extensions_count'] ?>× (Orig: <?= htmlspecialchars(date('d M', strtotime((string) $todo['original_due_date']))) ?>)</span>
                        <?php endif; ?>
                    </div>
                    <h3><?= htmlspecialchars((string) $todo['title']) ?></h3>
                    <?php if (!empty($todo['description'])): ?>
                        <p class="hr-todo-desc"><?= nl2br(htmlspecialchars((string) $todo['description'])) ?></p>
                    <?php endif; ?>
                    <div class="hr-todo-meta">
                        <span><i data-lucide="user"></i> <?= htmlspecialchars((string) $todo['staff_name']) ?></span>
                        <span><i data-lucide="calendar"></i> Doing on: <strong><?= htmlspecialchars(date('d M Y', strtotime((string) $todo['work_date']))) ?></strong></span>
                        <span><i data-lucide="flag"></i> Deadline: <strong><?= htmlspecialchars(date('d M Y', strtotime((string) $todo['due_date']))) ?></strong></span>
                        <?php if (!empty($todo['partner_name'])): ?>
                            <span><i data-lucide="building-2"></i> <?= htmlspecialchars((string) $todo['partner_name']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hr-todo-controls">
                    <form method="post" action="<?= htmlspecialchars(url('/admin/operations/todos/' . $tId . '/status')) ?>" class="hr-todo-status-form">
                        <?= csrf_field() ?>
                        <select name="status" class="form-control" onchange="this.form.submit()">
                            <?php foreach ($statuses as $sk => $sv): ?>
                                <option value="<?= htmlspecialchars($sk) ?>"<?= $tStatus === $sk ? ' selected' : '' ?>><?= htmlspecialchars($sv) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>

                    <div class="hr-todo-action-row">
                        <button type="button" class="btn btn-sm" data-hr-todo-log data-id="<?= $tId ?>" data-title="<?= htmlspecialchars((string) $todo['title'], ENT_QUOTES) ?>"><i data-lucide="message-square-plus"></i> Log Work</button>
                        <?php if (!$isDone): ?>
                            <button type="button" class="btn btn-sm" data-hr-todo-extend data-id="<?= $tId ?>" data-title="<?= htmlspecialchars((string) $todo['title'], ENT_QUOTES) ?>" data-due="<?= htmlspecialchars((string) $todo['due_date'], ENT_QUOTES) ?>"><i data-lucide="calendar-plus"></i> Extend Deadline</button>
                            <form method="post" action="<?= htmlspecialchars(url('/admin/operations/todos/' . $tId . '/status')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="status" value="completed">
                                <button type="submit" class="btn btn-sm btn-primary"><i data-lucide="check-circle-2"></i> <?= (string) $todo['due_date'] > $today ? 'Close Early' : 'Mark Completed' ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($logs !== []): ?>
                    <details class="hr-todo-logs-wrap">
                        <summary>Work Logs &amp; Audit History (<?= count($logs) ?>)</summary>
                        <div class="hr-todo-logs">
                            <?php foreach ($logs as $lg): ?>
                                <div class="hr-todo-log-row">
                                    <span class="hr-badge tone-slate"><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) $lg['log_type']))) ?></span>
                                    <p><?= htmlspecialchars((string) $lg['note']) ?></p>
                                    <small><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $lg['created_at']))) ?> · <?= htmlspecialchars((string) ($lg['actor_name'] ?? 'System')) ?><?= (int) ($lg['minutes_spent'] ?? 0) > 0 ? ' · ' . (int) $lg['minutes_spent'] . ' mins' : '' ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="hr-modal-backdrop" id="hrCreateTodoModal" hidden>
    <div class="hr-modal-card" role="dialog" aria-modal="true">
        <div class="hr-modal-head">
            <div><span class="staff-eyebrow">New Task</span><h3>Create To-Do Item</h3></div>
            <button type="button" class="hr-modal-close" data-hr-close-modal="hrCreateTodoModal"><i data-lucide="x"></i></button>
        </div>
        <form method="post" action="<?= htmlspecialchars(url('/admin/operations/todos/store')) ?>" class="admin-form">
            <?= csrf_field() ?>
            <label>Task Title * <input type="text" name="title" required maxlength="255" placeholder="e.g. Complete monthly partner MOU follow-ups"></label>
            <label>Assign To *
                <select name="staff_user_id">
                    <option value="<?= (int) $currentUserId ?>">Myself</option>
                    <?php foreach (($assignableUsers ?? $staffOptions) as $st): ?>
                        <?php if ((int) $st['id'] === (int) $currentUserId) continue; ?>
                        <?php $roleLabel = ($st['user_type'] ?? '') === 'admin' ? 'Admin' : (($st['employee_code'] ?? '') ?: 'Staff'); ?>
                        <option value="<?= (int) $st['id'] ?>"><?= htmlspecialchars((string) $st['name']) ?> (<?= htmlspecialchars($roleLabel) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="hr-form-two">
                <label>Doing Today / Work Date <input type="date" name="work_date" value="<?= htmlspecialchars($today) ?>" required></label>
                <label>Deadline Date * <input type="date" name="due_date" value="<?= htmlspecialchars($today) ?>" required></label>
            </div>
            <div class="hr-form-two">
                <label>Category
                    <select name="work_category">
                        <?php foreach ($categories as $k => $v): ?><option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>Priority
                    <select name="priority">
                        <?php foreach ($priorities as $k => $v): ?><option value="<?= htmlspecialchars($k) ?>"<?= $k === 'medium' ? ' selected' : '' ?>><?= htmlspecialchars($v) ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label>Related Partner (Optional)
                <select name="customer_record_id">
                    <option value="">None / Internal</option>
                    <?php foreach ($partnerOptions as $pt): ?><option value="<?= (int) $pt['id'] ?>"><?= htmlspecialchars((string) $pt['title']) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Work Details / Notes <textarea name="description" rows="3" placeholder="Checklist, deliverables, or context..."></textarea></label>
            <div class="hr-modal-actions">
                <button type="button" class="btn" data-hr-close-modal="hrCreateTodoModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Task</button>
            </div>
        </form>
    </div>
</div>

<div class="hr-modal-backdrop" id="hrTodoLogModal" hidden>
    <div class="hr-modal-card" role="dialog" aria-modal="true">
        <div class="hr-modal-head">
            <div><span class="staff-eyebrow">Progress Update</span><h3 id="logModalTitle">Add Work Log</h3></div>
            <button type="button" class="hr-modal-close" data-hr-close-modal="hrTodoLogModal"><i data-lucide="x"></i></button>
        </div>
        <form id="hrTodoLogForm" method="post" action="" class="admin-form">
            <?= csrf_field() ?>
            <label>Work Log / Progress Update * <textarea name="note" rows="3" required placeholder="What did you accomplish or find?"></textarea></label>
            <div class="hr-form-two">
                <label>Time Spent (minutes, optional) <input type="number" min="0" name="minutes_spent" value="0"></label>
                <label>Update Status (optional)
                    <select name="new_status">
                        <option value="">Keep current status</option>
                        <?php foreach ($statuses as $sk => $sv): ?><option value="<?= htmlspecialchars($sk) ?>"><?= htmlspecialchars($sv) ?></option><?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="hr-modal-actions">
                <button type="button" class="btn" data-hr-close-modal="hrTodoLogModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Work Log</button>
            </div>
        </form>
    </div>
</div>

<div class="hr-modal-backdrop" id="hrExtendDeadlineModal" hidden>
    <div class="hr-modal-card" role="dialog" aria-modal="true">
        <div class="hr-modal-head">
            <div><span class="staff-eyebrow">Deadline Extension</span><h3 id="extModalTitle">Extend Deadline</h3></div>
            <button type="button" class="hr-modal-close" data-hr-close-modal="hrExtendDeadlineModal"><i data-lucide="x"></i></button>
        </div>
        <p class="hr-modal-sub">Current deadline: <strong id="extCurrentDue"></strong></p>
        <form id="hrExtendForm" method="post" action="" class="admin-form">
            <?= csrf_field() ?>
            <label>New Deadline Date * <input type="date" name="new_due_date" id="extNewDue" required></label>
            <label>Reason for Extension * <textarea name="reason" rows="3" required placeholder="Explain clearly why more time is needed (visible to admin audit log)..."></textarea></label>
            <div class="hr-modal-actions">
                <button type="button" class="btn" data-hr-close-modal="hrExtendDeadlineModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Extended Deadline</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const logTpl = <?= json_encode(url('/admin/operations/todos/__ID__/log')) ?>;
    const extTpl = <?= json_encode(url('/admin/operations/todos/__ID__/extend')) ?>;

    document.querySelectorAll('[data-hr-open-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const m = document.getElementById(btn.dataset.hrOpenModal);
            if (m) m.hidden = false;
        });
    });
    document.querySelectorAll('[data-hr-close-modal]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const m = document.getElementById(btn.dataset.hrCloseModal);
            if (m) m.hidden = true;
        });
    });
    document.querySelectorAll('[data-hr-todo-log]').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('logModalTitle').textContent = btn.dataset.title;
            document.getElementById('hrTodoLogForm').action = logTpl.replace('__ID__', btn.dataset.id);
            document.getElementById('hrTodoLogModal').hidden = false;
        });
    });
    document.querySelectorAll('[data-hr-todo-extend]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const parts = btn.dataset.due.split('-').map(Number);
            const nextDate = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + 1));
            const minIso = nextDate.toISOString().slice(0, 10);
            document.getElementById('extModalTitle').textContent = btn.dataset.title;
            document.getElementById('extCurrentDue').textContent = btn.dataset.due;
            document.getElementById('extNewDue').min = minIso;
            document.getElementById('extNewDue').value = minIso;
            document.getElementById('hrExtendForm').action = extTpl.replace('__ID__', btn.dataset.id);
            document.getElementById('hrExtendDeadlineModal').hidden = false;
        });
    });
});
</script>
