<?php

declare(strict_types=1);

use Tests\Support\DashboardWorkQueuesFixture;

require_once dirname(__DIR__) . '/Support/DashboardWorkQueuesFixture.php';

return [
    'dashboard counts only actionable items, including detached receipts, reopened reports and stale approvals' => static function (): void {
        $fixture = new DashboardWorkQueuesFixture();
        $db = $fixture->pdo;
        $db->exec('PRAGMA query_only = ON');
        $result = $fixture->queues();
        test_assert_same(false, $result['partial']);
        test_assert_same([
            10 => ['messages' => 2, 'reports' => 2, 'approvals' => 1],
            11 => ['messages' => 1],
            12 => ['reports' => 1],
            13 => ['approvals' => 1],
            14 => ['messages' => 1],
            15 => ['messages' => 1],
        ], array_column($result['sites'], 'counts', 'service'));
        test_assert_same(['service', 'name', 'address', 'counts'], array_keys($result['sites'][0]));
        test_assert_true(!str_contains(serialize($result), 'Private landing page'));
        $db->exec('PRAGMA query_only = OFF');
        $db->exec("UPDATE website_form_submissions SET inbox_reviewed_at='now';
            INSERT INTO forum_report_decisions VALUES (1,3,1),(3,1,1),(4,1,1);
            UPDATE website_blog_publication_plans SET cancelled=1");
        test_assert_same([], $fixture->queues()['sites']);
    },
    'dashboard queue requires live owner, user generation, role and active service even with cached service data' => static function (): void {
        foreach ([
            'UPDATE users SET is_active=0',
            'UPDATE users SET auth_generation=4',
            'UPDATE users SET customer_id=2',
            'DELETE FROM user_roles',
            'INSERT INTO user_roles VALUES (7,2)',
            "UPDATE customers SET status='suspended'",
            'UPDATE services SET customer_id=2',
            "UPDATE services SET service_type='email_service'",
            "UPDATE services SET status='suspended'",
            'UPDATE services SET parent_hold_service_id=99',
            "UPDATE services SET suspension_reason='delivery paused'",
            'UPDATE services SET parent_service_id=99',
            'UPDATE websites SET service_id=11 WHERE id<>111; DELETE FROM websites WHERE id=111',
        ] as $change) {
            $fixture = new DashboardWorkQueuesFixture();
            $fixture->pdo->exec($change);
            test_assert_same(['sites' => [], 'partial' => false], $fixture->queues(), $change);
        }
        $fixture = new DashboardWorkQueuesFixture();
        $fixture->user['roles'][] = 'admin';
        test_assert_same([], $fixture->queues()['sites']);
        $fixture->user['roles'] = ['customer'];
        $fixture->user['id'] = 8;
        test_assert_same([], $fixture->queues()['sites']);
    },
    'dashboard queue rejects support, preview and substituted website pairs' => static function (): void {
        $session = $_SESSION ?? [];
        try {
            $fixture = new DashboardWorkQueuesFixture();
            foreach (['customer_support_session', 'admin_customer_preview'] as $key) {
                $_SESSION = [$key => []];
                test_assert_same([], $fixture->queues()['sites']);
            }
            $_SESSION = [];
            $fixture->services[10]['website']['service_id'] = 11;
            test_assert_same([], $fixture->queues('Bakery')['sites']);
            $fixture->services[10]['website'] = ['id' => 119, 'service_id' => 10, 'builder_enrolled' => 1];
            test_assert_same([], $fixture->queues('Bakery')['sites']);
            $fixture->services[19]['customer_id'] = 1;
            test_assert_same([], $fixture->queues('Another customer')['sites']);
        } finally {
            $_SESSION = $session;
        }
    },
    'dashboard queue follows filters, plan and enrollment changes without hiding the forms inbox on custom websites' => static function (): void {
        $fixture = new DashboardWorkQueuesFixture();
        test_assert_same([], $fixture->queues('', 'attention')['sites']);
        test_assert_same([], $fixture->queues('', 'setup')['sites']);
        test_assert_same([], $fixture->queues('%')['sites']);
        $fixture->services[10]['dashboard_domains'][] = 'second.example.invalid';
        $sites = $fixture->queues('SECOND.', 'active')['sites'];
        test_assert_same([10], array_column($sites, 'service'));
        test_assert_same('second.example.invalid', $sites[0]['address']);
        $fixture->pdo->exec('UPDATE plans SET builder_enabled=0');
        test_assert_same(['messages' => 2], $fixture->queues('salt')['sites'][0]['counts']);
        $fixture->pdo->exec('UPDATE plans SET builder_enabled=1; UPDATE websites SET builder_enrolled=0');
        test_assert_same([10,11,14,15], array_column($fixture->queues()['sites'], 'service'));
        $fixture->pdo->exec('DROP TABLE forum_thread_reports');
        test_assert_same(false, $fixture->queues('Studio North')['partial']);
    },
    'unavailable review counts carry only the failed tools and never synthesize zeros' => static function (): void {
        $fixture = new DashboardWorkQueuesFixture();
        test_assert_same(['reports' => 1], $fixture->queues('Harbour')['sites'][0]['counts']);
        $fixture->pdo->exec('DROP TABLE forum_thread_reports');
        test_assert_same(['sites' => [], 'partial' => true, 'unavailable' => ['reports']], $fixture->queues('Harbour'));
        test_assert_same(['sites' => [], 'partial' => false], $fixture->queues('No such website'));
        $fixture->pdo->exec('DROP TABLE website_form_submissions; DROP TABLE website_articles');
        test_assert_same(['messages'], $fixture->queues('Studio North')['unavailable']);
        test_assert_same(['messages', 'reports', 'approvals'], $fixture->queues('Harbour')['unavailable']);
    },
    'dashboard keeps working links and discloses incomplete counts when a workspace is unavailable' => static function (): void {
        $fixture = new DashboardWorkQueuesFixture();
        $fixture->pdo->exec('DROP TABLE forum_thread_reports');
        $result = $fixture->queues('salt');
        test_assert_same(true, $result['partial']);
        test_assert_same(['messages' => 2, 'approvals' => 1], $result['sites'][0]['counts']);
    },
];
