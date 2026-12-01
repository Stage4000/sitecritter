CREATE TABLE IF NOT EXISTS platform_integration_credentials (
    setting_name VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    key_version VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    nonce_base64 VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ciphertext_base64 VARCHAR(384) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB;
