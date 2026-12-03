-- Additive reporting/audit/document metadata extension.
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL AFTER status;
ALTER TABLE customer_documents ADD COLUMN IF NOT EXISTS description TEXT NULL AFTER title;
ALTER TABLE customer_documents ADD COLUMN IF NOT EXISTS document_type VARCHAR(100) NULL AFTER category;
ALTER TABLE customer_documents ADD COLUMN IF NOT EXISTS expires_at DATE NULL AFTER status;
CREATE TABLE IF NOT EXISTS admin_activity_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,actor_user_id BIGINT UNSIGNED NULL,action VARCHAR(100) NOT NULL,module VARCHAR(100) NOT NULL,entity_type VARCHAR(100) NULL,entity_id BIGINT UNSIGNED NULL,metadata JSON NULL,ip_address VARCHAR(45) NULL,user_agent VARCHAR(500) NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_admin_activity_module_created(module,created_at),INDEX idx_admin_activity_actor_created(actor_user_id,created_at),CONSTRAINT fk_admin_activity_actor FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
