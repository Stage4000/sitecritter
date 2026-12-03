<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'Customer backup and recovery history stays with its owner service' => static function (): void {
        $fixture = new Tests\Support\BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $pdo = $app->db()->pdo();
            $pdo->exec(<<<'SQL'
                ALTER TABLE backups ADD COLUMN backup_type TEXT;
                ALTER TABLE backups ADD COLUMN status TEXT;
                ALTER TABLE backups ADD COLUMN created_at TEXT;
                ALTER TABLE backups ADD COLUMN completed_at TEXT;
                ALTER TABLE backups ADD COLUMN content_summary_json TEXT;
                ALTER TABLE backup_restores ADD COLUMN backup_id INTEGER;
                ALTER TABLE backup_restores ADD COLUMN status TEXT;
                ALTER TABLE backup_restores ADD COLUMN created_at TEXT;
                ALTER TABLE backup_restores ADD COLUMN completed_at TEXT;
                INSERT INTO services (id, customer_id, plan_id, parent_service_id, name, service_type, status, billing_status)
                    VALUES (11, 2, 1, NULL, 'Foreign Site', 'website_hosting', 'active', 'paid');
                INSERT INTO backups (id,service_id,backup_type,status,created_at,content_summary_json) VALUES
                    (41,10,'manual','completed','2026-12-01 00:00:00','{"coverage":{"scope":"builder_metadata"}}'),
                    (99,11,'manual','completed','2026-12-01 00:00:00','{"coverage":{"scope":"builder_metadata"}}');
                INSERT INTO backup_restores (id,service_id,backup_id,status,created_at) VALUES
                    (7,10,41,'failed','2026-12-02 00:00:00'),
                    (8,11,99,'completed','2026-12-02 00:00:00');
                SQL);
            $owned = $app->services()->forCustomer(1, 10);
            test_assert_same([41], array_map('intval', array_column($owned['backups'], 'id')));
            test_assert_same([7], array_map('intval', array_column($owned['backup_restores'], 'id')));
            test_assert_same('builder_metadata', $owned['backups'][0]['content_summary']['coverage']['scope']);
            test_assert_same(null, $app->services()->forCustomer(1, 11));
            test_assert_same(null, $app->services()->forCustomer(2, 10));
            $foreign = $app->services()->forCustomer(2, 11);
            test_assert_same([99], array_map('intval', array_column($foreign['backups'], 'id')));
            test_assert_same([8], array_map('intval', array_column($foreign['backup_restores'], 'id')));
        } finally {
            $fixture->cleanup();
        }
    },
];
