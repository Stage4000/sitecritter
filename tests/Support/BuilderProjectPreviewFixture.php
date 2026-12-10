<?php

declare(strict_types=1);

function prepareBuilderProjectPreviewFixture(PDO $pdo): void
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $customers = array_column($pdo->query('PRAGMA table_info(customers)')->fetchAll(),'name');
        if (!in_array('status',$customers,true)) { $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT NOT NULL DEFAULT 'active'"); }
        $pdo->exec('CREATE TABLE IF NOT EXISTS website_builder_releases (id TEXT,website_id INTEGER);
            CREATE TABLE IF NOT EXISTS website_redirect_drafts (website_id INTEGER,revision INTEGER,selected_release_id TEXT);
            CREATE TABLE IF NOT EXISTS website_form_submissions (id INTEGER PRIMARY KEY,website_id INTEGER,page_id INTEGER,submitted_name TEXT,submitted_email TEXT,submitted_message TEXT,created_at TEXT);
            CREATE TABLE IF NOT EXISTS website_store_estimates (id INTEGER PRIMARY KEY,website_id INTEGER,customer_id INTEGER,revision INTEGER,title TEXT,notes TEXT,created_at TEXT,updated_at TEXT);
            CREATE TABLE IF NOT EXISTS forum_categories (id INTEGER PRIMARY KEY,website_id INTEGER,name TEXT,name_key TEXT,description TEXT);
            CREATE TABLE IF NOT EXISTS paid_access_member_portals (website_id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,portal_key TEXT)');
        $pdo->exec("INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status)
            VALUES(13,1,1,'Fresh project service','website_hosting','active','current')");
        $pdo->exec("INSERT INTO websites (id,service_id,name,theme_json,publish_status,builder_enrolled,updated_at)
            VALUES(23,13,'Fresh project target','{}','draft',1,NOW())");
    } else {
        $pdo->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
            VALUES(13,1,1,'Fresh project service','website_hosting','active','current',NOW(),NOW())");
        $pdo->exec("INSERT INTO websites(id,service_id,name,site_path,theme_json,publish_status,builder_enrolled,created_at,updated_at)
            VALUES(23,13,'Fresh project target','/fresh-project-fixture','{}','draft',1,NOW(),NOW())");
    }
}
