ALTER TABLE services
    ADD COLUMN suspension_reason VARCHAR(255) NULL AFTER billing_status,
    ADD COLUMN suspended_at DATETIME NULL AFTER suspension_reason;

ALTER TABLE mailboxes
    ADD COLUMN service_hold TINYINT(1) NOT NULL DEFAULT 0 AFTER quota_mb;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    channel VARCHAR(50) NOT NULL DEFAULT 'email',
    event_type VARCHAR(150) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'logged',
    context_json LONGTEXT NOT NULL,
    delivered_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_notifications_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
);
