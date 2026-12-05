<?php
$settings = $tickerSettings ?? [];
$announcements = $announcements ?? [];
$previewPayload = $previewPayload ?? ['settings' => $settings, 'items' => [], 'theme_css' => '', 'should_render' => false];
$themes = $gradientThemes ?? [];
$today = (string) ($todayDate ?? date('Y-m-d'));

$stateLabels = [
    'live' => ['Live on Website', 'success'],
    'scheduled' => ['Scheduled', 'warning'],
    'expired' => ['Expired', 'danger'],
    'inactive' => ['Paused', 'neutral'],
];
?>
<div class="page-header">
    <div>
        <span class="staff-eyebrow">Website</span>
        <h2>Announcements &amp; Alerts</h2>
        <p>Manage scrolling website announcements, optional expiry dates, and the ticker helpline bar.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= htmlspecialchars(url('/')) ?>" target="_blank" rel="noopener"><i data-lucide="external-link"></i> View Live Website</a>
        <?php if ($canCreate): ?>
            <a class="btn btn-primary" href="<?= htmlspecialchars(url('/admin/announcements/create')) ?>"><i data-lucide="plus"></i> Add Announcement / Alert</a>
        <?php endif; ?>
    </div>
</div>

<section class="ticker-admin-preview-wrap">
    <div class="ticker-admin-preview-label">
        <span>Live Ticker Preview</span>
        <small>Server Date (IST): <?= htmlspecialchars(date('d M Y', strtotime($today))) ?> · Moves Right to Left</small>
    </div>
    <?php
    $previewCallNum = trim((string) ($settings['calling_number'] ?? ''));
    $previewCallPrefix = trim((string) ($settings['call_prefix'] ?? ''));
    $previewCallSuffix = trim((string) ($settings['call_suffix'] ?? ''));
    $previewBadge = trim((string) ($settings['badge_text'] ?? ''));
    $previewThemeCss = (string) ($previewPayload['theme_css'] ?? 'linear-gradient(108deg, #1b0947 0%, #3d168b 34%, #6d28d9 68%, #47159c 100%)');
    $liveItems = $previewPayload['items'] ?? [];
    ?>
    <div class="ticker-preview-bar" style="background: <?= htmlspecialchars($previewThemeCss) ?>;">
        <?php if ($previewBadge !== '' || $previewCallNum !== ''): ?>
            <div class="ticker-preview-left">
                <?php if ($previewBadge !== ''): ?>
                    <span class="ticker-preview-badge"><i></i><?= htmlspecialchars($previewBadge) ?></span>
                <?php endif; ?>
                <?php if ($previewCallNum !== ''): ?>
                    <span class="ticker-preview-call">
                        <i data-lucide="phone-call"></i>
                        <?= htmlspecialchars(trim($previewCallPrefix . ' ' . $previewCallNum . ' ' . $previewCallSuffix)) ?>
                    </span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="ticker-preview-track">
            <?php if (empty($settings['is_enabled'])): ?>
                <em>Ticker is currently disabled in Settings below.</em>
            <?php elseif (!$liveItems): ?>
                <em>No active announcements yet. Click &ldquo;Add Announcement / Alert&rdquo; to display alerts on the live website.</em>
            <?php else: foreach ($liveItems as $pItem): ?>
                <span><b><?= htmlspecialchars((string) ($pItem['display_badge'] ?? 'Announcement')) ?></b> <?= htmlspecialchars((string) ($pItem['title'] ?? '')) ?></span>
            <?php endforeach; endif; ?>
        </div>
    </div>
</section>

