<?php
declare(strict_types=1);

use App\SupportDesk\{Actor, Desk, Schema, SupportError};

return [
    'visitor creation retries respect capability expiry and never expose agent assignment' => static function (): void {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,is_active INTEGER,password_hash TEXT)');
        Schema::install($db);
        $db->exec("INSERT INTO users VALUES(1,1,'fixture');
            INSERT INTO support_workspaces VALUES(1,1,'Synthetic workspace',1,0);
            INSERT INTO support_members VALUES(1,1,'manager',1);
            INSERT INTO support_sites VALUES(1,1,'visitor-replay-site','Synthetic','https://fixture.example',1)");
        $db->exec('ALTER TABLE users ADD COLUMN customer_id BIGINT NULL;UPDATE users SET customer_id=1');
        $now = 1000;
        $desk = new Desk($db, static function () use (&$now): int { return $now; });
        $start = static fn (): array => $desk->start('visitor-replay-site', 'visitor-creation-01',
            str_repeat('a', 64), 'Synthetic subject', 'Synthetic body');
        $ticket = $start();
        test_assert_same(false, array_key_exists('assigned_user_id', $ticket));
        $desk->update(1, (int) $ticket['id'], Actor::agent(1), 1, 'pending', 1);
        $again = $start();
        test_assert_same('pending', $again['status']);
        test_assert_same(false, array_key_exists('assigned_user_id', $again));
        $counts = static fn (): array => $db->query('SELECT
            (SELECT COUNT(*) FROM support_conversations) AS conversations,
            (SELECT COUNT(*) FROM support_messages) AS messages,
            (SELECT COUNT(*) FROM support_events) AS events')->fetch(PDO::FETCH_ASSOC);
        $before = $counts();
        $now += 86400;
        try { $start(); throw new LogicException('Expired capability was accepted on creation retry.'); }
        catch (SupportError $error) { test_assert_same(404, $error->status); }
        test_assert_same($before, $counts());
        test_assert_same(87400, (int) $db->query('SELECT requester_expires FROM support_conversations')->fetchColumn());
    },
];
