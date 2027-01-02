<?php

declare(strict_types=1);

require_once __DIR__ . '/SiteConnectionFixture.php';

/** Read-only GETs through the staff dispatcher, including a full page of newer matches. */
function admin_service_review_fixture(bool $withNewer = false, bool $resolved = false, bool $history = false, bool $recordLists = false): Tests\Support\SiteConnectionFixture
{
    $fixture = new Tests\Support\SiteConnectionFixture();
    $fixture->actor = 4;
    $fixture->pdo->exec("CREATE TABLE platform_owner(singleton INTEGER, user_id INTEGER);
        INSERT INTO platform_owner VALUES(1,4);
        INSERT INTO users VALUES(6,NULL,'Staff','staff@example.invalid',1);
        INSERT INTO user_roles VALUES(6,2);
        CREATE TABLE products(id INTEGER PRIMARY KEY, name TEXT, description TEXT, service_type TEXT, is_active INTEGER);
        INSERT INTO products VALUES(1,'Website Hosting','','website_hosting',1);
        CREATE TABLE plans(id INTEGER PRIMARY KEY, product_id INTEGER, name TEXT, storage_gb INTEGER, email_accounts INTEGER, builder_enabled INTEGER,
            is_active INTEGER, price_monthly INTEGER, billing_model TEXT, billing_unit_amount INTEGER, currency TEXT, free_website_signup INTEGER, raw_hosting_pilot INTEGER);
        INSERT INTO plans VALUES(1,1,'Studio',10,3,1,1,19,'monthly',1900,'USD',0,0);
        ALTER TABLE domains ADD COLUMN registrar_provider TEXT;
        ALTER TABLE domains ADD COLUMN registrar_status TEXT;
        ALTER TABLE domains ADD COLUMN expires_at TEXT;
        ALTER TABLE customers ADD COLUMN billing_email TEXT DEFAULT 'billing@example.invalid';
        ALTER TABLE customers ADD COLUMN status TEXT DEFAULT 'active';
        CREATE TABLE orders(id INTEGER PRIMARY KEY, customer_id INTEGER, order_type TEXT);
        CREATE TABLE order_items(order_id INTEGER, service_id INTEGER);
        CREATE TABLE subscriptions(id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER);
        CREATE TABLE invoices(id INTEGER PRIMARY KEY, customer_id INTEGER, order_id INTEGER, status TEXT, total_amount TEXT, currency TEXT, due_at TEXT, paid_at TEXT);
        INSERT INTO orders VALUES(101,1,'initial'),(102,1,'renewal');
        INSERT INTO order_items VALUES(101,10),(102,11);
        INSERT INTO invoices VALUES(301,1,101,'unpaid','19.00','USD','2026-12-15',NULL),(302,1,102,'paid','15.00','USD','2026-12-14','2026-12-13');
        ALTER TABLE services ADD COLUMN plan_id INTEGER DEFAULT 1;
        ALTER TABLE services ADD COLUMN purchased_mailbox_slots INTEGER;
        ALTER TABLE services ADD COLUMN billing_status TEXT DEFAULT 'paid';
        ALTER TABLE services ADD COLUMN suspended_at TEXT;
        ALTER TABLE services ADD COLUMN updated_at TEXT DEFAULT '2026-12-12 08:14:32';
        CREATE TABLE service_events(id INTEGER PRIMARY KEY, service_id INTEGER, event_type TEXT, message TEXT, created_at TEXT);
        CREATE TABLE dns_zones(id INTEGER, service_id INTEGER, zone_name TEXT, status TEXT);
        CREATE TABLE dns_records(id INTEGER, zone_id INTEGER, type TEXT, host TEXT, value TEXT, ttl INTEGER, priority INTEGER, is_system_managed INTEGER);
        ALTER TABLE certificates ADD COLUMN domain_id INTEGER;
        CREATE TABLE backups(id INTEGER, service_id INTEGER);
        CREATE TABLE backup_restores(id INTEGER, service_id INTEGER, requested_by_user_id INTEGER);
        ALTER TABLE services ADD COLUMN parent_service_id INTEGER;
        CREATE TABLE mailboxes(id INTEGER, status TEXT, service_id INTEGER, domain_id INTEGER);
        CREATE TABLE mail_forwarders(id INTEGER, service_id INTEGER, domain_id INTEGER);
        CREATE TABLE website_redirect_drafts(website_id INTEGER, selected_release_id INTEGER);
        CREATE TABLE website_builder_releases(website_id INTEGER);
        CREATE TABLE provisioning_steps(id INTEGER, service_id INTEGER, job_id INTEGER, step_key TEXT, status TEXT, message TEXT,
            context_json TEXT, started_at TEXT, completed_at TEXT, created_at TEXT);
        UPDATE customers SET name='Fox & Finch' WHERE id=1;
        UPDATE customers SET name='Acorn Press' WHERE id=2;
        UPDATE services SET name='Portfolio', status='awaiting_payment', billing_status='due' WHERE id=10;
        UPDATE services SET name='Alder Workshop', status='provisioning_failed' WHERE id=11;
        UPDATE services SET name='Monthly journal' WHERE id=12;
        UPDATE domains SET domain_name='shop.example.invalid', dns_target='192.0.2.1';
        INSERT INTO services(id,customer_id,name,status,service_type,billing_status,suspension_reason) VALUES
            (13,2,'Editorial archive','suspended','website_hosting','overdue','Account review'),
            (14,1,'Garden Studio','runtime_ready','website_hosting','paid',NULL),
            (15,2,'Print shop','provisioning','website_hosting','paid',NULL);
        INSERT INTO provisioning_steps VALUES
            (1,11,38,'website.ensure_baseline_content','completed',NULL,'{}','2026-12-11 08:50:20','2026-12-11 08:50:33',NULL),
            (2,11,39,'filesystem.ensure_site_structure','failed','PRIVATE_WORKER_DETAIL','{}','2026-12-12 08:14:28','2026-12-12 08:14:32',NULL);
        INSERT INTO service_events VALUES(1,11,'provisioning_failed','Website setup paused.','2026-12-12 08:14:32')");
    if ($history) {
        $step = $fixture->pdo->prepare("INSERT INTO provisioning_steps VALUES
            (?,11,?,'website.ensure_baseline_content','completed',NULL,'{}','2026-12-13 08:50:20','2026-12-13 08:50:33',NULL)");
        $event = $fixture->pdo->prepare("INSERT INTO service_events VALUES(?,11,'page_saved',?,'2026-12-13 08:51:00')");
        for ($id = 3; $id <= 9; $id++) {
            $step->execute([$id, 100 + $id]);
            $event->execute([$id, "Saved revision $id"]);
        }
    }
    if ($recordLists) {
        $fixture->pdo->exec("INSERT INTO dns_zones VALUES(201,11,'workshop.example.invalid','active'),(202,12,'foreign.example.invalid','active');
            ALTER TABLE backup_restores ADD COLUMN backup_id INTEGER;
            ALTER TABLE backup_restores ADD COLUMN status TEXT;
            ALTER TABLE backup_restores ADD COLUMN created_at TEXT;
            ALTER TABLE backup_restores ADD COLUMN started_at TEXT;
            ALTER TABLE backup_restores ADD COLUMN completed_at TEXT;
            ALTER TABLE backup_restores ADD COLUMN notes TEXT;
            ALTER TABLE backup_restores ADD COLUMN last_error TEXT");
        $fixture->pdo->exec("ALTER TABLE websites ADD COLUMN publish_status TEXT;
            ALTER TABLE websites ADD COLUMN site_path TEXT;
            INSERT INTO websites(id,service_id,name,publish_status,site_path)
                VALUES(111,11,'Synthetic workshop','draft','/fixture/workshop');
            CREATE TABLE website_pages(id INTEGER PRIMARY KEY, website_id INTEGER, title TEXT, slug TEXT, is_homepage INTEGER, updated_at TEXT);
            CREATE TABLE website_form_submissions(id INTEGER PRIMARY KEY, website_id INTEGER, page_id INTEGER, source_page_id INTEGER, source_page_title TEXT);
            CREATE TABLE import_jobs(id INTEGER PRIMARY KEY, website_id INTEGER, report_json TEXT)");
        $page = $fixture->pdo->prepare("INSERT INTO website_pages VALUES(?,111,?,?,?,'2026-12-12 08:00:00')");
        for ($n = 1; $n <= 8; $n++) {
            $page->execute([100 + $n, $n === 8 ? 'Workshop home' : "Saved page $n", $n === 8 ? '/' : "/page-$n", $n === 8 ? 1 : 0]);
        }
        $dns = $fixture->pdo->prepare("INSERT INTO dns_records VALUES(?,?,'A',?,?,3600,NULL,0)");
        for ($id = 1; $id <= 8; $id++) {
            $dns->execute([$id, 201, "dns-review-$id", "192.0.2.$id"]);
        }
        $dns->execute([9, 202, 'foreign-only', '192.0.2.99']);
        $restore = $fixture->pdo->prepare("INSERT INTO backup_restores
            (id,service_id,requested_by_user_id,backup_id,status,created_at,started_at,completed_at,notes,last_error)
            VALUES(?,11,4,?,?,?,?,?,?,?)");
        foreach (['completed', 'cancelled', 'completed', 'completed', 'queued', 'running', 'failed', 'completed'] as $index => $status) {
            $n = $index + 1;
            $time = sprintf('2026-12-12 08:%02d:00', $n);
            $terminal = in_array($status, ['completed','cancelled','failed'], true);
            $restore->execute([300 + $n, 700 + $n, $status, $time, $status === 'queued' ? null : $time,
                $terminal ? sprintf('2026-12-12 08:%02d:30', $n) : null, "Saved restore note $n",
                $n === 3 ? 'Saved discrepancy requiring review' : ($status === 'failed' ? 'Saved restore failure' : null)]);
        }
        // A nominally completed restore with inconsistent timestamps must not be hidden.
        $restore->execute([300, 700, 'completed', '2026-12-12 08:10:00',
            '2026-12-12 08:11:00', '2026-12-12 08:09:00', 'Saved inconsistent completion', null]);
    }
    if ($withNewer) {
        $insert = $fixture->pdo->prepare("INSERT INTO services(id,customer_id,name,status,service_type)
            VALUES (?,1,?,'activation_failed','website_hosting')");
        for ($id = 16; $id <= 65; $id++) {
            $insert->execute([$id, "Site collection $id"]);
        }
    }
    if ($resolved) {
        $fixture->pdo->exec("UPDATE services SET status='active' WHERE id=11");
    }
    $fixture->pdo->exec('PRAGMA query_only=ON');

    return $fixture;
}
