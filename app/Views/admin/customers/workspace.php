<?php
$record = $workspace['record'];
$partner = $workspace['customer'];
$perms = $perms ?? [
    'view_turnover' => true, 'manage_turnover' => true,
    'view_mou' => true, 'manage_mou' => true, 'view_mou_reasons' => true, 'manage_mou_reasons' => true,
    'view_rating' => true, 'manage_rating' => true, 'view_rating_history' => true,
    'view_folders' => true, 'create_folder' => true, 'rename_folder' => true,
    'move_documents' => true, 'archive_folder' => true,
    'upload_documents' => true, 'edit_documents' => true, 'delete_documents' => true, 'download_documents' => true,
];

$tabs = [
    'overview' => ['layout-dashboard', 'Overview'],
];
if ($perms['view_turnover'] || $perms['manage_turnover']) {
    $tabs['turnover'] = ['trending-up', 'Turnover'];
}
if ($perms['view_folders'] || $perms['upload_documents']) {
    $tabs['documents'] = ['folder-open', 'Documents'];
}
if ($perms['view_mou'] || $perms['manage_mou']) {
    $tabs['mou'] = ['file-signature', 'MOU'];
}
if ($perms['view_rating'] || $perms['manage_rating']) {
    $tabs['rating'] = ['star', 'Rating & Review'];
}
$tabs += [
    'applications' => ['clipboard-list', 'Applications'],
    'subscriptions' => ['badge-indian-rupee', 'Subscriptions'],
    'billing' => ['receipt-indian-rupee', 'Billing'],
    'payments' => ['credit-card', 'Payments'],
    'notifications' => ['bell', 'Notifications'],
    'activity' => ['history', 'Activity'],
];

$partnerName = trim((string) ($partner['first_name'] ?? $record['title']) . ' ' . (string) ($partner['last_name'] ?? ''));
$company = (string) ($partner['company_name'] ?? $record['company'] ?? 'Individual partner');
$companyTypeLabel = \App\Config\PartnerOptions::companyTypeLabel(
    (string) (($record['company_type'] ?? '') !== '' ? $record['company_type'] : ($partner['business_type'] ?? '')),
    (string) ($record['company_type_other'] ?? '')
);
$regYear = \App\Config\PartnerOptions::normalizeRegistrationYear(
    $partner['organization_registration_year'] ?? ($record['organization_registration_year'] ?? null)
);

$mouStatus = \App\Config\PartnerOptions::normalizeMouStatus((string) ($partner['mou_status'] ?? ($record['mou_status'] ?? 'not_signed')));
$mouPillLabel = \App\Config\PartnerOptions::mouPillLabel($mouStatus);
$mouPendingWith = \App\Config\PartnerOptions::normalizePendingWith((string) ($partner['mou_pending_with'] ?? ($record['mou_pending_with'] ?? '')));
$mouPendingWithLabel = \App\Config\PartnerOptions::mouPendingWithLabel($mouPendingWith);
$mouPendingReason = (string) ($partner['mou_pending_reason'] ?? '');
$mouSignedDate = (string) ($partner['mou_signed_date'] ?? '');
$mouLastFollowup = (string) ($partner['mou_last_followup_date'] ?? '');
$mouNextFollowup = (string) ($partner['mou_next_followup_date'] ?? '');
$mouRemarks = (string) ($partner['mou_remarks'] ?? '');
$mouDocument = $workspace['mouDocument'] ?? null;

$turnoverSummary = $workspace['turnoverSummary'] ?? [
    'current_fy' => \App\Services\FinancialYearService::current(),
    'current_amount' => null,
    'previous_fy' => \App\Services\FinancialYearService::previous(),
    'previous_amount' => null,
    'history' => [],
];
$turnoverLogs = $workspace['turnoverLogs'] ?? [];
$mouLogs = $workspace['mouLogs'] ?? [];
$reviews = $workspace['reviews'] ?? [];
$latestReview = $reviews[0] ?? null;
$ratingValue = isset($partner['udyam_rating']) && $partner['udyam_rating'] !== null
    ? (float) $partner['udyam_rating']
    : ($latestReview ? (float) $latestReview['overall_rating'] : null);

$dashboard = $workspace['dashboard'] ?? [];
$applications = $workspace['applications'] ?? [];
$documents = $workspace['documents'] ?? [];
$filteredDocuments = $workspace['filteredDocuments'] ?? $documents;
$folders = $workspace['folders'] ?? [];
$archivedFolders = $workspace['archivedFolders'] ?? [];
$selectedFolderId = (int) ($selectedFolderId ?? 0);
$docSearch = (string) ($docSearch ?? '');
$selectedFolder = null;
foreach ($folders as $folderItem) {
    if ((int) ($folderItem['id'] ?? 0) === $selectedFolderId) {
        $selectedFolder = $folderItem;
        break;
    }
}

$subscriptions = $workspace['subscriptions'] ?? [];
$invoices = $workspace['invoices'] ?? [];
$payments = $workspace['payments'] ?? [];
$plans = $workspace['plans'] ?? [];
$notifications = $workspace['notifications'] ?? [];
$activity = $workspace['activity'] ?? [];
$activeSubscription = null;
foreach ($subscriptions as $subscription) {
    if (($subscription['status'] ?? '') === 'active') {
        $activeSubscription = $subscription;
        break;
    }
}
$badge = static fn (string $value): string => htmlspecialchars(ucwords(str_replace('_', ' ', $value)));
$formatBytes = static function (mixed $bytes): string {
    $b = (float) ($bytes ?? 0);
    if ($b <= 0) {
        return '—';
    }
    if ($b >= 1048576) {
        return number_format($b / 1048576, 2) . ' MB';
    }
    return number_format(max(1, $b / 1024), 2) . ' KB';
};
$renderStars = static function (?float $rating): string {
    if ($rating === null) {
        return '<span class="rating-unrated">Not rated</span>';
    }
    $filled = (int) round($rating);
    $stars = '';
    for ($i = 1; $i <= 5; $i++) {
        $stars .= '<span class="star-glyph ' . ($i <= $filled ? 'is-filled' : 'is-empty') . '">★</span>';
    }
    return '<span class="star-strip" title="' . number_format($rating, 1) . ' / 5">' . $stars . ' <b>' . number_format($rating, 1) . '</b></span>';
};
?>

