CREATE TABLE IF NOT EXISTS paid_access_private_pages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    create_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    draft_revision INT UNSIGNED NOT NULL DEFAULT 1,
    generation INT UNSIGNED NOT NULL DEFAULT 0,
    is_published TINYINT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_paid_page_site_id (website_id, id),
    UNIQUE KEY uq_paid_page_create (website_id, create_key),
    CONSTRAINT fk_paid_page_portal FOREIGN KEY (website_id) REFERENCES paid_access_member_portals(website_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS paid_access_private_page_revisions (
    website_id BIGINT UNSIGNED NOT NULL,
    page_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    title VARCHAR(120) NOT NULL,
    body TEXT NOT NULL,
    PRIMARY KEY (website_id, page_id, revision),
    CONSTRAINT fk_paid_page_revision_page FOREIGN KEY (website_id, page_id) REFERENCES paid_access_private_pages(website_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS paid_access_private_publications (
    website_id BIGINT UNSIGNED NOT NULL,
    page_id BIGINT UNSIGNED NOT NULL,
    generation INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    published_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (website_id, page_id, generation),
    CONSTRAINT fk_paid_publication_revision FOREIGN KEY (website_id, page_id, revision)
        REFERENCES paid_access_private_page_revisions(website_id, page_id, revision) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS paid_access_page_grants (
    website_id BIGINT UNSIGNED NOT NULL,
    page_id BIGINT UNSIGNED NOT NULL,
    generation INT UNSIGNED NOT NULL,
    member_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    expires_at BIGINT UNSIGNED NULL,
    revoked_at BIGINT UNSIGNED NULL,
    PRIMARY KEY (website_id, page_id, generation, member_id),
    CONSTRAINT fk_paid_page_grant_publication FOREIGN KEY (website_id, page_id, generation)
        REFERENCES paid_access_private_publications(website_id, page_id, generation) ON DELETE CASCADE,
    CONSTRAINT fk_paid_page_grant_member FOREIGN KEY (website_id, member_id) REFERENCES paid_access_members(website_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