<div class="ticker-admin-grid">
    <section class="card ticker-settings-card">
        <div class="card-header" style="padding:18px 20px;border-bottom:1px solid #edf0f5;">
            <h3 style="margin:0;font-size:15px;color:#17254d;">Ticker Settings &amp; Helpline</h3>
            <p style="margin:4px 0 0;font-size:11.5px;color:#64748b;">Control extreme-left label, calling number, speed, and purple gradient theme dynamically.</p>
        </div>
        <form method="post" action="<?= htmlspecialchars(url('/admin/announcements/settings')) ?>" class="card-body" style="padding:20px;display:grid;gap:14px;">
            <?= csrf_field() ?>
            <label class="ticker-switch-row">
                <input type="checkbox" name="is_enabled" value="1" <?= !empty($settings['is_enabled']) ? 'checked' : '' ?>>
                <span><strong>Enable Announcement Ticker on Website</strong><small>Turn off anytime to hide the bar without deleting alerts.</small></span>
            </label>

            <div class="form-group" style="margin:0;">
                <label for="badge_text">Extreme Left Label</label>
                <input class="form-control" id="badge_text" name="badge_text" maxlength="50" value="<?= htmlspecialchars((string) ($settings['badge_text'] ?? '')) ?>" placeholder="e.g. Announcements">
            </div>

            <div class="form-group" style="margin:0;">
                <label for="calling_number">Calling Number (Displayed on Extreme Left)</label>
                <input class="form-control" id="calling_number" name="calling_number" maxlength="40" value="<?= htmlspecialchars((string) ($settings['calling_number'] ?? '')) ?>" placeholder="e.g. +91 98765 43210">
                <small style="color:#64748b;display:block;margin-top:4px;">Leave empty to hide the call prompt cleanly.</small>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1.3fr;gap:10px;">
                <div class="form-group" style="margin:0;">
                    <label for="call_prefix">Call Prefix Text</label>
                    <input class="form-control" id="call_prefix" name="call_prefix" maxlength="30" value="<?= htmlspecialchars((string) ($settings['call_prefix'] ?? '')) ?>" placeholder="Call">
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="call_suffix">Call Suffix Text</label>
                    <input class="form-control" id="call_suffix" name="call_suffix" maxlength="60" value="<?= htmlspecialchars((string) ($settings['call_suffix'] ?? '')) ?>" placeholder="for details">
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1.2fr .8fr;gap:10px;">
                <div class="form-group" style="margin:0;">
                    <label for="gradient_theme">Purple Gradient Theme</label>
                    <select class="form-control" id="gradient_theme" name="gradient_theme">
                        <?php foreach ($themes as $tKey => $tInfo): ?>
                            <option value="<?= htmlspecialchars($tKey) ?>" <?= ($settings['gradient_theme'] ?? 'royal_purple') === $tKey ? 'selected' : '' ?>><?= htmlspecialchars($tInfo['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="scroll_speed">Speed (Seconds)</label>
                    <input class="form-control" type="number" id="scroll_speed" name="scroll_speed" min="10" max="90" value="<?= (int) ($settings['scroll_speed'] ?? 28) ?>">
                </div>
            </div>

            <label class="ticker-switch-row compact">
                <input type="checkbox" name="pause_on_hover" value="1" <?= !empty($settings['pause_on_hover']) ? 'checked' : '' ?>>
                <span>Pause scrolling smoothly on hover / focus</span>
            </label>

            <label class="ticker-switch-row compact">
                <input type="checkbox" name="show_without_alerts" value="1" <?= !empty($settings['show_without_alerts']) ? 'checked' : '' ?>>
                <span>Keep helpline bar visible even when all alerts expire</span>
            </label>

            <?php if ($canManageSettings): ?>
                <button class="btn btn-primary" type="submit"><i data-lucide="save"></i> Save Ticker Settings</button>
            <?php endif; ?>
        </form>
    </section>

    <section class="card">
        <div class="card-header" style="padding:18px 20px;border-bottom:1px solid #edf0f5;display:flex;align-items:center;justify-content:space-between;gap:12px;">
            <div>
                <h3 style="margin:0;font-size:15px;color:#17254d;">Scheduled &amp; Active Alerts (<?= count($announcements) ?>)</h3>
                <p style="margin:4px 0 0;font-size:11.5px;color:#64748b;">Entries scroll right-to-left in order. Alerts with a Visible Till Date expire automatically after that date.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:60px;">Order</th>
                        <th>Announcement / Alert</th>
                        <th>Badge</th>
                        <th>Visibility Dates</th>
                        <th>Live Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$announcements): ?>
                        <tr><td colspan="6" style="padding:36px;text-align:center;color:#64748b;">No announcements created yet. Click <strong>Add Announcement / Alert</strong> to publish your first message.</td></tr>
                    <?php else: foreach ($announcements as $ann):
                        $schedState = (string) ($ann['schedule_state'] ?? 'inactive');
                        [$stateText, $stateTone] = $stateLabels[$schedState] ?? ['Inactive', 'neutral'];
                        $visFrom = (string) ($ann['visible_from'] ?? '');
                        $visTill = (string) ($ann['visible_till'] ?? '');
                    ?>
                        <tr>
                            <td><strong>#<?= (int) ($ann['sort_order'] ?? 0) ?></strong></td>
                            <td>
                                <strong style="color:#0f172a;display:block;max-width:420px;"><?= htmlspecialchars((string) ($ann['title'] ?? '')) ?></strong>
                                <?php if (!empty($ann['link_url'])): ?>
                                    <small class="table-subtext">Link: <a href="<?= htmlspecialchars(url((string) $ann['link_url'])) ?>" target="_blank" rel="noopener"><?= htmlspecialchars((string) (($ann['link_label'] ?? '') ?: $ann['link_url'])) ?></a></small>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge"><?= htmlspecialchars((string) ($ann['display_badge'] ?? 'Announcement')) ?></span></td>
                            <td>
                                <small class="table-subtext">
                                    <?php if ($visFrom !== ''): ?>From: <b><?= htmlspecialchars(date('d M Y', strtotime($visFrom))) ?></b><br><?php endif; ?>
                                    <?php if ($visTill !== ''): ?>
                                        Till: <b><?= htmlspecialchars(date('d M Y', strtotime($visTill))) ?></b>
                                    <?php else: ?>
                                        Till: <b>No expiry (until turned off)</b>
                                    <?php endif; ?>
                                </small>
                            </td>
                            <td>
                                <span class="ticker-state-pill tone-<?= htmlspecialchars($stateTone) ?>"><?= htmlspecialchars($stateText) ?></span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <?php if ($canEdit): ?>
                                        <form method="post" action="<?= htmlspecialchars(url('/admin/announcements/' . (int) $ann['id'] . '/status')) ?>">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm" type="submit" title="<?= ($ann['status'] ?? '') === 'active' ? 'Pause' : 'Activate' ?>"><?= ($ann['status'] ?? '') === 'active' ? 'Pause' : 'Activate' ?></button>
                                        </form>
                                        <a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/announcements/edit/' . (int) $ann['id'])) ?>">Edit</a>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="post" action="<?= htmlspecialchars(url('/admin/announcements/delete/' . (int) $ann['id'])) ?>" onsubmit="return confirm('Delete this announcement?')">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
