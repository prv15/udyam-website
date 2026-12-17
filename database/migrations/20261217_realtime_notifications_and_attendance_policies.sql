-- Additive migration for Role/User Targeted Real-Time Notifications,
-- Staff Task Delegation, Inactivity Offline Interval Logs, and Office Hours / Overtime Auto Punch-Out.

ALTER TABLE admin_notifications
    ADD COLUMN IF NOT EXISTS recipient_user_id BIGINT UNSIGNED NULL AFTER customer_id,
    ADD COLUMN IF NOT EXISTS actor_user_id BIGINT UNSIGNED NULL AFTER recipient_user_id,
    ADD COLUMN IF NOT EXISTS permission_module VARCHAR(80) NULL AFTER type,
    ADD COLUMN IF NOT EXISTS permission_action VARCHAR(40) NULL DEFAULT 'view' AFTER permission_module;

CREATE TABLE IF NOT EXISTS admin_notification_user_states (
    notification_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    read_at DATETIME NULL,
    deleted_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id, user_id),
    INDEX idx_notif_user_state (user_id, deleted_at, read_at),
    CONSTRAINT fk_notif_state_notif FOREIGN KEY (notification_id) REFERENCES admin_notifications(id) ON DELETE CASCADE,
    CONSTRAINT fk_notif_state_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE staff_attendance_sessions
    ADD COLUMN IF NOT EXISTS last_activity_at DATETIME NULL AFTER punched_in_at,
    ADD COLUMN IF NOT EXISTS close_reason VARCHAR(40) NOT NULL DEFAULT 'manual' AFTER source,
    ADD COLUMN IF NOT EXISTS is_overtime TINYINT(1) NOT NULL DEFAULT 0 AFTER close_reason,
    ADD COLUMN IF NOT EXISTS overtime_until DATETIME NULL AFTER is_overtime,
    ADD COLUMN IF NOT EXISTS overtime_reason VARCHAR(500) NULL AFTER overtime_until,
    ADD COLUMN IF NOT EXISTS overtime_requested_at DATETIME NULL AFTER overtime_reason;

CREATE TABLE IF NOT EXISTS staff_attendance_offline_logs (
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
    INDEX idx_hr_offline_open (staff_user_id, offline_ended_at),
    CONSTRAINT fk_hr_offline_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_offline_session FOREIGN KEY (session_id) REFERENCES staff_attendance_sessions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
