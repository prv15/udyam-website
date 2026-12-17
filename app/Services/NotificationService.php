<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

/**
 * Cross-panel notification gateway with backward-compatible customer alerts and
 * role/user-targeted real-time notifications for Admins and Staff.
 */
final class NotificationService
{
    private ?bool $adminTableAvailable = null;
    private ?bool $realtimeSchemaReady = null;

    public function __construct(private readonly PDO $db)
    {
    }

    public function notifyAdmin(
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?int $customerId = null,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $permissionModule = null,
        ?int $recipientUserId = null,
        ?int $actorUserId = null,
        string $permissionAction = 'view'
    ): void {
        if (!$this->adminTableExists()) {
            return;
        }
        $module = $permissionModule ?? $this->inferModuleFromType($type, $actionUrl);

        if ($this->ensureRealtimeSchema()) {
            $statement = $this->db->prepare(
                'INSERT INTO admin_notifications
                 (type, permission_module, permission_action, title, message, action_url, customer_id, recipient_user_id, actor_user_id, source_type, source_id)
                 VALUES (:type, :perm_mod, :perm_act, :type_title, :message, :url, :customer, :recipient, :actor, :source_type, :source_id)'
            );
            $statement->execute([
                'type' => mb_substr($type, 0, 80),
                'perm_mod' => mb_substr($module, 0, 80),
                'perm_act' => mb_substr($permissionAction ?: 'view', 0, 40),
                'type_title' => mb_substr($title, 0, 255),
                'message' => $message,
                'url' => $actionUrl,
                'customer' => $customerId,
                'recipient' => $recipientUserId,
                'actor' => $actorUserId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
            ]);
            return;
        }

        $statement = $this->db->prepare(
            'INSERT INTO admin_notifications (type,title,message,action_url,customer_id,source_type,source_id)
             VALUES (:type,:title,:message,:url,:customer,:source_type,:source_id)'
        );
        $statement->execute([
            'type' => mb_substr($type, 0, 80),
            'title' => mb_substr($title, 0, 255),
            'message' => $message,
            'url' => $actionUrl,
            'customer' => $customerId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ]);
    }

    public function notifyUser(
        int $recipientUserId,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?int $actorUserId = null,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $permissionModule = null
    ): void {
        $this->notifyAdmin(
            $type,
            $title,
            $message,
            $actionUrl,
            null,
            $sourceType,
            $sourceId,
            $permissionModule,
            $recipientUserId > 0 ? $recipientUserId : null,
            $actorUserId
        );
    }

    public function notifyRoleModule(
        string $permissionModule,
        string $type,
        string $title,
        string $message,
        ?string $actionUrl = null,
        string $permissionAction = 'view',
        ?int $actorUserId = null,
        ?string $sourceType = null,
        ?int $sourceId = null
    ): void {
        $this->notifyAdmin(
            $type,
            $title,
            $message,
            $actionUrl,
            null,
            $sourceType,
            $sourceId,
            $permissionModule,
            null,
            $actorUserId,
            $permissionAction
        );
    }

    public function notifyCustomer(int $customerId, string $type, string $title, string $message, ?string $actionUrl = null): void
    {
        $allowed = ['subscription', 'invoice', 'application', 'announcement', 'document_request', 'general'];
        if (!in_array($type, $allowed, true)) {
            $type = 'general';
        }
        $statement = $this->db->prepare('INSERT INTO customer_notifications(customer_id,type,title,message,action_url) VALUES(?,?,?,?,?)');
        $statement->execute([$customerId, $type, mb_substr($title, 0, 255), $message, $actionUrl]);
    }

