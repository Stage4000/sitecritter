CREATE TABLE IF NOT EXISTS form_delivery_settings (
 website_id BIGINT UNSIGNED PRIMARY KEY,
 service_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL,
 recipient VARCHAR(254) NOT NULL DEFAULT '',
 enabled TINYINT(1) NOT NULL DEFAULT 0,
 revision BIGINT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL,
 CONSTRAINT fk_form_delivery_settings_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS form_delivery_intents (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 submission_id BIGINT UNSIGNED NOT NULL UNIQUE,
 website_id BIGINT UNSIGNED NOT NULL,
 service_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL,
 recipient VARCHAR(254) NOT NULL DEFAULT '',
 config_revision BIGINT UNSIGNED NOT NULL,
 state VARCHAR(32) NOT NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 job_id BIGINT UNSIGNED NULL UNIQUE,
 claim_token VARCHAR(64) NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 INDEX idx_form_delivery_website_state (website_id,state),
 CONSTRAINT fk_form_delivery_intent_submission FOREIGN KEY (submission_id) REFERENCES website_form_submissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
