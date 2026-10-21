-- Durable revocation epochs and root-generation floors. No activation or backfill acceptance.
CREATE TABLE hosting_admission_fences (service_id BIGINT UNSIGNED PRIMARY KEY, intent_epoch BIGINT UNSIGNED NOT NULL, generation_floor BIGINT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB;
INSERT INTO hosting_admission_fences(service_id,intent_epoch) SELECT id,1 FROM services;
ALTER TABLE hosting_admission_acceptance ADD COLUMN intent_epoch BIGINT UNSIGNED NOT NULL DEFAULT 0;

CREATE TRIGGER sc_adm_services_insert AFTER INSERT ON services FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE s.id=NEW.id
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_websites_insert AFTER INSERT ON websites FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE s.id=NEW.service_id
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_domains_insert AFTER INSERT ON domains FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE 1=1
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_jobs_insert AFTER INSERT ON jobs FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE ((NEW.type IN ('service.provision','service.suspend','service.reactivate') AND (CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(NEW.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(NEW.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED) IS NULL OR s.id=CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(NEW.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(NEW.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED))))
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_job_attempts_insert AFTER INSERT ON job_attempts FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE (EXISTS (SELECT 1 FROM jobs j WHERE j.id=NEW.job_id AND j.type IN ('service.provision','service.suspend','service.reactivate') AND (CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED) IS NULL OR s.id=CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED))))
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_services_update AFTER UPDATE ON services FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE (s.id=OLD.id OR s.id=NEW.id) AND NOT (OLD.customer_id <=> NEW.customer_id AND OLD.service_type <=> NEW.service_type AND OLD.status <=> NEW.status AND OLD.billing_status <=> NEW.billing_status AND OLD.parent_hold_service_id <=> NEW.parent_hold_service_id AND OLD.suspension_reason <=> NEW.suspension_reason)
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_websites_update AFTER UPDATE ON websites FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE (s.id=OLD.service_id OR s.id=NEW.service_id) AND NOT (OLD.service_id <=> NEW.service_id AND OLD.site_path <=> NEW.site_path AND OLD.publish_status <=> NEW.publish_status)
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_domains_update AFTER UPDATE ON domains FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE NOT (OLD.service_id <=> NEW.service_id AND OLD.customer_id <=> NEW.customer_id AND OLD.domain_name <=> NEW.domain_name AND OLD.status <=> NEW.status AND OLD.is_primary <=> NEW.is_primary)
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_jobs_update AFTER UPDATE ON jobs FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE ((OLD.type IN ('service.provision','service.suspend','service.reactivate') AND (CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(OLD.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(OLD.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED) IS NULL OR s.id=CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(OLD.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(OLD.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED))) OR (NEW.type IN ('service.provision','service.suspend','service.reactivate') AND (CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(NEW.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(NEW.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED) IS NULL OR s.id=CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(NEW.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(NEW.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED)))) AND NOT (OLD.type <=> NEW.type AND OLD.status <=> NEW.status AND OLD.payload_json <=> NEW.payload_json AND OLD.attempts <=> NEW.attempts AND OLD.reserved_by <=> NEW.reserved_by)
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_job_attempts_update AFTER UPDATE ON job_attempts FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE (EXISTS (SELECT 1 FROM jobs j WHERE j.id=OLD.job_id AND j.type IN ('service.provision','service.suspend','service.reactivate') AND (CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED) IS NULL OR s.id=CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED))) OR EXISTS (SELECT 1 FROM jobs j WHERE j.id=NEW.job_id AND j.type IN ('service.provision','service.suspend','service.reactivate') AND (CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED) IS NULL OR s.id=CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED)))) AND NOT (OLD.job_id <=> NEW.job_id AND OLD.status <=> NEW.status AND OLD.attempt_number <=> NEW.attempt_number AND OLD.payload_json <=> NEW.payload_json AND OLD.worker_name <=> NEW.worker_name)
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_services_delete AFTER DELETE ON services FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch) VALUES(OLD.id,1) ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_websites_delete AFTER DELETE ON websites FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE s.id=OLD.service_id
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_domains_delete AFTER DELETE ON domains FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE 1=1
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_jobs_delete AFTER DELETE ON jobs FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE ((OLD.type IN ('service.provision','service.suspend','service.reactivate') AND (CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(OLD.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(OLD.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED) IS NULL OR s.id=CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(OLD.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(OLD.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED))))
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_job_attempts_delete AFTER DELETE ON job_attempts FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE (EXISTS (SELECT 1 FROM jobs j WHERE j.id=OLD.job_id AND j.type IN ('service.provision','service.suspend','service.reactivate') AND (CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED) IS NULL OR s.id=CAST(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) REGEXP '^[1-9][0-9]{0,18}$' THEN JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) ELSE NULL END AS UNSIGNED))))
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

CREATE TRIGGER sc_adm_customers_update AFTER UPDATE ON customers FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE s.customer_id=NEW.id AND NOT (OLD.status <=> NEW.status)
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;

-- InnoDB foreign-key cascades do not fire child triggers. Revoke before
-- parent deletion, while the affected inventory and service IDs still exist.
CREATE TRIGGER sc_adm_services_before_delete BEFORE DELETE ON services FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE 1=1
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;
CREATE TRIGGER sc_adm_customers_before_delete BEFORE DELETE ON customers FOR EACH ROW
    INSERT INTO hosting_admission_fences(service_id,intent_epoch)
    SELECT s.id,1 FROM services s WHERE 1=1
    ON DUPLICATE KEY UPDATE intent_epoch=intent_epoch+1;
