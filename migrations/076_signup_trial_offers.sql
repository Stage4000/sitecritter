-- No seeded offers: absent rows and new rows are disabled by default.
-- Offer configuration does not enroll customers or enable trial admission.
CREATE TABLE signup_trial_offers (
    plan_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    trial_days TINYINT UNSIGNED NOT NULL CHECK (trial_days BETWEEN 1 AND 90),
    revision BIGINT UNSIGNED NOT NULL CHECK (revision > 0),
    enabled TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK (enabled IN (0,1)),
    updated_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_signup_trial_offer_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT,
    CONSTRAINT fk_signup_trial_offer_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