    /**
     * Fetch inbox tailored to the current user:
     * - Admins receive ALL notifications.
     * - Staff receive notifications addressed directly to them (`recipient_user_id = user.id`),
     *   staff-wide broadcasts (`permission_module = 'self_notifications'`), OR role-matched notifications
     *   where `$perms->can($user, permission_module, permission_action)` is true.
     */
    public function inboxForUser(
        array $user,
        PermissionService $perms,
        int $limit = 50,
        bool $unreadOnly = false,
        string $category = 'all',
        string $q = ''
    ): array {
        if (!$this->adminTableExists()) {
            return [];
        }
        $hasRealtime = $this->ensureRealtimeSchema();
        $userId = (int) ($user['id'] ?? 0);
        $isAdmin = ($user['user_type'] ?? '') === 'admin';

        if (!$hasRealtime) {
            return $isAdmin ? $this->adminInbox($limit, $unreadOnly) : [];
        }

        $fetchLimit = $isAdmin ? max(1, min(120, $limit)) : 160;
        $sql = "SELECT n.*,
                       u.first_name, u.last_name, cp.company_name,
                       CONCAT_WS(' ', act.first_name, act.last_name) AS actor_name,
                       COALESCE(st.read_at, NULL) AS user_read_at,
                       st.deleted_at AS user_deleted_at
                FROM admin_notifications n
                LEFT JOIN users u ON u.id = n.customer_id
                LEFT JOIN customer_profiles cp ON cp.user_id = n.customer_id
                LEFT JOIN users act ON act.id = n.actor_user_id
                LEFT JOIN admin_notification_user_states st ON st.notification_id = n.id AND st.user_id = :uid
                WHERE n.deleted_at IS NULL
                  AND st.deleted_at IS NULL";

        $params = ['uid' => $userId];
        if (!$isAdmin) {
            $sql .= ' AND (n.recipient_user_id = :uid_rec OR n.recipient_user_id IS NULL)';
            $params['uid_rec'] = $userId;
        }
        if (($qClean = trim($q)) !== '') {
            $sql .= ' AND (n.title LIKE :q1 OR n.message LIKE :q2)';
            $params['q1'] = '%' . $qClean . '%';
            $params['q2'] = '%' . $qClean . '%';
        }
        $sql .= ' ORDER BY n.id DESC LIMIT :lim';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $fetchLimit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $filtered = [];
        foreach ($rows as $row) {
            if (!$this->userCanSeeRow($row, $user, $perms)) {
                continue;
            }
            $effectiveRead = $row['user_read_at'] ?: ($isAdmin && (int) ($row['recipient_user_id'] ?? 0) === 0 ? $row['read_at'] : null);
            $row['read_at'] = $effectiveRead;
            $row['effective_module'] = $this->effectiveModule($row);

            if ($unreadOnly && !empty($effectiveRead)) {
                continue;
            }
            if ($category !== 'all' && $category !== 'unread' && !$this->matchesCategory($row['effective_module'], (string) $row['type'], $category)) {
                continue;
            }
            $filtered[] = $row;
            if (count($filtered) >= $limit) {
                break;
            }
        }

        return $filtered;
    }

    public function unreadCountForUser(array $user, PermissionService $perms): int
    {
        if (!$this->adminTableExists()) {
            return 0;
        }
        if (!$this->ensureRealtimeSchema()) {
            return ($user['user_type'] ?? '') === 'admin' ? $this->adminUnreadCount() : 0;
        }
        return count($this->inboxForUser($user, $perms, 100, true));
    }

