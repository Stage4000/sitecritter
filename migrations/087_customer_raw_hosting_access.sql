CREATE TABLE customer_raw_hosting_access (
    customer_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NOT NULL,
    CONSTRAINT fk_raw_hosting_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_raw_hosting_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
