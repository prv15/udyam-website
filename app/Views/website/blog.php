<?php
$article = is_array($article ?? null) ? $article : [];
$related = is_array($related ?? null) ? $related : [];
$titleText = (string) ($article['title'] ?? 'Insight');
$category = (string) ($article['category'] ?? 'Insight');
$excerpt = trim((string) ($article['excerpt'] ?? ''));
$content = trim((string) ($article['content'] ?? ''));
$publishedRaw = trim((string) ($article['published_at'] ?? $article['created_at'] ?? ''));
$publishedLabel = '';
if ($publishedRaw !== '') {
    try {
        $publishedLabel = (new DateTimeImmutable($publishedRaw))->format('d M Y');
    } catch (Throwable) {
        $publishedLabel = $publishedRaw;
    }
}
$heroImg = trim((string) ($article['featured_image'] ?? ''));
if ($heroImg !== '' && !str_starts_with($heroImg, 'http')) {
    $heroImg = url($heroImg);
}
?>
<?php require __DIR__ . '/partials/site-header.php'; ?>
<main class="sectioned-page page-blog-detail">
    <section class="inner-hero<?= $heroImg !== '' ? ' has-background' : '' ?>"<?php if ($heroImg !== ''): ?> style="background-image:url('<?= htmlspecialchars($heroImg, ENT_QUOTES, 'UTF-8') ?>')"<?php endif; ?>>
        <div class="inner-hero-content">
            <small><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?><?= $publishedLabel !== '' ? ' · ' . htmlspecialchars($publishedLabel, ENT_QUOTES, 'UTF-8') : '' ?></small>
            <h1><?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?></h1>
            <?php if ($excerpt !== ''): ?><p><?= nl2br(htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8')) ?></p><?php endif; ?>
            <div class="inner-hero-actions">
                <a class="primary" href="<?= htmlspecialchars(url('/knowledge-centre'), ENT_QUOTES, 'UTF-8') ?>">← Back to Knowledge Centre</a>
                <a class="secondary consultation-trigger" href="<?= htmlspecialchars(url('/contact'), ENT_QUOTES, 'UTF-8') ?>">Book Consultation <span>→</span></a>
            </div>
        </div>
    </section>

    <section class="inner-section" style="max-width:920px;margin:0 auto">
        <article class="content-block" style="display:block;padding:clamp(24px,4vw,44px);background:#fff;border:1px solid #e6ebf5;border-radius:20px;box-shadow:0 16px 40px rgba(15,23,42,.06)">
            <?php if ($content !== ''): ?>
                <div style="font-size:1.03rem;line-height:1.85;color:#27364f">
                    <?= str_contains($content, '<') ? $content : nl2br(htmlspecialchars($content, ENT_QUOTES, 'UTF-8')) ?>
                </div>
            <?php elseif ($excerpt !== ''): ?>
                <p style="font-size:1.06rem;line-height:1.85;color:#27364f;margin:0 0 18px"><?= nl2br(htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8')) ?></p>
                <p style="font-size:.98rem;line-height:1.8;color:#52637d;margin:0">For a detailed advisory briefing, sector benchmark note, or customized implementation roadmap on this topic, connect with the Udyam Ventures advisory team.</p>
            <?php else: ?>
                <p style="font-size:1rem;line-height:1.8;color:#52637d;margin:0">Connect with our advisory team for full research notes and execution guidance on <?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?>.</p>
            <?php endif; ?>
        </article>
    </section>

    <?php if ($related !== []): ?>
        <section class="knowledge-section" style="padding-top:10px">
            <div class="section-heading">
                <small>Keep Reading</small>
                <h2>More Insights from Udyam Ventures</h2>
            </div>
            <div class="insight-grid">
                <?php foreach ($related as $item): ?>
                    <article>
                        <small><?= htmlspecialchars((string) ($item['category'] ?? 'Insight'), ENT_QUOTES, 'UTF-8') ?></small>
                        <h3><?= htmlspecialchars((string) ($item['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h3>
                        <p><?= htmlspecialchars((string) ($item['excerpt'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                        <a href="<?= htmlspecialchars(url('/blog/' . ($item['slug'] ?? $item['id'])), ENT_QUOTES, 'UTF-8') ?>">Read Insight →</a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="closing-cta">
        <div>
            <h2>Need advisory support on this topic?</h2>
            <p>Speak directly with our institutional advisory specialists for practical next steps.</p>
        </div>
        <a class="consultation-trigger" href="<?= htmlspecialchars(url('/contact'), ENT_QUOTES, 'UTF-8') ?>">Book Consultation →</a>
    </section>
</main>
<?php require __DIR__ . '/partials/site-footer.php'; ?>
