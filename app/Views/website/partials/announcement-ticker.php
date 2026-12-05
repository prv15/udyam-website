<?php

declare(strict_types=1);

use App\Config\Database;
use App\Services\AnnouncementTickerService;

try {
    $tickerPayload = (new AnnouncementTickerService(Database::connection()))->publicTickerPayload();
} catch (\Throwable) {
    return;
}

if (empty($tickerPayload['should_render'])) {
    return;
}

$tickerSettings = $tickerPayload['settings'];
$tickerItems = $tickerPayload['items'];
$tickerThemeCss = (string) $tickerPayload['theme_css'];
$badgeText = trim((string) ($tickerSettings['badge_text'] ?? ''));
$callingNumber = trim((string) ($tickerSettings['calling_number'] ?? ''));
$callPrefix = trim((string) ($tickerSettings['call_prefix'] ?? ''));
$callSuffix = trim((string) ($tickerSettings['call_suffix'] ?? ''));
$scrollSpeed = max(10, min(90, (int) ($tickerSettings['scroll_speed'] ?? 28)));
$pauseHover = !empty($tickerSettings['pause_on_hover']);

$repeatedItems = [];
if ($tickerItems !== []) {
    $repeatCount = max(1, (int) ceil(4 / count($tickerItems)));
    for ($i = 0; $i < $repeatCount; $i++) {
        foreach ($tickerItems as $entry) {
            $repeatedItems[] = $entry;
        }
    }
}
?>
<section
    class="udyam-announcement-ticker<?= $pauseHover ? ' is-pause-hover' : '' ?>"
    style="--ticker-bg: <?= htmlspecialchars($tickerThemeCss, ENT_QUOTES, 'UTF-8') ?>; --ticker-speed: <?= $scrollSpeed ?>s;"
    aria-label="<?= htmlspecialchars($badgeText !== '' ? $badgeText : 'Website announcements', ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="udyam-ticker-inner">
        <?php if ($badgeText !== '' || $callingNumber !== ''): ?>
            <div class="udyam-ticker-left">
                <?php if ($badgeText !== ''): ?>
                    <span class="udyam-ticker-badge">
                        <span class="udyam-ticker-dot" aria-hidden="true"></span>
                        <span><?= htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                <?php endif; ?>

                <?php if ($callingNumber !== ''): ?>
                    <a class="udyam-ticker-call" href="<?= htmlspecialchars(AnnouncementTickerService::sanitizeTelHref($callingNumber), ENT_QUOTES, 'UTF-8') ?>">
                        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        <span class="udyam-ticker-call-copy">
                            <?php if ($callPrefix !== ''): ?><span class="udyam-ticker-call-muted"><?= htmlspecialchars($callPrefix, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                            <strong><?= htmlspecialchars($callingNumber, ENT_QUOTES, 'UTF-8') ?></strong>
                            <?php if ($callSuffix !== ''): ?><span class="udyam-ticker-call-muted"><?= htmlspecialchars($callSuffix, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                        </span>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($repeatedItems !== []): ?>
            <div class="udyam-ticker-viewport">
                <div class="udyam-ticker-track">
                    <?php for ($copy = 0; $copy < 2; $copy++): ?>
                        <div class="udyam-ticker-group"<?= $copy === 1 ? ' aria-hidden="true"' : '' ?>>
                            <?php foreach ($repeatedItems as $item): ?>
                                <div class="udyam-ticker-item">
                                    <span class="udyam-ticker-pill type-<?= htmlspecialchars((string) $item['alert_type'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) $item['display_badge'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <span class="udyam-ticker-text"><?= htmlspecialchars((string) $item['title'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if (!empty($item['link_url'])): ?>
                                        <a
                                            class="udyam-ticker-cta"
                                            href="<?= htmlspecialchars(url((string) $item['link_url']), ENT_QUOTES, 'UTF-8') ?>"
                                            <?= $copy === 1 ? 'tabindex="-1"' : '' ?>
                                            <?= !empty($item['open_new_tab']) ? 'target="_blank" rel="noopener"' : '' ?>
                                        >
                                            <?= htmlspecialchars(!empty($item['link_label']) ? (string) $item['link_label'] : 'View Details', ENT_QUOTES, 'UTF-8') ?> <span aria-hidden="true">→</span>
                                        </a>
                                    <?php endif; ?>
                                    <span class="udyam-ticker-sep" aria-hidden="true">◆</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
