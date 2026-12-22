<?php

$hero = is_array($hero ?? null) ? $hero : [];
$cta = is_array($cta ?? null) ? $cta : [];
$filters = $filters ?? ['q' => '', 'type' => 'all', 'region' => '', 'authority' => '', 'timeline' => 'all'];
$stats = $stats ?? ['all' => 0, 'tender' => 0, 'notice' => 0, 'corrigendum' => 0, 'open' => 0];
$filterOptions = $filterOptions ?? ['regions' => [], 'authorities' => []];
$tenders = is_array($tenders ?? null) ? $tenders : [];
$total = (int) ($total ?? 0);
$page = max(1, (int) ($page ?? 1));
$totalPages = max(1, (int) ($totalPages ?? 1));
$perPage = max(1, (int) ($perPage ?? 12));

$heroImage = !empty($hero['image_url'])
    ? public_url((string) $hero['image_url'])
    : url('/uploads/media/original/home/institutional-development.webp');

$buildUrl = static function (array $overrides) use ($filters, $perPage): string {
    $query = array_merge($filters, ['per_page' => $perPage], $overrides);
    $query = array_filter($query, static function (mixed $val, string $key): bool {
        if ($key === 'page' && (int) $val <= 1) return false;
        if ($key === 'per_page' && (int) $val === 12) return false;
        if ($key === 'type' && $val === 'all') return false;
        if ($key === 'timeline' && $val === 'all') return false;
        return $val !== '' && $val !== null;
    }, ARRAY_FILTER_USE_BOTH);

    $qs = http_build_query($query);
    return url('/notice-tender') . ($qs !== '' ? '?' . $qs : '') . '#tender-directory';
};

$hasActiveFilters = $filters['q'] !== '' || $filters['type'] !== 'all' || $filters['region'] !== '' || $filters['authority'] !== '' || $filters['timeline'] !== 'all';
$today = date('Y-m-d');
$soonCutoff = date('Y-m-d', strtotime('+7 days'));

