<?php
declare(strict_types=1);

use App\Services\FormsRetentionPreview;

return [
    'Forms age shortcuts use the saved UTC calendar rather than a device-local day' => static function (): void {
        $now = new DateTimeImmutable('2026-02-28T23:30:00-08:00');
        $shortcuts = FormsRetentionPreview::dateShortcuts($now);
        test_assert_same([
            ['days'=>30, 'before'=>'2026-01-30'],
            ['days'=>90, 'before'=>'2025-12-01'],
            ['days'=>365, 'before'=>'2025-03-01'],
        ], $shortcuts);
        foreach ($shortcuts as $shortcut) {
            test_assert_same($shortcut['before'], FormsRetentionPreview::cutoff($shortcut['before'], $now));
        }
    },
    'Forms age preview strictly checks a completed saved-calendar cutoff' => static function (): void {
        $now = new DateTimeImmutable('2026-12-08T23:00:00Z');
        test_assert_same(null,FormsRetentionPreview::cutoff(null,$now));
        test_assert_same('2026-12-08',FormsRetentionPreview::cutoff('2026-12-08',$now));
        test_assert_same('2024-02-29',FormsRetentionPreview::historyThrough('2024-03-01'));
        test_assert_same('2025-12-31',FormsRetentionPreview::historyThrough('2026-01-01'));
        test_assert_same(null,FormsRetentionPreview::historyThrough('1000-01-01'));
        test_assert_same(null,FormsRetentionPreview::historyThrough('2026-02-31'));
        test_assert_same('2024-03-01',FormsRetentionPreview::cutoffForHistory(App\Services\FormInboxDateRange::fromInput(null,'2024-02-29'),$now));
        test_assert_same(null,FormsRetentionPreview::cutoffForHistory(App\Services\FormInboxDateRange::fromInput('2024-02-01','2024-02-29'),$now));
        test_assert_same(null,FormsRetentionPreview::cutoffForHistory(App\Services\FormInboxDateRange::fromInput(null,'9998-12-31'),$now));
        test_assert_same(null,FormsRetentionPreview::cutoffForHistory(null,$now));
        foreach (['2026-12-09','2026-02-30','2026-1-01',['2026-12-01']] as $bad) {
            test_assert_throws(fn () => FormsRetentionPreview::cutoff($bad,$now),DomainException::class);
        }
    },
    'Forms age preview counts exact receipts and treats missing/misbound or unresolved alerts as review' => static function (): void {
        $db = new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT);
            CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id INTEGER,is_active INTEGER);
            CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
            CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER);
            CREATE TABLE website_pages(id INTEGER PRIMARY KEY,website_id INTEGER);
            CREATE TABLE website_form_submissions(id INTEGER PRIMARY KEY,website_id INTEGER,page_id INTEGER,
                source_page_id INTEGER,source_page_title TEXT,created_at TEXT,inbox_archived_at TEXT);
            CREATE TABLE form_delivery_intents(submission_id INTEGER PRIMARY KEY,website_id INTEGER,service_id INTEGER,customer_id INTEGER,state TEXT);
            INSERT INTO services VALUES (10,1,'website_hosting'),(11,2,'website_hosting');
            INSERT INTO users VALUES(1,1,1),(2,2,1),(3,1,0),(4,1,1);
            INSERT INTO roles VALUES(1,'customer'),(2,'admin');
            INSERT INTO user_roles VALUES(1,1),(2,1),(3,1),(4,1),(4,2);
            INSERT INTO websites VALUES(20,10),(21,11);
            INSERT INTO website_pages VALUES(30,20),(31,21);
            INSERT INTO website_form_submissions VALUES
                (1,20,30,NULL,NULL,'2026-12-04 00:00:00',NULL),
                (2,20,30,30,'Saved page','2026-12-04 00:00:00',NULL),
                (3,20,NULL,30,'Deleted page','2026-12-04 00:00:00','2026-12-08 00:00:00'),
                (4,20,30,NULL,NULL,'2026-12-04 23:59:59',NULL),
                (5,20,30,NULL,NULL,'2026-12-05 00:00:00','2026-12-08 00:00:00'),
                (6,20,31,NULL,NULL,'2026-12-04 00:00:00','2026-12-08 00:00:00'),
                (7,21,31,NULL,NULL,'2026-12-04 00:00:00','2026-12-08 00:00:00'),
                (8,20,30,NULL,NULL,'2026-12-04 00:00:00',NULL),
                (9,20,30,NULL,NULL,'2026-12-04 00:00:00','2026-12-08 00:00:00');
            INSERT INTO form_delivery_intents VALUES
                (1,20,10,1,'accepted'),(2,20,10,1,'sending'),(3,21,11,2,'accepted'),(8,20,10,1,'unknown'),(9,20,10,1,'cancelled');");
        $writes = $db->query('SELECT total_changes()')->fetchColumn();
        $db->exec('PRAGMA query_only=ON');
        test_assert_same(['older'=>0,'clear'=>0,'needsReview'=>0,'inbox'=>0,'archive'=>0,'inboxNeedsReview'=>0,'archiveNeedsReview'=>0],FormsRetentionPreview::inspect($db,10,1,1,null));
        test_assert_same(['older'=>6,'clear'=>2,'needsReview'=>4,'inbox'=>4,'archive'=>2,'inboxNeedsReview'=>3,'archiveNeedsReview'=>1],FormsRetentionPreview::inspect($db,10,1,1,'2026-12-05'));
        test_assert_same(['older'=>1,'clear'=>0,'needsReview'=>1,'inbox'=>0,'archive'=>1,'inboxNeedsReview'=>0,'archiveNeedsReview'=>1],FormsRetentionPreview::inspect($db,11,2,2,'2026-12-05'));
        foreach ([[10,1,3],[10,1,4],[10,2,2],[10,1,2],[99,1,1]] as [$site,$customer,$actor]) {
            test_assert_throws(fn () => FormsRetentionPreview::inspect($db,$site,$customer,$actor,'2026-12-05'),DomainException::class);
        }
        test_assert_same($writes,$db->query('SELECT total_changes()')->fetchColumn());
    },
];
