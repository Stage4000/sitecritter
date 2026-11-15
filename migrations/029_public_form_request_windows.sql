CREATE TABLE IF NOT EXISTS website_form_request_windows (
    website_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    minute_start BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT fk_form_request_window_website
        FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
) ENGINE=InnoDB;
