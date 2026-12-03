-- Additive Partner Management, Dynamic FY Turnover, Foldered Documents, MOU & Internal Rating enhancements.
-- Preserves all existing data including users.created_at and joined_at as Udyam Portal Registration Date.

ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS organization_registration_year SMALLINT UNSIGNED NULL AFTER company_type;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS mou_status VARCHAR(24) NOT NULL DEFAULT 'not_signed' AFTER annual_turnover_range;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS mou_signed_date DATE NULL AFTER mou_status;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS mou_pending_with VARCHAR(40) NULL AFTER mou_signed_date;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS mou_pending_reason TEXT NULL AFTER mou_pending_with;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS mou_last_followup_date DATE NULL AFTER mou_pending_reason;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS mou_next_followup_date DATE NULL AFTER mou_last_followup_date;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS mou_remarks TEXT NULL AFTER mou_next_followup_date;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS mou_document_id BIGINT UNSIGNED NULL AFTER mou_remarks;
ALTER TABLE customer_profiles ADD COLUMN IF NOT EXISTS udyam_rating DECIMAL(3,2) NULL AFTER mou_document_id;

ALTER TABLE customer_documents ADD COLUMN IF NOT EXISTS folder_id BIGINT UNSIGNED NULL AFTER category;
ALTER TABLE customer_documents ADD COLUMN IF NOT EXISTS visibility VARCHAR(24) NOT NULL DEFAULT 'shared' AFTER status;

CREATE TABLE IF NOT EXISTS partner_turnovers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    financial_year VARCHAR(12) NOT NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    currency VARCHAR(10) NOT NULL DEFAULT 'INR',
    notes VARCHAR(500) NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_partner_turnover_customer_fy (customer_id, financial_year),
    INDEX idx_partner_turnovers_fy_amount (financial_year, amount),
    CONSTRAINT fk_partner_turnovers_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS partner_turnover_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    financial_year VARCHAR(12) NOT NULL,
    previous_amount DECIMAL(18,2) NULL,
    new_amount DECIMAL(18,2) NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'INR',
    source VARCHAR(40) NOT NULL DEFAULT 'admin',
    updated_by BIGINT UNSIGNED NULL,
    notes VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_partner_turnover_logs_customer (customer_id, created_at),
    CONSTRAINT fk_partner_turnover_logs_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS partner_mou_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    previous_status VARCHAR(24) NULL,
    new_status VARCHAR(24) NOT NULL,
    pending_with VARCHAR(40) NULL,
    pending_reason TEXT NULL,
    signed_date DATE NULL,
    last_followup_date DATE NULL,
    next_followup_date DATE NULL,
    remarks TEXT NULL,
    mou_document_id BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_partner_mou_logs_customer (customer_id, created_at),
    CONSTRAINT fk_partner_mou_logs_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS partner_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    overall_rating DECIMAL(3,2) NOT NULL,
    cooperation_rating TINYINT UNSIGNED NULL,
    behaviour_rating TINYINT UNSIGNED NULL,
    payment_rating TINYINT UNSIGNED NULL,
    documentation_rating TINYINT UNSIGNED NULL,
    relationship_rating TINYINT UNSIGNED NULL,
    review_reason VARCHAR(500) NOT NULL,
    feedback TEXT NULL,
    visibility VARCHAR(24) NOT NULL DEFAULT 'internal',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_partner_reviews_customer (customer_id, reviewed_at),
    CONSTRAINT fk_partner_reviews_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_document_folders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(120) NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    visibility VARCHAR(24) NOT NULL DEFAULT 'shared',
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_customer_doc_folders_slug (customer_id, slug),
    INDEX idx_customer_doc_folders_active (customer_id, is_archived, sort_order),
    CONSTRAINT fk_customer_doc_folders_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
