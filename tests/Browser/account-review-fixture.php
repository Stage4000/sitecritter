<?php
declare(strict_types=1);

// Extend only the in-memory account journey. Services and invoice destinations share these records.
$db = $app->db()->pdo();
$db->exec("CREATE TABLE users(id INTEGER, name TEXT, email TEXT, customer_id INTEGER, is_active INTEGER);
    CREATE TABLE customers(id INTEGER, name TEXT, billing_email TEXT, status TEXT);
    CREATE TABLE roles(id INTEGER, name TEXT);
    CREATE TABLE user_roles(user_id INTEGER, role_id INTEGER);
    INSERT INTO customers VALUES (1,'North Studio','billing@example.invalid','active');
    INSERT INTO users VALUES (7,'Synthetic Owner','owner@example.invalid',1,1);
    INSERT INTO roles VALUES(1,'customer');
    INSERT INTO user_roles VALUES(7,1);
    ALTER TABLE domains ADD COLUMN registrar_status TEXT DEFAULT 'external';
    ALTER TABLE domains ADD COLUMN registrar_provider TEXT;
    ALTER TABLE domains ADD COLUMN registrar_last_error TEXT;
    ALTER TABLE domains ADD COLUMN expires_at TEXT;
    ALTER TABLE services ADD COLUMN parent_service_id INTEGER;
    ALTER TABLE services ADD COLUMN purchased_mailbox_slots INTEGER;
    INSERT INTO services(id,customer_id,parent_service_id,name,status,service_type)
        VALUES (28,1,13,'Harbor mail','active','email_service');
    UPDATE services SET purchased_mailbox_slots=3 WHERE id IN (11,28);
    UPDATE services SET parent_service_id=10,name='Studio email' WHERE id=11;
    ALTER TABLE subscriptions ADD COLUMN status TEXT DEFAULT 'active';
    ALTER TABLE subscriptions ADD COLUMN next_invoice_at TEXT DEFAULT '2027-02-01 00:00:00';
    ALTER TABLE subscriptions ADD COLUMN billing_model TEXT;
    ALTER TABLE subscriptions ADD COLUMN billing_quantity INTEGER;
    ALTER TABLE subscriptions ADD COLUMN billing_unit_amount TEXT;
    ALTER TABLE subscriptions ADD COLUMN billing_interval TEXT;
    ALTER TABLE subscriptions ADD COLUMN interval_count INTEGER;
    ALTER TABLE subscriptions ADD COLUMN current_amount TEXT;
    ALTER TABLE subscriptions ADD COLUMN currency TEXT;
    INSERT INTO subscriptions(id,customer_id,service_id) VALUES(3,1,28);
    UPDATE subscriptions SET billing_model='email_per_inbox_month',billing_quantity=3,billing_unit_amount='1.25',
        billing_interval='month',interval_count=1,current_amount='3.75',currency='USD' WHERE service_id IN (11,28);
    CREATE TABLE mail_forwarders(service_id INTEGER, domain_id INTEGER);
    INSERT INTO mail_forwarders VALUES (11,1),(11,1),(11,5),(11,2),(28,2);
    CREATE TABLE mailboxes(id INTEGER, service_id INTEGER, domain_id INTEGER);
    INSERT INTO mailboxes VALUES (1,11,1),(2,11,1),(3,11,5),(4,11,2);
    UPDATE invoices SET due_at=due_at || ' 10:00:00';
    CREATE TABLE backups(id INTEGER, service_id INTEGER, status TEXT, created_at TEXT, completed_at TEXT, content_summary_json TEXT);
    INSERT INTO backups VALUES (1,10,'completed','2026-01-01 00:00:00','2026-01-01 00:01:00','{}');
    INSERT INTO services(id,customer_id,name,status,service_type) VALUES
        (26,1,'Lakeside Studio','active','website_hosting'),
        (27,1,'Ink & Clay','active','website_hosting')");
$db->prepare('UPDATE services SET name=? WHERE id=26')->execute([str_repeat('LongName', 18)]);
