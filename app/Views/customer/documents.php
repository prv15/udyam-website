<?php
$folders = $folders ?? [];
$selectedFolderId = (int) ($selectedFolderId ?? 0);
$docSearch = (string) ($docSearch ?? '');
$totalDocuments = (int) ($totalDocuments ?? count($documents));
$selectedFolder = null;
foreach ($folders as $fItem) {
    if ((int) ($fItem['id'] ?? 0) === $selectedFolderId) {
        $selectedFolder = $fItem;
        break;
    }
}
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
?>
<div class="portal-win-docs-shell">
    <div class="portal-win-docs-header">
        <div>
            <h2>Documents (<?= $totalDocuments ?>)</h2>
            <p>Browse folders and manage business, GST, financial and MOU records shared with Udyam Ventures.</p>
        </div>
        <div class="portal-win-docs-toolbar">
            <form method="get" action="<?= htmlspecialchars(url('/customer/documents')) ?>" class="portal-win-search">
                <?php if ($selectedFolderId > 0): ?><input type="hidden" name="folder" value="<?= $selectedFolderId ?>"><?php endif; ?>
                <i data-lucide="search"></i>
                <input type="search" name="doc_q" value="<?= htmlspecialchars($docSearch) ?>" placeholder="Search documents...">
                <?php if ($docSearch !== ''): ?><a href="<?= htmlspecialchars(url('/customer/documents' . ($selectedFolderId > 0 ? '?folder=' . $selectedFolderId : ''))) ?>" title="Clear search">&times;</a><?php endif; ?>
            </form>
            <button type="button" class="portal-win-upload-btn" id="openPortalUploadBtn"><i data-lucide="plus"></i> Upload Document</button>
        </div>
    </div>

    <div class="portal-win-layout">
        <aside class="portal-win-sidebar">
            <a class="portal-win-folder <?= $selectedFolderId === 0 ? 'is-active' : '' ?>" href="<?= htmlspecialchars(url('/customer/documents' . ($docSearch !== '' ? '?doc_q=' . urlencode($docSearch) : ''))) ?>">
                <span><i data-lucide="library"></i> All documents</span>
                <b><?= $totalDocuments ?></b>
            </a>
            <?php foreach ($folders as $fRow): $fid = (int) $fRow['id']; ?>
                <a class="portal-win-folder <?= $selectedFolderId === $fid ? 'is-active' : '' ?>" href="<?= htmlspecialchars(url('/customer/documents?folder=' . $fid . ($docSearch !== '' ? '&doc_q=' . urlencode($docSearch) : ''))) ?>">
                    <span><i data-lucide="folder"></i> <?= htmlspecialchars((string) $fRow['name']) ?></span>
                    <b><?= (int) ($fRow['document_count'] ?? 0) ?></b>
                </a>
            <?php endforeach; ?>
        </aside>

        <div class="portal-win-content">
            <?php if ($selectedFolder): ?>
                <div class="portal-win-breadcrumb">
                    <span><i data-lucide="folder-open"></i> <strong><?= htmlspecialchars((string) $selectedFolder['name']) ?></strong> · <?= count($documents) ?> file<?= count($documents) === 1 ? '' : 's' ?></span>
                    <a href="<?= htmlspecialchars(url('/customer/documents')) ?>">Show all documents</a>
                </div>
            <?php endif; ?>

            <?php if (!$documents): ?>
                <div class="portal-win-empty">
                    <i data-lucide="folder-open"></i>
                    <strong>No documents in this folder yet</strong>
                    <p>Upload a file directly into this folder using Upload Document above.</p>
                </div>
            <?php else: ?>
                <div class="portal-win-grid">
                    <?php foreach ($documents as $doc):
                        $folderBadge = (string) (($doc['folder_name'] ?? '') ?: ucfirst((string) ($doc['category'] ?? 'Others')));
                        $uploadedDisplay = !empty($doc['created_at']) ? date('d M Y', strtotime((string) $doc['created_at'])) : 'N/A';
                        $expiresDisplay = !empty($doc['expires_at']) ? date('d M Y', strtotime((string) $doc['expires_at'])) : '';
                    ?>
                        <article class="portal-win-card">
                            <div class="portal-win-card-top">
                                <span class="portal-win-doc-icon"><i data-lucide="file-text"></i></span>
                                <strong class="portal-win-doc-title" title="<?= htmlspecialchars((string) $doc['title']) ?>"><?= htmlspecialchars((string) $doc['title']) ?></strong>
                                <div class="portal-win-doc-actions">
                                    <a href="<?= htmlspecialchars(url('/customer/documents/' . $doc['id'] . '/view')) ?>" target="_blank" rel="noopener" title="View"><i data-lucide="eye"></i></a>
                                    <a href="<?= htmlspecialchars(url('/customer/documents/' . $doc['id'] . '/download')) ?>" title="Download"><i data-lucide="download"></i></a>
                                    <?php if (($doc['source'] ?? '') === 'customer'): ?>
                                        <form method="post" action="<?= htmlspecialchars(url('/customer/documents/' . $doc['id'] . '/delete')) ?>" onsubmit="return confirm('Delete document <?= htmlspecialchars((string) $doc['title']) ?>?');">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="is-danger" title="Delete"><i data-lucide="trash-2"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="portal-win-card-meta">
                                <span class="portal-win-pill"><?= htmlspecialchars($folderBadge) ?></span>
                                <span class="portal-win-size"><?= htmlspecialchars($formatBytes($doc['file_size'] ?? 0)) ?></span>
                            </div>
                            <div class="portal-win-card-footer">
                                <span><i data-lucide="calendar"></i> Uploaded: <?= htmlspecialchars($uploadedDisplay) ?></span>
                                <?php if ($expiresDisplay !== ''): ?><span><i data-lucide="calendar"></i> Expires: <?= htmlspecialchars($expiresDisplay) ?></span><?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<dialog class="portal-win-modal" id="portalUploadModal">
    <div class="portal-win-modal-head">
        <h3>Upload Document</h3>
        <button type="button" id="closePortalUploadBtn">&times;</button>
    </div>
    <form class="portal-form" method="post" enctype="multipart/form-data" action="<?= htmlspecialchars(url('/customer/documents/upload')) ?>">
        <?= csrf_field() ?>
        <label><span>Document Title *</span><input name="title" required maxlength="255" placeholder="e.g. GST Registration Certificate"></label>
        <label>
            <span>Folder *</span>
            <select name="folder_id">
                <?php foreach ($folders as $fOpt): ?>
                    <option value="<?= (int) $fOpt['id'] ?>" <?= $selectedFolderId === (int) $fOpt['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $fOpt['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span>Related Application (Optional)</span>
            <select name="service_request_id">
                <option value="">General document</option>
                <?php foreach ($applications as $app): ?>
                    <option value="<?= (int) $app['id'] ?>"><?= htmlspecialchars((string) $app['application_number']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><span>File (PDF, JPG, PNG, WEBP · max 10 MB) *</span><input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp" required></label>
        <div class="portal-win-modal-foot">
            <button type="button" class="ghost-action" id="cancelPortalUploadBtn">Cancel</button>
            <button type="submit" class="primary-action">Upload Securely</button>
        </div>
    </form>
</dialog>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('portalUploadModal'),
        openBtn = document.getElementById('openPortalUploadBtn'),
        closeBtn = document.getElementById('closePortalUploadBtn'),
        cancelBtn = document.getElementById('cancelPortalUploadBtn');
    if (!modal || !openBtn) return;
    openBtn.addEventListener('click', function () { modal.showModal(); });
    [closeBtn, cancelBtn].forEach(function (b) { b && b.addEventListener('click', function () { modal.close(); }); });
});
</script>
