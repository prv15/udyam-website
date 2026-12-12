<div class="dashboard-grid advanced-dashboard">
    <section class="dashboard-welcome">
        <div>
            <span class="dashboard-kicker">Executive command centre</span>
            <h2>Good <?= date('H') < 12 ? 'morning' : (date('H') < 17 ? 'afternoon' : 'evening') ?>, <?= htmlspecialchars($user['first_name']) ?>.</h2>
            <p>Partners, revenue intelligence, live staff roster, attendance &amp; real-time activity in one intuitive workspace.</p>
        </div>
        <div class="dashboard-welcome-actions">
            <a href="<?= htmlspecialchars(url('/admin/operations/roster')) ?>" class="dashboard-ghost-action"><i data-lucide="calendar-days"></i> Roster Calendar</a>
            <a href="<?= htmlspecialchars(url('/admin/operations/todos')) ?>" class="dashboard-ghost-action"><i data-lucide="list-checks"></i> To-Do Board</a>
            <a href="<?= htmlspecialchars(url('/admin/applications')) ?>" class="dashboard-primary-action"><i data-lucide="clipboard-check"></i> Applications</a>
        </div>
    </section>

    <?php require __DIR__ . '/widgets/gradient-kpis.php'; ?>

    <?php require __DIR__ . '/widgets/module-pulse-strip.php'; ?>

    <?php require __DIR__ . '/widgets/operations-hub.php'; ?>

    <div class="dashboard-split dashboard-split-main">
        <?php require __DIR__ . '/widgets/analytics.php'; ?>
        <?php require __DIR__ . '/widgets/commercial-health.php'; ?>
    </div>

    <div class="dashboard-split dashboard-split-equal">
        <?php require __DIR__ . '/widgets/subscriptions.php'; ?>
        <?php require __DIR__ . '/widgets/application-pipeline.php'; ?>
        <?php require __DIR__ . '/widgets/quick-actions.php'; ?>
    </div>

    <div class="dashboard-split dashboard-split-main">
        <?php require __DIR__ . '/widgets/recent-activity.php'; ?>
        <?php require __DIR__ . '/widgets/latest-customers.php'; ?>
    </div>

    <div class="dashboard-bottom-grid">
        <?php require __DIR__ . '/widgets/system-status.php'; ?>
    </div>
</div>
