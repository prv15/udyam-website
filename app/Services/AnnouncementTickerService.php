<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use PDO;

final class AnnouncementTickerService
{
    public const MODULE_ANNOUNCEMENTS = 'announcements';
    public const MODULE_SETTINGS = 'announcement_settings';
    public const SETTINGS_SLUG = 'ticker-settings';

    public const ALERT_TYPES = [
        'announcement' => 'Announcement',
        'alert' => 'Alert',
        'deadline' => 'Deadline',
        'update' => 'Update',
    ];

    public const GRADIENT_THEMES = [
        'royal_purple' => [
            'label' => 'Royal Purple Gradient',
            'css' => 'linear-gradient(108deg, #1b0947 0%, #3d168b 34%, #6d28d9 68%, #47159c 100%)',
        ],
        'violet_aurora' => [
            'label' => 'Violet Aurora Gradient',
            'css' => 'linear-gradient(108deg, #1e0b4b 0%, #581c87 38%, #7e22ce 72%, #3b0764 100%)',
        ],
        'indigo_amethyst' => [
            'label' => 'Indigo Amethyst Gradient',
            'css' => 'linear-gradient(108deg, #17124f 0%, #4338ca 38%, #7c3aed 72%, #5b21b6 100%)',
        ],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public static function todayDate(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $defaults = [
            'is_enabled' => true,
            'badge_text' => 'Announcements',
            'calling_number' => '',
            'call_prefix' => 'Call',
            'call_suffix' => 'for details',
            'scroll_speed' => 28,
            'pause_on_hover' => true,
            'show_without_alerts' => false,
            'gradient_theme' => 'royal_purple',
        ];

        $stmt = $this->db->prepare(
            'SELECT data FROM admin_records WHERE module = :module AND slug = :slug AND deleted_at IS NULL ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([
            'module' => self::MODULE_SETTINGS,
            'slug' => self::SETTINGS_SLUG,
        ]);
        $raw = $stmt->fetchColumn();
        if (!is_string($raw) || $raw === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $themeKey = (string) ($decoded['gradient_theme'] ?? 'royal_purple');
        if (!array_key_exists($themeKey, self::GRADIENT_THEMES)) {
            $themeKey = 'royal_purple';
        }

        return [
            'is_enabled' => (bool) ($decoded['is_enabled'] ?? true),
            'badge_text' => trim((string) ($decoded['badge_text'] ?? 'Announcements')),
            'calling_number' => trim((string) ($decoded['calling_number'] ?? '')),
            'call_prefix' => trim((string) ($decoded['call_prefix'] ?? 'Call')),
            'call_suffix' => trim((string) ($decoded['call_suffix'] ?? 'for details')),
            'scroll_speed' => max(10, min(90, (int) ($decoded['scroll_speed'] ?? 28))),
            'pause_on_hover' => (bool) ($decoded['pause_on_hover'] ?? true),
            'show_without_alerts' => (bool) ($decoded['show_without_alerts'] ?? false),
            'gradient_theme' => $themeKey,
        ];
    }

    public function saveSettings(array $input, ?int $adminId = null): void
    {
        $themeKey = trim((string) ($input['gradient_theme'] ?? 'royal_purple'));
        if (!array_key_exists($themeKey, self::GRADIENT_THEMES)) {
            $themeKey = 'royal_purple';
        }

        $payload = [
            'is_enabled' => !empty($input['is_enabled']),
            'badge_text' => mb_substr(trim((string) ($input['badge_text'] ?? '')), 0, 50),
            'calling_number' => mb_substr(trim((string) ($input['calling_number'] ?? '')), 0, 40),
            'call_prefix' => mb_substr(trim((string) ($input['call_prefix'] ?? '')), 0, 30),
            'call_suffix' => mb_substr(trim((string) ($input['call_suffix'] ?? '')), 0, 60),
            'scroll_speed' => max(10, min(90, (int) ($input['scroll_speed'] ?? 28))),
            'pause_on_hover' => !empty($input['pause_on_hover']),
            'show_without_alerts' => !empty($input['show_without_alerts']),
            'gradient_theme' => $themeKey,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $existing = $this->db->prepare(
            'SELECT id FROM admin_records WHERE module = :module AND slug = :slug AND deleted_at IS NULL ORDER BY id DESC LIMIT 1'
        );
        $existing->execute([
            'module' => self::MODULE_SETTINGS,
            'slug' => self::SETTINGS_SLUG,
        ]);
        $id = $existing->fetchColumn();

        if ($id) {
            $this->db->prepare(
                "UPDATE admin_records SET title = 'Ticker Settings', status = 'active', data = :data, updated_by = :updated_by, updated_at = NOW() WHERE id = :id"
            )->execute([
                'data' => $json,
                'updated_by' => $adminId,
                'id' => (int) $id,
            ]);
            return;
        }

        $this->db->prepare(
            "INSERT INTO admin_records (module, title, slug, status, sort_order, data, created_by, updated_by)
             VALUES (:module, 'Ticker Settings', :slug, 'active', 0, :data, :created_by, :updated_by)"
        )->execute([
            'module' => self::MODULE_SETTINGS,
            'slug' => self::SETTINGS_SLUG,
            'data' => $json,
            'created_by' => $adminId,
            'updated_by' => $adminId,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allForAdmin(): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM admin_records WHERE module = :module AND deleted_at IS NULL ORDER BY sort_order ASC, created_at DESC, id DESC'
        );
        $stmt->execute(['module' => self::MODULE_ANNOUNCEMENTS]);

        $today = self::todayDate();
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
            $rows[] = $this->hydrate($record, $today);
        }

        return $rows;
    }

    public function findForAdmin(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM admin_records WHERE id = :id AND module = :module AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([
            'id' => $id,
            'module' => self::MODULE_ANNOUNCEMENTS,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrate($row, self::todayDate()) : null;
    }

    /**
     * Returns active announcements valid for today's date (Asia/Kolkata).
     * If visible_till is set, the alert is shown strictly up to and including that date.
     *
     * @return list<array<string, mixed>>
     */
    public function activeForWebsite(?string $todayOverride = null): array
    {
        $today = $todayOverride ?? self::todayDate();
        $stmt = $this->db->prepare(
            "SELECT * FROM admin_records
             WHERE module = :module AND status IN ('active', 'published') AND deleted_at IS NULL
             ORDER BY sort_order ASC, created_at DESC, id DESC"
        );
        $stmt->execute(['module' => self::MODULE_ANNOUNCEMENTS]);

        $active = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
            $item = $this->hydrate($record, $today);
            if (($item['schedule_state'] ?? '') === 'live') {
                $active[] = $item;
            }
        }

        return $active;
    }

    /**
     * @return array{settings: array<string, mixed>, items: list<array<string, mixed>>, theme_css: string, should_render: bool}
     */
    public function publicTickerPayload(?string $todayOverride = null): array
    {
        $settings = $this->settings();
        $items = $settings['is_enabled'] ? $this->activeForWebsite($todayOverride) : [];
        $hasCallInfo = $settings['calling_number'] !== '';
        $shouldRender = $settings['is_enabled']
            && ($items !== [] || ($settings['show_without_alerts'] && ($settings['badge_text'] !== '' || $hasCallInfo)));

        $themeKey = (string) ($settings['gradient_theme'] ?? 'royal_purple');
        $themeCss = self::GRADIENT_THEMES[$themeKey]['css'] ?? self::GRADIENT_THEMES['royal_purple']['css'];

        return [
            'settings' => $settings,
            'items' => $items,
            'theme_css' => $themeCss,
            'should_render' => $shouldRender,
        ];
    }

    public function createAnnouncement(array $input, ?int $adminId = null): int
    {
        $normalized = $this->normalizeAnnouncement($input);
        $stmt = $this->db->prepare(
            'INSERT INTO admin_records (module, title, slug, status, sort_order, data, created_by, updated_by)
             VALUES (:module, :title, NULL, :status, :sort_order, :data, :created_by, :updated_by)'
        );
        $stmt->execute([
            'module' => self::MODULE_ANNOUNCEMENTS,
            'title' => $normalized['title'],
            'status' => $normalized['status'],
            'sort_order' => $normalized['sort_order'],
            'data' => json_encode($normalized['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_by' => $adminId,
            'updated_by' => $adminId,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function updateAnnouncement(int $id, array $input, ?int $adminId = null): void
    {
        $normalized = $this->normalizeAnnouncement($input);
        $this->db->prepare(
            'UPDATE admin_records SET title = :title, status = :status, sort_order = :sort_order, data = :data, updated_by = :updated_by, updated_at = NOW()
             WHERE id = :id AND module = :module AND deleted_at IS NULL'
        )->execute([
            'id' => $id,
            'module' => self::MODULE_ANNOUNCEMENTS,
            'title' => $normalized['title'],
            'status' => $normalized['status'],
            'sort_order' => $normalized['sort_order'],
            'data' => json_encode($normalized['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_by' => $adminId,
        ]);
    }

    public function toggleStatus(int $id, ?int $adminId = null): ?string
    {
        $existing = $this->findForAdmin($id);
        if ($existing === null) {
            return null;
        }
        $nextStatus = in_array($existing['status'], ['active', 'published'], true) ? 'inactive' : 'active';
        $this->db->prepare(
            'UPDATE admin_records SET status = :status, updated_by = :updated_by, updated_at = NOW()
             WHERE id = :id AND module = :module AND deleted_at IS NULL'
        )->execute([
            'id' => $id,
            'module' => self::MODULE_ANNOUNCEMENTS,
            'status' => $nextStatus,
            'updated_by' => $adminId,
        ]);

        return $nextStatus;
    }

    public function deleteAnnouncement(int $id, ?int $adminId = null): void
    {
        $this->db->prepare(
            'UPDATE admin_records SET deleted_at = NOW(), updated_by = :updated_by, updated_at = NOW()
             WHERE id = :id AND module = :module AND deleted_at IS NULL'
        )->execute([
            'id' => $id,
            'module' => self::MODULE_ANNOUNCEMENTS,
            'updated_by' => $adminId,
        ]);
    }

    public static function sanitizeDate(mixed $value): string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if ($dt instanceof \DateTimeImmutable && $dt->format('Y-m-d') === $raw) {
            return $raw;
        }

        return '';
    }

    public static function sanitizeTelHref(string $phone): string
    {
        $clean = preg_replace('/[^0-9+]/', '', $phone) ?? '';
        return $clean !== '' ? 'tel:' . $clean : '#';
    }

    /**
     * @return array{title: string, status: string, sort_order: int, data: array<string, mixed>}
     */
    private function normalizeAnnouncement(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            throw new \InvalidArgumentException('Announcement / alert message is required.');
        }

        $alertType = strtolower(trim((string) ($input['alert_type'] ?? 'announcement')));
        if (!array_key_exists($alertType, self::ALERT_TYPES)) {
            $alertType = 'announcement';
        }

        $visibleFrom = self::sanitizeDate($input['visible_from'] ?? '');
        $visibleTill = self::sanitizeDate($input['visible_till'] ?? '');
        if ($visibleFrom !== '' && $visibleTill !== '' && $visibleTill < $visibleFrom) {
            throw new \InvalidArgumentException('Visible Till Date cannot be earlier than Visible From Date.');
        }

        $linkUrl = mb_substr(trim((string) ($input['link_url'] ?? '')), 0, 500);
        if ($linkUrl !== '' && preg_match('#^(https?://|/|tel:|mailto:)#i', $linkUrl) !== 1) {
            throw new \InvalidArgumentException('Link URL must start with /, https://, http://, tel:, or mailto:.');
        }

        $status = strtolower(trim((string) ($input['status'] ?? 'active')));
        if (!in_array($status, ['active', 'inactive'], true)) {
            $status = 'active';
        }

        return [
            'title' => mb_substr($title, 0, 500),
            'status' => $status,
            'sort_order' => max(0, (int) ($input['sort_order'] ?? 0)),
            'data' => [
                'alert_type' => $alertType,
                'badge_label' => mb_substr(trim((string) ($input['badge_label'] ?? '')), 0, 40),
                'visible_from' => $visibleFrom,
                'visible_till' => $visibleTill,
                'link_url' => $linkUrl,
                'link_label' => mb_substr(trim((string) ($input['link_label'] ?? '')), 0, 50),
                'open_new_tab' => !empty($input['open_new_tab']),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function hydrate(array $record, string $today): array
    {
        $data = json_decode((string) ($record['data'] ?? ''), true);
        $data = is_array($data) ? $data : [];
        $merged = array_merge($record, $data);

        $status = (string) ($merged['status'] ?? 'active');
        $from = self::sanitizeDate($merged['visible_from'] ?? '');
        $till = self::sanitizeDate($merged['visible_till'] ?? '');

        $state = 'live';
        if (!in_array($status, ['active', 'published'], true)) {
            $state = 'inactive';
        } elseif ($from !== '' && $today < $from) {
            $state = 'scheduled';
        } elseif ($till !== '' && $today > $till) {
            $state = 'expired';
        }

        $type = (string) ($merged['alert_type'] ?? 'announcement');
        if (!array_key_exists($type, self::ALERT_TYPES)) {
            $type = 'announcement';
        }
        $customBadge = trim((string) ($merged['badge_label'] ?? ''));

        $merged['alert_type'] = $type;
        $merged['display_badge'] = $customBadge !== '' ? $customBadge : self::ALERT_TYPES[$type];
        $merged['visible_from'] = $from;
        $merged['visible_till'] = $till;
        $merged['link_url'] = trim((string) ($merged['link_url'] ?? ''));
        $merged['link_label'] = trim((string) ($merged['link_label'] ?? ''));
        $merged['open_new_tab'] = !empty($merged['open_new_tab']);
        $merged['schedule_state'] = $state;

        return $merged;
    }
}
