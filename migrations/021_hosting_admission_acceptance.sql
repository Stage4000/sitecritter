-- Empty by default. Only a future accepted lifecycle integration may write a
-- root generation after independently verified readiness. Not an activation gate.
CREATE TABLE IF NOT EXISTS hosting_admission_acceptance (
    service_id BIGINT UNSIGNED PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    job_id BIGINT UNSIGNED NOT NULL,
    attempt_id BIGINT UNSIGNED NOT NULL,
    generation BIGINT UNSIGNED NOT NULL,
    target_fingerprint CHAR(64) NOT NULL,
    hosts_sha256 CHAR(64) NOT NULL,
    CONSTRAINT fk_admission_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_admission_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_admission_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE,
    CONSTRAINT fk_admission_attempt FOREIGN KEY (attempt_id) REFERENCES job_attempts(id) ON DELETE CASCADE
);
