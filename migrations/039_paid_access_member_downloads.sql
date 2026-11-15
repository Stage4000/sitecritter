CREATE TABLE IF NOT EXISTS paid_access_member_portals (
    website_id BIGINT UNSIGNED PRIMARY KEY,
    service_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    portal_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    CONSTRAINT fk_paid_member_portal_site FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS paid_access_members (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
    code_expires BIGINT UNSIGNED NULL,
    revoked_at BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_paid_member_site_id (website_id, id),
    CONSTRAINT fk_paid_member_site FOREIGN KEY (website_id) REFERENCES paid_access_member_portals(website_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS paid_access_private_assets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    content MEDIUMBLOB NOT NULL,
    UNIQUE KEY uq_paid_private_asset_site_id (website_id, id),
    CONSTRAINT fk_paid_private_asset_site FOREIGN KEY (website_id) REFERENCES paid_access_member_portals(website_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS paid_access_asset_grants (
    website_id BIGINT UNSIGNED NOT NULL,
    member_id BIGINT UNSIGNED NOT NULL,
    asset_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    expires_at BIGINT UNSIGNED NULL,
    revoked_at BIGINT UNSIGNED NULL,
    PRIMARY KEY (website_id, member_id, asset_id),
    CONSTRAINT fk_paid_asset_grant_member FOREIGN KEY (website_id, member_id) REFERENCES paid_access_members(website_id, id) ON DELETE CASCADE,
    CONSTRAINT fk_paid_asset_grant_asset FOREIGN KEY (website_id, asset_id) REFERENCES paid_access_private_assets(website_id, id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
