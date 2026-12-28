<?php

declare(strict_types=1);

namespace Tests\Support;

require_once __DIR__ . '/OperatorAlertQueueFixture.php';

/** Exercise the real dashboard and queue against one set of synthetic records. */
function adminDashboardActivityFixture(): OperatorAlertQueueFixture
{
    $fixture = new OperatorAlertQueueFixture();
    $fixture->pdo->exec(<<<'SQL'
        ALTER TABLE jobs ADD COLUMN attempts INTEGER NOT NULL DEFAULT 1;
        ALTER TABLE jobs ADD COLUMN updated_at TEXT NOT NULL DEFAULT '2026-12-20 10:00:00';
        CREATE TABLE customers(id INTEGER PRIMARY KEY);
        CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,parent_hold_service_id INTEGER);
        CREATE TABLE domains(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,status TEXT,domain_name TEXT,
            registrar_provider TEXT,registrar_status TEXT,expires_at TEXT,registrar_last_error TEXT);
        CREATE TABLE certificates(id INTEGER PRIMARY KEY,service_id INT,domain_id INT,status TEXT,provider TEXT,
            common_name TEXT,issued_at TEXT,expires_at TEXT);
        CREATE TABLE invoices(status TEXT);
        CREATE TABLE subscriptions(status TEXT);
        CREATE TABLE notifications(status TEXT);
        CREATE TABLE mailboxes(status TEXT);
        INSERT INTO jobs VALUES
            (11, 'backup.create', 'completed', '{}', 2, '2026-12-20 10:03:12'),
            (12, 'service.provision', 'running', '{}', 1, '2026-12-20 10:05:01'),
            (13, 'ssl.request', 'failed', '{}', 3, '2026-12-20 10:08:23');
        UPDATE operator_alerts SET created_at='2026-12-20 09:59:00' WHERE id IN (100,101,103);
        SQL);
    $fixture->insertAlert(104, 'acknowledged', 'warning', 'job_queue', 11, '2026-10-31 11:08:14');
    $fixture->insertAlert(105, 'open', 'error', 'job_queue', 13, '2026-12-20 10:08:23');
    $alert = $fixture->service()->detail(1, 100)['alert'];
    $fixture->service()->act(1, 100, 'resolve', $alert['revision'], $alert['fingerprint'], 'fixed', true);
    return $fixture;
}
