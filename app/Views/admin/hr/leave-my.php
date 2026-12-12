<div class="page-header">
    <div>
        <span class="staff-eyebrow">Leave &amp; Availability</span>
        <h2>My Leave &amp; Unavailability</h2>
        <p>Submit full-day, half-day, or multi-day leave or mark your unavailability for specific dates. Approved requests appear automatically on the team roster calendar.</p>
    </div>
</div>

<div class="hr-two-col is-leave-layout">
    <section class="card hr-panel">
        <div class="hr-panel-head">
            <div><h3>Request Leave / Unavailability</h3><p>Submit to Admin for approval.</p></div>
        </div>
        <form method="post" action="<?= htmlspecialchars(url('/admin/leave/store')) ?>" class="admin-form">
            <?= csrf_field() ?>
            <label>Request Type *
                <select name="leave_type" id="leaveTypeSelect">
                    <?php foreach ($leaveTypes as $k => $v): ?>
                        <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="hr-form-two">
                <label>From Date * <input type="date" name="start_date" id="leaveStartDate" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required></label>
                <label>To Date * <input type="date" name="end_date" id="leaveEndDate" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required></label>
            </div>
            <label>Day Duration (for single-day requests)
                <select name="day_part">
                    <option value="full">Full Day</option>
                    <option value="first_half">First Half (Morning)</option>
                    <option value="second_half">Second Half (Afternoon)</option>
                </select>
            </label>
            <label>Reason / Handover Note *
                <textarea name="reason" rows="3" required placeholder="Mention reason and who covers urgent work if any..."></textarea>
            </label>
            <button type="submit" class="btn btn-primary" style="width:100%"><i data-lucide="send"></i> Submit Request</button>
        </form>
    </section>

    <section class="card hr-panel">
        <div class="hr-panel-head">
            <div><h3>My Leave &amp; Unavailability History</h3><p>Track approval status and administrator remarks.</p></div>
        </div>
        <?php if ($requests === []): ?>
            <div class="hr-empty-state"><i data-lucide="calendar-check"></i><strong>No leave requests submitted yet</strong><span>Your submitted requests and approval statuses will appear here.</span></div>
        <?php else: ?>
            <div class="hr-table-wrap">
                <table class="data-table">
                    <thead><tr><th>Dates</th><th>Type</th><th>Reason</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($requests as $req): ?>
                            <?php
                            $st = (string) $req['status'];
                            $tone = $st === 'approved' ? 'green' : ($st === 'rejected' ? 'rose' : ($st === 'pending' ? 'amber' : 'slate'));
                            ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars(date('d M Y', strtotime((string) $req['start_date']))) ?><?= $req['end_date'] !== $req['start_date'] ? ' – ' . htmlspecialchars(date('d M Y', strtotime((string) $req['end_date']))) : '' ?></strong>
                                    <small class="table-subtext"><?= htmlspecialchars((string) $req['total_days']) ?> day<?= (float) $req['total_days'] === 1.0 ? '' : 's' ?><?= ($req['day_part'] ?? 'full') !== 'full' ? ' (' . htmlspecialchars(ucwords(str_replace('_', ' ', (string) $req['day_part']))) . ')' : '' ?></small>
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
                                    <?php if ($st === 'pending'): ?>
                                        <form method="post" action="<?= htmlspecialchars(url('/admin/leave/' . (int) $req['id'] . '/cancel')) ?>" onsubmit="return confirm('Cancel this pending request?');">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm">Cancel</button>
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
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const start = document.getElementById('leaveStartDate');
    const end = document.getElementById('leaveEndDate');
    start?.addEventListener('change', () => {
        if (end && (!end.value || end.value < start.value)) end.value = start.value;
    });
});
</script>