    public function markReadForUser(int $notificationId, array $user): void
    {
        if (!$this->adminTableExists() || $notificationId < 1) {
            return;
        }
        $userId = (int) ($user['id'] ?? 0);
        if (!$this->ensureRealtimeSchema() || $userId < 1) {
            $this->markAdminRead($notificationId);
            return;
        }
        $now = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            'INSERT INTO admin_notification_user_states (notification_id, user_id, read_at)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE read_at = COALESCE(read_at, VALUES(read_at))'
        );
        $stmt->execute([$notificationId, $userId, $now]);
    }

    public function markAllReadForUser(array $user, PermissionService $perms): void
    {
        if (!$this->adminTableExists()) {
            return;
        }
        $userId = (int) ($user['id'] ?? 0);
        if (!$this->ensureRealtimeSchema() || $userId < 1) {
            $this->markAllAdminRead();
            return;
        }
        $unread = $this->inboxForUser($user, $perms, 120, true);
        if ($unread === []) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            'INSERT INTO admin_notification_user_states (notification_id, user_id, read_at)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE read_at = COALESCE(read_at, VALUES(read_at))'
        );
        foreach ($unread as $row) {
            $stmt->execute([(int) $row['id'], $userId, $now]);
        }
    }

    public function deleteForUser(int $notificationId, array $user): void
    {
        if (!$this->adminTableExists() || $notificationId < 1) {
            return;
        }
        $userId = (int) ($user['id'] ?? 0);
        if (!$this->ensureRealtimeSchema() || $userId < 1) {
            $this->deleteAdmin($notificationId);
            return;
        }
        $now = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            'INSERT INTO admin_notification_user_states (notification_id, user_id, deleted_at)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE deleted_at = VALUES(deleted_at)'
        );
        $stmt->execute([$notificationId, $userId, $now]);
    }

    public function adminInbox(int $limit = 12, bool $unreadOnly = false): array
    {
        if (!$this->adminTableExists()) {
            return [];
        }
        $where = 'n.deleted_at IS NULL' . ($unreadOnly ? ' AND n.read_at IS NULL' : '');
        $statement = $this->db->prepare(
            "SELECT n.*,u.first_name,u.last_name,cp.company_name
             FROM admin_notifications n
             LEFT JOIN users u ON u.id=n.customer_id
             LEFT JOIN customer_profiles cp ON cp.user_id=n.customer_id
             WHERE {$where} ORDER BY n.created_at DESC LIMIT :limit"
        );
        $statement->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }

    public function adminUnreadCount(): int
    {
        if (!$this->adminTableExists()) {
            return 0;
        }
        return (int) $this->db->query('SELECT COUNT(*) FROM admin_notifications WHERE deleted_at IS NULL AND read_at IS NULL')->fetchColumn();
    }

    public function markAdminRead(int $id): void
    {
        if (!$this->adminTableExists()) {
            return;
        }
        $this->db->prepare('UPDATE admin_notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=? AND deleted_at IS NULL')->execute([$id]);
    }

    public function markAllAdminRead(): void
    {
        if (!$this->adminTableExists()) {
            return;
        }
        $this->db->exec('UPDATE admin_notifications SET read_at=NOW() WHERE read_at IS NULL AND deleted_at IS NULL');
    }

    public function deleteAdmin(int $id): void
    {
        if (!$this->adminTableExists()) {
            return;
        }
        $this->db->prepare('UPDATE admin_notifications SET deleted_at=NOW() WHERE id=?')->execute([$id]);
    }

    public function inferModuleFromType(string $type, ?string $actionUrl = null): string
    {
        $t = strtolower(trim($type));
        $url = strtolower((string) $actionUrl);

        if (str_contains($t, 'todo') || str_contains($url, '/operations/todos')) {
            return 'todos';
        }
        if (str_contains($t, 'roster') || str_contains($url, '/operations/roster')) {
            return 'roster';
        }
        if (str_contains($t, 'leave') || str_contains($url, '/admin/leave')) {
            return 'leave';
        }
        if (str_contains($t, 'attendance') || str_contains($t, 'punch') || str_contains($t, 'idle') || str_contains($t, 'overtime') || str_contains($url, '/attendance')) {
            return 'attendance';
        }
        if (str_contains($t, 'payment') || str_contains($t, 'invoice') || str_contains($t, 'billing')) {
            return 'billing';
        }
        if (str_contains($t, 'subscription')) {
            return 'subscriptions';
        }
        if (str_contains($t, 'application') || str_contains($t, 'request')) {
            return 'applications';
        }
        if (str_contains($t, 'document') || str_contains($t, 'folder')) {
            return 'documents';
        }
        if (str_contains($t, 'mou') || str_contains($t, 'partner') || str_contains($t, 'customer') || str_contains($t, 'turnover') || str_contains($t, 'rating')) {
            return 'customers';
        }
        if (str_contains($t, 'contact')) {
            return 'contact_messages';
        }
        if (str_contains($t, 'announcement')) {
            return 'announcements';
        }
        if (str_contains($t, 'tender')) {
            return 'tenders';
        }
        return 'administration';
    }

    public function ensureRealtimeSchema(): bool
    {
        if ($this->realtimeSchemaReady !== null) {
            return $this->realtimeSchemaReady;
        }
        if (!$this->adminTableExists()) {
            return $this->realtimeSchemaReady = false;
        }

        try {
            $cols = $this->db->query('SHOW COLUMNS FROM admin_notifications')->fetchAll(PDO::FETCH_COLUMN);
            $needed = [
                'recipient_user_id' => 'ALTER TABLE admin_notifications ADD COLUMN recipient_user_id BIGINT UNSIGNED NULL AFTER customer_id',
                'actor_user_id' => 'ALTER TABLE admin_notifications ADD COLUMN actor_user_id BIGINT UNSIGNED NULL AFTER recipient_user_id',
                'permission_module' => 'ALTER TABLE admin_notifications ADD COLUMN permission_module VARCHAR(80) NULL AFTER type',
                'permission_action' => "ALTER TABLE admin_notifications ADD COLUMN permission_action VARCHAR(40) NULL DEFAULT 'view' AFTER permission_module",
            ];
            foreach ($needed as $col => $ddl) {
                if (!in_array($col, $cols, true)) {
                    $this->db->exec($ddl);
                }
            }

            $this->db->exec(
                'CREATE TABLE IF NOT EXISTS admin_notification_user_states (
                    notification_id BIGINT UNSIGNED NOT NULL,
                    user_id BIGINT UNSIGNED NOT NULL,
                    read_at DATETIME NULL,
                    deleted_at DATETIME NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (notification_id, user_id),
                    INDEX idx_notif_user_state (user_id, deleted_at, read_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );

            return $this->realtimeSchemaReady = true;
        } catch (PDOException) {
            return $this->realtimeSchemaReady = false;
        }
    }

    private function userCanSeeRow(array $row, array $user, PermissionService $perms): bool
    {
        if (($user['user_type'] ?? '') === 'admin') {
            return true;
        }
        $userId = (int) ($user['id'] ?? 0);
        $recipientId = (int) ($row['recipient_user_id'] ?? 0);
        if ($recipientId > 0) {
            return $recipientId === $userId;
        }
        $module = $this->effectiveModule($row);
        $action = (string) ($row['permission_action'] ?: 'view');
        if ($module === 'self_notifications') {
            return true;
        }
        return $perms->can($user, $module, $action);
    }

    private function effectiveModule(array $row): string
    {
        $mod = trim((string) ($row['permission_module'] ?? ''));
        if ($mod !== '') {
            return $mod;
        }
        return $this->inferModuleFromType((string) ($row['type'] ?? ''), (string) ($row['action_url'] ?? ''));
    }

    private function matchesCategory(string $module, string $type, string $category): bool
    {
        return match ($category) {
            'tasks' => in_array($module, ['todos', 'roster'], true) || str_contains($type, 'todo') || str_contains($type, 'roster'),
            'hr' => in_array($module, ['attendance', 'leave'], true),
            'partners' => in_array($module, ['customers', 'applications', 'documents', 'subscriptions', 'billing'], true),
            'direct' => $module === 'self_notifications' || str_contains($type, 'direct') || str_contains($type, 'broadcast'),
            default => true,
        };
    }

    private function adminTableExists(): bool
    {
        if ($this->adminTableAvailable !== null) {
            return $this->adminTableAvailable;
        }
        try {
            $statement = $this->db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name="admin_notifications"');
            $statement->execute();
            return $this->adminTableAvailable = (int) $statement->fetchColumn() > 0;
        } catch (PDOException) {
            return $this->adminTableAvailable = false;
        }
    }
}
