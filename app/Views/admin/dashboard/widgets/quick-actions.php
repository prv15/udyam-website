<div class="panel quick-actions-panel">
    <div class="widget-header">
        <div class="widget-title-group"><span class="widget-label">SHORTCUTS</span><h3>Create & manage</h3><p>Common operational actions</p></div>
    </div>
    <div class="quick-actions-grid">
        <?php
        $actions = [
            ['/admin/operations/roster', 'calendar-days', 'Assign roster'],
            ['/admin/operations/todos', 'list-checks', 'Add to-do'],
            ['/admin/attendance/timesheets', 'clock-3', 'Timesheets'],
            ['/admin/leave/approvals', 'calendar-check-2', 'Leave queue'],
            ['/admin/announcements', 'megaphone', 'Announcements'],
            ['/admin/customers/create', 'user-plus', 'New partner'],
            ['/admin/applications/create', 'clipboard-plus', 'New application'],
            ['/admin/subscription-plans/create', 'badge-indian-rupee', 'New plan'],
        ];
        foreach ($actions as [$route, $icon, $label]):
        ?>
            <a href="<?= htmlspecialchars(url($route)) ?>" class="quick-action">
                <i data-lucide="<?= htmlspecialchars($icon) ?>"></i><span><?= htmlspecialchars($label) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</div>
