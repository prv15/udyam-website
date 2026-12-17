<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
name="viewport"
content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

<title><?= htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8') ?></title>

<?php $adminCssVersion = (string) (@filemtime(ASSET_PATH . '/admin/css/admin.css') ?: '1'); ?>
<link rel="stylesheet" href="<?= htmlspecialchars(url('/assets/admin/css/admin.css') . '?v=' . $adminCssVersion, ENT_QUOTES, 'UTF-8') ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

<script src="https://unpkg.com/lucide@latest"></script>

</head>

<body class="admin-shell">

<?php $systemSwitch=\App\Core\Session::get('system_user_impersonation'); ?>
<?php if(is_array($systemSwitch)):?><div class="system-impersonation-bar"><span><i data-lucide="shield-check"></i> Viewing as <?=htmlspecialchars(trim((string)$user['first_name'].' '.(string)$user['last_name']))?><?php $roleNames=(new \App\Models\Role())->forUser((int)$user['id']);if($roleNames):?> · <?=htmlspecialchars(implode(', ',array_column($roleNames,'name')))?><?php endif;?></span><form method="post" action="<?=htmlspecialchars(url('/admin/user-impersonation/stop'))?>"><?=csrf_field()?><button type="submit">Return to Admin</button></form></div><?php endif;?>

<?php require __DIR__.'/../partials/sidebar.php'; ?>

<div class="main-wrapper">

<?php require __DIR__.'/../partials/topbar.php'; ?>

<main class="page-content">

<?php if ($message = \App\Core\Session::getFlash('success')): ?>
    <div class="alert alert-success" role="alert"><?= htmlspecialchars((string) $message) ?></div>
<?php endif; ?>

<?php if ($message = \App\Core\Session::getFlash('error')): ?>
    <div class="alert alert-danger" role="alert"><?= htmlspecialchars((string) $message) ?></div>
<?php endif; ?>

<?php if ($message = \App\Core\Session::getFlash('info')): ?>
    <div class="alert alert-info" role="alert"><?= htmlspecialchars((string) $message) ?></div>
<?php endif; ?>

<?php if (!empty($hrOfflineLocked)): ?>
<div class="hr-offline-gate" role="dialog" aria-modal="true" aria-labelledby="hrOfflineGateTitle">
    <div class="hr-offline-gate-card">
        <div class="hr-offline-gate-badge"><span></span> Offline Mode</div>
        <h2 id="hrOfflineGateTitle">Punch In to Start Your Workday</h2>
        <p>Hi <strong><?= htmlspecialchars((string) ($user['first_name'] ?? 'Team Member')) ?></strong>, your account is currently in <strong>Offline Mode</strong>. Please punch in to begin tracking your attendance and unlock the workspace.</p>
        <div class="hr-offline-gate-meta">
            <div><small>Date</small><strong><?= htmlspecialchars(date('l, d M Y')) ?></strong></div>
            <div><small>Server Time (IST)</small><strong><?= htmlspecialchars(date('h:i A')) ?></strong></div>
            <div><small>Today's Tasks</small><strong><?= (int) ($hrStatus['today_todos_count'] ?? 0) ?> Pending</strong></div>
        </div>
        <?php if (!empty($hrStatus['today_roster'])): ?>
            <div class="hr-offline-roster-preview">
                <small>Today's Assigned Roster</small>
                <ul>
                    <?php foreach ($hrStatus['today_roster'] as $rItem): ?>
                        <li><strong><?= htmlspecialchars((string) $rItem['title']) ?></strong><span><?= htmlspecialchars(trim(((string) ($rItem['start_time'] ?? '')) !== '' ? date('g:i A', strtotime((string) $rItem['start_time'])) : 'Scheduled')) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= htmlspecialchars(url('/admin/attendance/punch-in')) ?>" class="hr-offline-punch-form">
            <?= csrf_field() ?>
            <input type="hidden" name="redirect_to" value="<?= htmlspecialchars((string) ($_SERVER['REQUEST_URI'] ?? '/admin/attendance/my'), ENT_QUOTES, 'UTF-8') ?>">
            <div class="hr-gate-fields">
                <label>
                    <span>Work Mode</span>
                    <select name="work_mode" class="form-control">
                        <option value="office">Office</option>
                        <option value="remote">Remote / WFH</option>
                        <option value="field">Field Visit</option>
                    </select>
                </label>
                <label>
                    <span>Start-of-Day Note (Optional)</span>
                    <input type="text" name="note" class="form-control" maxlength="250" placeholder="e.g. Working on partner onboarding / proposals">
                </label>
            </div>
            <div class="hr-gate-actions">
                <button type="submit" class="btn btn-primary hr-gate-punch-btn"><i data-lucide="play"></i> Punch In &amp; Go Online</button>
            </div>
        </form>
        <form method="post" action="<?= htmlspecialchars(url('/admin/logout')) ?>" class="hr-gate-logout">
            <?= csrf_field() ?>
            <button type="submit">Log out instead</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($hrStatus['active_session']) && empty($hrStatus['is_exempt'])): ?>
