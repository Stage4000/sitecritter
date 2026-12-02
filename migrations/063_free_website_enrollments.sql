CREATE TABLE free_website_enrollments (
    customer_id BIGINT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NOT NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NOT NULL,
    consumed_at DATETIME NULL,
    service_id BIGINT UNSIGNED NULL,
    PRIMARY KEY (customer_id, plan_id),
    UNIQUE KEY uq_free_website_enrollment_service (service_id),
    CONSTRAINT fk_free_enrollment_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_free_enrollment_plan FOREIGN KEY (plan_id) REFERENCES plans(id),
    CONSTRAINT fk_free_enrollment_actor FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_free_enrollment_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB;
