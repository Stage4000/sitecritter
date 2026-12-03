-- Existing Forum records remain private. Only an explicit, checked owner action fills this snapshot.
CREATE TABLE IF NOT EXISTS forum_publications (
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
    UNIQUE KEY uq_forum_publication_key (public_key),
    CONSTRAINT fk_forum_publication_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE,
    CONSTRAINT fk_forum_publication_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_forum_publication_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_forum_publication_actor FOREIGN KEY (last_actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
