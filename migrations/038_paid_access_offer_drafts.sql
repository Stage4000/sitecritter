CREATE TABLE IF NOT EXISTS paid_access_offers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    create_key CHAR(32) NOT NULL,
    current_revision INT UNSIGNED NOT NULL,
    UNIQUE (website_id, id),
    UNIQUE (website_id, create_key),
    CONSTRAINT fk_paid_offer_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS paid_access_offer_revisions (
    website_id BIGINT UNSIGNED NOT NULL,
    offer_id BIGINT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    term VARCHAR(12) NOT NULL,
    currency CHAR(3) NOT NULL,
    amount_minor INT UNSIGNED NOT NULL,
    page_ids_json TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (website_id, offer_id, revision),
    CONSTRAINT fk_paid_offer_revision FOREIGN KEY (website_id, offer_id) REFERENCES paid_access_offers(website_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;
