<?php

declare(strict_types=1);

use App\Application;
use App\Services\OnboardingService;
use App\Services\ServiceQueryService;

$setupStep = static function (array $children): array {
    return (new OnboardingService())->serviceChecklist([
        'id' => 10, 'customer_id' => 1, 'service_type' => 'website_hosting', 'status' => 'active',
        'child_services' => $children,
    ])['steps'][4];
};

$owned = static fn (int $id, array $changes = []): array => array_replace([
    'id' => $id, 'customer_id' => '1', 'parent_service_id' => '10', 'service_type' => 'email_service',
    'status' => 'active', 'mailbox_count' => '0', 'active_mailbox_count' => '0',
], $changes);

return [
    'saved but non-active mailboxes never complete website email setup or prompt duplicate creation' => static function () use ($setupStep, $owned): void {
        $step = $setupStep([$owned(22), $owned(21, ['mailbox_count' => '2'])]);
        test_assert_same('action', $step['status']);
        test_assert_same('Review mailboxes', $step['action_label']);
        test_assert_same('/services/21#business-email', $step['action_url']);
        test_assert_true(str_contains($step['description'], 'before creating another'));
    },
    'an older active mailbox counts even when newer sibling services are empty or held' => static function () use ($setupStep, $owned): void {
        $step = $setupStep([
            $owned(23, ['status' => 'suspended', 'mailbox_count' => '1', 'active_mailbox_count' => '1']),
            $owned(22),
            $owned(21, ['mailbox_count' => '2', 'active_mailbox_count' => '1']),
        ]);
        test_assert_same('complete', $step['status']);
        test_assert_true(str_contains($step['description'], 'does not verify sign-in or mail delivery'));
    },
    'held or inactive email never completes setup and does not prompt another purchase' => static function () use ($setupStep, $owned): void {
        foreach ([['parent_hold_service_id' => '10'], ['status' => 'suspended']] as $hold) {
            $step = $setupStep([$owned(21, $hold + ['mailbox_count' => '1', 'active_mailbox_count' => '1'])]);
            test_assert_same('blocked', $step['status']);
            test_assert_same('/services/21#business-email', $step['action_url']);
        }
        test_assert_same('/services/22#business-email', $setupStep([
            $owned(23, ['parent_hold_service_id' => '10']), $owned(22),
        ])['action_url']);
    },
    'foreign and non-email child services cannot influence the website checklist' => static function () use ($setupStep, $owned): void {
        $mislinked = [
            $owned(25, ['customer_id' => 2, 'mailbox_count' => 1, 'active_mailbox_count' => 1]),
            $owned(24, ['parent_service_id' => 99, 'mailbox_count' => 1, 'active_mailbox_count' => 1]),
            $owned(23, ['service_type' => 'website_hosting', 'mailbox_count' => 1, 'active_mailbox_count' => 1]),
            $owned(0, ['mailbox_count' => 1, 'active_mailbox_count' => 1]),
            'malformed',
        ];
        test_assert_same('/catalog?website=10', $setupStep($mislinked)['action_url']);
        $step = $setupStep([...$mislinked, $owned(22)]);
        test_assert_same('Open email setup', $step['action_label']);
        test_assert_same('/services/22#business-email', $step['action_url']);
    },
    'real child query distinguishes active mailboxes from other saved states' => static function () use ($setupStep): void {
        $app = new Application(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->exec(<<<'SQL'
            CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE plans (id INTEGER PRIMARY KEY, product_id INTEGER, name TEXT);
            CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, plan_id INTEGER, parent_service_id INTEGER,
                name TEXT, service_type TEXT, status TEXT, billing_status TEXT, parent_hold_service_id INTEGER);
            CREATE TABLE mailboxes (id INTEGER PRIMARY KEY, service_id INTEGER, status TEXT);
            INSERT INTO customers VALUES (1,'Owner'),(2,'Other customer');
            INSERT INTO products VALUES(1,'Mail');
            INSERT INTO plans VALUES(1,1,'Standard');
            INSERT INTO services VALUES
                (21,1,1,10,'Owned email','email_service','active','paid',NULL),
                (22,2,1,10,'Mislinked email','email_service','active','paid',NULL),
                (23,1,1,20,'Email for another website','email_service','active','paid',NULL);
            INSERT INTO mailboxes VALUES (1,21,'failed'),(2,21,'queued'),(3,22,'active'),(4,23,'active');
            SQL);
        $query = new ServiceQueryService($app);
        $children = $query->childrenForParent(10, 'email_service');
        test_assert_same([22,21], array_map('intval', array_column($children, 'id')));
        test_assert_same([1,2], array_map('intval', array_column($children, 'mailbox_count')));
        test_assert_same([1,0], array_map('intval', array_column($children, 'active_mailbox_count')));
        test_assert_same('/services/21#business-email', $setupStep($children)['action_url']);
        $pdo->exec("UPDATE mailboxes SET status = 'active' WHERE id = 2");
        test_assert_same('complete', $setupStep($query->childrenForParent(10, 'email_service'))['status']);
    },
];
