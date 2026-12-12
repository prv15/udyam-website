-- Staff Operations, Attendance Timesheets, Roster Calendar, To-Do Tracker & Leave Management.
-- Additive migration: preserves all existing users, roles, staff profiles, and digital business cards.

CREATE TABLE IF NOT EXISTS staff_attendance_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_user_id BIGINT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    punched_in_at DATETIME NOT NULL,
    punched_out_at DATETIME NULL,
    duration_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    work_mode ENUM('office','remote','field') NOT NULL DEFAULT 'office',
    punch_in_note VARCHAR(500) NULL,
    punch_out_note VARCHAR(500) NULL,
    source ENUM('self','admin_adjustment') NOT NULL DEFAULT 'self',
    adjusted_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_hr_att_staff_date (staff_user_id, work_date, punched_in_at),
    INDEX idx_hr_att_open (staff_user_id, punched_out_at),
    INDEX idx_hr_att_date (work_date),
    CONSTRAINT fk_hr_att_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_att_adjusted_by FOREIGN KEY (adjusted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_attendance_reconciliations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_user_id BIGINT UNSIGNED NOT NULL,
    reconcile_month CHAR(7) NOT NULL,
    total_worked_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    adjustment_seconds INT NOT NULL DEFAULT 0,
    payable_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    status ENUM('draft','verified','locked_for_payroll') NOT NULL DEFAULT 'draft',
    remarks TEXT NULL,
    reconciled_by BIGINT UNSIGNED NULL,
    reconciled_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_hr_reconcile_staff_month (staff_user_id, reconcile_month),
    CONSTRAINT fk_hr_reconcile_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_reconcile_by FOREIGN KEY (reconciled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_roster_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_user_id BIGINT UNSIGNED NOT NULL,
    roster_date DATE NOT NULL,
    title VARCHAR(255) NOT NULL,
    work_category VARCHAR(80) NOT NULL DEFAULT 'operations',
    customer_record_id BIGINT UNSIGNED NULL,
    start_time TIME NULL,
    end_time TIME NULL,
    work_mode ENUM('office','remote','field') NOT NULL DEFAULT 'office',
    priority ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
    status ENUM('scheduled','in_progress','completed','cancelled') NOT NULL DEFAULT 'scheduled',
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_hr_roster_date_staff (roster_date, staff_user_id, deleted_at),
    INDEX idx_hr_roster_staff_status (staff_user_id, status, roster_date),
    CONSTRAINT fk_hr_roster_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_roster_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_todos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_user_id BIGINT UNSIGNED NOT NULL,
    roster_entry_id BIGINT UNSIGNED NULL,
    customer_record_id BIGINT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    work_category VARCHAR(80) NOT NULL DEFAULT 'general',
    priority ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
    status ENUM('pending','in_progress','blocked','completed','cancelled') NOT NULL DEFAULT 'pending',
    work_date DATE NOT NULL,
    original_due_date DATE NOT NULL,
    due_date DATE NOT NULL,
    deadline_extensions_count INT UNSIGNED NOT NULL DEFAULT 0,
    closed_early TINYINT(1) NOT NULL DEFAULT 0,
    completed_at DATETIME NULL,
    completed_by BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL,
    INDEX idx_hr_todo_staff_status (staff_user_id, status, due_date, deleted_at),
    INDEX idx_hr_todo_work_date (work_date, deleted_at),
    INDEX idx_hr_todo_due (due_date, status),
    CONSTRAINT fk_hr_todo_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_todo_roster FOREIGN KEY (roster_entry_id) REFERENCES staff_roster_entries(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_todo_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    todo_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    log_type ENUM('progress_note','status_change','deadline_extended','completed','created') NOT NULL DEFAULT 'progress_note',
    note TEXT NOT NULL,
    old_status VARCHAR(30) NULL,
    new_status VARCHAR(30) NULL,
    old_due_date DATE NULL,
    new_due_date DATE NULL,
    minutes_spent INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_hr_todo_logs_todo (todo_id, created_at),
    CONSTRAINT fk_hr_todo_logs_todo FOREIGN KEY (todo_id) REFERENCES staff_todos(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_todo_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_leave_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_user_id BIGINT UNSIGNED NOT NULL,
    leave_type ENUM('unavailability','casual','sick','earned','half_day','comp_off') NOT NULL DEFAULT 'unavailability',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    total_days DECIMAL(4,1) NOT NULL DEFAULT 1.0,
    day_part ENUM('full','first_half','second_half') NOT NULL DEFAULT 'full',
    reason TEXT NOT NULL,
    status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    review_note TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_hr_leave_staff_dates (staff_user_id, start_date, end_date),
    INDEX idx_hr_leave_status (status, start_date),
    CONSTRAINT fk_hr_leave_staff FOREIGN KEY (staff_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_hr_leave_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
