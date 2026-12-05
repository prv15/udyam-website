<?php
$isEdit = ($mode ?? 'create') === 'edit';
$action = $isEdit ? '/admin/announcements/update/' . (int) $record['id'] : '/admin/announcements/store';
$types = $types ?? [];
?>
<div class="page-header">
    <div>
        <span class="staff-eyebrow">Website · Announcements &amp; Alerts</span>
        <h2><?= htmlspecialchars($title) ?></h2>
        <p>Configure message text, pill badge, optional action link, and optional Visible Till Date.</p>
    </div>
    <a class="btn btn-secondary" href="<?= htmlspecialchars(url('/admin/announcements')) ?>"><i data-lucide="arrow-left"></i> Back to Announcements</a>
</div>

<form method="post" action="<?= htmlspecialchars(url($action)) ?>" class="card" style="max-width:780px;">
    <?= csrf_field() ?>
    <div class="card-body" style="padding:24px;display:grid;gap:16px;">
        <div class="form-group" style="margin:0;">
            <label for="title">Announcement / Alert Message *</label>
            <textarea class="form-control" id="title" name="title" rows="3" required maxlength="500" placeholder="e.g. Applications for MSME Cluster Development Scheme 2026–27 are now open."><?= htmlspecialchars((string) ($record['title'] ?? '')) ?></textarea>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
            <div class="form-group" style="margin:0;">
                <label for="alert_type">Message Type *</label>
                <select class="form-control" id="alert_type" name="alert_type">
                    <?php foreach ($types as $tKey => $tLabel): ?>
                        <option value="<?= htmlspecialchars($tKey) ?>" <?= ($record['alert_type'] ?? 'announcement') === $tKey ? 'selected' : '' ?>><?= htmlspecialchars($tLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label for="badge_label">Custom Badge Label <small style="color:#64748b;">(Optional)</small></label>
                <input class="form-control" id="badge_label" name="badge_label" maxlength="40" value="<?= htmlspecialchars((string) ($record['badge_label'] ?? '')) ?>" placeholder="Overrides default badge pill if entered">
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
            <div class="form-group" style="margin:0;">
                <label for="visible_from">Visible From Date <small style="color:#64748b;">(Optional)</small></label>
                <input class="form-control" type="date" id="visible_from" name="visible_from" value="<?= htmlspecialchars((string) ($record['visible_from'] ?? '')) ?>">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="visible_till">Visible Till Date <small style="color:#64748b;">(Optional — Not Mandatory)</small></label>
                <input class="form-control" type="date" id="visible_till" name="visible_till" value="<?= htmlspecialchars((string) ($record['visible_till'] ?? '')) ?>">
                <small style="color:#64748b;display:block;margin-top:4px;">If entered, this alert is shown up to and including that date only. Leave blank for no expiry.</small>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1.2fr .8fr;gap:14px;">
            <div class="form-group" style="margin:0;">
                <label for="link_url">Click Action URL <small style="color:#64748b;">(Optional)</small></label>
                <input class="form-control" id="link_url" name="link_url" maxlength="500" value="<?= htmlspecialchars((string) ($record['link_url'] ?? '')) ?>" placeholder="e.g. /subscription-plans or https://...">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="link_label">Link Button Text <small style="color:#64748b;">(Optional)</small></label>
                <input class="form-control" id="link_label" name="link_label" maxlength="50" value="<?= htmlspecialchars((string) ($record['link_label'] ?? '')) ?>" placeholder="e.g. View Details">
            </div>
        </div>

        <label style="display:flex;align-items:center;gap:8px;font-size:12px;color:#334155;cursor:pointer;margin:0;">
            <input type="checkbox" name="open_new_tab" value="1" <?= !empty($record['open_new_tab']) ? 'checked' : '' ?>>
            <span>Open link in new browser tab</span>
        </label>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
            <div class="form-group" style="margin:0;">
                <label for="status">Status</label>
                <select class="form-control" id="status" name="status">
                    <option value="active" <?= ($record['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= ($record['status'] ?? 'active') === 'inactive' ? 'selected' : '' ?>>Inactive (Paused)</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label for="sort_order">Display Order</label>
                <input class="form-control" type="number" min="0" id="sort_order" name="sort_order" value="<?= (int) ($record['sort_order'] ?? 0) ?>">
            </div>
        </div>

        <div style="display:flex;gap:10px;padding-top:6px;">
            <button class="btn btn-primary" type="submit"><i data-lucide="save"></i> <?= $isEdit ? 'Update Announcement' : 'Publish Announcement' ?></button>
            <a class="btn btn-secondary" href="<?= htmlspecialchars(url('/admin/announcements')) ?>">Cancel</a>
        </div>
    </div>
</form>
