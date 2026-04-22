CREATE TABLE IF NOT EXISTS website_form_submissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    website_id BIGINT UNSIGNED NOT NULL,
    page_id BIGINT UNSIGNED NOT NULL,
    submitted_name VARCHAR(255) NOT NULL,
    submitted_email VARCHAR(255) NOT NULL,
    submitted_phone VARCHAR(100) NULL,
    submitted_message TEXT NOT NULL,
    ip_address VARCHAR(64) NULL,
    user_agent VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_form_submissions_website FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE,
    CONSTRAINT fk_form_submissions_page FOREIGN KEY (page_id) REFERENCES website_pages(id) ON DELETE CASCADE
);
