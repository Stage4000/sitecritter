ALTER TABLE users ADD COLUMN IF NOT EXISTS auth_generation INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS account_password_resets (
    token_hash CHAR(64) NOT NULL PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    KEY idx_account_password_resets_user (user_id),
    KEY idx_account_password_resets_expiry (expires_at),
    CONSTRAINT fk_account_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
