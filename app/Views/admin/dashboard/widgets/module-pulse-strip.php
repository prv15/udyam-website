<?php
$cc = $commandCenter ?? [];
$docs = $cc['documents'] ?? ['total' => 0, 'folders' => 0];
$ann = $cc['announcements'] ?? ['active' => 0, 'enabled' => false];
$pendingLeaves = (int) ($cc['staff']['pending_leaves_count'] ?? 0);
$hrLogsCount = count($cc['hr_activity'] ?? []);
$totalApps = array_sum($erp['applications'] ?? []);
$tendersCount = (int) ($erp['funding']['tenders'] ?? 0);

$strip = [
    [
        'label' => 'Applications',
        'value' => $totalApps,
        'meta' => (int) ($erp['applications']['under_review'] ?? 0) . ' in review',
        'icon' => 'clipboard-list',
        'route' => '/admin/applications',
        'tone' => 'indigo',
        'alert' => false,
    ],
    [
        'label' => 'Document Folders',
        'value' => (int) $docs['total'],
        'meta' => (int) $docs['folders'] . ' active folders',
        'icon' => 'folder-kanban',
        'route' => '/admin/documents',
        'tone' => 'cyan',
        'alert' => false,
    ],
    [
        'label' => 'Website Ticker',
        'value' => (int) $ann['active'],
        'meta' => !empty($ann['enabled']) ? 'Ticker live' : 'Ticker paused',
        'icon' => 'megaphone',
        'route' => '/admin/announcements',
        'tone' => 'violet',
        'alert' => false,
    ],
    [
        'label' => 'Notices & Tenders',
        'value' => $tendersCount,
        'meta' => 'Public portal live',
        'icon' => 'landmark',
        'route' => '/admin/tenders',
        'tone' => 'emerald',
        'alert' => false,
    ],
    [
        'label' => 'Leave Approvals',
        'value' => $pendingLeaves,
        'meta' => $pendingLeaves > 0 ? 'Awaiting review' : 'All caught up',
        'icon' => 'calendar-minus-2',
        'route' => !empty($dashPerms['leave']) ? '/admin/leave/approvals' : '/admin/leave/my',
        'tone' => $pendingLeaves > 0 ? 'amber' : 'slate',
        'alert' => $pendingLeaves > 0,
    ],
    [
        'label' => 'Staff Activity Logs',
        'value' => $hrLogsCount > 0 ? $hrLogsCount . '+' : '0',
        'meta' => 'Live audit stream',
        'icon' => 'activity',
        'route' => !empty($dashPerms['hr_activity']) ? '/admin/operations/activity' : '/admin/operations/todos',
        'tone' => 'rose',
        'alert' => false,
    ],
];
?>
<section class="dash-module-strip" aria-label="Module quick status strip">
    <?php foreach ($strip as $item): ?>
        <a href="<?= htmlspecialchars(url($item['route'])) ?>" class="dash-strip-item tone-<?= htmlspecialchars($item['tone']) ?><?= $item['alert'] ? ' is-alert' : '' ?>">
            <span class="dash-strip-icon"><i data-lucide="<?= htmlspecialchars($item['icon']) ?>"></i></span>
            <div>
                <small><?= htmlspecialchars($item['label']) ?></small>
                <strong><?= htmlspecialchars((string) $item['value']) ?></strong>
                <span><?= htmlspecialchars($item['meta']) ?></span>
            </div>
        </a>
    <?php endforeach; ?>
</section>
