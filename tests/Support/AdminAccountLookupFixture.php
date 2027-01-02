<?php

declare(strict_types=1);

require_once __DIR__ . '/SiteConnectionFixture.php';

/** All GETs use a private, query-only SQLite database with deliberately similar names and numbers. */
function admin_account_lookup_fixture(bool $changed = false, bool $workspace = false): Tests\Support\SiteConnectionFixture
{
    $fixture = admin_record_fixture($changed, $workspace);
    $fixture->pdo->exec('PRAGMA query_only=ON');

    return $fixture;
}

/** The approval journey needs one private in-memory database across GET, POST and redirect. */
function admin_record_fixture(bool $changed = false, bool $workspace = false): Tests\Support\SiteConnectionFixture
{
    $fixture = new Tests\Support\SiteConnectionFixture(config: ['customer_support_enabled' => $workspace]);
    $fixture->actor = 4;
    $fixture->pdo->exec(<<<'SQL'
        CREATE TABLE platform_owner(singleton INTEGER, user_id INTEGER);
        INSERT INTO platform_owner VALUES(1,4);
        INSERT INTO users VALUES(6,NULL,'Staff','staff@example.invalid',1);
        INSERT INTO user_roles VALUES(6,2);
        ALTER TABLE customers ADD COLUMN billing_email TEXT;
        ALTER TABLE customers ADD COLUMN status TEXT DEFAULT 'active';
        UPDATE customers SET name='Northline Studio', billing_email='accounts@northline.example.invalid' WHERE id=1;
        UPDATE customers SET name='Riverside Press', billing_email='private-other@example.invalid' WHERE id=2;
        INSERT INTO customers VALUES
            (3,'Ember Books','billing@ember.example.invalid','active'),
            (4,'Northline Studio','orders@northline.example.invalid','active'),
            (5,'Fieldnotes Travel','team@fieldnotes.example.invalid','inactive'),
            (6,'Signal & Pine','office@signal.example.invalid','active'),
            (7,'Sunlit Flowers','office@sunlit.example.invalid','active');
        CREATE TABLE products(id INTEGER PRIMARY KEY, name TEXT, description TEXT, service_type TEXT, is_active INTEGER);
        INSERT INTO products VALUES(1,'Website Hosting','','website_hosting',1);
        CREATE TABLE plans(id INTEGER PRIMARY KEY, product_id INTEGER, name TEXT, storage_gb INTEGER, email_accounts INTEGER, builder_enabled INTEGER,
            is_active INTEGER, price_monthly INTEGER, billing_model TEXT, billing_unit_amount INTEGER, currency TEXT, free_website_signup INTEGER, raw_hosting_pilot INTEGER);
        INSERT INTO plans VALUES(1,1,'Studio',10,3,1,1,19,'monthly',1900,'USD',0,0);
        ALTER TABLE services ADD COLUMN plan_id INTEGER DEFAULT 1;
        ALTER TABLE services ADD COLUMN billing_status TEXT DEFAULT 'paid';
        UPDATE services SET name='Archive <West>', status='suspended',billing_status='overdue' WHERE id=10;
        UPDATE services SET name='Spring portfolio' WHERE id=11;
        UPDATE services SET name='PRIVATE_OTHER_SERVICE' WHERE id=12;
        INSERT INTO services(id,customer_id,name,status,service_type,billing_status) VALUES
            (13,1,'Booking desk','active','website_hosting','paid'),
            (14,1,'Online store','provisioning_failed','website_hosting','paid'),
            (15,1,'Studio journal','active','website_hosting','due'),
            (16,6,'Events','active','website_hosting','paid'),
            (17,7,'Portfolio','active','website_hosting','current');
        ALTER TABLE domains ADD COLUMN registrar_provider TEXT;
        ALTER TABLE domains ADD COLUMN registrar_status TEXT;
        ALTER TABLE domains ADD COLUMN expires_at TEXT;
        UPDATE domains SET domain_name='studio.example.invalid',dns_target='192.0.2.3';
        CREATE TABLE orders(id INTEGER PRIMARY KEY, customer_id INTEGER, order_type TEXT);
        CREATE TABLE order_items(order_id INTEGER, service_id INTEGER);
        CREATE TABLE subscriptions(id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER);
        CREATE TABLE invoices(id INTEGER PRIMARY KEY, customer_id INTEGER, order_id INTEGER, status TEXT, total_amount TEXT,
            currency TEXT, due_at TEXT, paid_at TEXT, stripe_checkout_exposure INTEGER DEFAULT 0);
        CREATE TABLE invoice_stripe_checkout_attempts(invoice_id INTEGER, customer_id INTEGER, session_id TEXT, started_epoch INTEGER);
        INSERT INTO orders VALUES(71,1,'initial'),(72,1,'renewal'),(73,1,'renewal'),(74,2,'initial'),(75,1,'initial'),(76,1,'renewal');
        INSERT INTO order_items VALUES(71,10),(72,11),(73,15),(74,12),(75,13),(75,15),(76,10);
        INSERT INTO invoices VALUES
            (11,1,71,'overdue','19.00','USD','2026-11-12',NULL,1),
            (512,1,72,'paid','12.51','CAD','2026-11-18','2026-11-12',0),
            (513,1,73,'unpaid','19.00','USD','2026-12-17',NULL,0),
            (514,2,74,'paid','74.01','USD','2026-11-22','2026-11-22',0),
            (515,1,75,'paid','38.00','USD','2026-11-26','2026-11-26',0),
            (516,1,76,'unpaid','19.00','USD','2026-12-18',NULL,1);
        SQL);
    if ($changed) {
        $fixture->pdo->exec("INSERT INTO services(id,customer_id,name,status,service_type)
            VALUES(18,4,'New portfolio','active','website_hosting')");
    }

    return $fixture;
}
