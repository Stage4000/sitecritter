<?php
declare(strict_types=1);

use App\SupportDesk\{Actor, Desk, Schema, SupportError};

return [
    'support choices expose only active explicit workspace memberships and their current agents' => static function (): void {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER,password_hash TEXT)');
        Schema::install($db);
        $db->exec("INSERT INTO users VALUES (1,'Owner A',1,'fixture'),(2,'Owner B',1,'fixture'),
            (3,'In-house operator',1,'fixture'),(4,'Platform administrator',1,'fixture'),(5,'Inactive agent',0,'fixture');
            INSERT INTO support_workspaces VALUES (1,1,'Client A',1,0),(2,2,'Client B',1,0),(3,NULL,'In house',1,0);
            INSERT INTO support_members VALUES (1,1,'manager',1),(2,2,'agent',1),(3,3,'agent',1),(1,5,'agent',1)");
        $db->exec('ALTER TABLE users ADD COLUMN customer_id BIGINT NULL;UPDATE users SET customer_id=CASE id WHEN 1 THEN 1 WHEN 2 THEN 2 ELSE NULL END');
        $desk = new Desk($db);
        foreach ([1, 2, 3] as $id) {
            test_assert_same([$id], array_column($desk->workspaces(Actor::agent($id)), 'id'));
            test_assert_same([$id], array_column($desk->agents($id, Actor::agent($id)), 'id'));
        }
        test_assert_same([], $desk->workspaces(Actor::agent(4)));
        test_assert_throws(static fn () => $desk->agents(1, Actor::agent(4)), SupportError::class);
        test_assert_throws(static fn () => $desk->agents(1, Actor::agent(2)), SupportError::class);
        test_assert_throws(static fn () => $desk->workspaces(Actor::visitor(str_repeat('a', 64))), SupportError::class);
        foreach (["UPDATE support_members SET active=0 WHERE user_id=1",
            "UPDATE support_members SET active=1,role='unknown' WHERE user_id=1",
            "UPDATE support_members SET role='manager' WHERE user_id=1; UPDATE users SET is_active=0 WHERE id=1",
            "UPDATE users SET is_active=1 WHERE id=1; UPDATE support_workspaces SET enabled=0 WHERE id=1"] as $change) {
            $db->exec($change);
            test_assert_same([], $desk->workspaces(Actor::agent(1)));
            test_assert_throws(static fn () => $desk->agents(1, Actor::agent(1)), SupportError::class);
        }
    },
];
