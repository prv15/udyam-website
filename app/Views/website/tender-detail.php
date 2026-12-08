<?php

$hero = is_array($hero ?? null) ? $hero : [];
$tender = is_array($tender ?? null) ? $tender : [];
$related = is_array($related ?? null) ? $related : [];

$heroImage = !empty($hero['image_url'])
    ? public_url((string) $hero['image_url'])
    : url('/uploads/media/original/home/institutional-development.webp');

$type = strtolower(trim((string) ($tender['type'] ?? 'tender')));
if (!in_array($type, ['tender', 'notice', 'corrigendum'], true)) {
    $type = 'tender';
}
$titleText = trim((string) ($tender['title'] ?? 'Opportunity Brief'));
$authority = trim((string) ($tender['invited_by'] ?? $tender['department'] ?? ''));
$region = trim((string) ($tender['region'] ?? ''));
$closingDate = trim((string) ($tender['closing_date'] ?? ''));
$deadlineLabel = trim((string) ($tender['deadline_label'] ?? ''));
if ($closingDate !== '') {
    try {
        $deadlineLabel = (new DateTimeImmutable($closingDate))->format('d M Y');
    } catch (Throwable) {
        $deadlineLabel = $closingDate;
    }
}
if ($deadlineLabel === '') {
    $deadlineLabel = 'Open throughout year';
}

$today = date('Y-m-d');
$soonCutoff = date('Y-m-d', strtotime('+7 days'));
$statusKey = 'open';
$statusText = 'Open';
if (($tender['status'] ?? '') === 'expired' || ($closingDate !== '' && $closingDate < $today)) {
    $statusKey = 'closed';
    $statusText = 'Closed';
} elseif ($closingDate !== '' && $closingDate <= $soonCutoff) {
    $statusKey = 'soon';
    $statusText = 'Closing Soon';
} elseif ($closingDate !== '') {
    $statusKey = 'active';
    $statusText = 'Active';
}

