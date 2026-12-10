<?php

declare(strict_types=1);

use App\Services\NativeMailboxHeldSessionLookup;

return [
    'Local held-session preview selects only the exact currently held canonical identity' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,parent_service_id INTEGER,service_type TEXT);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,email_address TEXT,
                local_part TEXT,status TEXT,service_hold INTEGER,provisioned_at TEXT);
            INSERT INTO services VALUES (11,1,NULL,'website_hosting'),(12,1,11,'email_service'),
                (21,2,NULL,'website_hosting'),(22,2,21,'email_service');
            INSERT INTO domains VALUES(101,11,1,'one.example'),(102,21,2,'two.example');
            INSERT INTO mailboxes VALUES
                (301,12,101,'sales@one.example','sales','suspended',1,'2026-12-10 00:00:00'),
                (302,12,101,'owner@one.example','owner','active',0,'2026-12-10 00:00:00'),
                (303,22,102,'sales@two.example','sales','suspended',1,'2026-12-10 00:00:00'),
                (304,12,101,'paused@one.example','paused','suspended',0,'2026-12-10 00:00:00'),
                (305,12,101,'none@one.example','none','suspended',1,NULL);");
        $lookup = new NativeMailboxHeldSessionLookup($pdo);
        $changed = $pdo->query('SELECT total_changes()')->fetchColumn();
        $pdo->exec('PRAGMA query_only=ON');
        test_assert_same(['customerId'=>1,'serviceId'=>12,'mailboxId'=>301,'recipient'=>'sales@one.example'],
            $lookup->plan(1,12,301,'sales@one.example'));
        foreach ([
            [1,12,301,'*@one.example'],[1,12,301,'SALES@one.example'],[1,12,301,'sales+tag@one.example'],
            [1,12,302,'owner@one.example'],[1,12,303,'sales@two.example'],[1,12,304,'paused@one.example'],
            [1,12,305,'none@one.example'],[2,12,301,'sales@one.example'],[1,22,301,'sales@one.example'],
        ] as [$customer,$service,$mailbox,$address]) {
            test_assert_same(null,$lookup->plan($customer,$service,$mailbox,$address));
        }
        test_assert_same($changed,$pdo->query('SELECT total_changes()')->fetchColumn());
        $pdo->exec('PRAGMA query_only=OFF; UPDATE domains SET service_id=21,customer_id=2 WHERE id=101');
        test_assert_same(null,$lookup->plan(1,12,301,'sales@one.example'));
        $pdo->exec("UPDATE domains SET service_id=11,customer_id=1 WHERE id=101;
            UPDATE mailboxes SET status='active',service_hold=0 WHERE id=301");
        test_assert_same(null,$lookup->plan(1,12,301,'sales@one.example'));
    },
    'A transaction snapshot or an unavailable primary is not held mailbox evidence' => static function (): void {
        $pdo = new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $lookup = new NativeMailboxHeldSessionLookup($pdo);
        $pdo->beginTransaction();
        test_assert_throws(fn()=>$lookup->plan(1,12,301,'sales@one.example'),RuntimeException::class,'new primary read');
        $pdo->rollBack();
        test_assert_throws(fn()=>$lookup->plan(1,12,301,'sales@one.example'),PDOException::class);
    },
];
