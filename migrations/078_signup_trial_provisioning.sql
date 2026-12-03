-- Bind an admitted trial to one server-created lifecycle intent. No grants are seeded.
ALTER TABLE signup_trial_enrollments
    ADD COLUMN provisioning_job_id BIGINT UNSIGNED NULL UNIQUE,
    ADD COLUMN provisioning_queued_at DATETIME NULL,
    ADD CONSTRAINT fk_signup_trial_provisioning_job FOREIGN KEY (provisioning_job_id) REFERENCES jobs(id) ON DELETE SET NULL;
