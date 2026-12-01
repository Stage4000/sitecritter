-- The installation owner is a single immutable application-level binding.
CREATE TABLE IF NOT EXISTS platform_owner (
    singleton TINYINT UNSIGNED NOT NULL PRIMARY KEY CHECK (singleton = 1),
    user_id BIGINT UNSIGNED NULL,
    bound_at DATETIME NULL,
    UNIQUE KEY uq_platform_owner_user (user_id),
    CONSTRAINT fk_platform_owner_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
INSERT IGNORE INTO platform_owner (singleton) VALUES (1);

CREATE TABLE IF NOT EXISTS platform_super_admin_grants (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    granted_at DATETIME NOT NULL,
    CONSTRAINT fk_platform_super_admin_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