<div class="partner-workspace">
    <div class="partner-workspace-header">
        <a class="workspace-back" href="<?= htmlspecialchars(url('/admin/customers')) ?>"><i data-lucide="arrow-left"></i> Partners</a>
        <div class="workspace-actions">
            <?php if ($partner): ?>
                <a class="btn btn-primary" href="?tab=billing#new-invoice"><i data-lucide="file-plus-2"></i> Create invoice</a>
                <?php if ($perms['upload_documents']): ?>
                    <a class="btn" href="?tab=documents&open_upload=1#documents-explorer"><i data-lucide="upload"></i> Upload document</a>
                <?php endif; ?>
            <?php endif; ?>
            <a class="btn" href="<?= htmlspecialchars(url('/admin/customers/edit/' . $record['id'])) ?>"><i data-lucide="pencil"></i> Edit partner</a>
        </div>
    </div>

    <section class="partner-profile-hero">
        <div class="partner-avatar-large"><?= htmlspecialchars(strtoupper(mb_substr($company !== 'Individual partner' ? $company : ($partnerName ?: (string) $record['title']), 0, 1))) ?></div>
        <div class="partner-profile-copy">
            <span>Partner account · #<?= (int) $record['id'] ?></span>
            <h2><?= htmlspecialchars($company !== 'Individual partner' ? $company : ($partnerName ?: (string) $record['title'])) ?></h2>
            <p><?= htmlspecialchars($partnerName ?: (string) $record['title']) ?> · <?= htmlspecialchars((string) ($partner['email'] ?? $record['email'] ?? 'Email not added')) ?></p>
            <div class="partner-profile-tags">
                <b class="tag <?= $partner ? 'success' : 'neutral' ?>"><i data-lucide="<?= $partner ? 'circle-check' : 'link-2-off' ?>"></i><?= $partner ? 'Portal linked' : 'Portal not linked' ?></b>
                <?php if ($companyTypeLabel !== ''): ?><b class="tag neutral"><i data-lucide="building-2"></i><?= htmlspecialchars($companyTypeLabel) ?></b><?php endif; ?>
                <?php if ($regYear !== null): ?><b class="tag neutral"><i data-lucide="calendar-range"></i>Est. <?= (int) $regYear ?></b><?php endif; ?>
                <b class="mou-pill mou-<?= htmlspecialchars($mouStatus) ?>"><?= htmlspecialchars($mouPillLabel) ?></b>
                <?php if ($perms['view_rating'] && $ratingValue !== null): ?><b class="tag rating-tag"><i data-lucide="star"></i><?= number_format($ratingValue, 1) ?> / 5</b><?php endif; ?>
                <?php if ($activeSubscription): ?><b class="tag purple"><i data-lucide="sparkles"></i><?= htmlspecialchars($activeSubscription['plan_name']) ?></b><?php endif; ?>
            </div>
        </div>
        <?php if ($partner): ?>
            <div class="partner-hero-contact">
                <span>Contact</span>
                <strong><?= htmlspecialchars((string) ($partner['mobile'] ?: 'Mobile not added')) ?></strong>
                <small><?= htmlspecialchars((string) ($partner['preferred_communication'] ?: 'email')) ?> preferred</small>
            </div>
        <?php endif; ?>
    </section>

    <?php if (!$partner): ?>
        <section class="partner-link-notice"><i data-lucide="circle-alert"></i><div><strong>This partner does not have a portal account yet.</strong><p>Add a valid email address on the partner record to activate portal documents, turnover history and MOU tracking.</p></div><a class="btn btn-primary" href="<?= htmlspecialchars(url('/admin/customers/edit/' . $record['id'])) ?>">Edit partner <i data-lucide="arrow-up-right"></i></a></section>
    <?php else: ?>
        <nav class="customer-workspace-tabs" aria-label="Partner workspace sections">
            <?php foreach ($tabs as $key => [$icon, $label]): ?>
                <a class="<?= $tab === $key ? 'active' : '' ?>" href="?tab=<?= htmlspecialchars($key) ?>">
                    <i data-lucide="<?= $icon ?>"></i><?= htmlspecialchars($label) ?>
                    <?php if ($key === 'documents'): ?><span class="tab-count"><?= count($documents) ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if ($tab === 'overview'): ?>
            <section class="workspace-summary-cards">
                <article>
                    <span><i data-lucide="calendar-check-2"></i> Organization Registration Year</span>
                    <strong><?= $regYear !== null ? (int) $regYear : 'Not set' ?></strong>
                    <a href="<?= htmlspecialchars(url('/admin/customers/edit/' . $record['id'])) ?>">Update registration year <i data-lucide="arrow-up-right"></i></a>
                </article>
                <?php if ($perms['view_turnover'] || $perms['manage_turnover']): ?>
                    <article>
                        <span><i data-lucide="indian-rupee"></i> Previous FY Turnover (<?= htmlspecialchars((string) $turnoverSummary['previous_fy']) ?>)</span>
                        <strong><?= $turnoverSummary['previous_amount'] !== null ? htmlspecialchars(\App\Services\FinancialYearService::formatInr($turnoverSummary['previous_amount'])) : 'Not recorded' ?></strong>
                        <a href="?tab=turnover">View turnover history <i data-lucide="arrow-up-right"></i></a>
                    </article>
                    <article>
                        <span><i data-lucide="trending-up"></i> Current FY Turnover (<?= htmlspecialchars((string) $turnoverSummary['current_fy']) ?>)</span>
                        <strong><?= $turnoverSummary['current_amount'] !== null ? htmlspecialchars(\App\Services\FinancialYearService::formatInr($turnoverSummary['current_amount'])) : 'Awaiting update' ?></strong>
                        <a href="?tab=turnover">Manage FY turnover <i data-lucide="arrow-up-right"></i></a>
                    </article>
                <?php endif; ?>
                <?php if ($perms['view_mou'] || $perms['manage_mou']): ?>
                    <article>
                        <span><i data-lucide="file-signature"></i> MOU Status</span>
                        <div>
                            <b class="mou-pill mou-<?= htmlspecialchars($mouStatus) ?>"><?= htmlspecialchars($mouPillLabel) ?></b>
                            <?php if ($mouStatus === 'signed' && $mouSignedDate !== ''): ?>
                                <small class="summary-sub">Signed: <?= htmlspecialchars(date('d M Y', strtotime($mouSignedDate))) ?></small>
                            <?php elseif ($mouStatus === 'pending'): ?>
                                <?php if ($mouPendingWithLabel !== ''): ?><small class="summary-sub">Pending with: <?= htmlspecialchars($mouPendingWithLabel) ?></small><?php endif; ?>
                                <?php if ($perms['view_mou_reasons'] && $mouPendingReason !== ''): ?><small class="summary-sub" title="<?= htmlspecialchars($mouPendingReason) ?>"><?= htmlspecialchars(mb_strimwidth($mouPendingReason, 0, 56, '…')) ?></small><?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <a href="?tab=mou">Open MOU tracking <i data-lucide="arrow-up-right"></i></a>
                    </article>
                <?php endif; ?>
                <?php if ($perms['view_rating'] || $perms['manage_rating']): ?>
                    <article class="internal-summary-card">
                        <span><i data-lucide="lock"></i> Udyam Internal Rating</span>
                        <div class="summary-rating-box"><?= $renderStars($ratingValue) ?></div>
                        <?php if ($latestReview && !empty($latestReview['review_reason'])): ?>
                            <small class="summary-sub" title="<?= htmlspecialchars((string) $latestReview['review_reason']) ?>"><?= htmlspecialchars(mb_strimwidth((string) $latestReview['review_reason'], 0, 56, '…')) ?></small>
                        <?php endif; ?>
                        <a href="?tab=rating">Manage internal rating <i data-lucide="arrow-up-right"></i></a>
                    </article>
                <?php endif; ?>
                <article>
                    <span><i data-lucide="folder-check"></i> Total Documents</span>
                    <strong><?= count($documents) ?></strong>
                    <a href="?tab=documents">Open document folders <i data-lucide="arrow-up-right"></i></a>
                </article>
                <article>
                    <span><i data-lucide="badge-indian-rupee"></i> Active Membership</span>
                    <strong><?= htmlspecialchars($activeSubscription['plan_name'] ?? 'No active plan') ?></strong>
                    <a href="?tab=subscriptions">Manage subscription <i data-lucide="arrow-up-right"></i></a>
                </article>
                <article>
                    <span><i data-lucide="wallet-cards"></i> Outstanding</span>
                    <strong>₹<?= number_format((float) ($dashboard['outstanding'] ?? 0), 0) ?></strong>
                    <a href="?tab=billing">Open billing <i data-lucide="arrow-up-right"></i></a>
                </article>
            </section>

            <div class="workspace-overview-grid">
                <section class="workspace-panel">
                    <div class="workspace-panel-heading"><div><span>Partner details</span><h3>Company &amp; contact information</h3></div><a href="<?= htmlspecialchars(url('/admin/customers/edit/' . $record['id'])) ?>">Edit</a></div>
                    <dl class="partner-details">
                        <div><dt>Company</dt><dd><?= htmlspecialchars($company) ?></dd></div>
                        <div><dt>Company type</dt><dd><?= htmlspecialchars($companyTypeLabel ?: 'Not added') ?></dd></div>
                        <div><dt>Organization Registration Year</dt><dd><?= $regYear !== null ? (int) $regYear : 'Not added' ?></dd></div>
                        <div><dt>Contact person</dt><dd><?= htmlspecialchars((string) ($partner['contact_person'] ?: $partnerName)) ?></dd></div>
                        <div><dt>Email</dt><dd><?= htmlspecialchars((string) $partner['email']) ?></dd></div>
                        <div><dt>Mobile</dt><dd><?= htmlspecialchars((string) ($partner['mobile'] ?: 'Not added')) ?></dd></div>
                        <div><dt>GST</dt><dd><?= htmlspecialchars((string) ($partner['gst_number'] ?: 'Not added')) ?></dd></div>
                        <div><dt>Location</dt><dd><?= htmlspecialchars(trim((string) ($partner['city'] ?? '') . ', ' . (string) ($partner['state'] ?? ''), ', ') ?: 'Not added') ?></dd></div>
                    </dl>
                </section>
                <section class="workspace-panel">
                    <div class="workspace-panel-heading"><div><span>Recent activity</span><h3>Latest partner updates</h3></div><a href="?tab=activity">View all</a></div>
                    <div class="workspace-timeline"><?php if (!$activity): ?><div class="workspace-empty"><i data-lucide="history"></i>No activity yet.</div><?php else: foreach (array_slice($activity, 0, 5) as $item): ?><div><i></i><span><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) $item['action']))) ?></strong><small><?= htmlspecialchars((string) ($item['description'] ?? '')) ?> · <?= htmlspecialchars(date('d M Y', strtotime((string) $item['created_at']))) ?></small></span></div><?php endforeach; endif; ?></div>
                </section>
            </div>

        <?php elseif ($tab === 'turnover'): ?>
            <section class="turnover-summary-banner">
                <div class="turnover-card-box">
                    <span>Current Financial Year</span>
                    <small><?= htmlspecialchars((string) $turnoverSummary['current_fy']) ?></small>
                    <strong><?= $turnoverSummary['current_amount'] !== null ? htmlspecialchars(\App\Services\FinancialYearService::formatInr($turnoverSummary['current_amount'])) : 'No submission yet' ?></strong>
                </div>
                <div class="turnover-card-box">
                    <span>Previous Financial Year</span>
                    <small><?= htmlspecialchars((string) $turnoverSummary['previous_fy']) ?></small>
                    <strong><?= $turnoverSummary['previous_amount'] !== null ? htmlspecialchars(\App\Services\FinancialYearService::formatInr($turnoverSummary['previous_amount'])) : 'Not recorded' ?></strong>
                </div>
            </section>

            <div class="workspace-action-grid">
                <?php if ($perms['manage_turnover']): ?>
                    <section class="workspace-panel">
                        <div class="workspace-panel-heading"><div><span>Annual turnover</span><h3>Record / update FY turnover</h3><p>Save annual turnover per Indian Financial Year (1 April – 31 March) without overwriting other financial years.</p></div></div>
                        <form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/turnover')) ?>" class="workspace-form">
                            <?= csrf_field() ?>
                            <label>
                                <span>Financial Year (1 Apr – 31 Mar)</span>
                                <select class="form-control" name="financial_year" required>
                                    <?php foreach (\App\Services\FinancialYearService::recentYears(12) as $fyOption): ?>
                                        <option value="<?= htmlspecialchars($fyOption) ?>" <?= $fyOption === $turnoverSummary['previous_fy'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($fyOption) ?><?= $fyOption === $turnoverSummary['current_fy'] ? ' (Current FY)' : ($fyOption === $turnoverSummary['previous_fy'] ? ' (Previous FY)' : '') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                <span>Annual Turnover Amount (INR)</span>
                                <div class="inr-input-wrap">
                                    <span>₹</span>
                                    <input class="form-control" type="text" inputmode="decimal" name="amount" required placeholder="e.g. 45,00,000">
                                </div>
                            </label>
                            <label>
                                <span>Notes <em>Optional</em></span>
                                <input class="form-control" type="text" name="notes" maxlength="400" placeholder="Audited figure / source confirmation">
                            </label>
                            <button class="btn btn-primary" type="submit"><i data-lucide="save"></i> Save Turnover</button>
                        </form>
                    </section>
                <?php endif; ?>

                <section class="workspace-panel">
                    <div class="workspace-panel-heading"><div><span>Year-wise ledger</span><h3>Turnover history</h3></div></div>
                    <div class="table-responsive">
                        <table class="table workspace-table">
                            <thead><tr><th>Financial Year</th><th style="text-align:right">Annual Turnover</th><th>Updated By</th><th>Updated Date</th></tr></thead>
                            <tbody>
                                <?php if (empty($turnoverSummary['history'])): ?>
                                    <tr><td colspan="4" class="workspace-empty-cell">No financial year turnover records saved yet.</td></tr>
                                <?php else: foreach ($turnoverSummary['history'] as $tRow): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) $tRow['financial_year']) ?></strong><?php if (!empty($tRow['notes'])): ?><small><?= htmlspecialchars((string) $tRow['notes']) ?></small><?php endif; ?></td>
                                        <td style="text-align:right;font-weight:700;color:#17264a;"><?= htmlspecialchars(\App\Services\FinancialYearService::formatInr($tRow['amount'])) ?></td>
                                        <td><?= htmlspecialchars((string) ($tRow['updated_by_name'] ?: 'System')) ?></td>
                                        <td><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $tRow['updated_at']))) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($turnoverLogs): ?>
                        <div class="workspace-panel-heading" style="margin-top:24px;"><div><span>Audit log</span><h3>Update history</h3></div></div>
                        <div class="table-responsive">
                            <table class="table workspace-table">
                                <thead><tr><th>FY</th><th>Previous</th><th>New Amount</th><th>Source</th><th>Updated By</th><th>Date</th></tr></thead>
                                <tbody>
                                    <?php foreach ($turnoverLogs as $log): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars((string) $log['financial_year']) ?></strong></td>
                                            <td><?= $log['previous_amount'] !== null ? htmlspecialchars(\App\Services\FinancialYearService::formatInr($log['previous_amount'])) : '—' ?></td>
                                            <td><strong><?= htmlspecialchars(\App\Services\FinancialYearService::formatInr($log['new_amount'])) ?></strong></td>
                                            <td><span class="tag neutral"><?= htmlspecialchars(ucfirst((string) $log['source'])) ?></span></td>
                                            <td><?= htmlspecialchars((string) ($log['updated_by_name'] ?: 'System')) ?></td>
                                            <td><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $log['created_at']))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

        <?php elseif ($tab === 'documents'): ?>
            <section class="win-docs-shell" id="documents-explorer">
                <div class="win-docs-header">
                    <h2>Documents (<?= count($documents) ?>)</h2>
                    <div class="win-docs-toolbar">
                        <form method="get" action="" class="win-docs-search">
                            <input type="hidden" name="tab" value="documents">
                            <?php if ($selectedFolderId > 0): ?><input type="hidden" name="folder" value="<?= (int) $selectedFolderId ?>"><?php endif; ?>
                            <i data-lucide="search"></i>
                            <input type="search" name="doc_q" value="<?= htmlspecialchars($docSearch) ?>" placeholder="Search documents...">
                            <?php if ($docSearch !== ''): ?><a class="win-search-clear" href="?tab=documents<?= $selectedFolderId > 0 ? '&folder=' . $selectedFolderId : '' ?>" title="Clear search">&times;</a><?php endif; ?>
                        </form>
                        <?php if ($perms['create_folder']): ?>
                            <button type="button" class="btn win-btn-outline" data-open-modal="modal-new-folder"><i data-lucide="folder-plus"></i> New Folder</button>
                        <?php endif; ?>
                        <?php if ($perms['upload_documents']): ?>
                            <button type="button" class="btn win-btn-upload" data-open-modal="modal-upload-doc"><i data-lucide="plus"></i> Upload Document</button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="win-docs-layout">
                    <aside class="win-docs-sidebar">
                        <a class="win-folder-item <?= $selectedFolderId === 0 ? 'is-active' : '' ?>" href="?tab=documents<?= $docSearch !== '' ? '&doc_q=' . urlencode($docSearch) : '' ?>">
                            <span class="win-folder-name"><i data-lucide="library"></i> All documents</span>
                            <span class="win-folder-count"><?= count($documents) ?></span>
                        </a>
                        <?php foreach ($folders as $folderItem): $fid = (int) $folderItem['id']; ?>
                            <div class="win-folder-row <?= $selectedFolderId === $fid ? 'is-active' : '' ?>">
                                <a class="win-folder-link" href="?tab=documents&folder=<?= $fid ?><?= $docSearch !== '' ? '&doc_q=' . urlencode($docSearch) : '' ?>">
                                    <span class="win-folder-name">
                                        <i data-lucide="folder"></i>
                                        <span><?= htmlspecialchars((string) $folderItem['name']) ?></span>
                                        <?php if (($folderItem['visibility'] ?? 'shared') === 'private'): ?>
                                            <span class="win-mini-lock" title="Internal / Private folder"><i data-lucide="lock"></i></span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="win-folder-count"><?= (int) ($folderItem['document_count'] ?? 0) ?></span>
                                </a>
                                <?php if ($perms['rename_folder'] || $perms['archive_folder']): ?>
                                    <div class="win-folder-controls">
                                        <?php if ($perms['rename_folder']): ?>
                                            <button type="button" title="Rename folder" data-rename-folder data-folder-id="<?= $fid ?>" data-folder-name="<?= htmlspecialchars((string) $folderItem['name']) ?>"><i data-lucide="pencil"></i></button>
                                        <?php endif; ?>
                                        <?php if ($perms['archive_folder'] && (int) ($folderItem['is_default'] ?? 0) === 0): ?>
                                            <form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/folders/' . $fid . '/archive')) ?>" onsubmit="return confirm('Archive folder <?= htmlspecialchars((string) $folderItem['name']) ?>?');">
                                                <?= csrf_field() ?><input type="hidden" name="archived" value="1">
                                                <button type="submit" title="Archive folder"><i data-lucide="archive"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <?php if ($archivedFolders && $perms['archive_folder']): ?>
                            <details class="win-archived-toggle">
                                <summary><i data-lucide="archive"></i> Archived Folders (<?= count($archivedFolders) ?>)</summary>
                                <div class="win-archived-list">
                                    <?php foreach ($archivedFolders as $arch): ?>
                                        <div class="win-archived-row">
                                            <span><?= htmlspecialchars((string) $arch['name']) ?> (<?= (int) ($arch['document_count'] ?? 0) ?>)</span>
                                            <form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/folders/' . (int) $arch['id'] . '/archive')) ?>">
                                                <?= csrf_field() ?><input type="hidden" name="archived" value="0">
                                                <button type="submit" class="btn-link">Restore</button>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        <?php endif; ?>
                        <?php if (!$folders): ?>
                            <div style="margin-top:8px;padding:8px 10px;border-radius:9px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:11px;line-height:1.45;">
                                Folders not active yet. <a href="<?= htmlspecialchars(url('/admin/system/migrations')) ?>" style="color:#92400e;font-weight:700;text-decoration:underline;">Run Partner Update</a>
                            </div>
                        <?php endif; ?>
                    </aside>

                    <div class="win-docs-content">
                        <?php if ($selectedFolder): ?>
                            <div class="win-folder-breadcrumb">
                                <span><i data-lucide="folder-open"></i> <strong><?= htmlspecialchars((string) $selectedFolder['name']) ?></strong> · <?= count($filteredDocuments) ?> file<?= count($filteredDocuments) === 1 ? '' : 's' ?><?php if (!empty($selectedFolder['last_document_at'])): ?> · Last updated <?= htmlspecialchars(date('d M Y', strtotime((string) $selectedFolder['last_document_at']))) ?><?php endif; ?></span>
                                <a href="?tab=documents">Show all documents</a>
                            </div>
                        <?php endif; ?>

                        <?php if (!$filteredDocuments): ?>
                            <div class="win-docs-empty">
                                <i data-lucide="folder-open"></i>
                                <strong>No documents found<?= $selectedFolder ? ' in ' . htmlspecialchars((string) $selectedFolder['name']) : '' ?></strong>
                                <p>Upload a document directly into this folder or switch folders on the left.</p>
                            </div>
                        <?php else: ?>
                            <div class="win-docs-grid">
                                <?php foreach ($filteredDocuments as $doc):
                                    $docFolderLabel = (string) (($doc['folder_name'] ?? '') ?: ucfirst((string) ($doc['category'] ?? 'Other')));
                                    $isPrivate = ($doc['visibility'] ?? 'shared') === 'private';
                                    $uploadedDisplay = !empty($doc['created_at']) ? date('d M Y', strtotime((string) $doc['created_at'])) : 'N/A';
                                    $expiresDisplay = !empty($doc['expires_at']) ? date('d M Y', strtotime((string) $doc['expires_at'])) : '';
                                ?>
                                    <article class="win-doc-card">
                                        <div class="win-doc-top">
                                            <span class="win-doc-icon"><i data-lucide="file-text"></i></span>
                                            <strong class="win-doc-title" title="<?= htmlspecialchars((string) $doc['title']) ?>"><?= htmlspecialchars((string) $doc['title']) ?></strong>
                                            <div class="win-doc-actions">
                                                <a href="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/documents/' . $doc['id'] . '/view')) ?>" target="_blank" rel="noopener" title="View document"><i data-lucide="eye"></i></a>
                                                <?php if ($perms['download_documents']): ?>
                                                    <a href="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/documents/' . $doc['id'] . '/download')) ?>" title="Download document"><i data-lucide="download"></i></a>
                                                <?php endif; ?>
                                                <?php if ($perms['edit_documents'] || $perms['move_documents']): ?>
                                                    <button type="button" title="Edit / Move folder"
                                                        data-edit-doc
                                                        data-doc-id="<?= (int) $doc['id'] ?>"
                                                        data-doc-title="<?= htmlspecialchars((string) $doc['title']) ?>"
                                                        data-doc-folder="<?= (int) ($doc['folder_id'] ?? 0) ?>"
                                                        data-doc-status="<?= htmlspecialchars((string) ($doc['status'] ?? 'uploaded')) ?>"
                                                        data-doc-visibility="<?= htmlspecialchars((string) ($doc['visibility'] ?? 'shared')) ?>"
                                                        data-doc-expires="<?= htmlspecialchars((string) ($doc['expires_at'] ?? '')) ?>"><i data-lucide="pencil"></i></button>
                                                <?php endif; ?>
                                                <?php if ($perms['delete_documents']): ?>
                                                    <form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/documents/' . $doc['id'] . '/delete')) ?>" onsubmit="return confirm('Delete document <?= htmlspecialchars((string) $doc['title']) ?>?');">
                                                        <?= csrf_field() ?>
                                                        <button type="submit" class="is-danger" title="Delete document"><i data-lucide="trash-2"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="win-doc-meta">
                                            <span class="win-doc-pill"><?= htmlspecialchars($docFolderLabel) ?></span>
                                            <?php if ($isPrivate): ?><span class="win-doc-private"><i data-lucide="lock"></i> Private</span><?php endif; ?>
                                            <span class="win-doc-size"><?= htmlspecialchars($formatBytes($doc['file_size'] ?? 0)) ?></span>
                                        </div>

                                        <div class="win-doc-footer">
                                            <span><i data-lucide="calendar"></i> Uploaded: <?= htmlspecialchars($uploadedDisplay) ?></span>
                                            <?php if ($expiresDisplay !== ''): ?>
                                                <span><i data-lucide="calendar"></i> Expires: <?= htmlspecialchars($expiresDisplay) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <?php if ($perms['upload_documents']): ?>
                <dialog class="win-modal" id="modal-upload-doc">
                    <div class="win-modal-head"><h3>Upload Document</h3><button type="button" data-close-modal>&times;</button></div>
                    <form method="post" enctype="multipart/form-data" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/documents/upload')) ?>" class="workspace-form">
                        <?= csrf_field() ?>
                        <label><span>Document Name *</span><input class="form-control" name="title" required maxlength="255" placeholder="e.g. Audited Balance Sheet FY 2025-26"></label>
                        <div class="form-row">
                            <label class="form-group col-6"><span>Folder *</span><select class="form-control" name="folder_id"><?php foreach ($folders as $fOpt): ?><option value="<?= (int) $fOpt['id'] ?>" <?= $selectedFolderId === (int) $fOpt['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $fOpt['name']) ?></option><?php endforeach; ?></select></label>
                            <label class="form-group col-6"><span>Visibility</span><select class="form-control" name="visibility"><option value="shared">Shared with Partner</option><option value="private">Private (Admin / Internal Only)</option></select></label>
                        </div>
                        <div class="form-row">
                            <label class="form-group col-6"><span>Status</span><select class="form-control" name="status"><?php foreach (['uploaded', 'verified', 'requested', 'rejected', 'replaced'] as $st): ?><option value="<?= $st ?>"><?= ucfirst($st) ?></option><?php endforeach; ?></select></label>
                            <label class="form-group col-6"><span>Expiry Date <em>Optional</em></span><input class="form-control" type="date" name="expires_at"></label>
                        </div>
                        <label><span>Description <em>Optional</em></span><textarea class="form-control" name="description" rows="2"></textarea></label>
                        <label><span>File (PDF, JPG, PNG, WEBP · max 10 MB) *</span><input class="form-control" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp" required></label>
                        <div class="win-modal-foot"><button type="button" class="btn" data-close-modal>Cancel</button><button type="submit" class="btn btn-primary">Upload Document</button></div>
                    </form>
                </dialog>
            <?php endif; ?>

            <?php if ($perms['create_folder']): ?>
                <dialog class="win-modal" id="modal-new-folder">
                    <div class="win-modal-head"><h3>Create Document Folder</h3><button type="button" data-close-modal>&times;</button></div>
                    <form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/folders/create')) ?>" class="workspace-form">
                        <?= csrf_field() ?>
                        <label><span>Folder Name *</span><input class="form-control" name="name" required minlength="2" maxlength="100" placeholder="e.g. Project Documents"></label>
                        <label><span>Folder Visibility</span><select class="form-control" name="visibility"><option value="shared">Shared with Partner Portal</option><option value="private">Internal Only (Hidden from Partner)</option></select></label>
                        <div class="win-modal-foot"><button type="button" class="btn" data-close-modal>Cancel</button><button type="submit" class="btn btn-primary">Create Folder</button></div>
                    </form>
                </dialog>
            <?php endif; ?>

            <?php if ($perms['rename_folder']): ?>
                <dialog class="win-modal" id="modal-rename-folder">
                    <div class="win-modal-head"><h3>Rename Folder</h3><button type="button" data-close-modal>&times;</button></div>
                    <form method="post" action="" id="form-rename-folder" class="workspace-form">
                        <?= csrf_field() ?>
                        <label><span>New Folder Name *</span><input class="form-control" name="name" id="rename-folder-input" required minlength="2" maxlength="100"></label>
                        <div class="win-modal-foot"><button type="button" class="btn" data-close-modal>Cancel</button><button type="submit" class="btn btn-primary">Save Name</button></div>
                    </form>
                </dialog>
            <?php endif; ?>

            <?php if ($perms['edit_documents'] || $perms['move_documents']): ?>
                <dialog class="win-modal" id="modal-edit-doc">
                    <div class="win-modal-head"><h3>Edit / Move Document</h3><button type="button" data-close-modal>&times;</button></div>
                    <form method="post" action="" id="form-edit-doc" class="workspace-form">
                        <?= csrf_field() ?>
                        <label><span>Document Title *</span><input class="form-control" name="title" id="edit-doc-title" required maxlength="255" <?= $perms['edit_documents'] ? '' : 'readonly' ?>></label>
                        <div class="form-row">
                            <label class="form-group col-6"><span>Folder</span><select class="form-control" name="folder_id" id="edit-doc-folder"><?php foreach ($folders as $fOpt): ?><option value="<?= (int) $fOpt['id'] ?>"><?= htmlspecialchars((string) $fOpt['name']) ?></option><?php endforeach; ?></select></label>
                            <label class="form-group col-6"><span>Visibility</span><select class="form-control" name="visibility" id="edit-doc-visibility"><option value="shared">Shared with Partner</option><option value="private">Private (Internal Only)</option></select></label>
                        </div>
                        <div class="form-row">
                            <label class="form-group col-6"><span>Status</span><select class="form-control" name="status" id="edit-doc-status"><?php foreach (['uploaded', 'verified', 'requested', 'rejected', 'replaced'] as $st): ?><option value="<?= $st ?>"><?= ucfirst($st) ?></option><?php endforeach; ?></select></label>
                            <label class="form-group col-6"><span>Expiry Date</span><input class="form-control" type="date" name="expires_at" id="edit-doc-expires"></label>
                        </div>
                        <div class="win-modal-foot"><button type="button" class="btn" data-close-modal>Cancel</button><button type="submit" class="btn btn-primary">Save Changes</button></div>
                    </form>
                </dialog>
            <?php endif; ?>

            <script>
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('[data-open-modal]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var modal = document.getElementById(btn.getAttribute('data-open-modal'));
                        if (modal && typeof modal.showModal === 'function') modal.showModal();
                    });
                });
                document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var modal = btn.closest('dialog');
                        if (modal) modal.close();
                    });
                });
                document.querySelectorAll('[data-rename-folder]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var modal = document.getElementById('modal-rename-folder');
                        var form = document.getElementById('form-rename-folder');
                        var input = document.getElementById('rename-folder-input');
                        if (!modal || !form || !input) return;
                        form.action = <?= json_encode(url('/admin/customers/workspace/' . $record['id'] . '/folders/')) ?> + btn.getAttribute('data-folder-id') + '/rename';
                        input.value = btn.getAttribute('data-folder-name') || '';
                        modal.showModal();
                    });
                });
                document.querySelectorAll('[data-edit-doc]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var modal = document.getElementById('modal-edit-doc');
                        var form = document.getElementById('form-edit-doc');
                        if (!modal || !form) return;
                        var docId = btn.getAttribute('data-doc-id');
                        var canEdit = <?= json_encode($perms['edit_documents']) ?>;
                        form.action = <?= json_encode(url('/admin/customers/workspace/' . $record['id'] . '/documents/')) ?> + docId + (canEdit ? '/update' : '/move');
                        document.getElementById('edit-doc-title').value = btn.getAttribute('data-doc-title') || '';
                        document.getElementById('edit-doc-folder').value = btn.getAttribute('data-doc-folder') || '';
                        document.getElementById('edit-doc-status').value = btn.getAttribute('data-doc-status') || 'uploaded';
                        document.getElementById('edit-doc-visibility').value = btn.getAttribute('data-doc-visibility') || 'shared';
                        document.getElementById('edit-doc-expires').value = btn.getAttribute('data-doc-expires') || '';
                        modal.showModal();
                    });
                });
                if (new URLSearchParams(window.location.search).get('open_upload') === '1') {
                    var uploadModal = document.getElementById('modal-upload-doc');
                    if (uploadModal && typeof uploadModal.showModal === 'function') uploadModal.showModal();
                }
            });
            </script>

        <?php elseif ($tab === 'mou'): ?>
            <div class="workspace-action-grid">
                <?php if ($perms['manage_mou']): ?>
                    <section class="workspace-panel">
                        <div class="workspace-panel-heading"><div><span>MOU workflow</span><h3>Update MOU status &amp; follow-up</h3><p>Manage MOU completion, pending accountability, follow-up dates and signed MOU document linking in the MOU folder.</p></div></div>
                        <form method="post" enctype="multipart/form-data" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/mou')) ?>" class="workspace-form">
                            <?= csrf_field() ?>
                            <div class="form-row">
                                <label class="form-group col-6">
                                    <span>MOU Status *</span>
                                    <select class="form-control" name="mou_status" data-mou-status-select>
                                        <?php foreach (\App\Config\PartnerOptions::MOU_STATUSES as $mKey => $mLabel): ?>
                                            <option value="<?= htmlspecialchars($mKey) ?>" <?= $mouStatus === $mKey ? 'selected' : '' ?>><?= htmlspecialchars($mLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="form-group col-6" data-mou-signed-wrap <?= $mouStatus === 'signed' ? '' : 'hidden' ?>>
                                    <span>Signed Date</span>
                                    <input class="form-control" type="date" name="mou_signed_date" value="<?= htmlspecialchars($mouSignedDate) ?>">
                                </label>
                            </div>

                            <div data-mou-pending-wrap <?= $mouStatus === 'pending' ? '' : 'hidden' ?>>
                                <div class="form-row">
                                    <label class="form-group col-6">
                                        <span>Pending With</span>
                                        <select class="form-control" name="mou_pending_with">
                                            <option value="">Select party</option>
                                            <?php foreach (\App\Config\PartnerOptions::MOU_PENDING_WITH as $pwKey => $pwLabel): ?>
                                                <option value="<?= htmlspecialchars($pwKey) ?>" <?= $mouPendingWith === $pwKey ? 'selected' : '' ?>><?= htmlspecialchars($pwLabel) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="form-group col-6">
                                        <span>Next Follow-up Date</span>
                                        <input class="form-control" type="date" name="mou_next_followup_date" value="<?= htmlspecialchars($mouNextFollowup) ?>">
                                    </label>
                                </div>
                                <?php if ($perms['manage_mou_reasons']): ?>
                                    <label style="margin-top:10px;">
                                        <span>Pending Reason *</span>
                                        <textarea class="form-control" name="mou_pending_reason" rows="2" placeholder="e.g. Awaiting authorized signatory stamp from Partner / Pending legal review from Udyam Ventures"><?= htmlspecialchars($mouPendingReason) ?></textarea>
                                    </label>
                                <?php endif; ?>
                            </div>

                            <div class="form-row">
                                <label class="form-group col-6"><span>Last Follow-up Date</span><input class="form-control" type="date" name="mou_last_followup_date" value="<?= htmlspecialchars($mouLastFollowup) ?>"></label>
                                <label class="form-group col-6"><span>Next Follow-up Date</span><input class="form-control" type="date" name="mou_next_followup_date_alt" value="<?= htmlspecialchars($mouNextFollowup) ?>" onchange="document.querySelector('[name=mou_next_followup_date]').value=this.value"></label>
                            </div>

                            <label><span>Remarks</span><textarea class="form-control" name="mou_remarks" rows="2" placeholder="Follow-up notes, version number or signatory details"><?= htmlspecialchars($mouRemarks) ?></textarea></label>

                            <div class="mou-upload-box">
                                <strong>MOU Document (Saved directly in MOU Folder)</strong>
                                <?php if ($mouDocument): ?>
                                    <p style="margin:6px 0 8px;font-size:11px;color:#334155;">Current linked document: <a href="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/documents/' . $mouDocument['id'] . '/view')) ?>" target="_blank" rel="noopener"><?= htmlspecialchars((string) $mouDocument['title']) ?></a></p>
                                <?php endif; ?>
                                <div class="form-row">
                                    <label class="form-group col-6"><span>Document Title</span><input class="form-control" name="mou_document_title" placeholder="e.g. Signed MOU 2026"></label>
                                    <label class="form-group col-6"><span>Document Visibility</span><select class="form-control" name="mou_document_visibility"><option value="shared">Shared with Partner</option><option value="private">Internal Only</option></select></label>
                                </div>
                                <label style="margin-top:8px;"><span>Upload New MOU File <em>Optional</em></span><input class="form-control" type="file" name="mou_document" accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
                            </div>

                            <button class="btn btn-primary" type="submit"><i data-lucide="save"></i> Update MOU</button>
                        </form>
                    </section>
                <?php endif; ?>

                <section class="workspace-panel">
                    <div class="workspace-panel-heading"><div><span>MOU summary</span><h3>Status &amp; audit trail</h3></div></div>
                    <div class="mou-summary-strip">
                        <div><span>Status</span><b class="mou-pill mou-<?= htmlspecialchars($mouStatus) ?>"><?= htmlspecialchars($mouPillLabel) ?></b></div>
                        <div><span>Signed Date</span><strong><?= $mouSignedDate !== '' ? htmlspecialchars(date('d M Y', strtotime($mouSignedDate))) : '—' ?></strong></div>
                        <div><span>Pending With</span><strong><?= htmlspecialchars($mouPendingWithLabel ?: '—') ?></strong></div>
                        <div><span>Next Follow-up</span><strong><?= $mouNextFollowup !== '' ? htmlspecialchars(date('d M Y', strtotime($mouNextFollowup))) : '—' ?></strong></div>
                    </div>
                    <?php if ($perms['view_mou_reasons'] && $mouPendingReason !== ''): ?>
                        <div class="mou-reason-callout"><strong>Pending Reason:</strong> <?= htmlspecialchars($mouPendingReason) ?></div>
                    <?php endif; ?>
                    <?php if ($mouDocument): ?>
                        <div class="mou-doc-callout">
                            <span><i data-lucide="file-check-2"></i> Linked MOU: <strong><?= htmlspecialchars((string) $mouDocument['title']) ?></strong></span>
                            <div>
                                <a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/documents/' . $mouDocument['id'] . '/view')) ?>" target="_blank" rel="noopener">View</a>
                                <a class="btn btn-sm" href="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/documents/' . $mouDocument['id'] . '/download')) ?>">Download</a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <h4 style="margin:18px 0 10px;font-size:13px;color:#1e293b;">MOU Change History</h4>
                    <div class="table-responsive">
                        <table class="table workspace-table">
                            <thead><tr><th>Status Transition</th><th>Pending With / Reason</th><th>Follow-up / Signed</th><th>Updated By</th><th>Date</th></tr></thead>
                            <tbody>
                                <?php if (!$mouLogs): ?>
                                    <tr><td colspan="5" class="workspace-empty-cell">No MOU changes recorded yet.</td></tr>
                                <?php else: foreach ($mouLogs as $mLog): ?>
                                    <tr>
                                        <td>
                                            <span class="mou-pill mou-<?= htmlspecialchars((string) $mLog['new_status']) ?>"><?= htmlspecialchars(\App\Config\PartnerOptions::mouPillLabel((string) $mLog['new_status'])) ?></span>
                                            <?php if (!empty($mLog['previous_status'])): ?><small>From <?= htmlspecialchars(\App\Config\PartnerOptions::mouStatusLabel((string) $mLog['previous_status'])) ?></small><?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?= htmlspecialchars(\App\Config\PartnerOptions::mouPendingWithLabel((string) ($mLog['pending_with'] ?? '')) ?: '—') ?></strong>
                                            <?php if ($perms['view_mou_reasons'] && !empty($mLog['pending_reason'])): ?><small><?= htmlspecialchars((string) $mLog['pending_reason']) ?></small><?php endif; ?>
                                            <?php if (!empty($mLog['remarks'])): ?><small>Note: <?= htmlspecialchars((string) $mLog['remarks']) ?></small><?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($mLog['signed_date'])): ?><small>Signed: <?= htmlspecialchars((string) $mLog['signed_date']) ?></small><?php endif; ?>
                                            <?php if (!empty($mLog['next_followup_date'])): ?><small>Next: <?= htmlspecialchars((string) $mLog['next_followup_date']) ?></small><?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars((string) ($mLog['updated_by_name'] ?: 'Admin')) ?></td>
                                        <td><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $mLog['created_at']))) ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                var select = document.querySelector('[data-mou-status-select]'),
                    signedWrap = document.querySelector('[data-mou-signed-wrap]'),
                    pendingWrap = document.querySelector('[data-mou-pending-wrap]');
                if (!select) return;
                function syncMou() {
                    if (signedWrap) signedWrap.hidden = select.value !== 'signed';
                    if (pendingWrap) pendingWrap.hidden = select.value !== 'pending';
                }
                select.addEventListener('change', syncMou);
                syncMou();
            });
            </script>

        <?php elseif ($tab === 'rating' && ($perms['view_rating'] || $perms['manage_rating'])): ?>
            <div class="internal-privacy-banner"><i data-lucide="shield-alert"></i> <strong>Internal Admin Evaluation Only:</strong> Ratings, review reasons and detailed feedback below are strictly confidential to authorized Udyam Ventures staff and are never displayed in the Customer Portal.</div>

            <div class="workspace-action-grid">
                <?php if ($perms['manage_rating']): ?>
                    <section class="workspace-panel">
                        <div class="workspace-panel-heading"><div><span>Internal evaluation</span><h3>Submit rating &amp; review</h3><p>Score overall collaboration and key operational dimensions. Review reason is mandatory.</p></div></div>
                        <form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/reviews')) ?>" class="workspace-form">
                            <?= csrf_field() ?>
                            <label>
                                <span>Overall Rating (1 to 5 Stars) *</span>
                                <select class="form-control" name="overall_rating" required>
                                    <option value="">Select overall rating</option>
                                    <?php for ($s = 5; $s >= 1; $s--): ?>
                                        <option value="<?= $s ?>"><?= str_repeat('★', $s) . str_repeat('☆', 5 - $s) ?> (<?= $s ?> / 5)</option>
                                    <?php endfor; ?>
                                </select>
                            </label>
                            <div class="criteria-grid">
                                <?php foreach (\App\Config\PartnerOptions::RATING_CRITERIA as $cKey => $cLabel): ?>
                                    <label>
                                        <span><?= htmlspecialchars($cLabel) ?></span>
                                        <select class="form-control" name="<?= htmlspecialchars($cKey) ?>">
                                            <option value="">Optional</option>
                                            <?php for ($s = 5; $s >= 1; $s--): ?>
                                                <option value="<?= $s ?>"><?= $s ?> ★</option>
                                            <?php endfor; ?>
                                        </select>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <label>
                                <span>Review Reason *</span>
                                <input class="form-control" type="text" name="review_reason" required maxlength="500" placeholder="e.g. Prompt document submission and timely milestone clearance">
                            </label>
                            <label>
                                <span>Detailed Feedback <em>Optional</em></span>
                                <textarea class="form-control" name="feedback" rows="3" placeholder="Internal observations on communication, compliance or deliverables"></textarea>
                            </label>
                            <label>
                                <span>Visibility</span>
                                <select class="form-control" name="visibility">
                                    <option value="internal">Internal Only (Admin &amp; Authorized Staff)</option>
                                </select>
                            </label>
                            <button class="btn btn-primary" type="submit"><i data-lucide="star"></i> Submit Internal Rating</button>
                        </form>
                    </section>
                <?php endif; ?>

                <section class="workspace-panel">
                    <div class="workspace-panel-heading"><div><span>Partner scorecard</span><h3>Current Udyam Rating</h3></div></div>
                    <div class="rating-scorecard">
                        <div class="rating-score-big"><?= $ratingValue !== null ? number_format($ratingValue, 1) : '—' ?><small>/ 5.0</small></div>
                        <div><?= $renderStars($ratingValue) ?><?php if ($latestReview): ?><p style="margin:6px 0 0;font-size:12px;color:#334155;"><strong>Latest Reason:</strong> <?= htmlspecialchars((string) $latestReview['review_reason']) ?></p><?php endif; ?></div>
                    </div>

                    <?php if ($latestReview): ?>
                        <div class="rating-breakdown-list">
                            <?php foreach (\App\Config\PartnerOptions::RATING_CRITERIA as $cKey => $cLabel): $score = (int) ($latestReview[$cKey] ?? 0); if ($score > 0): ?>
                                <div class="rating-bar-item">
                                    <span><?= htmlspecialchars($cLabel) ?></span>
                                    <div><i style="width:<?= ($score / 5) * 100 ?>%"></i></div>
                                    <strong><?= $score ?> / 5</strong>
                                </div>
                            <?php endif; endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($perms['view_rating_history'] || $perms['manage_rating']): ?>
                        <h4 style="margin:22px 0 10px;font-size:13px;color:#1e293b;">Rating &amp; Review History</h4>
                        <div class="table-responsive">
                            <table class="table workspace-table">
                                <thead><tr><th>Overall</th><th>Review Reason &amp; Feedback</th><th>Reviewed By</th><th>Date</th></tr></thead>
                                <tbody>
                                    <?php if (!$reviews): ?>
                                        <tr><td colspan="4" class="workspace-empty-cell">No internal reviews submitted yet.</td></tr>
                                    <?php else: foreach ($reviews as $rev): ?>
                                        <tr>
                                            <td><?= $renderStars((float) $rev['overall_rating']) ?></td>
                                            <td>
                                                <strong><?= htmlspecialchars((string) $rev['review_reason']) ?></strong>
                                                <?php if (!empty($rev['feedback'])): ?><small><?= htmlspecialchars((string) $rev['feedback']) ?></small><?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars((string) ($rev['reviewed_by_name'] ?: 'Admin')) ?></td>
                                            <td><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $rev['reviewed_at']))) ?></td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

        <?php elseif ($tab === 'subscriptions'): ?>
            <section class="workspace-panel"><div class="workspace-panel-heading"><div><span>Memberships</span><h3>Subscription history</h3><p>Active access, pending checkouts and expiry dates are all visible here.</p></div><a class="btn btn-primary" href="<?= htmlspecialchars(url('/admin/subscription-plans')) ?>"><i data-lucide="layers-3"></i> Manage plans</a></div><div class="workspace-subscription-grid"><?php if (!$subscriptions): ?><div class="workspace-empty"><i data-lucide="badge-indian-rupee"></i>No subscription has been assigned yet.</div><?php else: foreach ($subscriptions as $item): ?><article class="workspace-subscription-card"><span class="status-pill <?= htmlspecialchars((string) $item['status']) ?>"><?= $badge((string) $item['status']) ?></span><h3><?= htmlspecialchars((string) $item['plan_name']) ?></h3><p><?= htmlspecialchars(ucfirst(str_replace('_', ' ', (string) $item['billing_cycle']))) ?> membership</p><strong>₹<?= number_format((float) $item['amount'], 0) ?></strong><dl><div><dt>Started</dt><dd><?= htmlspecialchars((string) ($item['starts_at'] ?: '—')) ?></dd></div><div><dt>Expires</dt><dd><?= htmlspecialchars((string) ($item['expires_at'] ?: '—')) ?></dd></div></dl></article><?php endforeach; endif; ?></div></section>
        <?php elseif ($tab === 'applications'): ?>
            <section class="workspace-panel"><div class="workspace-panel-heading"><div><span>Service delivery</span><h3>Applications</h3><p>Track every service request, assignment and current delivery stage.</p></div></div><div class="table-responsive"><table class="table workspace-table"><thead><tr><th>Application</th><th>Service</th><th>Assigned consultant</th><th>Status</th><th>Submitted</th></tr></thead><tbody><?php if (!$applications): ?><tr><td colspan="5" class="workspace-empty-cell">No applications have been submitted.</td></tr><?php else: foreach ($applications as $row): ?><tr><td><strong><?= htmlspecialchars((string) $row['application_number']) ?></strong><small><?= htmlspecialchars((string) ($row['project_name'] ?: 'Untitled project')) ?></small></td><td><?= htmlspecialchars((string) $row['service_title']) ?></td><td><?= htmlspecialchars(trim((string) ($row['assigned_first_name'] ?? '') . ' ' . (string) ($row['assigned_last_name'] ?? '')) ?: 'Not assigned') ?></td><td><span class="status-pill <?= htmlspecialchars((string) $row['status']) ?>"><?= $badge((string) $row['status']) ?></span></td><td><?= htmlspecialchars(date('d M Y', strtotime((string) $row['submitted_at']))) ?></td></tr><?php endforeach; endif; ?></tbody></table></div></section>
        <?php elseif ($tab === 'billing'): ?>
            <div class="workspace-action-grid"><section class="workspace-panel" id="new-invoice"><div class="workspace-panel-heading"><div><span>Billing action</span><h3>Create an invoice</h3><p>For an offline membership payment, choose Subscription invoice and its plan.</p></div></div><form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/invoice')) ?>" class="workspace-form" data-invoice-form><?= csrf_field() ?><label><span>Invoice type</span><select class="form-control" name="invoice_type" data-invoice-type><option value="service">Service invoice</option><option value="subscription">Subscription invoice</option></select></label><label data-plan-selector hidden><span>Subscription plan</span><select class="form-control" name="plan_id" data-plan-input><option value="">Select a plan</option><?php foreach($plans as $plan): ?><option value="<?= (int)$plan['id'] ?>"><?= htmlspecialchars((string)$plan['name']) ?> · ₹<?= number_format((float)$plan['price'],0) ?> / <?= htmlspecialchars((string)$plan['billing_cycle']) ?></option><?php endforeach; ?></select><small>Selecting this plan creates a pending membership. It becomes active when the invoice is fully paid.</small></label><label><span>What is this invoice for?</span><input class="form-control" name="description" placeholder="e.g. Annual Project Funding membership" required></label><div class="form-row"><label class="form-group col-6"><span>Amount (₹)</span><input class="form-control" type="number" min="1" step=".01" name="amount" required></label><label class="form-group col-6"><span>GST %</span><input class="form-control" type="number" min="0" max="100" step=".01" name="gst_rate" value="18"></label></div><label><span>Due date</span><input class="form-control" type="date" name="due_date" required></label><input type="hidden" name="subscription_id"><input type="hidden" name="service_request_id"><input type="hidden" name="billing_cycle"><label><span>Note for partner <em>Optional</em></span><textarea class="form-control" name="notes" placeholder="Payment instructions or a helpful note"></textarea></label><button class="btn btn-primary" type="submit"><i data-lucide="send"></i> Generate &amp; issue invoice</button></form></section>
            <section class="workspace-panel"><div class="workspace-panel-heading"><div><span>Invoice register</span><h3>Invoices</h3></div></div><div class="table-responsive"><table class="table workspace-table"><thead><tr><th>Invoice</th><th>For</th><th>Due</th><th>Total</th><th>Status</th></tr></thead><tbody><?php if (!$invoices): ?><tr><td colspan="5" class="workspace-empty-cell">No invoices have been issued.</td></tr><?php else: foreach ($invoices as $row): ?><tr><td><strong><?= htmlspecialchars((string) $row['invoice_number']) ?></strong><small><?= htmlspecialchars((string) $row['issue_date']) ?></small></td><td><?= htmlspecialchars((string) ($row['subscription_name'] ?: $row['service_name'] ?: ucfirst((string) $row['invoice_type']))) ?><?php if($row['status']==='paid'&&empty($row['subscription_id'])): ?><form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/'.$record['id'].'/activate-subscription')) ?>" class="legacy-membership-form"><?= csrf_field() ?><input type="hidden" name="invoice_id" value="<?= (int)$row['id'] ?>"><select name="plan_id" required><option value="">Activate a plan…</option><?php foreach($plans as $plan): ?><option value="<?= (int)$plan['id'] ?>"><?= htmlspecialchars((string)$plan['name']) ?></option><?php endforeach; ?></select><button type="submit">Activate membership</button></form><?php endif; ?></td><td><?= htmlspecialchars((string) $row['due_date']) ?></td><td>₹<?= number_format((float) $row['total_amount'], 2) ?></td><td><span class="status-pill <?= htmlspecialchars((string) $row['status']) ?>"><?= $badge((string) $row['status']) ?></span></td></tr><?php endforeach; endif; ?></tbody></table></div></section></div>
            <script>document.addEventListener('DOMContentLoaded',()=>{const type=document.querySelector('[data-invoice-type]'),selector=document.querySelector('[data-plan-selector]'),plan=document.querySelector('[data-plan-input]');const sync=()=>{const subscription=type?.value==='subscription';if(selector)selector.hidden=!subscription;if(plan)plan.required=subscription;};type?.addEventListener('change',sync);sync();});</script>
        <?php elseif ($tab === 'payments'): ?>
            <div class="workspace-action-grid"><section class="workspace-panel"><div class="workspace-panel-heading"><div><span>Payment action</span><h3>Record a payment</h3><p>Use this for offline transfers, UPI, cash, cheques or corrections.</p></div></div><?php if (!$invoices): ?><div class="workspace-empty"><i data-lucide="receipt-text"></i>Create an invoice before recording a payment.</div><?php else: ?><form method="post" action="<?= htmlspecialchars(url('/admin/customers/workspace/' . $record['id'] . '/payment')) ?>" class="workspace-form"><?= csrf_field() ?><label><span>Invoice</span><select class="form-control" name="invoice_id"><?php foreach ($invoices as $row): ?><option value="<?= (int) $row['id'] ?>"><?= htmlspecialchars((string) $row['invoice_number']) ?> — ₹<?= number_format((float) $row['total_amount'], 2) ?></option><?php endforeach; ?></select></label><div class="form-row"><label class="form-group col-6"><span>Amount (₹)</span><input class="form-control" type="number" step=".01" min="1" name="amount" required></label><label class="form-group col-6"><span>Method</span><select class="form-control" name="method"><?php foreach (['bank_transfer'=>'Bank transfer','upi'=>'UPI','cash'=>'Cash','cheque'=>'Cheque','card'=>'Card','gateway'=>'Payment gateway','adjustment'=>'Adjustment'] as $value => $label): ?><option value="<?= $value ?>"><?= $label ?></option><?php endforeach; ?></select></label></div><label><span>Payment date &amp; time</span><input class="form-control" type="datetime-local" name="payment_date"></label><label><span>Transaction reference <em>Optional</em></span><input class="form-control" name="transaction_id" placeholder="Bank / UPI / cheque reference"></label><label><span>Internal note <em>Optional</em></span><textarea class="form-control" name="notes" placeholder="Add any useful context"></textarea></label><button class="btn btn-primary" type="submit"><i data-lucide="check-circle-2"></i> Record payment</button></form><?php endif; ?></section>
            <section class="workspace-panel"><div class="workspace-panel-heading"><div><span>Payment register</span><h3>Payments</h3></div></div><div class="table-responsive"><table class="table workspace-table"><thead><tr><th>Date</th><th>Invoice</th><th>Reference</th><th>Method</th><th>Amount</th><th>Status</th></tr></thead><tbody><?php if (!$payments): ?><tr><td colspan="6" class="workspace-empty-cell">No payments have been recorded.</td></tr><?php else: foreach ($payments as $row): ?><tr><td><?= htmlspecialchars(date('d M Y', strtotime((string) $row['payment_date']))) ?></td><td><?= htmlspecialchars((string) $row['invoice_number']) ?></td><td><?= htmlspecialchars((string) ($row['transaction_id'] ?: '—')) ?></td><td><?= $badge((string) $row['method']) ?></td><td>₹<?= number_format((float) $row['amount'], 2) ?></td><td><span class="status-pill <?= htmlspecialchars((string) $row['status']) ?>"><?= $badge((string) $row['status']) ?></span></td></tr><?php endforeach; endif; ?></tbody></table></div></section></div>
        <?php elseif ($tab === 'notifications'): ?>
            <section class="workspace-panel"><div class="workspace-panel-heading"><div><span>Partner communication</span><h3>Notifications</h3><p>Portal messages, billing updates and document requests sent to this partner.</p></div></div><div class="workspace-notifications"><?php if (!$notifications): ?><div class="workspace-empty"><i data-lucide="bell-off"></i>No notifications have been sent.</div><?php else: foreach ($notifications as $item): ?><article class="<?= empty($item['read_at']) ? 'unread' : '' ?>"><i data-lucide="bell-ring"></i><div><span><?= $badge((string) $item['type']) ?></span><strong><?= htmlspecialchars((string) $item['title']) ?></strong><p><?= htmlspecialchars((string) $item['message']) ?></p><small><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $item['created_at']))) ?></small></div></article><?php endforeach; endif; ?></div></section>
        <?php elseif ($tab === 'activity'): ?>
            <section class="workspace-panel"><div class="workspace-panel-heading"><div><span>Audit trail</span><h3>Partner activity</h3><p>Secure log of profile changes, applications, documents, invoices and payments.</p></div></div><div class="workspace-timeline large"><?php if (!$activity): ?><div class="workspace-empty"><i data-lucide="history"></i>No partner activity is available yet.</div><?php else: foreach ($activity as $item): ?><div><i></i><span><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', (string) $item['action']))) ?></strong><small><?= htmlspecialchars((string) ($item['description'] ?? '')) ?> · <?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $item['created_at']))) ?></small></span></div><?php endforeach; endif; ?></div></section>
        <?php endif; ?>
    <?php endif; ?>
</div>
