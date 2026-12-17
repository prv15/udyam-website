<?php
$category = (string) ($category ?? 'all');
$q = (string) ($q ?? '');
$unreadCount = (int) ($unreadCount ?? 0);
$groups = ['Today' => [], 'Yesterday' => [], 'Earlier' => []];
foreach ($notifications as $notification) {
    $date = new DateTimeImmutable((string) $notification['created_at']);
    $key = $date->format('Y-m-d') === date('Y-m-d') ? 'Today' : ($date->format('Y-m-d') === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : 'Earlier');
    $groups[$key][] = $notification;
}
$cats = [
    'all' => 'All',
    'unread' => 'Unread (' . $unreadCount . ')',
    'tasks' => 'Tasks & Roster',
    'hr' => 'Attendance & Leave',
    'direct' => 'Direct Notices',
    'partners' => 'Partners & Billing',
];
?>
<div class="page-header notification-center-heading">
    <div>
        <span class="page-eyebrow">Real-Time Operations Inbox</span>
        <h2>Notification Center</h2>
        <p>Live role-scoped &amp; direct alerts across tasks, roster schedules, attendance, leaves, and partner operations.</p>
    </div>
    <div class="hr-header-actions">
        <button class="btn" type="button" data-test-chime><i data-lucide="volume-2"></i> Test Chime</button>
        <button class="btn" type="button" data-toggle-chime aria-pressed="true"><i data-lucide="bell"></i> <span data-chime-label>Sound: On</span></button>
        <button class="btn btn-primary" type="button" data-notification-read-all><i data-lucide="check-check"></i> Mark all read</button>
    </div>
</div>

<div class="hr-two-col is-leave-layout" style="margin-bottom:20px">
    <section class="card hr-panel">
        <div class="hr-panel-head">
            <div>
                <h3>Send Notice / Ping Team</h3>
                <p>Instantly toast &amp; notify Admin, a staff member, or an entire role group with chime alert.</p>
            </div>
        </div>
        <form method="post" action="<?= htmlspecialchars(url('/admin/notification-center/send')) ?>" class="admin-form">
            <?= csrf_field() ?>
            <label>Recipient / Role Group *
                <select name="target" required>
                    <optgroup label="Direct User">
                        <?php foreach ($recipientUsers as $ru): ?>
                            <?php if ((int) $ru['id'] === (int) ($user['id'] ?? 0)) continue; ?>
                            <option value="user:<?= (int) $ru['id'] ?>">
                                <?= htmlspecialchars((string) $ru['name']) ?><?= ($ru['user_type'] ?? '') === 'admin' ? ' [Admin]' : (!empty($ru['designation']) ? ' · ' . htmlspecialchars((string) $ru['designation']) : '') ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php if (!empty($canBroadcast)): ?>
                        <optgroup label="Role / Permission Group">
                            <?php foreach ($permissionModules as $mKey => $mLabel): ?>
                                <option value="role:<?= htmlspecialchars($mKey) ?>"><?= htmlspecialchars($mLabel) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
            </label>
            <label>Title * <input type="text" name="title" required maxlength="200" placeholder="e.g. Call back ABC Foundation urgently"></label>
            <label>Message * <textarea name="message" rows="3" required maxlength="1000" placeholder="Write clear instructions or update..."></textarea></label>
            <label>Action Link (optional)
                <select name="action_url">
                    <option value="/admin/notification-center">Notification Center</option>
                    <option value="/admin/operations/todos">To-Do &amp; Daily Work Tracker</option>
                    <option value="/admin/operations/roster">Work Roster Calendar</option>
                    <option value="/admin/attendance/my">Time &amp; Attendance</option>
                    <option value="/admin/leave/my">Leave Management</option>
                </select>
            </label>
            <button type="submit" class="btn btn-primary" style="width:100%"><i data-lucide="send"></i> Send Real-Time Notification</button>
        </form>
    </section>

    <section class="card hr-panel">
        <div class="hr-panel-head" style="flex-wrap:wrap">
            <div>
                <h3>Live Notification Feed</h3>
                <p>Auto-refreshes every few seconds with bottom-right toast popups.</p>
            </div>
            <form method="get" action="<?= htmlspecialchars(url('/admin/notification-center')) ?>" class="hr-row-btns" style="align-items:center">
                <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
                <input type="search" name="q" class="form-control" style="height:36px;width:210px" value="<?= htmlspecialchars($q) ?>" placeholder="Search alerts...">
                <button type="submit" class="btn btn-sm btn-primary">Search</button>
                <?php if ($q !== ''): ?><a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/notification-center?category=' . urlencode($category))) ?>">Clear</a><?php endif; ?>
            </form>
        </div>

        <div class="request-filter-tabs" style="margin-bottom:14px">
            <?php foreach ($cats as $ck => $cl): ?>
                <a class="<?= $category === $ck ? 'active' : '' ?>" href="<?= htmlspecialchars(url('/admin/notification-center?category=' . urlencode($ck) . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>"><?= htmlspecialchars($cl) ?></a>
            <?php endforeach; ?>
        </div>

        <section class="notification-center" data-notification-center data-read-all-url="<?= htmlspecialchars(url('/admin/notification-center/read-all')) ?>">
            <?php if ($notifications === []): ?>
                <div class="workspace-empty"><i data-lucide="bell-off"></i>No notifications match this filter.</div>
            <?php endif; ?>
            <?php foreach ($groups as $label => $items): if ($items === []) continue; ?>
                <div class="notification-day">
                    <h3><?= htmlspecialchars($label) ?></h3>
                    <?php foreach ($items as $item):
                        $name = trim((string) (($item['company_name'] ?? '') ?: (($item['first_name'] ?? '') . ' ' . ($item['last_name'] ?? ''))));
                        $actor = trim((string) ($item['actor_name'] ?? ''));
                        $mod = (string) ($item['effective_module'] ?? $item['permission_module'] ?? $item['type'] ?? 'general');
                    ?>
                        <article class="notification-center-item<?= empty($item['read_at']) ? ' unread' : '' ?>" data-notification-id="<?= (int) $item['id'] ?>">
                            <span class="notification-type-icon"><i data-lucide="<?= str_contains((string) $item['type'], 'todo') ? 'list-checks' : (str_contains((string) $item['type'], 'idle') || str_contains((string) $item['type'], 'punch') ? 'clock-3' : 'bell-ring') ?>"></i></span>
                            <div>
                                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:2px">
                                    <strong><?= htmlspecialchars((string) $item['title']) ?></strong>
                                    <span class="hr-badge tone-slate"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $mod))) ?></span>
                                    <?php if ($actor !== ''): ?><span class="hr-badge tone-purple">From: <?= htmlspecialchars($actor) ?></span><?php endif; ?>
                                </div>
                                <p><?= htmlspecialchars((string) $item['message']) ?></p>
                                <small><?= $name !== '' ? htmlspecialchars($name) . ' · ' : '' ?><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $item['created_at']))) ?></small>
                            </div>
                            <div class="notification-row-actions">
                                <?php if (empty($item['read_at'])): ?>
                                    <button type="button" data-notification-mark-read title="Mark as read" aria-label="Mark read"><i data-lucide="check"></i></button>
                                <?php endif; ?>
                                <?php if (!empty($item['action_url'])): ?>
                                    <a href="<?= htmlspecialchars(url((string) $item['action_url'])) ?>" data-notification-open>Open <i data-lucide="arrow-up-right"></i></a>
                                <?php endif; ?>
                                <button type="button" data-notification-delete aria-label="Delete notification"><i data-lucide="trash-2"></i></button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </section>
    </section>
</div>
