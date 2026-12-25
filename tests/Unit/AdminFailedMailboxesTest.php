<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/AdminFailedMailboxesFixture.php';

return [
    'staff mailbox failure queue enforces the admin guard before reading mailbox records' => static function (): void {
        foreach ([[null, '/login'], ['customer', '/dashboard']] as [$role, $redirect]) {
            $_SESSION = [];
            [$app] = admin_failed_mailboxes_fixture($role);
            $result = admin_failed_mailboxes_request($app);
            test_assert_same(302, admin_failed_mailboxes_value($result, 'status'));
            test_assert_same($redirect, admin_failed_mailboxes_value($result, 'headers')['Location']);
        }
    },
    'staff mailbox failure queue rejects malformed pagination even when mailbox storage is unavailable' => static function (): void {
        $_SESSION = [];
        [$app] = admin_failed_mailboxes_fixture('admin');
        foreach ([['25'], '0', '5e1', '999999999999999999999999999999', '-1'] as $bad) {
            $result = admin_failed_mailboxes_request($app, ['before' => $bad]);
            test_assert_same(422, admin_failed_mailboxes_value($result,'status'));
            test_assert_true(str_contains(admin_failed_mailboxes_value($result,'body'), 'This page reference is invalid'));
        }
    },
    'staff mailbox failure queue pages through exact failed inboxes without exposing credentials or raw errors' => static function (): void {
        $_SESSION = [];
        [$app] = admin_failed_mailboxes_fixture('admin');
        $pdo = $app->db()->pdo();
        $pdo->exec("CREATE TABLE customers(id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, name TEXT, service_type TEXT);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY, service_id INTEGER, email_address TEXT, status TEXT, updated_at TEXT,
                password_hash TEXT, last_error TEXT);
            INSERT INTO customers VALUES (1, 'Alpha <private>'), (2, 'Beta');
            INSERT INTO services VALUES (11, 1, 'First inbox service', 'email_service'), (21, 2, 'Second inbox service', 'email_service'),
                (31, 2, 'Non-mail service', 'website_hosting');
            INSERT INTO mailboxes VALUES (50, 11, 'active@fixture.invalid', 'active', '2026-12-07', 'not-rendered', 'secret-error'),
                (51, 31, 'wrong-service@fixture.invalid', 'failed', '2026-12-07', 'not-rendered', 'secret-error');");
        $seed = $pdo->prepare("INSERT INTO mailboxes VALUES (?, ?, ?, 'failed', '2026-12-07', 'not-rendered', 'secret-error')");
        for ($id = 1; $id <= 32; $id++) {
            $seed->execute([$id, $id === 32 ? 21 : 11, "box$id@fixture.invalid"]);
        }
        $r = admin_failed_mailboxes_request($app);
        $html = admin_failed_mailboxes_value($r, 'body');
        test_assert_same(200, admin_failed_mailboxes_value($r, 'status'));
        test_assert_same(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'], admin_failed_mailboxes_value($r, 'headers'));
        test_assert_same(30, substr_count($html, '#staff-mailbox-'));
        test_assert_true(str_contains($html, '/admin/services/21#staff-mailbox-32'));
        test_assert_true(str_contains($html, 'Alpha &lt;private&gt;'));
        test_assert_true(str_contains($html, '/admin/mail/failed-mailboxes?before=3'));
        foreach (['not-rendered','secret-error','active@fixture.invalid','wrong-service@fixture.invalid','box2@fixture.invalid'] as $excluded) {
            test_assert_true(!str_contains($html, $excluded), $excluded);
        }
        $older = admin_failed_mailboxes_value(admin_failed_mailboxes_request($app, ['before'=>'3']), 'body');
        test_assert_same(2, substr_count($older, '#staff-mailbox-'));
        test_assert_true(str_contains($older, '/admin/services/11#staff-mailbox-2'));
        test_assert_true(!str_contains($older, '?before='));
        $pdo->exec("UPDATE mailboxes SET status='active'");
        $empty = admin_failed_mailboxes_value(admin_failed_mailboxes_request($app), 'body');
        test_assert_true(str_contains($empty, 'No failed mailboxes are currently recorded.'));
    },
    'failed mailbox search matches across all pages and treats punctuation literally without reading credentials' => static function (): void {
        $_SESSION = [];
        [$app] = admin_failed_mailboxes_fixture('admin');
        admin_failed_mailbox_search_seed($app);
        $pdo = $app->db()->pdo();
        $before = $pdo->query('SELECT total_changes()')->fetchColumn();
        $literal = admin_failed_mailboxes_request($app, ['q'=>'literal%_!']);
        $html = admin_failed_mailboxes_value($literal, 'body');
        test_assert_same(200, admin_failed_mailboxes_value($literal,'status'));
        test_assert_same(1, substr_count($html,'#staff-mailbox-'));
        test_assert_true(str_contains($html,'/admin/services/21#staff-mailbox-1'));
        foreach (['active@fixture','wrong@fixture','hidden-secret','hidden-error'] as $excluded) {
            test_assert_true(!str_contains($html,$excluded));
        }
        $first = admin_failed_mailboxes_value(admin_failed_mailboxes_request($app,['q'=>'Team workshop']), 'body');
        test_assert_same(30,substr_count($first,'#staff-mailbox-'));
        test_assert_true(str_contains($first,'q=Team%20workshop&amp;before=7'));
        $older = admin_failed_mailboxes_value(admin_failed_mailboxes_request($app,['q'=>'Team workshop','before'=>'7']), 'body');
        test_assert_same(5,substr_count($older,'#staff-mailbox-'));
        test_assert_true(str_contains($older,'q=Team%20workshop'));
        test_assert_true(!str_contains($older,'literal%_!'));
        $byService=admin_failed_mailboxes_value(admin_failed_mailboxes_request($app,['q'=>'Legacy inbox service']), 'body');
        test_assert_same(1,substr_count($byService,'#staff-mailbox-'));
        $none=admin_failed_mailboxes_value(admin_failed_mailboxes_request($app,['q'=>'No matching synthetic name']), 'body');
        test_assert_true(str_contains($none,'No saved failures match this search.'));
        test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
    },
    'failed mailbox query rejects malformed search before reading unavailable storage' => static function (): void {
        $_SESSION = [];
        [$app] = admin_failed_mailboxes_fixture('admin');
        foreach ([['x'], str_repeat('ü',255),"x\ny",str_repeat('a',1017)] as $bad) {
            $response = admin_failed_mailboxes_request($app,['q'=>$bad]);
            test_assert_same(422,admin_failed_mailboxes_value($response,'status'));
            $body = admin_failed_mailboxes_value($response,'body');
            test_assert_true(str_contains($body,'That mailbox search could not be run.'));
            test_assert_same(0,substr_count($body,'#staff-mailbox-'));
        }
    },
];
