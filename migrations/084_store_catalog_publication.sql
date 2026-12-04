-- Private products remain private until an owner explicitly approves a complete public copy.
CREATE TABLE IF NOT EXISTS store_catalog_publications (
    website_id BIGINT UNSIGNED PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    public_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    state VARCHAR(16) NOT NULL DEFAULT 'private',
    snapshot_json MEDIUMTEXT NULL,
    snapshot_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    last_operation VARCHAR(16) NOT NULL,
    last_expected_revision INT UNSIGNED NOT NULL DEFAULT 0,
    last_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    last_actor_user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    published_at DATETIME NULL,
    withdrawn_at DATETIME NULL,
    UNIQUE KEY uq_store_catalog_publication_key (public_key),
    CONSTRAINT fk_store_catalog_publication_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE,
    CONSTRAINT fk_store_catalog_publication_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_store_catalog_publication_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_store_catalog_publication_actor FOREIGN KEY (last_actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS store_catalog_publication_media (
    website_id BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    extension VARCHAR(4) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mime VARCHAR(32) NOT NULL,
    byte_count INT UNSIGNED NOT NULL,
    content MEDIUMBLOB NOT NULL,
    PRIMARY KEY (website_id, sha256, extension),
    CONSTRAINT fk_store_catalog_media_publication FOREIGN KEY (website_id) REFERENCES store_catalog_publications(website_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
