ALTER TABLE users ADD COLUMN IF NOT EXISTS auth_generation INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS account_password_resets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    request_nonce CHAR(64) NULL,
    requested_email_hash CHAR(64) NOT NULL,
    delivery_state VARCHAR(16) NOT NULL DEFAULT 'queued',
    user_id BIGINT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    delivered_at BIGINT UNSIGNED NULL,
    KEY idx_account_password_resets_user (user_id),
    KEY idx_account_password_resets_expiry (expires_at),
    CONSTRAINT fk_account_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
