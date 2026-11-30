<?php

declare(strict_types=1);

use App\Application;

/** Real SQL-only application services. No worker, provider, filesystem or live email is invoked. */
function manual_backup_fixture(): Application
{
    $app = new Application(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]]]);
    $pdo = $app->db()->pdo();
    $pdo->sqliteCreateFunction('NOW', static fn(): string => '2026-10-31 00:00:00');
    $pdo->exec("CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER);
        CREATE TABLE users (id INTEGER PRIMARY KEY, customer_id INTEGER, is_active INTEGER);
        CREATE TABLE backups (id INTEGER PRIMARY KEY, service_id INTEGER, backup_type TEXT, status TEXT, created_at TEXT);
        CREATE TABLE service_events (id INTEGER PRIMARY KEY, service_id INTEGER, event_type TEXT, message TEXT, created_at TEXT);
        CREATE TABLE notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, channel TEXT, event_type TEXT, subject TEXT, message TEXT, status TEXT, context_json TEXT, created_at TEXT);
        CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT);
        CREATE TABLE jobs (id INTEGER PRIMARY KEY, type TEXT, status TEXT, payload_json TEXT, attempts INTEGER, max_attempts INTEGER, available_at TEXT, created_at TEXT, updated_at TEXT);
        INSERT INTO services VALUES (10,1),(20,2);
        INSERT INTO users VALUES (1,1,1),(2,2,1),(3,1,0);");
    return $app;
}

/** @return array<string, int> */
function manual_backup_counts(PDO $pdo): array
{
    $out = [];
    foreach (['backups','service_events','notifications','jobs','audit_logs'] as $table) {
        $out[$table] = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }
    return $out;
}