<div class="hr-modal-backdrop" id="hrPunchOutModal" hidden>
    <div class="hr-modal-card" role="dialog" aria-modal="true" aria-labelledby="hrPunchOutTitle">
        <div class="hr-modal-head">
            <div>
                <span class="staff-eyebrow">End Shift</span>
                <h3 id="hrPunchOutTitle">Punch Out &amp; Save Work Hours</h3>
            </div>
            <button type="button" class="hr-modal-close" data-hr-punchout-close aria-label="Close"><i data-lucide="x"></i></button>
        </div>
        <p class="hr-modal-sub">Today's accumulated worked time so far: <strong data-hr-live-clock data-base-seconds="<?= (int) ($hrStatus['today_total_seconds'] ?? 0) ?>"><?= htmlspecialchars(\App\Services\HrOperationsService::formatClock((int) ($hrStatus['today_total_seconds'] ?? 0))) ?></strong></p>
        <form method="post" action="<?= htmlspecialchars(url('/admin/attendance/punch-out')) ?>" class="admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="redirect_to" value="<?= htmlspecialchars((string) ($_SERVER['REQUEST_URI'] ?? '/admin/attendance/my'), ENT_QUOTES, 'UTF-8') ?>">
            <label>End-of-Day Handover / Summary Note (Optional)
                <textarea name="note" rows="3" maxlength="500" placeholder="Key deliverables completed today, blockers, or tomorrow's plan..."></textarea>
            </label>
            <div class="hr-modal-actions">
                <button type="button" class="btn" data-hr-punchout-close>Keep Working</button>
                <button type="submit" class="btn btn-primary"><i data-lucide="square"></i> Confirm Punch Out</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require $content; ?>

</main>

<?php require __DIR__.'/../partials/footer.php'; ?>

</div>

<div class="udyam-toast-stack" id="udyamToastStack" aria-live="polite" aria-atomic="true"></div>

<?php
$hrPolSettings = is_array($hrAttendanceSettings ?? null) ? $hrAttendanceSettings : \App\Services\AttendanceSettingsService::defaults();
$hrPolStatus = is_array($hrStatus ?? null) ? $hrStatus : [];
$hrClientPolicy = [
    'isStaffTracked' => !empty($user) && empty($hrPolStatus['is_exempt']) && (($user['user_type'] ?? '') === 'staff'),
    'isOnline' => !empty($hrPolStatus['is_online']),
    'idleEnabled' => !empty($hrPolSettings['idle_enabled']),
    'idleTimeoutSeconds' => (int) ($hrPolSettings['idle_timeout_seconds'] ?? 600),
    'autoPunchOutEnabled' => !empty($hrPolSettings['auto_punchout_enabled']),
    'autoPunchOutAtMs' => $hrPolStatus['auto_punchout_at_ms'] ?? null,
    'serverNowMs' => $hrPolStatus['server_now_ms'] ?? (time() * 1000),
    'heartbeatUrl' => url('/admin/attendance/heartbeat'),
    'idleOfflineUrl' => url('/admin/attendance/idle-offline'),
    'syncPolicyUrl' => url('/admin/attendance/sync-policy'),
    'myAttendanceUrl' => url('/admin/attendance/my'),
    'todosUrl' => url('/admin/operations/todos'),
];
?>
<script>window.udyamHrPolicy = <?= json_encode($hrClientPolicy, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>

<?php require __DIR__.'/../partials/scripts.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</body>

</html>
