-- Nonsecret platform-wide branding overrides. Credentials are not stored here.
CREATE TABLE IF NOT EXISTS platform_public_settings (
    singleton TINYINT UNSIGNED NOT NULL PRIMARY KEY CHECK (singleton = 1),
    display_name VARCHAR(80) NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO platform_public_settings (singleton) VALUES (1);
