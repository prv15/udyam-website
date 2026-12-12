<header class="topbar">

    <div class="topbar-left">

        <button class="sidebar-toggle" id="sidebarToggle">

            <i data-lucide="panel-left-close"></i>

        </button>

        <div class="page-title">

            <h1><?= htmlspecialchars($title ?? 'Dashboard') ?></h1>

            <small>Welcome back, <?= htmlspecialchars($user['first_name']) ?></small>

        </div>

    </div>


    <?php if (($user['user_type'] ?? '') === 'admin'): ?><div class="topbar-center">

        <div class="search-box global-search" data-search-url="<?= htmlspecialchars(url('/admin/search')) ?>">

            <i data-lucide="search"></i>

            <input
                type="text"
                id="adminGlobalSearch"
                placeholder="Search customers, invoices, pages, services..."
                autocomplete="off"
                role="combobox"
                aria-expanded="false"
                aria-controls="adminSearchResults"
                aria-autocomplete="list">

            <kbd>⌘ K</kbd>
            <div class="global-search-results" id="adminSearchResults" role="listbox" hidden></div>

        </div>

    </div><?php endif; ?>


    <div class="topbar-right">

        <?php
        $hrStatus = is_array($hrStatus ?? null) ? $hrStatus : ['is_exempt' => true, 'is_online' => true, 'session_elapsed_seconds' => 0, 'today_total_seconds' => 0, 'pending_leaves_count' => 0];
        ?>
        <?php if (empty($hrStatus['is_exempt'])): ?>
            <?php if (!empty($hrStatus['is_online'])): ?>
                <div class="hr-topbar-status is-online">
                    <span class="hr-pulse-dot" aria-hidden="true"></span>
                    <div class="hr-topbar-copy">
                        <strong>ONLINE</strong>
                        <time data-hr-live-clock data-base-seconds="<?= (int) ($hrStatus['today_total_seconds'] ?? 0) ?>">
                            <?= htmlspecialchars(\App\Services\HrOperationsService::formatClock((int) ($hrStatus['today_total_seconds'] ?? 0))) ?>
                        </time>
                    </div>
                    <button type="button" class="hr-topbar-btn is-out" data-hr-punchout-open>Punch Out</button>
                </div>
            <?php else: ?>
                <div class="hr-topbar-status is-offline">
                    <span class="hr-offline-dot" aria-hidden="true"></span>
                    <div class="hr-topbar-copy">
                        <strong>OFFLINE MODE</strong>
                        <small>Punch In required</small>
                    </div>
                    <a class="hr-topbar-btn is-in" href="<?= htmlspecialchars(url('/admin/attendance/my')) ?>">Punch In</a>
                </div>
            <?php endif; ?>
        <?php elseif (!empty($hrStatus['is_admin'])): ?>
            <?php if ((int) ($hrStatus['pending_leaves_count'] ?? 0) > 0): ?>
                <a class="hr-admin-leave-pill" href="<?= htmlspecialchars(url('/admin/leave/approvals?status=pending')) ?>" title="Pending staff leave requests">
                    <i data-lucide="calendar-clock"></i>
                    <span><?= (int) $hrStatus['pending_leaves_count'] ?> Leave Pending</span>
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <div class="create-menu">
            <button class="quick-btn create-menu-trigger" type="button" aria-expanded="false" aria-controls="adminCreateMenu">
                <i data-lucide="plus"></i>
                <span>New</span>
                <i data-lucide="chevron-down" class="create-chevron"></i>
            </button>
            <div class="create-menu-panel" id="adminCreateMenu" hidden>
                <div class="create-menu-heading"><span>Quick create</span><small>Start a new record</small></div>
                <div class="create-menu-grid">
                    <?php
                    $createItems = [
                        ['/admin/pages/create', 'file-plus-2', 'Page', 'Website content'],
                        ['/admin/subscription-plans/create', 'badge-indian-rupee', 'Subscription', 'Customer plan'],
                        ['/admin/services/create', 'briefcase-business', 'Service', 'Service catalogue'],
                        ['/admin/customers/create', 'user-plus', 'Customer', 'Portal customer'],
                        ['/admin/applications/create', 'clipboard-plus', 'Application', 'Service request'],
                        ['/admin/tenders/create', 'megaphone', 'Tender / Notice', 'Latest update'],
                        ['/admin/blog/create', 'newspaper', 'Article', 'Knowledge content'],
                        ['/admin/media', 'image-plus', 'Media', 'Upload an asset'],
                    ];
                    foreach ($createItems as [$route, $icon, $label, $description]):
                        if (!$permissionService->canPath($user, $route, 'manage')) continue;
                    ?>
                        <a href="<?= htmlspecialchars(url($route)) ?>">
                            <span><i data-lucide="<?= htmlspecialchars($icon) ?>"></i></span>
                            <span><strong><?= htmlspecialchars($label) ?></strong><small><?= htmlspecialchars($description) ?></small></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php $notificationTotal = (int) ($adminNotificationCount ?? 0) + (int) ($unreadContactCount ?? 0); ?>
        <div class="admin-notification-menu" data-notification-url="<?= htmlspecialchars(url('/admin/notification-center/feed')) ?>" data-notification-read-all-url="<?= htmlspecialchars(url('/admin/notification-center/read-all')) ?>" data-notification-read-url="<?= htmlspecialchars(url('/admin/notification-center/__id__/read')) ?>">
        <button class="icon-btn notification-button<?= $notificationTotal > 0 ? ' has-notifications' : '' ?>" type="button" aria-label="<?= $notificationTotal ?> unread notifications" aria-expanded="false">

            <i data-lucide="bell"></i>
            <span class="notification-count"<?= $notificationTotal > 0 ? '' : ' hidden' ?>><?= min(99, $notificationTotal) ?></span>

        </button>
        <div class="admin-notification-dropdown" hidden><div class="notification-dropdown-head"><div><strong>Notifications</strong><small>Live operational updates</small></div><button type="button" data-admin-notification-read-all>Mark all read</button></div><div class="admin-notification-list"></div><a class="notification-dropdown-footer" href="<?= htmlspecialchars(url('/admin/notification-center')) ?>">Open Notification Center <i data-lucide="arrow-right"></i></a></div></div>

        <button class="icon-btn">

            <i data-lucide="moon"></i>

        </button>

        <div class="profile-dropdown">

            <div class="profile-avatar">

                <?= strtoupper(substr($user['first_name'],0,1)); ?>

            </div>

            <div class="profile-info">

                <strong><?= htmlspecialchars($user['first_name']) ?></strong>

                <small><?= ($user['user_type'] ?? '') === 'staff' ? 'Staff Portal' : 'Administrator' ?></small>

            </div>

            <i data-lucide="chevron-down"></i>

        </div>

    </div>

</header>
