<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\Database;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Unified backend service for Staff Attendance (Punch In/Out & Payroll Timesheets),
 * Work Roster Calendar, To-Do & Daily Work Logs, and Leave / Unavailability Management.
 */
final class HrOperationsService
{
    public const WORK_MODES = [
        'office' => 'Office',
        'remote' => 'Remote / WFH',
        'field' => 'Field Visit',
    ];

    public const WORK_CATEGORIES = [
        'operations' => 'Operations',
        'client_work' => 'Partner / Client Work',
        'tender' => 'Tender / Proposal',
        'meeting' => 'Meetings & Coordination',
        'field_visit' => 'Field Visit',
        'admin' => 'Internal Admin',
        'general' => 'General Task',
    ];

    public const PRIORITIES = [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'urgent' => 'Urgent',
    ];

    public const TODO_STATUSES = [
        'pending' => 'Pending',
        'in_progress' => 'In Progress',
        'blocked' => 'Blocked',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    public const ROSTER_STATUSES = [
        'scheduled' => 'Scheduled',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    public const LEAVE_TYPES = [
        'unavailability' => 'Unavailable for Work',
        'casual' => 'Casual Leave',
        'sick' => 'Sick / Medical Leave',
        'earned' => 'Earned / Privilege Leave',
        'half_day' => 'Half Day Leave',
        'comp_off' => 'Compensatory Off',
    ];

    public const RECONCILE_STATUSES = [
        'draft' => 'Draft',
        'verified' => 'Verified',
        'locked_for_payroll' => 'Locked for Payroll',
    ];

    private static bool $schemaEnsured = false;

    public function __construct(
        private readonly PDO $db,
        private readonly AuditService $audit,
        private readonly NotificationService $notifications
    ) {
        $this->ensureSchema();
    }

    public static function instance(): self
    {
        $db = Database::connection();
        return new self($db, new AuditService($db), new NotificationService($db));
    }

    public function ensureSchema(): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        self::$schemaEnsured = true;

        $sqlFile = BASE_PATH . '/database/migrations/20261212_staff_operations_hr.sql';
        if (is_file($sqlFile)) {
            $sql = (string) file_get_contents($sqlFile);
            $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                $this->db->exec($statement);
            }
        }

        $colStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='hr_exempt'"
        );
        $colStmt->execute();
        if ((int) $colStmt->fetchColumn() === 0) {
            $this->db->exec('ALTER TABLE users ADD COLUMN hr_exempt TINYINT(1) NOT NULL DEFAULT 0 AFTER employment_status');
        }

