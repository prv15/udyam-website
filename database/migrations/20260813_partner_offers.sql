CREATE TABLE IF NOT EXISTS partner_offers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(180) NOT NULL, description TEXT NULL, coupon_code VARCHAR(80) NOT NULL,
 target_type ENUM('subscription','service') NOT NULL, target_id BIGINT UNSIGNED NOT NULL,
 pricing_type ENUM('discounted','free') NOT NULL DEFAULT 'discounted', offer_price DECIMAL(12,2) NULL,
 starts_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NOT NULL,
 status ENUM('draft','active','archived') NOT NULL DEFAULT 'active', created_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_partner_offers_coupon (coupon_code), INDEX idx_partner_offers_public (status,expires_at,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_offers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id BIGINT UNSIGNED NOT NULL, offer_id BIGINT UNSIGNED NOT NULL,
 coupon_code VARCHAR(80) NOT NULL, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NOT NULL,
 status ENUM('active','used','expired','cancelled') NOT NULL DEFAULT 'active', used_at DATETIME NULL,
 UNIQUE KEY uq_customer_offer (customer_id,offer_id), INDEX idx_customer_offers_active (customer_id,status,expires_at),
 CONSTRAINT fk_customer_offers_customer FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_customer_offers_offer FOREIGN KEY (offer_id) REFERENCES partner_offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
