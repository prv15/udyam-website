<?php
$cc = $commandCenter ?? [];
$mou = $cc['mou'] ?? ['signed' => 0, 'pending' => 0, 'not_signed' => 0, 'avg_rating' => null];
$staffStats = $cc['staff'] ?? ['total' => 0, 'online_now' => 0, 'today_seconds' => 0, 'on_leave_today' => [], 'pending_leaves_count' => 0];
$rosterStats = $cc['roster'] ?? ['today_count' => 0, 'month_count' => 0, 'completed_today' => 0];
$todoStats = $cc['todos'] ?? ['active' => 0, 'today' => 0, 'overdue' => 0, 'early' => 0];
$annStats = $cc['announcements'] ?? ['active' => 0, 'enabled' => false];
$canTimesheets = !empty($dashPerms['attendance']);
$canRoster = !empty($dashPerms['roster']);

$revTrendPct = (float) ($erp['revenueTrend'] ?? 0);
$revArrow = $revTrendPct >= 0 ? '▲' : '▼';

$cards = [
    [
        'tone' => 'indigo',
        'kicker' => 'Partner Ecosystem & MOU',
        'title' => 'Partners',
        'value' => number_format((int) ($erp['customers']['total'] ?? 0)),
        'sub' => (int) ($erp['customers']['active'] ?? 0) . ' active · ' . (int) ($erp['customers']['new'] ?? 0) . ' new this month',
        'icon' => 'users-round',
        'route' => '/admin/customers',
        'pills' => array_values(array_filter([
            (int) $mou['signed'] . ' MOU Signed',
            (int) $mou['pending'] . ' Pending',
            $mou['avg_rating'] !== null ? ('★ ' . number_format((float) $mou['avg_rating'], 1) . ' Avg Rating') : ((int) $mou['not_signed'] . ' Not Signed'),
        ])),
    ],
    [
        'tone' => 'emerald',
        'kicker' => 'Collections & Billing',
        'title' => 'Month Revenue',
        'value' => '₹' . number_format((float) ($erp['revenue']['month'] ?? 0), 0),
        'sub' => $revArrow . ' ' . number_format(abs($revTrendPct), 1) . '% vs previous month',
        'icon' => 'indian-rupee',
        'route' => '/admin/subscription-plans',
        'pills' => [
            (int) ($erp['subscriptions']['active'] ?? 0) . ' Active Plans',
            number_format((float) ($business['collectionRate'] ?? 0), 0) . '% Collected',
            (int) ($erp['renewalDue'] ?? 0) . ' Renewals Due',
        ],
    ],
    [
        'tone' => 'ocean',
        'kicker' => 'Workforce & Attendance',
        'title' => $canTimesheets ? 'Staff Online Now' : 'My Shift Today',
        'value' => $canTimesheets
            ? ((int) $staffStats['online_now'] . ' / ' . (int) $staffStats['total'])
            : \App\Services\HrOperationsService::formatDuration((int) ($hrStatus['today_total_seconds'] ?? 0)),
        'sub' => $canTimesheets
            ? (\App\Services\HrOperationsService::formatDuration((int) $staffStats['today_seconds']) . ' logged team hours today')
            : (!empty($hrStatus['is_online']) ? 'Shift timer active · Online' : 'Offline Mode · Punch in required'),
        'icon' => 'clock-3',
        'route' => $canTimesheets ? '/admin/attendance/timesheets' : '/admin/attendance/my',
        'pills' => [
            count($staffStats['on_leave_today'] ?? []) . ' On Leave Today',
            (int) ($staffStats['pending_leaves_count'] ?? 0) . ' Leave Pending',
            \App\Services\HrOperationsService::formatDuration((int) $staffStats['month_seconds']) . ' Month',
        ],
    ],
    [
        'tone' => 'sunset',
        'kicker' => 'Operations, Roster & Alerts',
        'title' => 'Active Tasks',
        'value' => number_format((int) $todoStats['active'] + (int) $rosterStats['today_count']),
        'sub' => (int) $rosterStats['today_count'] . ' on today\'s roster · ' . (int) $todoStats['today'] . ' to-dos today',
        'icon' => 'calendar-check-2',
        'route' => $canRoster ? '/admin/operations/roster' : '/admin/operations/todos',
        'pills' => [
            (int) $todoStats['overdue'] . ' Overdue',
            (int) $todoStats['early'] . ' Closed Early',
            (int) $annStats['active'] . ' Live Ticker Alerts',
        ],
    ],
];
?>
<section class="dash-grad-grid" aria-label="Executive Gradient KPI Cards">
    <?php foreach ($cards as $card): ?>
        <a href="<?= htmlspecialchars(url($card['route'])) ?>" class="dash-grad-card tone-<?= htmlspecialchars($card['tone']) ?>">
            <div class="dash-grad-glow" aria-hidden="true"></div>
            <div class="dash-grad-top">
                <div>
                    <span class="dash-grad-kicker"><?= htmlspecialchars($card['kicker']) ?></span>
                    <small class="dash-grad-title"><?= htmlspecialchars($card['title']) ?></small>
                </div>
                <span class="dash-grad-icon"><i data-lucide="<?= htmlspecialchars($card['icon']) ?>"></i></span>
            </div>
            <div class="dash-grad-mid">
                <strong class="dash-grad-value"><?= htmlspecialchars($card['value']) ?></strong>
                <p class="dash-grad-sub"><?= htmlspecialchars($card['sub']) ?></p>
            </div>
            <div class="dash-grad-pills">
                <?php foreach ($card['pills'] as $pill): ?>
                    <span><?= htmlspecialchars($pill) ?></span>
                <?php endforeach; ?>
            </div>
            <span class="dash-grad-arrow" aria-hidden="true"><i data-lucide="arrow-up-right"></i></span>
        </a>
    <?php endforeach; ?>
</section>
