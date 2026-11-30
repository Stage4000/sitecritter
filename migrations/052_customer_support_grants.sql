CREATE TABLE IF NOT EXISTS customer_support_grants (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    customer_user_id BIGINT UNSIGNED NOT NULL,
    admin_user_id BIGINT UNSIGNED NOT NULL,
    granted_at BIGINT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    opened_at BIGINT UNSIGNED NULL,
    session_expires_at BIGINT UNSIGNED NULL,
    revoked_at BIGINT UNSIGNED NULL,
    ended_at BIGINT UNSIGNED NULL,
    INDEX idx_support_customer_user (customer_user_id, id),
    INDEX idx_support_admin_customer (admin_user_id, customer_id, id),
    CONSTRAINT fk_support_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_support_customer_user FOREIGN KEY (customer_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_support_admin_user FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_support_codes (
    digest CHAR(64) PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    admin_user_id BIGINT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    used_at BIGINT UNSIGNED NULL,
    CONSTRAINT fk_support_code_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_support_code_admin FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