$submissionMode = trim((string) ($tender['submission_mode'] ?? ''));
$submissionTime = trim((string) ($tender['submission_time'] ?? ''));
$docUrl = trim((string) ($tender['document_url'] ?? ''));
$description = trim((string) ($tender['description'] ?? ''));
?>
<?php require __DIR__ . '/partials/site-header.php'; ?>
<main class="sectioned-page page-notices-tenders page-tender-detail">
    <section class="inner-hero tender-detail-hero has-background" style="background-image:url('<?= htmlspecialchars($heroImage, ENT_QUOTES, 'UTF-8') ?>')">
        <div class="inner-hero-content tender-detail-hero-content">
            <a class="tender-back-link" href="<?= htmlspecialchars(url('/notice-tender') . '#tender-directory', ENT_QUOTES, 'UTF-8') ?>">← Back to All Notices &amp; Tenders</a>
            <div class="tender-detail-badges">
                <span class="tender-type-pill type-<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($type), ENT_QUOTES, 'UTF-8') ?></span>
                <span class="tender-state-pill state-<?= htmlspecialchars($statusKey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <h1><?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?></h1>
            <div class="tender-detail-hero-meta">
                <span><strong>Issuing Authority:</strong> <?= htmlspecialchars($authority !== '' ? $authority : 'Udyam Opportunity Desk', ENT_QUOTES, 'UTF-8') ?></span>
                <span><strong>Region:</strong> <?= htmlspecialchars($region !== '' ? $region : 'PAN INDIA', ENT_QUOTES, 'UTF-8') ?></span>
                <span><strong>Last Date:</strong> <?= htmlspecialchars($deadlineLabel, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>
    </section>

    <section class="public-tender-section tender-detail-body">
        <div class="tender-detail-layout">
            <article class="public-tender-card tender-detail-main">
                <span class="public-tender-kicker">Opportunity Brief</span>
                <h2>Overview &amp; Key Details</h2>

                <?php if ($description !== ''): ?>
                    <div class="tender-detail-prose">
                        <p><?= nl2br(htmlspecialchars($description, ENT_QUOTES, 'UTF-8')) ?></p>
                    </div>
                <?php else: ?>
                    <div class="tender-detail-prose">
                        <p>
                            This <?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?> listing from
                            <strong><?= htmlspecialchars($authority !== '' ? $authority : 'the issuing organization', ENT_QUOTES, 'UTF-8') ?></strong>
                            covers <em><?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?></em>
                            for <strong><?= htmlspecialchars($region !== '' ? $region : 'PAN INDIA', ENT_QUOTES, 'UTF-8') ?></strong>.
                        </p>
                    </div>
                <?php endif; ?>

                <div class="tender-doc-panel">
                    <?php if ($docUrl !== '' && $docUrl !== '#'): ?>
                        <div>
                            <strong>Official Tender / Notice Document</strong>
                            <p>Review the complete guidelines, eligibility requirements, and official instructions directly from the source document.</p>
                        </div>
                        <a class="tender-all-button tender-doc-primary" href="<?= htmlspecialchars($docUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                            Open Official Document <span>↗</span>
                        </a>
                    <?php else: ?>
                        <div>
                            <strong>Official Document Pending Upload</strong>
                            <p>The source attachment has not been linked yet. Connect with our advisory desk if you need support or reference clarification on this listing.</p>
                        </div>
                        <a class="tender-all-button tender-doc-primary" href="<?= htmlspecialchars(url('/contact'), ENT_QUOTES, 'UTF-8') ?>">
                            Request Assistance <span>→</span>
                        </a>
                    <?php endif; ?>
                </div>
            </article>

            <aside class="tender-detail-aside">
                <div class="public-tender-card tender-facts-card">
                    <span class="public-tender-kicker">Structured Summary</span>
                    <h3>Key Facts</h3>
                    <dl class="tender-facts-list">
                        <div>
                            <dt>Category</dt>
                            <dd><?= htmlspecialchars(ucfirst($type), ENT_QUOTES, 'UTF-8') ?></dd>
                        </div>
                        <div>
                            <dt>Status</dt>
                            <dd><?= htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8') ?></dd>
                        </div>
                        <div>
                            <dt>Issuing Authority</dt>
                            <dd><?= htmlspecialchars($authority !== '' ? $authority : '—', ENT_QUOTES, 'UTF-8') ?></dd>
                        </div>
                        <div>
                            <dt>State / Region</dt>
                            <dd><?= htmlspecialchars($region !== '' ? $region : 'PAN INDIA', ENT_QUOTES, 'UTF-8') ?></dd>
                        </div>
                        <div>
                            <dt>Last Date</dt>
                            <dd><?= htmlspecialchars($deadlineLabel, ENT_QUOTES, 'UTF-8') ?></dd>
                        </div>
                        <?php if ($submissionMode !== ''): ?>
                            <div>
                                <dt>Submission Mode</dt>
                                <dd><?= htmlspecialchars($submissionMode, ENT_QUOTES, 'UTF-8') ?></dd>
                            </div>
                        <?php endif; ?>
                        <?php if ($submissionTime !== ''): ?>
                            <div>
                                <dt>Submission Time</dt>
                                <dd><?= htmlspecialchars($submissionTime, ENT_QUOTES, 'UTF-8') ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                </div>

                <div class="tender-support-box">
                    <span class="tender-support-eyebrow">Proposal &amp; Bid Desk</span>
                    <h3>Need help responding to this <?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>?</h3>
                    <p>Our team assists institutions, NGOs, MSMEs, and enterprises with eligibility evaluation, technical proposals, and compliance.</p>
                    <a href="<?= htmlspecialchars(url('/contact'), ENT_QUOTES, 'UTF-8') ?>">Book Advisory Consultation <span>→</span></a>
                </div>
            </aside>
        </div>

        <?php if ($related !== []): ?>
            <div class="tender-related-wrap">
                <div class="tender-related-head">
                    <h3>More Notices &amp; Tenders</h3>
                    <a href="<?= htmlspecialchars(url('/notice-tender') . '#tender-directory', ENT_QUOTES, 'UTF-8') ?>">View All Listings <span>→</span></a>
                </div>
                <div class="tender-related-grid">
                    <?php foreach ($related as $rel): ?>
                        <?php
                        $relType = strtolower(trim((string) ($rel['type'] ?? 'tender')));
                        $relAuth = trim((string) ($rel['invited_by'] ?? $rel['department'] ?? 'Udyam Opportunity Desk'));
                        $relClosing = trim((string) ($rel['closing_date'] ?? ''));
                        $relDeadline = trim((string) ($rel['deadline_label'] ?? ''));
                        if ($relClosing !== '') {
                            try { $relDeadline = (new DateTimeImmutable($relClosing))->format('d M Y'); } catch (Throwable) { $relDeadline = $relClosing; }
                        }
                        if ($relDeadline === '') $relDeadline = 'Open throughout year';
                        ?>
                        <a class="tender-related-card" href="<?= htmlspecialchars(url('/notice-tender/' . (int) $rel['id']), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="tender-type-pill type-<?= htmlspecialchars($relType, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($relType), ENT_QUOTES, 'UTF-8') ?></span>
                            <strong><?= htmlspecialchars(trim((string) ($rel['title'] ?? '')), ENT_QUOTES, 'UTF-8') ?></strong>
                            <small><?= htmlspecialchars($relAuth, ENT_QUOTES, 'UTF-8') ?></small>
                            <footer>
                                <time><?= htmlspecialchars($relDeadline, ENT_QUOTES, 'UTF-8') ?></time>
                                <b>View Brief →</b>
                            </footer>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/partials/site-footer.php'; ?>
