<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;

final class DashboardServicesFixture
{
    /** Deliberately no sensitive data tables, provider settings or customer content. */
    public static function schema(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, plan_id INTEGER, name TEXT, service_type TEXT,
                status TEXT DEFAULT 'active', billing_status TEXT DEFAULT 'paid', parent_service_id INTEGER,
                parent_hold_service_id INTEGER, suspension_reason TEXT, purchased_mailbox_slots INTEGER);
            CREATE TABLE products(id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE plans(id INTEGER PRIMARY KEY, product_id INTEGER, name TEXT, builder_enabled INTEGER, email_accounts INTEGER);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY, service_id INTEGER, status TEXT, service_hold INTEGER DEFAULT 0);
            CREATE TABLE mail_forwarders(id INTEGER PRIMARY KEY, service_id INTEGER, status TEXT);
            CREATE TABLE websites(id INTEGER PRIMARY KEY, service_id INTEGER UNIQUE, name TEXT, builder_enrolled INTEGER,
                publish_status TEXT DEFAULT 'draft', published_at TEXT);
            CREATE TABLE website_pages(id INTEGER PRIMARY KEY, website_id INTEGER, title TEXT, slug TEXT, is_homepage INTEGER, updated_at TEXT);
            CREATE TABLE import_jobs(id INTEGER PRIMARY KEY, website_id INTEGER);
            CREATE TABLE backups(id INTEGER PRIMARY KEY, service_id INTEGER, status TEXT, completed_at TEXT, storage_path TEXT);
            CREATE TABLE domains(id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER, domain_name TEXT,
                is_primary INTEGER, status TEXT, delegation_error TEXT);
            CREATE TABLE certificates(id INTEGER PRIMARY KEY, service_id INTEGER, domain_id INTEGER, status TEXT,
                common_name TEXT, provider TEXT, issued_at TEXT, expires_at TEXT, last_error TEXT);
        SQL);
    }
}
