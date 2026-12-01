<?php

declare(strict_types=1);

/** Only a disposable SQLite fixture: no migration runner, providers or publication. */
function workspace_navigation_schema(PDO $pdo, object $fixture): void
{
    $names = ['025_website_articles.sql', '026_forum_categories.sql', '026_website_store_products.sql',
        '031_forum_threads.sql', '032_website_store_variants.sql', '033_website_blog_layouts.sql',
        '034_website_store_settings.sql', '036_website_store_checkout_drafts.sql', '037_forum_thread_reports.sql',
        '038_paid_access_offer_drafts.sql', '039_paid_access_member_downloads.sql', '040_paid_access_private_pages.sql',
        '042_paid_access_private_page_attachments.sql', '044_forum_private_replies.sql',
        '045_forum_reply_decisions.sql', '048_builder_redirect_releases.sql'];
    foreach ($names as $name) {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/migrations/' . $name);
        if ($sql === false) { throw new RuntimeException('Synthetic workspace schema missing.'); }
        $sql = str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'BIGINT UNSIGNED', 'INT UNSIGNED',
            'DECIMAL(10,2)', 'TINYINT(1)', ' CHARACTER SET ascii COLLATE ascii_bin', ' ENGINE=InnoDB', ' DEFAULT CHARSET=utf8mb4'],
            ['INTEGER PRIMARY KEY AUTOINCREMENT', 'INTEGER', 'INTEGER', 'TEXT', 'INTEGER', '', '', ''], $sql);
        $sql = preg_replace('/^\s*(?:INDEX|KEY) \w+ \([^;\n]+\),?\s*$/m', '', $sql);
        $sql = preg_replace('/UNIQUE KEY \w+/', 'UNIQUE', (string) $sql);
        $pdo->exec((string) $sql);
    }
    $pdo->exec("ALTER TABLE backups ADD COLUMN backup_type TEXT;
        ALTER TABLE website_assets ADD COLUMN original_name TEXT;
        ALTER TABLE website_assets ADD COLUMN public_path TEXT;
        ALTER TABLE website_assets ADD COLUMN stored_name TEXT;
        ALTER TABLE website_assets ADD COLUMN mime_type TEXT;
        ALTER TABLE website_assets ADD COLUMN size_bytes INTEGER;
        ALTER TABLE website_assets ADD COLUMN alt_text TEXT;
        ALTER TABLE website_assets ADD COLUMN created_at TEXT;
        ALTER TABLE website_assets ADD COLUMN updated_at TEXT;
        ALTER TABLE domains ADD COLUMN customer_id INTEGER;
        ALTER TABLE domains ADD COLUMN is_primary INTEGER DEFAULT 0;
        ALTER TABLE domains ADD COLUMN status TEXT;
        ALTER TABLE mailboxes ADD COLUMN status TEXT;
        CREATE TABLE invoices (id INTEGER PRIMARY KEY,order_id INTEGER,customer_id INTEGER);
        CREATE TABLE orders (id INTEGER PRIMARY KEY,order_type TEXT);
        CREATE TABLE subscriptions (id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER);
        CREATE TABLE notifications (id INTEGER PRIMARY KEY,customer_id INTEGER);
        INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status)
        VALUES (11,1,1,'Second synthetic website','website_hosting','active','paid'),
               (12,2,1,'Foreign synthetic website','website_hosting','active','paid');
        INSERT INTO websites (id,service_id,name,theme_json,publish_status,builder_enrolled)
        VALUES (21,11,'Second synthetic website','{}','draft',1),(22,12,'Foreign synthetic website','{}','draft',1);
        INSERT INTO website_store_products (id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at)
        VALUES (1,20,1,'Synthetic mug','fixture-mug','Private synthetic item','12.00',1,NOW(),NOW());
        INSERT INTO paid_access_member_portals (website_id,service_id,customer_id,portal_key)
        VALUES (20,10,1,'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa');
        INSERT INTO paid_access_members (id,website_id,name) VALUES (1,20,'Synthetic member');");
}