$startNum = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
$endNum = min($total, $page * $perPage);
?>
<?php require __DIR__ . '/partials/site-header.php'; ?>
<main class="sectioned-page page-notices-tenders">
    <section class="inner-hero has-background" style="background-image:url('<?= htmlspecialchars($heroImage, ENT_QUOTES, 'UTF-8') ?>')">
        <div class="inner-hero-content">
            <small><?= htmlspecialchars((string) ($hero['eyebrow'] ?? 'Notices & Tenders'), ENT_QUOTES, 'UTF-8') ?></small>
            <h1><?= htmlspecialchars((string) ($hero['heading'] ?? 'Opportunities and updates in one place.'), ENT_QUOTES, 'UTF-8') ?></h1>
            <p><?= nl2br(htmlspecialchars((string) ($hero['description'] ?? 'Track active tenders, institutional notices, corrigenda and partnership opportunities relevant to the Udyam ecosystem.'), ENT_QUOTES, 'UTF-8')) ?></p>
            <div class="inner-hero-actions">
                <a class="primary" href="#tender-directory">Browse All Opportunities <span>↓</span></a>
                <a class="secondary consultation-trigger" href="<?= htmlspecialchars(url('/contact'), ENT_QUOTES, 'UTF-8') ?>">Contact Advisory Team <span>→</span></a>
            </div>
        </div>
    </section>

    <section class="tender-stats-wrap" aria-label="Opportunity overview">
        <div class="tender-stats-band">
            <div>
                <strong><?= (int) ($stats['all'] ?? 0) ?></strong>
                <small>Total Published Updates</small>
            </div>
            <div>
                <strong><?= (int) ($stats['open'] ?? 0) ?></strong>
                <small>Open &amp; Active Listings</small>
            </div>
            <div>
                <strong><?= (int) ($stats['tender'] ?? 0) ?></strong>
                <small>Institutional Tenders</small>
            </div>
            <div>
                <strong><?= (int) ($stats['notice'] ?? 0) + (int) ($stats['corrigendum'] ?? 0) ?></strong>
                <small>Notices &amp; Corrigenda</small>
            </div>
        </div>
    </section>

    <section class="public-tender-section" id="tender-directory">
        <div class="public-tender-card">
            <div class="public-tender-head">
                <div>
                    <span class="public-tender-kicker">Open Access Directory</span>
                    <h2>Latest Notices &amp; Tenders</h2>
                </div>
                <nav class="tender-tabs public-tender-tabs" aria-label="Filter by notice type">
                    <?php foreach ([
                        'all' => ['All', (int) ($stats['all'] ?? 0)],
                        'tender' => ['Tenders', (int) ($stats['tender'] ?? 0)],
                        'notice' => ['Notices', (int) ($stats['notice'] ?? 0)],
                        'corrigendum' => ['Corrigenda', (int) ($stats['corrigendum'] ?? 0)],
                    ] as $tabKey => [$tabLabel, $tabCount]): ?>
                        <a
                            href="<?= htmlspecialchars($buildUrl(['type' => $tabKey, 'page' => 1]), ENT_QUOTES, 'UTF-8') ?>"
                            class="public-tender-tab<?= $filters['type'] === $tabKey ? ' is-active' : '' ?>"
                        >
                            <span><?= htmlspecialchars($tabLabel, ENT_QUOTES, 'UTF-8') ?></span>
                            <b><?= $tabCount ?></b>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>

            <form id="public-tender-filters" class="public-tender-filters" method="get" action="<?= htmlspecialchars(url('/notice-tender') . '#tender-directory', ENT_QUOTES, 'UTF-8') ?>">
                <?php if ($filters['type'] !== 'all'): ?>
                    <input type="hidden" name="type" value="<?= htmlspecialchars($filters['type'], ENT_QUOTES, 'UTF-8') ?>">
                <?php endif; ?>
                <label class="public-tender-search">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <span class="sr-only">Search notices and tenders</span>
                    <input
                        type="search"
                        name="q"
                        value="<?= htmlspecialchars($filters['q'], ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Search by keyword, tender title, authority, or state..."
                        autocomplete="off"
                    >
                </label>

                <select name="region" aria-label="Filter by state or region" onchange="this.form.submit()">
                    <option value="">All States / Regions</option>
                    <?php foreach ($filterOptions['regions'] as $regionOption): ?>
                        <option value="<?= htmlspecialchars($regionOption, ENT_QUOTES, 'UTF-8') ?>"<?= $filters['region'] === $regionOption ? ' selected' : '' ?>>
                            <?= htmlspecialchars($regionOption, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="authority" aria-label="Filter by issuing authority" onchange="this.form.submit()">
                    <option value="">All Issuing Authorities</option>
                    <?php foreach ($filterOptions['authorities'] as $authOption): ?>
                        <option value="<?= htmlspecialchars($authOption, ENT_QUOTES, 'UTF-8') ?>"<?= $filters['authority'] === $authOption ? ' selected' : '' ?>>
                            <?= htmlspecialchars($authOption, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="timeline" aria-label="Filter by status or deadline" onchange="this.form.submit()">
                    <option value="all"<?= $filters['timeline'] === 'all' ? ' selected' : '' ?>>All Timelines</option>
                    <option value="open"<?= $filters['timeline'] === 'open' ? ' selected' : '' ?>>Active &amp; Open</option>
                    <option value="upcoming"<?= $filters['timeline'] === 'upcoming' ? ' selected' : '' ?>>Upcoming Deadlines</option>
                    <option value="closed"<?= $filters['timeline'] === 'closed' ? ' selected' : '' ?>>Past / Closed</option>
                </select>

                <?php if ($hasActiveFilters): ?>
                    <a class="public-tender-reset" href="<?= htmlspecialchars(url('/notice-tender') . '#tender-directory', ENT_QUOTES, 'UTF-8') ?>">Clear Filters</a>
                <?php endif; ?>
            </form>

            <div class="public-tender-meta-bar">
                <p>
                    <?php if ($total > 0): ?>
                        Showing <strong><?= $startNum ?>–<?= $endNum ?></strong> of <strong><?= $total ?></strong> curated listing<?= $total === 1 ? '' : 's' ?>
                    <?php else: ?>
                        No matching listings found
                    <?php endif; ?>
                </p>
                <label class="public-tender-perpage">
                    <span>Show</span>
                    <select form="public-tender-filters" name="per_page" onchange="this.form.submit()">
                        <?php foreach ([12, 24, 50] as $size): ?>
                            <option value="<?= $size ?>"<?= $perPage === $size ? ' selected' : '' ?>><?= $size ?> per page</option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <?php if ($tenders === []): ?>
                <div class="public-tender-empty">
                    <div class="public-tender-empty-icon">▤</div>
                    <h3>No opportunities match your current filters</h3>
                    <p>Try clearing a filter or searching with another keyword to view all published tenders and notices.</p>
                    <?php if ($hasActiveFilters): ?>
                        <a class="tender-all-button" href="<?= htmlspecialchars(url('/notice-tender') . '#tender-directory', ENT_QUOTES, 'UTF-8') ?>">View All Listings <span>→</span></a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="tender-table public-tender-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Opportunity &amp; Category</th>
                                <th>Issuing Authority</th>
                                <th>State / Region</th>
                                <th>Last Date</th>
                                <th aria-label="Actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tenders as $item): ?>
                                <?php
                                $itemId = (int) ($item['id'] ?? 0);
                                $itemType = strtolower(trim((string) ($item['type'] ?? 'tender')));
                                if (!in_array($itemType, ['tender', 'notice', 'corrigendum'], true)) {
                                    $itemType = 'tender';
                                }
                                $authority = trim((string) ($item['invited_by'] ?? $item['department'] ?? ''));
                                $region = trim((string) ($item['region'] ?? ''));
                                $closingDate = trim((string) ($item['closing_date'] ?? ''));
                                $deadlineLabel = trim((string) ($item['deadline_label'] ?? ''));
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

                                $statusKey = 'open';
                                $statusText = 'Open';
                                if (($item['status'] ?? '') === 'expired' || ($closingDate !== '' && $closingDate < $today)) {
                                    $statusKey = 'closed';
                                    $statusText = 'Closed';
                                } elseif ($closingDate !== '' && $closingDate <= $soonCutoff) {
                                    $statusKey = 'soon';
                                    $statusText = 'Closing Soon';
                                } elseif ($closingDate !== '') {
                                    $statusKey = 'active';
                                    $statusText = 'Active';
                                }
                                $docUrl = trim((string) ($item['document_url'] ?? ''));
                                $submissionMode = trim((string) ($item['submission_mode'] ?? ''));
                                $detailUrl = url('/notice-tender/' . $itemId);
                                ?>
                                <tr>
                                    <td data-label="Opportunity">
                                        <div class="public-tender-badges">
                                            <span class="tender-type-pill type-<?= htmlspecialchars($itemType, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($itemType), ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="tender-state-pill state-<?= htmlspecialchars($statusKey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                        <strong>
                                            <a class="tender-title-link" href="<?= htmlspecialchars($detailUrl, ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars(trim((string) ($item['title'] ?? 'Untitled Opportunity')), ENT_QUOTES, 'UTF-8') ?>
                                            </a>
                                        </strong>
                                    </td>
                                    <td data-label="Issuing Authority">
                                        <span class="public-tender-authority"><?= htmlspecialchars($authority !== '' ? $authority : 'Udyam Opportunity Desk', ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td data-label="State / Region">
                                        <span class="public-tender-region"><?= htmlspecialchars($region !== '' ? $region : 'PAN INDIA', ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td data-label="Last Date">
                                        <time class="public-tender-date" datetime="<?= htmlspecialchars($closingDate, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($deadlineLabel, ENT_QUOTES, 'UTF-8') ?></time>
                                        <?php if ($submissionMode !== ''): ?>
                                            <span class="public-tender-mode"><?= htmlspecialchars($submissionMode, ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="public-tender-actions-cell">
                                        <div class="public-tender-row-actions">
                                            <a class="tender-detail" href="<?= htmlspecialchars($detailUrl, ENT_QUOTES, 'UTF-8') ?>">View Brief <span>→</span></a>
                                            <?php if ($docUrl !== '' && $docUrl !== '#'): ?>
                                                <a class="public-tender-doc" href="<?= htmlspecialchars($docUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" title="Open Official Document">Doc ↗</a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalPages > 1): ?>
                    <nav class="public-tender-pagination" aria-label="Notices and tenders pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?= htmlspecialchars($buildUrl(['page' => $page - 1]), ENT_QUOTES, 'UTF-8') ?>">← Prev</a>
                        <?php endif; ?>
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a
                                href="<?= htmlspecialchars($buildUrl(['page' => $i]), ENT_QUOTES, 'UTF-8') ?>"
                                class="<?= $i === $page ? 'is-active' : '' ?>"
                                <?= $i === $page ? 'aria-current="page"' : '' ?>
                            ><?= $i ?></a>
                        <?php endfor; ?>
                        <?php if ($page < $totalPages): ?>
                            <a href="<?= htmlspecialchars($buildUrl(['page' => $page + 1]), ENT_QUOTES, 'UTF-8') ?>">Next →</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="closing-cta">
        <div>
            <h2><?= htmlspecialchars((string) ($cta['heading'] ?? 'Need clarification or proposal advisory on an opportunity?'), ENT_QUOTES, 'UTF-8') ?></h2>
            <p><?= htmlspecialchars((string) ($cta['description'] ?? 'Our institutional advisory desk helps partners assess eligibility, prepare documentation, and structure winning submissions.'), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <a href="<?= htmlspecialchars(url((string) ($cta['button_url'] ?? '/contact')), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) ($cta['button_label'] ?? 'Contact Advisory Desk'), ENT_QUOTES, 'UTF-8') ?> →</a>
    </section>
</main>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('public-tender-filters');
    const search = form?.querySelector('input[name="q"]');
    if (!form || !search) return;
    let timer = 0;
    search.addEventListener('input', () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => form.submit(), 450);
    });
});
</script>
<?php require __DIR__ . '/partials/site-footer.php'; ?>