        try {
            $sessCols = $this->db->query('SHOW COLUMNS FROM staff_attendance_sessions')->fetchAll(PDO::FETCH_COLUMN);
            $sessAlters = [
                'last_activity_at' => 'ALTER TABLE staff_attendance_sessions ADD COLUMN last_activity_at DATETIME NULL AFTER punched_in_at',
                'close_reason' => "ALTER TABLE staff_attendance_sessions ADD COLUMN close_reason VARCHAR(40) NOT NULL DEFAULT 'manual' AFTER source",
                'is_overtime' => 'ALTER TABLE staff_attendance_sessions ADD COLUMN is_overtime TINYINT(1) NOT NULL DEFAULT 0 AFTER close_reason',
                'overtime_until' => 'ALTER TABLE staff_attendance_sessions ADD COLUMN overtime_until DATETIME NULL AFTER is_overtime',
                'overtime_reason' => 'ALTER TABLE staff_attendance_sessions ADD COLUMN overtime_reason VARCHAR(500) NULL AFTER overtime_until',
                'overtime_requested_at' => 'ALTER TABLE staff_attendance_sessions ADD COLUMN overtime_requested_at DATETIME NULL AFTER overtime_reason',
            ];
            foreach ($sessAlters as $col => $ddl) {
                if (!in_array($col, $sessCols, true)) {
                    $this->db->exec($ddl);
                }
            }

            $this->db->exec(
                "CREATE TABLE IF NOT EXISTS staff_attendance_offline_logs (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    staff_user_id BIGINT UNSIGNED NOT NULL,
                    session_id BIGINT UNSIGNED NULL,
                    work_date DATE NOT NULL,
                    offline_started_at DATETIME NOT NULL,
                    offline_ended_at DATETIME NULL,
                    duration_seconds INT UNSIGNED NOT NULL DEFAULT 0,
                    reason VARCHAR(40) NOT NULL DEFAULT 'inactivity',
                    note VARCHAR(500) NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_hr_offline_staff_date (staff_user_id, work_date, offline_started_at),
                    INDEX idx_hr_offline_open (staff_user_id, offline_ended_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            $this->notifications->ensureRealtimeSchema();
        } catch (Throwable) {
            // Best-effort additive bootstrap; System Updates also applies 20261217 migration SQL cleanly.
        }
    }

    public function attendanceSettings(): array
    {
        return (new AttendanceSettingsService($this->db))->get();
    }

    public function isExempt(array $user): bool
    {
        if (($user['user_type'] ?? '') === 'admin') {
            return true;
        }
        if (($user['user_type'] ?? '') !== 'staff') {
            return true;
        }
        $userId = (int) ($user['id'] ?? 0);
        if ($userId < 1) {
            return false;
        }
        $stmt = $this->db->prepare('SELECT hr_exempt FROM users WHERE id=? LIMIT 1');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn() === 1;
    }

    public function topbarStatus(array $user): array
    {
        $userId = (int) ($user['id'] ?? 0);
        $isAdmin = ($user['user_type'] ?? '') === 'admin';
        $exempt = $this->isExempt($user);
        $today = date('Y-m-d');

        $openSession = null;
        $todayCompletedSeconds = 0;
        $activeSeconds = 0;
        $todayRoster = [];
        $todayTodosCount = 0;
        $todayApprovedLeave = null;

        if ($userId > 0 && ($user['user_type'] ?? '') === 'staff') {
            $openStmt = $this->db->prepare(
                'SELECT * FROM staff_attendance_sessions WHERE staff_user_id=? AND punched_out_at IS NULL ORDER BY punched_in_at DESC LIMIT 1'
            );
            $openStmt->execute([$userId]);
            $openSession = $openStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $sumStmt = $this->db->prepare(
                'SELECT COALESCE(SUM(duration_seconds), 0) FROM staff_attendance_sessions WHERE staff_user_id=? AND work_date=? AND punched_out_at IS NOT NULL'
            );
            $sumStmt->execute([$userId, $today]);
            $todayCompletedSeconds = (int) $sumStmt->fetchColumn();

            if ($openSession !== null) {
                $activeSeconds = max(0, time() - strtotime((string) $openSession['punched_in_at']));
            }

            $rosterStmt = $this->db->prepare(
                "SELECT id, title, start_time, end_time, work_mode, status FROM staff_roster_entries
                 WHERE staff_user_id=? AND roster_date=? AND deleted_at IS NULL AND status<>'cancelled'
                 ORDER BY COALESCE(start_time,'23:59:59') ASC LIMIT 4"
            );
            $rosterStmt->execute([$userId, $today]);
            $todayRoster = $rosterStmt->fetchAll(PDO::FETCH_ASSOC);

            $todoStmt = $this->db->prepare(
                "SELECT COUNT(*) FROM staff_todos WHERE staff_user_id=? AND deleted_at IS NULL AND status IN ('pending','in_progress','blocked') AND (work_date=? OR due_date<=?)"
            );
            $todoStmt->execute([$userId, $today, $today]);
            $todayTodosCount = (int) $todoStmt->fetchColumn();

            $leaveStmt = $this->db->prepare(
                "SELECT leave_type, day_part FROM staff_leave_requests WHERE staff_user_id=? AND status='approved' AND ? BETWEEN start_date AND end_date LIMIT 1"
            );
            $leaveStmt->execute([$userId, $today]);
            $todayApprovedLeave = $leaveStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $pendingLeavesCount = 0;
        if ($isAdmin) {
            $pendingLeavesCount = (int) $this->db->query("SELECT COUNT(*) FROM staff_leave_requests WHERE status='pending'")->fetchColumn();
        }

        $isOnline = $exempt || $openSession !== null;
        $settings = $this->attendanceSettings();
        $nowIst = AttendanceSettingsService::nowIst();
        $autoPunchOutAtMs = null;
        $overtimeCutoffLabel = null;
        $canDeclareOvertime = false;
        if (!$exempt && $openSession !== null) {
            $workDate = (string) ($openSession['work_date'] ?? $today);
            $officeEndDt = AttendanceSettingsService::officeEndForDate($workDate, $settings);
            $cutoffDt = AttendanceSettingsService::overtimeCutoffForDate($workDate, $settings);
            $overtimeCutoffLabel = $cutoffDt->format('h:i A') . ' IST';
            $canDeclareOvertime = empty($openSession['is_overtime']) && $nowIst <= $cutoffDt;

            if (!empty($settings['auto_punchout_enabled'])) {
                if (!empty($openSession['is_overtime']) && !empty($openSession['overtime_until'])) {
                    $otDt = new DateTimeImmutable((string) $openSession['overtime_until'], new \DateTimeZone(AttendanceSettingsService::TIMEZONE));
                    $autoPunchOutAtMs = $otDt->getTimestamp() * 1000;
                } elseif (strtotime((string) $openSession['punched_in_at']) < $officeEndDt->getTimestamp()) {
                    $autoPunchOutAtMs = $officeEndDt->getTimestamp() * 1000;
                }
            }
        }

        return [
            'is_admin' => $isAdmin,
            'is_exempt' => $exempt,
            'is_online' => $isOnline,
            'active_session' => $openSession,
            'session_elapsed_seconds' => $activeSeconds,
            'today_total_seconds' => $todayCompletedSeconds + $activeSeconds,
            'today_roster' => $todayRoster,
            'today_todos_count' => $todayTodosCount,
            'today_leave' => $todayApprovedLeave,
            'pending_leaves_count' => $pendingLeavesCount,
            'today_date' => $today,
            'server_time_label' => $nowIst->format('d M Y, h:i A') . ' IST',
            'server_now_ms' => $nowIst->getTimestamp() * 1000,
            'auto_punchout_at_ms' => $autoPunchOutAtMs,
            'overtime_cutoff_label' => $overtimeCutoffLabel,
            'can_declare_overtime' => $canDeclareOvertime,
            'office_end_label' => AttendanceSettingsService::officeEndForDate($today, $settings)->format('h:i A') . ' IST',
        ];
    }

    public function staffDirectoryOptions(): array
    {
        return $this->db->query(
            "SELECT id, COALESCE(NULLIF(display_name,''), CONCAT_WS(' ', first_name, last_name)) AS name, employee_code, designation, department, employment_status, hr_exempt
             FROM users
             WHERE user_type='staff' AND deleted_at IS NULL
             ORDER BY name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function assignableUserOptions(): array
    {
        return $this->db->query(
            "SELECT id, COALESCE(NULLIF(display_name,''), CONCAT_WS(' ', first_name, last_name)) AS name,
                    user_type, employee_code, designation, department
             FROM users
             WHERE user_type IN ('admin','staff') AND status='active' AND deleted_at IS NULL
             ORDER BY CASE WHEN user_type='admin' THEN 0 ELSE 1 END, name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function partnerOptions(): array
    {
        return $this->db->query(
            "SELECT id, title FROM admin_records WHERE module='customers' AND deleted_at IS NULL ORDER BY title ASC LIMIT 300"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // -------------------------------------------------------------------------
    // Attendance (Punch In / Punch Out / Payroll Reconciliation)
    // -------------------------------------------------------------------------

    public function punchIn(int $staffUserId, string $workMode = 'office', string $note = ''): array
    {
        $this->enforceActiveSessionPolicies(['id' => $staffUserId, 'user_type' => 'staff']);
        $open = $this->openSession($staffUserId);
        if ($open !== null) {
            return $open;
        }

        if (!array_key_exists($workMode, self::WORK_MODES)) {
            $workMode = 'office';
        }
        $nowIst = AttendanceSettingsService::nowIst();
        $now = $nowIst->format('Y-m-d H:i:s');
        $today = $nowIst->format('Y-m-d');
        $cleanNote = mb_substr(trim($note), 0, 500);

        $stmt = $this->db->prepare(
            "INSERT INTO staff_attendance_sessions (staff_user_id, work_date, punched_in_at, last_activity_at, work_mode, punch_in_note, source)
             VALUES (?, ?, ?, ?, ?, ?, 'self')"
        );
        $stmt->execute([$staffUserId, $today, $now, $now, $workMode, $cleanNote !== '' ? $cleanNote : null]);
        $id = (int) $this->db->lastInsertId();

        // Close any open inactivity offline log period now that the employee is back online.
        $openOffStmt = $this->db->prepare('SELECT id, offline_started_at FROM staff_attendance_offline_logs WHERE staff_user_id=? AND offline_ended_at IS NULL');
        $openOffStmt->execute([$staffUserId]);
        foreach ($openOffStmt->fetchAll(PDO::FETCH_ASSOC) as $off) {
            $offDur = max(0, strtotime($now) - strtotime((string) $off['offline_started_at']));
            $this->db->prepare('UPDATE staff_attendance_offline_logs SET offline_ended_at=?, duration_seconds=? WHERE id=?')
                ->execute([$now, $offDur, (int) $off['id']]);
        }

        $this->logStaffActivity($staffUserId, $staffUserId, 'punch_in', 'Punched in (' . self::WORK_MODES[$workMode] . ') at ' . $nowIst->format('h:i A') . ' IST.', [
            'session_id' => $id,
            'work_mode' => $workMode,
            'work_date' => $today,
        ]);
        $this->audit->log($staffUserId, 'punch_in', 'attendance', 'attendance_session', $id, ['work_mode' => $workMode]);

        return $this->openSession($staffUserId) ?? ['id' => $id, 'punched_in_at' => $now, 'work_date' => $today];
    }

    public function punchOut(int $staffUserId, string $note = '', string $closeReason = 'manual', ?string $forcedOutAt = null): ?array
    {
        $open = $this->openSession($staffUserId);
        if ($open === null) {
            return null;
        }

        $nowIst = AttendanceSettingsService::nowIst();
        $now = $forcedOutAt !== null && trim($forcedOutAt) !== '' ? $forcedOutAt : $nowIst->format('Y-m-d H:i:s');
        $duration = max(0, strtotime($now) - strtotime((string) $open['punched_in_at']));
        $cleanNote = mb_substr(trim($note), 0, 500);

        $stmt = $this->db->prepare(
            'UPDATE staff_attendance_sessions SET punched_out_at=?, duration_seconds=?, punch_out_note=?, close_reason=? WHERE id=? AND punched_out_at IS NULL'
        );
        $stmt->execute([$now, $duration, $cleanNote !== '' ? $cleanNote : null, $closeReason, (int) $open['id']]);

        $hoursFormatted = self::formatDuration($duration);
        $labelTime = date('h:i A', strtotime($now));
        $this->logStaffActivity(
            $staffUserId,
            $staffUserId,
            'punch_out',
            'Punched out (' . $closeReason . ') at ' . $labelTime . ' IST (Session: ' . $hoursFormatted . ').',
            ['session_id' => (int) $open['id'], 'duration_seconds' => $duration, 'close_reason' => $closeReason]
        );
        $this->audit->log($staffUserId, 'punch_out', 'attendance', 'attendance_session', (int) $open['id'], ['duration_seconds' => $duration, 'close_reason' => $closeReason]);

        return array_merge($open, ['punched_out_at' => $now, 'duration_seconds' => $duration, 'close_reason' => $closeReason]);
    }

    public function touchHeartbeat(int $staffUserId): void
    {
        if ($staffUserId < 1) {
            return;
        }
        $now = AttendanceSettingsService::nowIst()->format('Y-m-d H:i:s');
        $this->db->prepare(
            'UPDATE staff_attendance_sessions SET last_activity_at = ? WHERE staff_user_id = ? AND punched_out_at IS NULL'
        )->execute([$now, $staffUserId]);
    }

    public function markIdleOffline(int $staffUserId, ?string $forcedAt = null): ?array
    {
        $open = $this->openSession($staffUserId);
        if ($open === null || $this->isExempt(['id' => $staffUserId, 'user_type' => 'staff'])) {
            return null;
        }

        $settings = $this->attendanceSettings();
        $nowIst = AttendanceSettingsService::nowIst();
        $offlineAt = $forcedAt ?: $nowIst->format('Y-m-d H:i:s');
        if (strtotime($offlineAt) < strtotime((string) $open['punched_in_at'])) {
            $offlineAt = $nowIst->format('Y-m-d H:i:s');
        }
        $unitLabel = (int) $settings['idle_value'] . ' ' . $settings['idle_unit'];
        $note = 'Auto-offline due to inactivity (' . $unitLabel . ').';

        $closed = $this->punchOut($staffUserId, $note, 'idle_timeout', $offlineAt);
        if ($closed === null) {
            return null;
        }

        $workDate = date('Y-m-d', strtotime($offlineAt));
        $this->db->prepare(
            "INSERT INTO staff_attendance_offline_logs (staff_user_id, session_id, work_date, offline_started_at, reason, note)
             VALUES (?, ?, ?, ?, 'inactivity', ?)"
        )->execute([$staffUserId, (int) $open['id'], $workDate, $offlineAt, $note]);

        $staffName = $this->userDisplayName($staffUserId);
        $this->logStaffActivity(
            $staffUserId,
            $staffUserId,
            'idle_offline',
            'Went offline due to inactivity (' . $unitLabel . ') at ' . date('h:i A', strtotime($offlineAt)) . ' IST.',
            ['session_id' => (int) $open['id'], 'offline_started_at' => $offlineAt]
        );
        $this->notifications->notifyUser(
            $staffUserId,
            'idle_offline',
            'Marked Offline (Inactivity)',
            'You were inactive for ' . $unitLabel . ' and automatically set offline at ' . date('h:i A', strtotime($offlineAt)) . ' IST. Punch in to resume.',
            '/admin/attendance/my',
            null,
            'attendance_session',
            (int) $open['id'],
            'self_notifications'
        );
        $this->notifications->notifyRoleModule(
            'attendance',
            'idle_offline',
            'Staff auto-offline (inactivity)',
            $staffName . ' went offline due to inactivity (' . $unitLabel . ') at ' . date('h:i A', strtotime($offlineAt)) . ' IST.',
            '/admin/attendance/timesheets',
            'view',
            $staffUserId,
            'attendance_session',
            (int) $open['id']
        );

        return $closed;
    }

    public function declareOvertime(int $staffUserId, string $overtimeUntilTime, string $reason): ?string
    {
        $open = $this->openSession($staffUserId);
        if ($open === null) {
            return 'Please punch in first before declaring overtime.';
        }

        $settings = $this->attendanceSettings();
        $nowIst = AttendanceSettingsService::nowIst();
        $workDate = (string) $open['work_date'];
        $officeEndDt = AttendanceSettingsService::officeEndForDate($workDate, $settings);
        $cutoffDt = AttendanceSettingsService::overtimeCutoffForDate($workDate, $settings);

        if ($nowIst > $cutoffDt) {
            return 'Overtime must be added at least ' . (int) $settings['overtime_cutoff_minutes'] . ' minutes before office punch-out time (by ' . $cutoffDt->format('h:i A') . ' IST).';
        }

        $cleanTime = trim($overtimeUntilTime);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $cleanTime)) {
            return 'Please choose a valid overtime end time (HH:MM).';
        }
        $otDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $workDate . ' ' . $cleanTime . ':00', new \DateTimeZone(AttendanceSettingsService::TIMEZONE));
        if (!$otDt || $otDt <= $officeEndDt) {
            return 'Overtime end time must be after office closing time (' . $officeEndDt->format('h:i A') . ' IST).';
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            return 'Please mention the task or reason for overtime.';
        }

        $nowStr = $nowIst->format('Y-m-d H:i:s');
        $otStr = $otDt->format('Y-m-d H:i:s');
        $this->db->prepare(
            'UPDATE staff_attendance_sessions
             SET is_overtime = 1, overtime_until = ?, overtime_reason = ?, overtime_requested_at = ?
             WHERE id = ?'
        )->execute([$otStr, mb_substr($cleanReason, 0, 500), $nowStr, (int) $open['id']]);

        $staffName = $this->userDisplayName($staffUserId);
        $this->logStaffActivity(
            $staffUserId,
            $staffUserId,
            'overtime_declared',
            'Declared overtime till ' . $otDt->format('h:i A') . ' IST (' . mb_substr($cleanReason, 0, 120) . ').',
            ['session_id' => (int) $open['id'], 'overtime_until' => $otStr]
        );
        $this->notifications->notifyRoleModule(
            'attendance',
            'overtime_declared',
            'Staff overtime declared',
            $staffName . ' scheduled overtime until ' . $otDt->format('h:i A') . ' IST: ' . mb_substr($cleanReason, 0, 140),
            '/admin/attendance/timesheets',
            'view',
            $staffUserId,
            'attendance_session',
            (int) $open['id']
        );

        return null;
    }

    /**
     * Enforces automatic punch-out at office hours end (IST) unless valid overtime was declared,
     * and catches up server-side inactivity timeouts if a tab remained closed.
     *
     * @return array{auto_closed: bool, reason?: string, message?: string}
     */
    public function enforceActiveSessionPolicies(array $user): array
    {
        if ($this->isExempt($user)) {
            return ['auto_closed' => false];
        }
        $userId = (int) ($user['id'] ?? 0);
        if ($userId < 1) {
            return ['auto_closed' => false];
        }

        $open = $this->openSession($userId);
        if ($open === null) {
            return ['auto_closed' => false];
        }

        $settings = $this->attendanceSettings();
        $tz = new \DateTimeZone(AttendanceSettingsService::TIMEZONE);
        $nowIst = AttendanceSettingsService::nowIst();
        $workDate = (string) $open['work_date'];
        $todayIst = $nowIst->format('Y-m-d');

        // 1. Auto punch-out at Office End Time (or Overtime End Time if overtime declared)
        if (!empty($settings['auto_punchout_enabled'])) {
            $isOvertime = !empty($open['is_overtime']) && !empty($open['overtime_until']);
            $targetEndDt = $isOvertime
                ? (DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $open['overtime_until'], $tz) ?: AttendanceSettingsService::officeEndForDate($workDate, $settings))
                : AttendanceSettingsService::officeEndForDate($workDate, $settings);

            $punchedInTs = strtotime((string) $open['punched_in_at']);
            $targetEndTs = $targetEndDt->getTimestamp();

            // Close if punched in before closing time and now >= closing time, OR if it's a stale previous-day session.
            $shouldCloseByOfficeHours = ($punchedInTs <= $targetEndTs && $nowIst->getTimestamp() >= $targetEndTs)
                || ($workDate < $todayIst);

            if ($shouldCloseByOfficeHours) {
                $outTs = $punchedInTs <= $targetEndTs ? $targetEndTs : strtotime($workDate . ' 23:59:59');
                $outStr = date('Y-m-d H:i:s', $outTs);
                $reason = $isOvertime ? 'auto_overtime_end' : 'auto_office_end';
                $msg = $isOvertime
                    ? 'Automatically punched out at declared overtime end (' . date('h:i A', $outTs) . ' IST).'
                    : 'Automatically punched out at office closing time (' . $targetEndDt->format('h:i A') . ' IST).';

                $this->punchOut($userId, $msg, $reason, $outStr);
                $this->notifications->notifyUser(
                    $userId,
                    'auto_punch_out',
                    'Auto Punched Out (Office Hours)',
                    $msg,
                    '/admin/attendance/my',
                    null,
                    'attendance_session',
                    (int) $open['id'],
                    'self_notifications'
                );
                $this->notifications->notifyRoleModule(
                    'attendance',
                    'auto_punch_out',
                    'Staff auto punched out',
                    $this->userDisplayName($userId) . ': ' . $msg,
                    '/admin/attendance/timesheets',
                    'view',
                    $userId,
                    'attendance_session',
                    (int) $open['id']
                );
                return ['auto_closed' => true, 'reason' => $reason, 'message' => $msg];
            }
        }

        // 2. Server-side Inactivity catch-up if tab closed/backgrounded without JS idle-offline ping
        if (!empty($settings['idle_enabled']) && !empty($open['last_activity_at'])) {
            $idleSec = (int) $settings['idle_timeout_seconds'];
            $elapsed = $nowIst->getTimestamp() - strtotime((string) $open['last_activity_at']);
            if ($elapsed >= ($idleSec + 20)) {
                $offlineAt = date('Y-m-d H:i:s', strtotime((string) $open['last_activity_at']) + $idleSec);
                $this->markIdleOffline($userId, $offlineAt);
                return ['auto_closed' => true, 'reason' => 'idle_timeout', 'message' => 'Marked offline due to inactivity.'];
            }
        }

        return ['auto_closed' => false];
    }

    public function openSession(int $staffUserId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM staff_attendance_sessions WHERE staff_user_id=? AND punched_out_at IS NULL ORDER BY punched_in_at DESC LIMIT 1'
        );
        $stmt->execute([$staffUserId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function staffMonthAttendance(int $staffUserId, string $month): array
    {
        $month = $this->normalizeMonth($month);
        [$monthStart, $monthEnd] = $this->monthBounds($month);

        $stmt = $this->db->prepare(
            'SELECT * FROM staff_attendance_sessions
             WHERE staff_user_id=? AND work_date BETWEEN ? AND ?
             ORDER BY work_date DESC, punched_in_at DESC'
        );
        $stmt->execute([$staffUserId, $monthStart, $monthEnd]);
        $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $nowTs = time();
        $totalSeconds = 0;
        $daily = [];
        foreach ($sessions as &$session) {
            $dur = $session['punched_out_at'] !== null
                ? (int) $session['duration_seconds']
                : max(0, $nowTs - strtotime((string) $session['punched_in_at']));
            $session['effective_seconds'] = $dur;
            $totalSeconds += $dur;
            $d = (string) $session['work_date'];
            if (!isset($daily[$d])) {
                $daily[$d] = [
                    'date' => $d,
                    'first_in' => $session['punched_in_at'],
                    'last_out' => $session['punched_out_at'],
                    'seconds' => 0,
                    'sessions_count' => 0,
                    'has_open' => false,
                ];
            }
            if (strtotime((string) $session['punched_in_at']) < strtotime((string) $daily[$d]['first_in'])) {
                $daily[$d]['first_in'] = $session['punched_in_at'];
            }
            if ($session['punched_out_at'] === null) {
                $daily[$d]['has_open'] = true;
            } elseif ($daily[$d]['last_out'] === null || strtotime((string) $session['punched_out_at']) > strtotime((string) $daily[$d]['last_out'])) {
                $daily[$d]['last_out'] = $session['punched_out_at'];
            }
            $daily[$d]['seconds'] += $dur;
            $daily[$d]['sessions_count']++;
        }
        unset($session);

        $recStmt = $this->db->prepare(
            'SELECT r.*, CONCAT_WS(" ", u.first_name, u.last_name) AS reconciled_by_name
             FROM staff_attendance_reconciliations r
             LEFT JOIN users u ON u.id=r.reconciled_by
             WHERE r.staff_user_id=? AND r.reconcile_month=? LIMIT 1'
        );
        $recStmt->execute([$staffUserId, $month]);
        $reconciliation = $recStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $offlineLogs = [];
        $totalOfflineSeconds = 0;
        try {
            $offStmt = $this->db->prepare(
                'SELECT * FROM staff_attendance_offline_logs
                 WHERE staff_user_id = ? AND work_date BETWEEN ? AND ?
                 ORDER BY offline_started_at DESC'
            );
            $offStmt->execute([$staffUserId, $monthStart, $monthEnd]);
            foreach ($offStmt->fetchAll(PDO::FETCH_ASSOC) as $offRow) {
                $dur = $offRow['offline_ended_at'] !== null
                    ? (int) $offRow['duration_seconds']
                    : max(0, $nowTs - strtotime((string) $offRow['offline_started_at']));
                $offRow['effective_seconds'] = $dur;
                $totalOfflineSeconds += $dur;
                $offlineLogs[] = $offRow;
            }
        } catch (Throwable) {
            $offlineLogs = [];
        }

        return [
            'month' => $month,
            'sessions' => $sessions,
            'daily' => array_values($daily),
            'days_worked' => count($daily),
            'total_seconds' => $totalSeconds,
            'reconciliation' => $reconciliation,
            'offline_logs' => $offlineLogs,
            'total_offline_seconds' => $totalOfflineSeconds,
        ];
    }

    public function adminMonthlyTimesheets(string $month, ?int $staffFilter = null, string $department = ''): array
    {
        $month = $this->normalizeMonth($month);
        [$monthStart, $monthEnd] = $this->monthBounds($month);

        $where = ["u.user_type='staff'", 'u.deleted_at IS NULL'];
        $params = [];
        if ($staffFilter !== null && $staffFilter > 0) {
            $where[] = 'u.id = :staff_id';
            $params['staff_id'] = $staffFilter;
        }
        if ($department !== '') {
            $where[] = 'u.department = :department';
            $params['department'] = $department;
        }

        $sql = "SELECT u.id, u.employee_code, COALESCE(NULLIF(u.display_name,''), CONCAT_WS(' ', u.first_name, u.last_name)) AS name,
                       u.designation, u.department, u.employment_status, u.hr_exempt
                FROM users u WHERE " . implode(' AND ', $where) . ' ORDER BY name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $staffList = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sessStmt = $this->db->prepare(
            'SELECT * FROM staff_attendance_sessions WHERE work_date BETWEEN ? AND ? ORDER BY work_date DESC, punched_in_at ASC'
        );
        $sessStmt->execute([$monthStart, $monthEnd]);
        $sessionsByStaff = [];
        $nowTs = time();
        foreach ($sessStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $sid = (int) $row['staff_user_id'];
            $dur = $row['punched_out_at'] !== null
                ? (int) $row['duration_seconds']
                : max(0, $nowTs - strtotime((string) $row['punched_in_at']));
            $row['effective_seconds'] = $dur;
            $sessionsByStaff[$sid][] = $row;
        }

        $recStmt = $this->db->prepare(
            'SELECT r.*, CONCAT_WS(" ", a.first_name, a.last_name) AS reconciled_by_name
             FROM staff_attendance_reconciliations r
             LEFT JOIN users a ON a.id=r.reconciled_by
             WHERE r.reconcile_month=?'
        );
        $recStmt->execute([$month]);
        $reconcileMap = [];
        foreach ($recStmt->fetchAll(PDO::FETCH_ASSOC) as $rec) {
            $reconcileMap[(int) $rec['staff_user_id']] = $rec;
        }

        $leaveStmt = $this->db->prepare(
            "SELECT staff_user_id, start_date, end_date, total_days FROM staff_leave_requests
             WHERE status='approved' AND start_date <= ? AND end_date >= ?"
        );
        $leaveStmt->execute([$monthEnd, $monthStart]);
        $leavesByStaff = [];
        foreach ($leaveStmt->fetchAll(PDO::FETCH_ASSOC) as $lv) {
            $sid = (int) $lv['staff_user_id'];
            $leavesByStaff[$sid] = ($leavesByStaff[$sid] ?? 0.0) + $this->overlapDaysInRange(
                (string) $lv['start_date'],
                (string) $lv['end_date'],
                (float) $lv['total_days'],
                $monthStart,
                $monthEnd
            );
        }

        $rosterStmt = $this->db->prepare(
            "SELECT staff_user_id, COUNT(DISTINCT roster_date) AS scheduled_days
             FROM staff_roster_entries
             WHERE roster_date BETWEEN ? AND ? AND deleted_at IS NULL AND status<>'cancelled'
             GROUP BY staff_user_id"
        );
        $rosterStmt->execute([$monthStart, $monthEnd]);
        $rosterDaysMap = [];
        foreach ($rosterStmt->fetchAll(PDO::FETCH_ASSOC) as $rRow) {
            $rosterDaysMap[(int) $rRow['staff_user_id']] = (int) $rRow['scheduled_days'];
        }

        $offlineByStaff = [];
        try {
            $offStmt = $this->db->prepare(
                'SELECT * FROM staff_attendance_offline_logs WHERE work_date BETWEEN ? AND ? ORDER BY offline_started_at DESC'
            );
            $offStmt->execute([$monthStart, $monthEnd]);
            foreach ($offStmt->fetchAll(PDO::FETCH_ASSOC) as $offRow) {
                $sid = (int) $offRow['staff_user_id'];
                $dur = $offRow['offline_ended_at'] !== null
                    ? (int) $offRow['duration_seconds']
                    : max(0, $nowTs - strtotime((string) $offRow['offline_started_at']));
                $offRow['effective_seconds'] = $dur;
                $offlineByStaff[$sid][] = $offRow;
            }
        } catch (Throwable) {
            $offlineByStaff = [];
        }

        $rows = [];
        foreach ($staffList as $member) {
            $sid = (int) $member['id'];
            $staffSessions = $sessionsByStaff[$sid] ?? [];
            $staffOffline = $offlineByStaff[$sid] ?? [];
            $workedSeconds = 0;
            $daysMap = [];
            $hasOpenSession = false;
            foreach ($staffSessions as $s) {
                $workedSeconds += (int) $s['effective_seconds'];
                $daysMap[(string) $s['work_date']] = true;
                if ($s['punched_out_at'] === null) {
                    $hasOpenSession = true;
                }
            }
            $offlineSeconds = array_sum(array_map(static fn (array $o): int => (int) ($o['effective_seconds'] ?? 0), $staffOffline));
            $rec = $reconcileMap[$sid] ?? null;
            $adjustmentSeconds = $rec ? (int) $rec['adjustment_seconds'] : 0;
            $netSeconds = max(0, $workedSeconds + $adjustmentSeconds);
            $daysWorked = count($daysMap);
            $leaveDays = round((float) ($leavesByStaff[$sid] ?? 0.0), 1);

            $rows[] = [
                'staff' => $member,
                'sessions' => $staffSessions,
                'offline_logs' => $staffOffline,
                'offline_seconds' => $offlineSeconds,
                'days_worked' => $daysWorked,
                'scheduled_days' => $rosterDaysMap[$sid] ?? 0,
                'leave_days' => $leaveDays,
                'worked_seconds' => $workedSeconds,
                'adjustment_seconds' => $adjustmentSeconds,
                'net_seconds' => $netSeconds,
                'payable_days' => $rec !== null ? (float) $rec['payable_days'] : (float) $daysWorked,
                'has_open_session' => $hasOpenSession,
                'reconciliation' => $rec,
            ];
        }

        return $rows;
    }

    public function adjustAttendanceSession(
        int $staffUserId,
        string $workDate,
        string $inTime,
        ?string $outTime,
        string $workMode,
        string $note,
        int $actorId,
        ?int $sessionId = null
    ): void {
        $inDt = date('Y-m-d H:i:s', strtotime($workDate . ' ' . $inTime));
        $outDt = ($outTime !== null && trim($outTime) !== '')
            ? date('Y-m-d H:i:s', strtotime($workDate . ' ' . $outTime))
            : null;
        $duration = $outDt !== null ? max(0, strtotime($outDt) - strtotime($inDt)) : 0;
        if (!array_key_exists($workMode, self::WORK_MODES)) {
            $workMode = 'office';
        }
        $cleanNote = mb_substr(trim($note), 0, 500);

        if ($sessionId !== null && $sessionId > 0) {
            $stmt = $this->db->prepare(
                "UPDATE staff_attendance_sessions
                 SET work_date=?, punched_in_at=?, punched_out_at=?, duration_seconds=?, work_mode=?, punch_out_note=?, source='admin_adjustment', adjusted_by=?
                 WHERE id=? AND staff_user_id=?"
            );
            $stmt->execute([$workDate, $inDt, $outDt, $duration, $workMode, $cleanNote ?: null, $actorId, $sessionId, $staffUserId]);
            $targetId = $sessionId;
        } else {
            $stmt = $this->db->prepare(
                "INSERT INTO staff_attendance_sessions (staff_user_id, work_date, punched_in_at, punched_out_at, duration_seconds, work_mode, punch_in_note, source, adjusted_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'admin_adjustment', ?)"
            );
            $stmt->execute([$staffUserId, $workDate, $inDt, $outDt, $duration, $workMode, $cleanNote ?: null, $actorId]);
            $targetId = (int) $this->db->lastInsertId();
        }

        $this->logStaffActivity(
            $staffUserId,
            $actorId,
            'timesheet_adjusted',
            'Admin adjusted attendance session on ' . date('d M Y', strtotime($workDate)) . ($cleanNote !== '' ? ' · ' . $cleanNote : '.'),
            ['session_id' => $targetId, 'work_date' => $workDate, 'duration_seconds' => $duration]
        );
        $this->audit->log($actorId, 'timesheet_adjusted', 'attendance', 'attendance_session', $targetId, ['staff_user_id' => $staffUserId]);
    }

    public function reconcileMonth(
        int $staffUserId,
        string $month,
        int $adjustmentMinutes,
        float $payableDays,
        string $status,
        string $remarks,
        int $actorId
    ): void {
        $month = $this->normalizeMonth($month);
        if (!array_key_exists($status, self::RECONCILE_STATUSES)) {
            $status = 'verified';
        }

        $summary = $this->staffMonthAttendance($staffUserId, $month);
        $workedSeconds = (int) $summary['total_seconds'];
        $adjSeconds = $adjustmentMinutes * 60;
        $now = date('Y-m-d H:i:s');

        $stmt = $this->db->prepare(
            'INSERT INTO staff_attendance_reconciliations
             (staff_user_id, reconcile_month, total_worked_seconds, adjustment_seconds, payable_days, status, remarks, reconciled_by, reconciled_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                total_worked_seconds = VALUES(total_worked_seconds),
                adjustment_seconds = VALUES(adjustment_seconds),
                payable_days = VALUES(payable_days),
                status = VALUES(status),
                remarks = VALUES(remarks),
                reconciled_by = VALUES(reconciled_by),
                reconciled_at = VALUES(reconciled_at)'
        );
        $stmt->execute([
            $staffUserId,
            $month,
            $workedSeconds,
            $adjSeconds,
            $payableDays,
            $status,
            trim($remarks) !== '' ? trim($remarks) : null,
            $actorId,
            $now,
        ]);

        $this->logStaffActivity(
            $staffUserId,
            $actorId,
            'timesheet_reconciled',
            'Payroll timesheet for ' . date('M Y', strtotime($month . '-01')) . ' marked ' . self::RECONCILE_STATUSES[$status] . ' (' . $payableDays . ' payable days).',
            ['month' => $month, 'status' => $status, 'payable_days' => $payableDays]
        );
        $this->audit->log($actorId, 'timesheet_reconciled', 'attendance', 'staff', $staffUserId, ['month' => $month, 'status' => $status]);
    }

    // -------------------------------------------------------------------------
    // Work Roster & Calendar Scheduler
    // -------------------------------------------------------------------------

    public function rosterCalendarData(string $month, ?int $staffFilter = null, string $category = '', string $status = ''): array
    {
        $month = $this->normalizeMonth($month);
        [$monthStart, $monthEnd] = $this->monthBounds($month);

        $where = ['r.deleted_at IS NULL', 'r.roster_date BETWEEN :start AND :end'];
        $params = ['start' => $monthStart, 'end' => $monthEnd];
        if ($staffFilter !== null && $staffFilter > 0) {
            $where[] = 'r.staff_user_id = :staff_id';
            $params['staff_id'] = $staffFilter;
        }
        if ($category !== '' && array_key_exists($category, self::WORK_CATEGORIES)) {
            $where[] = 'r.work_category = :category';
            $params['category'] = $category;
        }
        if ($status !== '' && array_key_exists($status, self::ROSTER_STATUSES)) {
            $where[] = 'r.status = :status';
            $params['status'] = $status;
        }

        $sql = "SELECT r.*,
                       COALESCE(NULLIF(u.display_name,''), CONCAT_WS(' ', u.first_name, u.last_name)) AS staff_name,
                       u.employee_code,
                       c.title AS partner_name
                FROM staff_roster_entries r
                INNER JOIN users u ON u.id = r.staff_user_id
                LEFT JOIN admin_records c ON c.id = r.customer_record_id
                WHERE " . implode(' AND ', $where) . '
                ORDER BY r.roster_date ASC, COALESCE(r.start_time, "09:00:00") ASC, r.id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $byDate = [];
        foreach ($entries as $entry) {
            $byDate[(string) $entry['roster_date']][] = $entry;
        }

        $leaveSql = "SELECT l.*, COALESCE(NULLIF(u.display_name,''), CONCAT_WS(' ', u.first_name, u.last_name)) AS staff_name
                     FROM staff_leave_requests l
                     INNER JOIN users u ON u.id = l.staff_user_id
                     WHERE l.status='approved' AND l.start_date <= ? AND l.end_date >= ?";
        $leaveParams = [$monthEnd, $monthStart];
        if ($staffFilter !== null && $staffFilter > 0) {
            $leaveSql .= ' AND l.staff_user_id = ?';
            $leaveParams[] = $staffFilter;
        }
        $leaveStmt = $this->db->prepare($leaveSql);
        $leaveStmt->execute($leaveParams);
        $leavesByDate = [];
        foreach ($leaveStmt->fetchAll(PDO::FETCH_ASSOC) as $lv) {
            $periodStart = max($monthStart, (string) $lv['start_date']);
            $periodEnd = min($monthEnd, (string) $lv['end_date']);
            foreach ($this->dateRangeStrings($periodStart, $periodEnd) as $d) {
                $leavesByDate[$d][] = $lv;
            }
        }

        return [
            'month' => $month,
            'month_start' => $monthStart,
            'month_end' => $monthEnd,
            'entries' => $entries,
            'by_date' => $byDate,
            'leaves_by_date' => $leavesByDate,
        ];
    }

    public function createRosterAssignments(array $input, int $actorId): array
    {
        $staffIds = array_values(array_unique(array_filter(array_map('intval', (array) ($input['staff_ids'] ?? [])), static fn (int $id): bool => $id > 0)));
        if ($staffIds === [] && !empty($input['staff_user_id'])) {
            $staffIds = [(int) $input['staff_user_id']];
        }
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 255);
        $startDate = trim((string) ($input['start_date'] ?? date('Y-m-d')));
        $endDate = trim((string) ($input['end_date'] ?? $startDate));
        if ($endDate < $startDate) {
            $endDate = $startDate;
        }
        $dates = array_slice($this->dateRangeStrings($startDate, $endDate), 0, 62);
        $category = array_key_exists((string) ($input['work_category'] ?? ''), self::WORK_CATEGORIES) ? (string) $input['work_category'] : 'operations';
        $workMode = array_key_exists((string) ($input['work_mode'] ?? ''), self::WORK_MODES) ? (string) $input['work_mode'] : 'office';
        $priority = array_key_exists((string) ($input['priority'] ?? ''), self::PRIORITIES) ? (string) $input['priority'] : 'medium';
        $customerId = !empty($input['customer_record_id']) ? (int) $input['customer_record_id'] : null;
        $startTime = trim((string) ($input['start_time'] ?? '')) !== '' ? trim((string) $input['start_time']) : null;
        $endTime = trim((string) ($input['end_time'] ?? '')) !== '' ? trim((string) $input['end_time']) : null;
        $notes = trim((string) ($input['notes'] ?? ''));
        $createTodo = !empty($input['create_todo']);

        $createdIds = [];
        $insertStmt = $this->db->prepare(
            "INSERT INTO staff_roster_entries
             (staff_user_id, roster_date, title, work_category, customer_record_id, start_time, end_time, work_mode, priority, status, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'scheduled', ?, ?)"
        );

        foreach ($staffIds as $sid) {
            foreach ($dates as $dateStr) {
                $insertStmt->execute([
                    $sid, $dateStr, $title, $category, $customerId ?: null,
                    $startTime, $endTime, $workMode, $priority, $notes !== '' ? $notes : null, $actorId,
                ]);
                $rosterId = (int) $this->db->lastInsertId();
                $createdIds[] = $rosterId;

                if ($createTodo) {
                    $this->createTodo([
                        'staff_user_id' => $sid,
                        'roster_entry_id' => $rosterId,
                        'customer_record_id' => $customerId,
                        'title' => $title,
                        'description' => $notes,
                        'work_category' => $category,
                        'priority' => $priority,
                        'status' => 'pending',
                        'work_date' => $dateStr,
                        'due_date' => $dateStr,
                    ], $actorId, false);
                }
            }
            $spanLabel = date('d M', strtotime($startDate)) . ($endDate !== $startDate ? ' – ' . date('d M', strtotime($endDate)) : '');
            $this->logStaffActivity(
                $sid,
                $actorId,
                'roster_assigned',
                'Roster assigned: "' . $title . '" (' . $spanLabel . ').',
                ['title' => $title, 'start_date' => $startDate, 'end_date' => $endDate]
            );
            $this->notifications->notifyUser(
                $sid,
                'roster_assigned',
                'New Roster Duty Assigned',
                $this->userDisplayName($actorId) . ' assigned "' . $title . '" (' . $spanLabel . ').',
                '/admin/operations/roster',
                $actorId,
                'roster_entry',
                $createdIds[count($createdIds) - 1] ?? null,
                'roster'
            );
        }

        if ($createdIds !== []) {
            $this->audit->log($actorId, 'roster_created', 'roster', 'roster_entry', $createdIds[0], ['count' => count($createdIds), 'title' => $title]);
        }

        return $createdIds;
    }

    public function updateRosterEntry(int $id, array $input, int $actorId, bool $canManageAll): bool
    {
        $stmt = $this->db->prepare('SELECT * FROM staff_roster_entries WHERE id=? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$id]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            return false;
        }
        if (!$canManageAll && (int) $existing['staff_user_id'] !== $actorId) {
            return false;
        }

        $status = (string) ($input['status'] ?? $existing['status']);
        if (!array_key_exists($status, self::ROSTER_STATUSES)) {
            $status = (string) $existing['status'];
        }

        if (!$canManageAll) {
            $upd = $this->db->prepare('UPDATE staff_roster_entries SET status=?, updated_by=? WHERE id=?');
            $upd->execute([$status, $actorId, $id]);
        } else {
            $title = mb_substr(trim((string) ($input['title'] ?? $existing['title'])), 0, 255);
            $category = array_key_exists((string) ($input['work_category'] ?? ''), self::WORK_CATEGORIES) ? (string) $input['work_category'] : (string) $existing['work_category'];
            $workMode = array_key_exists((string) ($input['work_mode'] ?? ''), self::WORK_MODES) ? (string) $input['work_mode'] : (string) $existing['work_mode'];
            $priority = array_key_exists((string) ($input['priority'] ?? ''), self::PRIORITIES) ? (string) $input['priority'] : (string) $existing['priority'];
            $rosterDate = trim((string) ($input['roster_date'] ?? $existing['roster_date']));
            $startTime = trim((string) ($input['start_time'] ?? '')) !== '' ? trim((string) $input['start_time']) : null;
            $endTime = trim((string) ($input['end_time'] ?? '')) !== '' ? trim((string) $input['end_time']) : null;
            $notes = trim((string) ($input['notes'] ?? ($existing['notes'] ?? '')));

            $upd = $this->db->prepare(
                'UPDATE staff_roster_entries
                 SET title=?, roster_date=?, work_category=?, start_time=?, end_time=?, work_mode=?, priority=?, status=?, notes=?, updated_by=?
                 WHERE id=?'
            );
            $upd->execute([$title, $rosterDate, $category, $startTime, $endTime, $workMode, $priority, $status, $notes !== '' ? $notes : null, $actorId, $id]);
        }

        $this->logStaffActivity(
            (int) $existing['staff_user_id'],
            $actorId,
            'roster_updated',
            'Roster "' . ($input['title'] ?? $existing['title']) . '" marked ' . self::ROSTER_STATUSES[$status] . '.',
            ['roster_id' => $id, 'status' => $status]
        );
        return true;
    }

    public function deleteRosterEntry(int $id, int $actorId): bool
    {
        $stmt = $this->db->prepare('SELECT id, staff_user_id, title FROM staff_roster_entries WHERE id=? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$id]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            return false;
        }
        $this->db->prepare('UPDATE staff_roster_entries SET deleted_at=NOW(), updated_by=? WHERE id=?')->execute([$actorId, $id]);
        $this->logStaffActivity((int) $existing['staff_user_id'], $actorId, 'roster_removed', 'Removed roster entry "' . $existing['title'] . '".', ['roster_id' => $id]);
        return true;
    }

    // -------------------------------------------------------------------------
    // Staff To-Do List, Work Logs, Deadline Extensions & Early Completion
    // -------------------------------------------------------------------------

    public function listTodos(array $filters, int $viewerId, bool $canViewTeam): array
    {
        $where = ['t.deleted_at IS NULL'];
        $params = [];

        $tab = (string) ($filters['tab'] ?? 'active');
        $scope = (string) ($filters['scope'] ?? ($canViewTeam ? 'all' : 'mine'));
        if ($tab === 'delegated') {
            $where[] = 't.created_by = :delegator_id AND t.staff_user_id <> :delegator_ne';
            $params['delegator_id'] = $viewerId;
            $params['delegator_ne'] = $viewerId;
        } elseif (!$canViewTeam || $scope === 'mine') {
            $where[] = 't.staff_user_id = :viewer_id';
            $params['viewer_id'] = $viewerId;
        } elseif (!empty($filters['staff_user_id'])) {
            $where[] = 't.staff_user_id = :staff_id';
            $params['staff_id'] = (int) $filters['staff_user_id'];
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status !== '' && array_key_exists($status, self::TODO_STATUSES)) {
            $where[] = 't.status = :status';
            $params['status'] = $status;
        }

        $priority = (string) ($filters['priority'] ?? '');
        if ($priority !== '' && array_key_exists($priority, self::PRIORITIES)) {
            $where[] = 't.priority = :priority';
            $params['priority'] = $priority;
        }

        $today = date('Y-m-d');
        if ($tab === 'today') {
            $where[] = "(t.work_date = :today_wd OR t.due_date = :today_dd) AND t.status IN ('pending','in_progress','blocked')";
            $params['today_wd'] = $today;
            $params['today_dd'] = $today;
        } elseif ($tab === 'overdue') {
            $where[] = "t.due_date < :today_od AND t.status IN ('pending','in_progress','blocked')";
            $params['today_od'] = $today;
        } elseif ($tab === 'completed_early') {
            $where[] = "t.status = 'completed' AND t.closed_early = 1";
        } elseif ($tab === 'active') {
            $where[] = "t.status IN ('pending','in_progress','blocked')";
        } elseif ($tab === 'completed') {
            $where[] = "t.status = 'completed'";
        }

        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $where[] = '(t.title LIKE :q1 OR t.description LIKE :q2)';
            $params['q1'] = '%' . $q . '%';
            $params['q2'] = '%' . $q . '%';
        }

        $sql = "SELECT t.*,
                       COALESCE(NULLIF(u.display_name,''), CONCAT_WS(' ', u.first_name, u.last_name)) AS staff_name,
                       u.employee_code,
                       u.user_type AS assignee_type,
                       COALESCE(NULLIF(cb.display_name,''), CONCAT_WS(' ', cb.first_name, cb.last_name)) AS assigned_by_name,
                       cb.user_type AS assigned_by_type,
                       c.title AS partner_name
                FROM staff_todos t
                INNER JOIN users u ON u.id = t.staff_user_id
                LEFT JOIN users cb ON cb.id = t.created_by
                LEFT JOIN admin_records c ON c.id = t.customer_record_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY CASE WHEN t.created_by IS NOT NULL AND t.created_by <> t.staff_user_id AND t.status = 'pending' THEN 0 ELSE 1 END,
                         FIELD(t.status,'in_progress','blocked','pending','completed','cancelled'),
                         t.due_date ASC,
                         FIELD(t.priority,'urgent','high','medium','low'),
                         t.created_at DESC
                LIMIT 200";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $todos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($todos !== []) {
            $ids = array_column($todos, 'id');
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $logStmt = $this->db->prepare(
                "SELECT l.*, CONCAT_WS(' ', u.first_name, u.last_name) AS actor_name
                 FROM staff_todo_logs l
                 LEFT JOIN users u ON u.id = l.actor_user_id
                 WHERE l.todo_id IN ({$placeholders})
                 ORDER BY l.created_at DESC, l.id DESC"
            );
            $logStmt->execute($ids);
            $logsByTodo = [];
            foreach ($logStmt->fetchAll(PDO::FETCH_ASSOC) as $log) {
                $logsByTodo[(int) $log['todo_id']][] = $log;
            }
            foreach ($todos as &$todo) {
                $todo['logs'] = $logsByTodo[(int) $todo['id']] ?? [];
            }
            unset($todo);
        }

        return $todos;
    }

    public function todoSummary(int $staffUserId, bool $teamScope = false): array
    {
        $today = date('Y-m-d');
        $where = 'deleted_at IS NULL' . ($teamScope ? '' : ' AND staff_user_id=' . (int) $staffUserId);
        $row = $this->db->query(
            "SELECT
                SUM(CASE WHEN status IN ('pending','in_progress','blocked') THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN status IN ('pending','in_progress','blocked') AND (work_date='{$today}' OR due_date='{$today}') THEN 1 ELSE 0 END) AS today_count,
                SUM(CASE WHEN status IN ('pending','in_progress','blocked') AND due_date<'{$today}' THEN 1 ELSE 0 END) AS overdue_count,
                SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) AS completed_count,
                SUM(CASE WHEN status='completed' AND closed_early=1 THEN 1 ELSE 0 END) AS early_count
             FROM staff_todos WHERE {$where}"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $delegated = (int) $this->db->query(
            'SELECT COUNT(*) FROM staff_todos WHERE deleted_at IS NULL AND created_by=' . (int) $staffUserId . ' AND staff_user_id<>' . (int) $staffUserId
        )->fetchColumn();

        return array_map('intval', [
            'active' => $row['active_count'] ?? 0,
            'today' => $row['today_count'] ?? 0,
            'overdue' => $row['overdue_count'] ?? 0,
            'completed' => $row['completed_count'] ?? 0,
            'early' => $row['early_count'] ?? 0,
            'delegated' => $delegated,
        ]);
    }

    public function createTodo(array $input, int $actorId, bool $notifyAdmin = true): int
    {
        $staffId = (int) ($input['staff_user_id'] ?? $actorId);
        $title = mb_substr(trim((string) ($input['title'] ?? '')), 0, 255);
        $description = trim((string) ($input['description'] ?? ''));
        $category = array_key_exists((string) ($input['work_category'] ?? ''), self::WORK_CATEGORIES) ? (string) $input['work_category'] : 'general';
        $priority = array_key_exists((string) ($input['priority'] ?? ''), self::PRIORITIES) ? (string) $input['priority'] : 'medium';
        $status = array_key_exists((string) ($input['status'] ?? ''), self::TODO_STATUSES) ? (string) $input['status'] : 'pending';
        $workDate = trim((string) ($input['work_date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $dueDate = trim((string) ($input['due_date'] ?? $workDate)) ?: $workDate;
        $rosterId = !empty($input['roster_entry_id']) ? (int) $input['roster_entry_id'] : null;
        $customerId = !empty($input['customer_record_id']) ? (int) $input['customer_record_id'] : null;

        $stmt = $this->db->prepare(
            'INSERT INTO staff_todos
             (staff_user_id, roster_entry_id, customer_record_id, title, description, work_category, priority, status, work_date, original_due_date, due_date, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $staffId, $rosterId, $customerId, $title, $description !== '' ? $description : null,
            $category, $priority, $status, $workDate, $dueDate, $dueDate, $actorId,
        ]);
        $todoId = (int) $this->db->lastInsertId();

        $actorName = $this->userDisplayName($actorId);
        $assigneeName = $this->userDisplayName($staffId);
        $dueLabel = date('d M Y', strtotime($dueDate));
        $logIntro = $staffId !== $actorId
            ? 'Task assigned by ' . $actorName . ' to ' . $assigneeName . ' (Deadline: ' . $dueLabel . ').'
            : 'Task created with deadline ' . $dueLabel . '.';

        $this->insertTodoLog($todoId, $actorId, 'created', $logIntro, null, $status);
        $this->logStaffActivity($staffId, $actorId, 'todo_created', ($staffId !== $actorId ? $actorName . ' assigned task "' . $title . '"' : 'Created task "' . $title . '"') . ' (Deadline: ' . $dueLabel . ').', ['todo_id' => $todoId]);

        if ($staffId !== $actorId) {
            $this->notifications->notifyUser(
                $staffId,
                'todo_assigned',
                'New Task Assigned by ' . $actorName,
                '"' . $title . '" (Deadline: ' . $dueLabel . '). Open your To-Do list to log updates or change status.',
                '/admin/operations/todos',
                $actorId,
                'todo',
                $todoId,
                'todos'
            );
        } elseif ($notifyAdmin) {
            $this->notifications->notifyAdmin('todo', 'New staff task added', $actorName . ' added "' . $title . '" (Deadline: ' . $dueLabel . ').', '/admin/operations/todos', $staffId, 'todo', $todoId, 'todos', null, $actorId);
        }

        return $todoId;
    }

    public function addTodoWorkLog(int $todoId, int $actorId, string $note, int $minutesSpent = 0, ?string $newStatus = null, bool $allowTeam = false): bool
    {
        $todo = $this->findTodo($todoId, $actorId, $allowTeam);
        if ($todo === null) {
            return false;
        }
        $cleanNote = trim($note);
        if ($cleanNote === '') {
            return false;
        }

        $oldStatus = (string) $todo['status'];
        $finalStatus = ($newStatus !== null && array_key_exists($newStatus, self::TODO_STATUSES)) ? $newStatus : $oldStatus;

        if ($finalStatus !== $oldStatus) {
            $this->applyTodoStatus($todo, $finalStatus, $actorId, $cleanNote, max(0, $minutesSpent));
        } else {
            $this->insertTodoLog($todoId, $actorId, 'progress_note', $cleanNote, $oldStatus, $oldStatus, null, null, max(0, $minutesSpent));
            $actorName = $this->userDisplayName($actorId);
            $this->logStaffActivity(
                (int) $todo['staff_user_id'],
                $actorId,
                'todo_log_added',
                'Logged work on "' . $todo['title'] . '": ' . mb_substr($cleanNote, 0, 160),
                ['todo_id' => $todoId, 'minutes_spent' => max(0, $minutesSpent)]
            );
            $creatorId = (int) ($todo['created_by'] ?? 0);
            if ($creatorId > 0 && $creatorId !== $actorId) {
                $this->notifications->notifyUser(
                    $creatorId,
                    'todo_log_added',
                    'Work Log Added on Assigned Task',
                    $actorName . ' logged progress on "' . $todo['title'] . '": ' . mb_substr($cleanNote, 0, 140),
                    '/admin/operations/todos?tab=delegated',
                    $actorId,
                    'todo',
                    $todoId,
                    'todos'
                );
            }
        }

        return true;
    }

    public function updateTodoStatus(int $todoId, string $newStatus, int $actorId, string $note = '', bool $allowTeam = false): bool
    {
        $todo = $this->findTodo($todoId, $actorId, $allowTeam);
        if ($todo === null || !array_key_exists($newStatus, self::TODO_STATUSES)) {
            return false;
        }

        $this->applyTodoStatus($todo, $newStatus, $actorId, trim($note));
        return true;
    }

    public function extendTodoDeadline(int $todoId, string $newDueDate, string $reason, int $actorId, bool $allowTeam = false): ?string
    {
        $todo = $this->findTodo($todoId, $actorId, $allowTeam);
        if ($todo === null) {
            return 'Task not found or access denied.';
        }
        $currentDue = (string) $todo['due_date'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDueDate) || $newDueDate <= $currentDue) {
            return 'New deadline must be later than the current deadline (' . date('d M Y', strtotime($currentDue)) . ').';
        }
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            return 'Please provide a reason for increasing the deadline.';
        }

        $this->db->prepare(
            'UPDATE staff_todos SET due_date=?, deadline_extensions_count = deadline_extensions_count + 1 WHERE id=?'
        )->execute([$newDueDate, $todoId]);

        $msg = 'Deadline extended from ' . date('d M Y', strtotime($currentDue)) . ' to ' . date('d M Y', strtotime($newDueDate)) . '. Reason: ' . $cleanReason;
        $this->insertTodoLog($todoId, $actorId, 'deadline_extended', $msg, (string) $todo['status'], (string) $todo['status'], $currentDue, $newDueDate);
        $this->logStaffActivity((int) $todo['staff_user_id'], $actorId, 'todo_deadline_extended', 'Extended deadline on "' . $todo['title'] . '" to ' . date('d M Y', strtotime($newDueDate)) . ' (' . $cleanReason . ').', [
            'todo_id' => $todoId,
            'old_due_date' => $currentDue,
            'new_due_date' => $newDueDate,
        ]);
        $this->notifications->notifyAdmin('todo', 'Task deadline extended', $this->userDisplayName($actorId) . ' moved "' . $todo['title'] . '" from ' . $currentDue . ' to ' . $newDueDate . '.', '/admin/operations/todos', (int) $todo['staff_user_id'], 'todo', $todoId, 'todos', null, $actorId);
        $creatorId = (int) ($todo['created_by'] ?? 0);
        if ($creatorId > 0 && $creatorId !== $actorId && $creatorId !== (int) $todo['staff_user_id']) {
            $this->notifications->notifyUser($creatorId, 'todo_deadline_extended', 'Assigned Task Deadline Extended', '"' . $todo['title'] . '" moved to ' . date('d M Y', strtotime($newDueDate)) . '.', '/admin/operations/todos?tab=delegated', $actorId, 'todo', $todoId, 'todos');
        }

        return null;
    }

    public function deleteTodo(int $todoId, int $actorId, bool $allowTeam = false): bool
    {
        $todo = $this->findTodo($todoId, $actorId, $allowTeam);
        if ($todo === null) {
            return false;
        }
        $this->db->prepare('UPDATE staff_todos SET deleted_at=NOW() WHERE id=?')->execute([$todoId]);
        $this->logStaffActivity((int) $todo['staff_user_id'], $actorId, 'todo_deleted', 'Removed task "' . $todo['title'] . '".', ['todo_id' => $todoId]);
        return true;
    }

    private function applyTodoStatus(array $todo, string $newStatus, int $actorId, string $note = '', int $minutesSpent = 0): void
    {
        $todoId = (int) $todo['id'];
        $oldStatus = (string) $todo['status'];
        $today = date('Y-m-d');
        $closedEarly = 0;
        $completedAt = null;
        $completedBy = null;

        if ($newStatus === 'completed') {
            $closedEarly = ($today < (string) $todo['due_date']) ? 1 : 0;
            $completedAt = date('Y-m-d H:i:s');
            $completedBy = $actorId;
        }

        $this->db->prepare(
            'UPDATE staff_todos SET status=?, closed_early=?, completed_at=?, completed_by=? WHERE id=?'
        )->execute([$newStatus, $closedEarly, $completedAt, $completedBy, $todoId]);

        $label = self::TODO_STATUSES[$newStatus];
        $logType = $newStatus === 'completed' ? 'completed' : 'status_change';
        $logMessage = $note !== ''
            ? $note
            : ($closedEarly === 1
                ? 'Closed completed before deadline (' . date('d M Y', strtotime((string) $todo['due_date'])) . ').'
                : 'Status updated from ' . self::TODO_STATUSES[$oldStatus] . ' to ' . $label . '.');

        $this->insertTodoLog($todoId, $actorId, $logType, $logMessage, $oldStatus, $newStatus, null, null, $minutesSpent);
        $this->logStaffActivity(
            (int) $todo['staff_user_id'],
            $actorId,
            $newStatus === 'completed' ? ($closedEarly === 1 ? 'todo_closed_early' : 'todo_completed') : 'todo_status_updated',
            'Task "' . $todo['title'] . '" -> ' . $label . ($closedEarly === 1 ? ' (Closed Early before deadline)' : '') . ($note !== '' ? ' · ' . $note : ''),
            ['todo_id' => $todoId, 'old_status' => $oldStatus, 'new_status' => $newStatus, 'closed_early' => $closedEarly]
        );
        $actorName = $this->userDisplayName($actorId);
        $creatorId = (int) ($todo['created_by'] ?? 0);
        if ($creatorId > 0 && $creatorId !== $actorId) {
            $this->notifications->notifyUser(
                $creatorId,
                'todo_status_updated',
                'Assigned Task -> ' . $label,
                $actorName . ' marked "' . $todo['title'] . '" as ' . $label . ($note !== '' ? ' (' . mb_substr($note, 0, 100) . ')' : '.'),
                '/admin/operations/todos?tab=delegated',
                $actorId,
                'todo',
                $todoId,
                'todos'
            );
        }
    }

    private function findTodo(int $todoId, int $actorId, bool $allowTeam): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM staff_todos WHERE id=? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$todoId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        if (!$allowTeam && (int) $row['staff_user_id'] !== $actorId) {
            return null;
        }
        return $row;
    }

    private function insertTodoLog(
        int $todoId,
        ?int $actorId,
        string $logType,
        string $note,
        ?string $oldStatus = null,
        ?string $newStatus = null,
        ?string $oldDueDate = null,
        ?string $newDueDate = null,
        int $minutesSpent = 0
    ): void {
        $this->db->prepare(
            'INSERT INTO staff_todo_logs (todo_id, actor_user_id, log_type, note, old_status, new_status, old_due_date, new_due_date, minutes_spent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$todoId, $actorId, $logType, $note, $oldStatus, $newStatus, $oldDueDate, $newDueDate, $minutesSpent]);
    }

    // -------------------------------------------------------------------------
    // Leave & Unavailability Management
    // -------------------------------------------------------------------------

    public function createLeaveRequest(int $staffUserId, array $input): ?string
    {
        $type = (string) ($input['leave_type'] ?? 'unavailability');
        if (!array_key_exists($type, self::LEAVE_TYPES)) {
            $type = 'unavailability';
        }
        $startDate = trim((string) ($input['start_date'] ?? ''));
        $endDate = trim((string) ($input['end_date'] ?? $startDate));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            return 'Select a valid start date.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) || $endDate < $startDate) {
            $endDate = $startDate;
        }

        $dayPart = (string) ($input['day_part'] ?? 'full');
        if (!in_array($dayPart, ['full', 'first_half', 'second_half'], true)) {
            $dayPart = 'full';
        }
        if ($type === 'half_day' && $dayPart === 'full') {
            $dayPart = 'first_half';
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        if ($reason === '') {
            return 'Please provide a brief reason for your leave or unavailability.';
        }

        $overlapStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM staff_leave_requests
             WHERE staff_user_id=? AND status IN ('pending','approved') AND start_date <= ? AND end_date >= ?"
        );
        $overlapStmt->execute([$staffUserId, $endDate, $startDate]);
        if ((int) $overlapStmt->fetchColumn() > 0) {
            return 'You already have a pending or approved leave/unavailability entry covering those dates.';
        }

        $daysCount = count($this->dateRangeStrings($startDate, $endDate));
        $totalDays = ($dayPart !== 'full' && $startDate === $endDate) ? 0.5 : (float) $daysCount;

        $stmt = $this->db->prepare(
            "INSERT INTO staff_leave_requests (staff_user_id, leave_type, start_date, end_date, total_days, day_part, reason, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([$staffUserId, $type, $startDate, $endDate, $totalDays, $dayPart, $reason]);
        $leaveId = (int) $this->db->lastInsertId();

        $dateSpan = date('d M Y', strtotime($startDate)) . ($endDate !== $startDate ? ' – ' . date('d M Y', strtotime($endDate)) : '');
        $this->logStaffActivity($staffUserId, $staffUserId, 'leave_requested', 'Submitted ' . self::LEAVE_TYPES[$type] . ' for ' . $dateSpan . ' (' . $totalDays . ' day).', ['leave_id' => $leaveId]);
        $this->notifications->notifyAdmin('leave', 'Leave / Unavailability request', self::LEAVE_TYPES[$type] . ' requested for ' . $dateSpan . '.', '/admin/leave/approvals', $staffUserId, 'leave', $leaveId);

        return null;
    }

    public function cancelLeaveRequest(int $leaveId, int $staffUserId): bool
    {
        $stmt = $this->db->prepare("SELECT * FROM staff_leave_requests WHERE id=? AND staff_user_id=? AND status='pending' LIMIT 1");
        $stmt->execute([$leaveId, $staffUserId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }
        $this->db->prepare("UPDATE staff_leave_requests SET status='cancelled' WHERE id=?")->execute([$leaveId]);
        $this->logStaffActivity($staffUserId, $staffUserId, 'leave_cancelled', 'Cancelled pending leave request for ' . date('d M Y', strtotime((string) $row['start_date'])) . '.', ['leave_id' => $leaveId]);
        return true;
    }

    public function reviewLeaveRequest(int $leaveId, string $decision, string $note, int $actorId): bool
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            return false;
        }
        $stmt = $this->db->prepare('SELECT * FROM staff_leave_requests WHERE id=? LIMIT 1');
        $stmt->execute([$leaveId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        $this->db->prepare(
            'UPDATE staff_leave_requests SET status=?, reviewed_by=?, reviewed_at=?, review_note=? WHERE id=?'
        )->execute([$decision, $actorId, date('Y-m-d H:i:s'), trim($note) !== '' ? trim($note) : null, $leaveId]);

        $dateSpan = date('d M Y', strtotime((string) $row['start_date'])) . ($row['end_date'] !== $row['start_date'] ? ' – ' . date('d M Y', strtotime((string) $row['end_date'])) : '');
        $this->logStaffActivity(
            (int) $row['staff_user_id'],
            $actorId,
            'leave_' . $decision,
            'Admin ' . $decision . ' ' . self::LEAVE_TYPES[(string) $row['leave_type']] . ' (' . $dateSpan . ')' . ($note !== '' ? ' · ' . $note : '.'),
            ['leave_id' => $leaveId, 'status' => $decision]
        );
        $this->audit->log($actorId, 'leave_' . $decision, 'leave', 'leave_request', $leaveId, ['staff_user_id' => (int) $row['staff_user_id']]);
        $this->notifications->notifyUser(
            (int) $row['staff_user_id'],
            'leave_' . $decision,
            'Leave Request ' . ucfirst($decision),
            'Your ' . (self::LEAVE_TYPES[(string) $row['leave_type']] ?? 'leave') . ' (' . $dateSpan . ') was ' . $decision . ($note !== '' ? ': ' . $note : '.'),
            '/admin/leave/my',
            $actorId,
            'leave_request',
            $leaveId,
            'self_leave'
        );

        return true;
    }

    public function listLeaveRequests(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['staff_user_id'])) {
            $where[] = 'l.staff_user_id = :staff_id';
            $params['staff_id'] = (int) $filters['staff_user_id'];
        }
        $status = (string) ($filters['status'] ?? '');
        if ($status !== '' && in_array($status, ['pending', 'approved', 'rejected', 'cancelled'], true)) {
            $where[] = 'l.status = :status';
            $params['status'] = $status;
        }
        $type = (string) ($filters['leave_type'] ?? '');
        if ($type !== '' && array_key_exists($type, self::LEAVE_TYPES)) {
            $where[] = 'l.leave_type = :leave_type';
            $params['leave_type'] = $type;
        }
        $month = (string) ($filters['month'] ?? '');
        if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
            [$ms, $me] = $this->monthBounds($month);
            $where[] = '(l.start_date <= :m_end AND l.end_date >= :m_start)';
            $params['m_end'] = $me;
            $params['m_start'] = $ms;
        }

        $sql = "SELECT l.*,
                       COALESCE(NULLIF(u.display_name,''), CONCAT_WS(' ', u.first_name, u.last_name)) AS staff_name,
                       u.employee_code, u.department,
                       CONCAT_WS(' ', r.first_name, r.last_name) AS reviewer_name
                FROM staff_leave_requests l
                INNER JOIN users u ON u.id = l.staff_user_id
                LEFT JOIN users r ON r.id = l.reviewed_by
                WHERE " . implode(' AND ', $where) . "
                ORDER BY CASE WHEN l.status='pending' THEN 0 ELSE 1 END, l.start_date DESC, l.created_at DESC
                LIMIT 200";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function leaveDashboardStats(): array
    {
        $today = date('Y-m-d');
        [$ms, $me] = $this->monthBounds(date('Y-m'));
        return [
            'pending' => (int) $this->db->query("SELECT COUNT(*) FROM staff_leave_requests WHERE status='pending'")->fetchColumn(),
            'on_leave_today' => (int) $this->db->query("SELECT COUNT(DISTINCT staff_user_id) FROM staff_leave_requests WHERE status='approved' AND '{$today}' BETWEEN start_date AND end_date")->fetchColumn(),
            'approved_month' => (int) $this->db->query("SELECT COUNT(*) FROM staff_leave_requests WHERE status='approved' AND start_date <= '{$me}' AND end_date >= '{$ms}'")->fetchColumn(),
            'rejected' => (int) $this->db->query("SELECT COUNT(*) FROM staff_leave_requests WHERE status='rejected'")->fetchColumn(),
        ];
    }

    // -------------------------------------------------------------------------
    // Team Activity Logs & Staff Profile Snapshot
    // -------------------------------------------------------------------------

    public function teamActivityLogs(array $filters = []): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['staff_user_id'])) {
            $where[] = 'a.staff_user_id = :staff_id';
            $params['staff_id'] = (int) $filters['staff_user_id'];
        }
        if (($action = trim((string) ($filters['action'] ?? ''))) !== '') {
            $where[] = 'a.action LIKE :action';
            $params['action'] = $action . '%';
        }
        if (($from = trim((string) ($filters['date_from'] ?? ''))) !== '') {
            $where[] = 'DATE(a.created_at) >= :date_from';
            $params['date_from'] = $from;
        }
        if (($to = trim((string) ($filters['date_to'] ?? ''))) !== '') {
            $where[] = 'DATE(a.created_at) <= :date_to';
            $params['date_to'] = $to;
        }
        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $where[] = '(a.description LIKE :q1 OR u.display_name LIKE :q2)';
            $params['q1'] = '%' . $q . '%';
            $params['q2'] = '%' . $q . '%';
        }

        $sql = "SELECT a.*,
                       COALESCE(NULLIF(u.display_name,''), CONCAT_WS(' ', u.first_name, u.last_name)) AS staff_name,
                       u.employee_code,
                       CONCAT_WS(' ', act.first_name, act.last_name) AS actor_name
                FROM user_activity_logs a
                INNER JOIN users u ON u.id = a.staff_user_id
                LEFT JOIN users act ON act.id = a.actor_user_id
                WHERE " . implode(' AND ', $where) . '
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT 200';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function staffProfileSnapshot(int $staffUserId): array
    {
        $month = date('Y-m');
        $today = date('Y-m-d');

        $attendance = $this->staffMonthAttendance($staffUserId, $month);
        $openSession = $this->openSession($staffUserId);

        $rosterStmt = $this->db->prepare(
            "SELECT * FROM staff_roster_entries WHERE staff_user_id=? AND roster_date>=? AND deleted_at IS NULL AND status<>'cancelled' ORDER BY roster_date ASC LIMIT 6"
        );
        $rosterStmt->execute([$staffUserId, $today]);

        $todoStmt = $this->db->prepare(
            "SELECT * FROM staff_todos WHERE staff_user_id=? AND deleted_at IS NULL ORDER BY FIELD(status,'in_progress','blocked','pending','completed','cancelled'), due_date ASC LIMIT 8"
        );
        $todoStmt->execute([$staffUserId]);

        $leaveStmt = $this->db->prepare(
            'SELECT * FROM staff_leave_requests WHERE staff_user_id=? ORDER BY start_date DESC LIMIT 5'
        );
        $leaveStmt->execute([$staffUserId]);

        return [
            'is_online' => $openSession !== null,
            'open_session' => $openSession,
            'month_hours' => self::formatDuration((int) $attendance['total_seconds']),
            'month_days' => (int) $attendance['days_worked'],
            'upcoming_roster' => $rosterStmt->fetchAll(PDO::FETCH_ASSOC),
            'todos' => $todoStmt->fetchAll(PDO::FETCH_ASSOC),
            'leaves' => $leaveStmt->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        return sprintf('%02dh %02dm', $h, $m);
    }

    private function userDisplayName(int $userId): string
    {
        if ($userId < 1) {
            return 'System';
        }
        $stmt = $this->db->prepare("SELECT COALESCE(NULLIF(display_name,''), CONCAT_WS(' ', first_name, last_name)) FROM users WHERE id=? LIMIT 1");
        $stmt->execute([$userId]);
        $name = trim((string) ($stmt->fetchColumn() ?: ''));
        return $name !== '' ? $name : 'Team Member';
    }

    public static function formatClock(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }

    public function normalizeMonth(string $month): string
    {
        return preg_match('/^\d{4}-\d{2}$/', $month) ? $month : date('Y-m');
    }

    public function monthBounds(string $month): array
    {
        $month = $this->normalizeMonth($month);
        $start = $month . '-01';
        $end = date('Y-m-t', strtotime($start));
        return [$start, $end];
    }

    private function dateRangeStrings(string $startDate, string $endDate): array
    {
        try {
            $start = new DateTimeImmutable($startDate);
            $end = (new DateTimeImmutable($endDate))->modify('+1 day');
            $out = [];
            foreach (new DatePeriod($start, new DateInterval('P1D'), $end) as $dt) {
                $out[] = $dt->format('Y-m-d');
            }
            return $out ?: [$startDate];
        } catch (Throwable) {
            return [$startDate];
        }
    }

    private function overlapDaysInRange(string $leaveStart, string $leaveEnd, float $totalDays, string $rangeStart, string $rangeEnd): float
    {
        $from = max($leaveStart, $rangeStart);
        $to = min($leaveEnd, $rangeEnd);
        if ($to < $from) {
            return 0.0;
        }
        if ($leaveStart === $leaveEnd && $totalDays < 1.0) {
            return $totalDays;
        }
        return (float) count($this->dateRangeStrings($from, $to));
    }

    private function logStaffActivity(int $staffUserId, ?int $actorId, string $action, string $description, array $metadata = []): void
    {
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO user_activity_logs (staff_user_id, actor_user_id, action, description, metadata) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $staffUserId,
                $actorId,
                $action,
                mb_substr($description, 0, 500),
                $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        } catch (Throwable $e) {
            error_log('Staff activity log write failed: ' . $e->getMessage());
        }
    }
}
