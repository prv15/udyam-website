<div class="page-header">
    <div>
        <span class="staff-eyebrow">HR Approvals</span>
        <h2>Leave Approvals &amp; Team Availability</h2>
        <p>Review pending staff leave and unavailability requests, approve or reject with remarks, and keep roster planning conflict-free.</p>
    </div>
    <div class="hr-header-actions">
        <a class="btn" href="<?= htmlspecialchars(url('/admin/operations/roster')) ?>"><i data-lucide="calendar-days"></i> Open Roster Calendar</a>
    </div>
</div>

<div class="hr-kpi-grid">
    <a class="card hr-kpi-card<?= ($filters['status'] ?? '') === 'pending' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars(url('/admin/leave/approvals?status=pending')) ?>">
        <span>Pending Approval</span><strong class="text-amber"><?= (int) ($stats['pending'] ?? 0) ?></strong><small>Awaiting review</small>
    </a>
    <div class="card hr-kpi-card">
        <span>On Leave Today</span><strong><?= (int) ($stats['on_leave_today'] ?? 0) ?></strong><small>Approved for <?= htmlspecialchars(date('d M Y')) ?></small>
    </div>
    <a class="card hr-kpi-card<?= ($filters['status'] ?? '') === 'approved' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars(url('/admin/leave/approvals?status=approved')) ?>">
        <span>Approved This Month</span><strong class="text-success"><?= (int) ($stats['approved_month'] ?? 0) ?></strong><small>Synced to Roster</small>
    </a>
    <a class="card hr-kpi-card<?= ($filters['status'] ?? '') === '' ? ' is-selected' : '' ?>" href="<?= htmlspecialchars(url('/admin/leave/approvals?status=')) ?>">
        <span>All Requests</span><strong>View History</strong><small>Approved, pending &amp; rejected</small>
    </a>
</div>

<section class="card hr-filter-card">
    <form method="get" action="<?= htmlspecialchars(url('/admin/leave/approvals')) ?>" class="hr-filter-grid">
        <label>
            <span>Status</span>
            <select name="status" class="form-control" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                <option value="pending"<?= ($filters['status'] ?? '') === 'pending' ? ' selected' : '' ?>>Pending Only</option>
                <option value="approved"<?= ($filters['status'] ?? '') === 'approved' ? ' selected' : '' ?>>Approved</option>
                <option value="rejected"<?= ($filters['status'] ?? '') === 'rejected' ? ' selected' : '' ?>>Rejected</option>
                <option value="cancelled"<?= ($filters['status'] ?? '') === 'cancelled' ? ' selected' : '' ?>>Cancelled</option>
            </select>
        </label>
        <label>
            <span>Staff Member</span>
            <select name="staff_user_id" class="form-control" onchange="this.form.submit()">
                <option value="">All Staff</option>
                <?php foreach ($staffOptions as $st): ?>
                    <option value="<?= (int) $st['id'] ?>"<?= (int) ($filters['staff_user_id'] ?? 0) === (int) $st['id'] ? ' selected' : '' ?>><?= htmlspecialchars((string) $st['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Type</span>
            <select name="leave_type" class="form-control" onchange="this.form.submit()">
                <option value="">All Types</option>
                <?php foreach ($leaveTypes as $k => $v): ?>
                    <option value="<?= htmlspecialchars($k) ?>"<?= ($filters['leave_type'] ?? '') === $k ? ' selected' : '' ?>><?= htmlspecialchars($v) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Month</span>
            <input type="month" name="month" class="form-control" value="<?= htmlspecialchars((string) ($filters['month'] ?? '')) ?>">
        </label>
        <div class="hr-filter-actions">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a class="btn" href="<?= htmlspecialchars(url('/admin/leave/approvals')) ?>">Reset</a>
        </div>
    </form>
</section>

<section class="card hr-panel">
    <?php if ($requests === []): ?>
        <div class="hr-empty-state"><i data-lucide="calendar-check-2"></i><strong>No leave requests match your filter</strong><span>Pending staff requests appear at the top automatically.</span></div>
    <?php else: ?>
        <div class="hr-table-wrap">
            <table class="data-table">
                <thead><tr><th>Staff Member</th><th>Dates &amp; Days</th><th>Type</th><th>Reason &amp; Remarks</th><th>Status</th><th>Decision</th></tr></thead>
                <tbody>
                    <?php foreach ($requests as $req): ?>
                        <?php
                        $st = (string) $req['status'];
                        $tone = $st === 'approved' ? 'green' : ($st === 'rejected' ? 'rose' : ($st === 'pending' ? 'amber' : 'slate'));
                        ?>
                        <tr>
                            <td>
                                <a class="hr-staff-link" href="<?= htmlspecialchars(url('/admin/staff/' . (int) $req['staff_user_id'])) ?>">
                                    <strong><?= htmlspecialchars((string) $req['staff_name']) ?></strong>
                                    <small><?= htmlspecialchars((string) ($req['employee_code'] ?? '')) ?> · <?= htmlspecialchars((string) ($req['department'] ?? '')) ?></small>
                                </a>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars(date('d M Y', strtotime((string) $req['start_date']))) ?><?= $req['end_date'] !== $req['start_date'] ? ' – ' . htmlspecialchars(date('d M Y', strtotime((string) $req['end_date']))) : '' ?></strong>
                                <small class="table-subtext"><?= htmlspecialchars((string) $req['total_days']) ?> day<?= (float) $req['total_days'] === 1.0 ? '' : 's' ?></small>
                            </td>
                            <td><?= htmlspecialchars($leaveTypes[(string) $req['leave_type']] ?? ucfirst((string) $req['leave_type'])) ?></td>
                            <td>
                                <p style="margin:0"><?= htmlspecialchars((string) $req['reason']) ?></p>
                                <?php if (!empty($req['review_note'])): ?>
                                    <small class="table-subtext">Admin Remark: <?= htmlspecialchars((string) $req['review_note']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="hr-badge tone-<?= $tone ?>"><?= htmlspecialchars(ucfirst($st)) ?></span>
                                <?php if (!empty($req['reviewer_name'])): ?>
                                    <small class="table-subtext">By <?= htmlspecialchars((string) $req['reviewer_name']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($canApprove && $st !== 'cancelled'): ?>
                                    <form method="post" action="<?= htmlspecialchars(url('/admin/leave/' . (int) $req['id'] . '/review')) ?>" class="hr-leave-decision-form">
                                        <?= csrf_field() ?>
                                        <input type="text" name="review_note" class="form-control" placeholder="Remark (optional)" maxlength="250">
                                        <div class="hr-row-btns">
                                            <button type="submit" name="decision" value="approved" class="btn btn-sm btn-primary">Approve</button>
                                            <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-danger">Reject</button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
