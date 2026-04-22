ALTER TABLE services
ADD COLUMN parent_service_id BIGINT UNSIGNED NULL AFTER billing_status,
ADD CONSTRAINT fk_services_parent FOREIGN KEY (parent_service_id) REFERENCES services(id) ON DELETE RESTRICT,
ADD KEY idx_services_parent_service (parent_service_id);
