ALTER TABLE orders
    ADD COLUMN order_type VARCHAR(50) NOT NULL DEFAULT 'initial' AFTER customer_id;

CREATE TABLE IF NOT EXISTS subscriptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    service_id BIGINT UNSIGNED NOT NULL UNIQUE,
    status VARCHAR(50) NOT NULL DEFAULT 'pending_activation',
    billing_interval VARCHAR(20) NOT NULL DEFAULT 'month',
    interval_count INT UNSIGNED NOT NULL DEFAULT 1,
    current_amount DECIMAL(10,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'USD',
    activated_at DATETIME NULL,
    current_period_starts_at DATETIME NULL,
    current_period_ends_at DATETIME NULL,
    next_invoice_at DATETIME NULL,
    last_invoice_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_subscriptions_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_subscriptions_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_subscriptions_last_invoice FOREIGN KEY (last_invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
);

CREATE INDEX idx_subscriptions_status_next_invoice ON subscriptions(status, next_invoice_at);
