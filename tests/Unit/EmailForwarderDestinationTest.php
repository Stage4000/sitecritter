<?php

declare(strict_types=1);

use App\Application;

return [
    'forwarder edits keep the alias unchanged and require a fresh active inbox of the same service' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:','user'=>null,'pass'=>null,'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-07 12:00:00');
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,parent_service_id INTEGER,parent_hold_service_id INTEGER);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT,status TEXT);
            CREATE TABLE mail_forwarders(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,source_address TEXT,destination_address TEXT,status TEXT,updated_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,email_address TEXT,local_part TEXT,
                status TEXT,service_hold INTEGER,provisioned_at TEXT,mailbox_path TEXT,quota_mb INTEGER);
            INSERT INTO services VALUES
                (10,1,'website_hosting','active',NULL,NULL),(11,1,'email_service','active',10,NULL),
                (12,1,'email_service','active',10,NULL),(20,2,'website_hosting','active',NULL,NULL),(21,2,'email_service','active',20,NULL);
            ALTER TABLE services ADD COLUMN suspension_reason TEXT;
            INSERT INTO domains VALUES (30,10,1,'owned.example.test','active'),(31,20,2,'foreign.example.test','active'),
                (32,10,1,'second.example.test','dns_ready');
            INSERT INTO mail_forwarders VALUES
                (40,11,30,'alias@owned.example.test','old@owned.example.test','paused','2026-12-01'),
                (41,21,31,'alias@foreign.example.test','other@foreign.example.test','active','2026-12-01');
            INSERT INTO mailboxes VALUES
                (50,11,30,'old@owned.example.test','old','active',0,'2026-12-01','/fixture/old',512),
                (51,11,32,'next@second.example.test','next','active',0,'2026-12-01','/fixture/new',512),
                (52,21,31,'other@foreign.example.test','other','active',0,'2026-12-01','/fixture/foreign',512),
                (53,12,30,'different-service@owned.example.test','different-service','active',0,'2026-12-01','/fixture/different',512),
                (54,11,30,'held@owned.example.test','held','active',1,'2026-12-01','/fixture/held',512),
                (55,11,30,'pending@owned.example.test','pending','active',0,NULL,'',512);");
        $email = $app->email();
        $old = 'old@owned.example.test';
        $new = 'next@second.example.test';
        $records = static fn (): array => $pdo->query('SELECT source_address,destination_address,status FROM mail_forwarders ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $count = static fn (): int => (int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
        $before = $records();
        foreach (['alias@owned.example.test','other@foreign.example.test','different-service@owned.example.test',
            'held@owned.example.test','pending@owned.example.test','nobody@local.example.test','not an email'] as $invalid) {
            test_assert_throws(fn () => $email->changeForwarderDestination(1,11,40,$old,$invalid,7), DomainException::class);
        }
        test_assert_throws(fn () => $email->changeForwarderDestination(2,11,40,$old,$new,8), DomainException::class);
        test_assert_throws(fn () => $email->changeForwarderDestination(1,11,41,$old,$new,7), DomainException::class);
        foreach (["UPDATE domains SET service_id=20 WHERE id=32", "UPDATE domains SET status='pending' WHERE id=32",
            "UPDATE domains SET customer_id=2 WHERE id=30", "UPDATE services SET parent_hold_service_id=10 WHERE id=11",
            "UPDATE services SET status='suspended' WHERE id=10",
            "UPDATE services SET suspension_reason='private website hold' WHERE id=10",
            "UPDATE services SET suspension_reason='private email hold' WHERE id=11", "UPDATE mailboxes SET local_part='wrong' WHERE id=51",
            "UPDATE mailboxes SET local_part=NULL WHERE id=51", "UPDATE domains SET domain_name=NULL WHERE id=32"] as $fault) {
            $pdo->exec($fault);
            test_assert_throws(fn () => $email->changeForwarderDestination(1,11,40,$old,$new,7), DomainException::class);
            $pdo->exec("UPDATE domains SET service_id=10,status='dns_ready',domain_name='second.example.test' WHERE id=32;
                UPDATE domains SET customer_id=1 WHERE id=30; UPDATE services SET status='active',parent_hold_service_id=NULL,suspension_reason=NULL;
                UPDATE mailboxes SET local_part='next' WHERE id=51");
        }
        test_assert_same($before,$records());
        test_assert_same(0,$count());

        $pdo->exec("CREATE TRIGGER fail_destination_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture audit failure'); END");
        test_assert_throws(fn () => $email->changeForwarderDestination(1,11,40,$old,$new,7), PDOException::class);
        test_assert_same($before,$records());
        test_assert_same(false,$pdo->inTransaction());
        $pdo->exec('DROP TRIGGER fail_destination_audit');

        $email->changeForwarderDestination(1,11,40,$old,' NEXT@SECOND.EXAMPLE.TEST ',7);
        test_assert_same(['source_address'=>'alias@owned.example.test','destination_address'=>$new,'status'=>'paused'],$records()[0]);
        test_assert_same($before[1],$records()[1]);
        test_assert_same(6,(int)$pdo->query('SELECT COUNT(*) FROM mailboxes')->fetchColumn());
        test_assert_throws(fn () => $email->changeForwarderDestination(1,11,40,$old,$old,7), DomainException::class);
        $email->changeForwarderDestination(1,11,40,$new,$new,7);
        test_assert_same(1,$count());
        $audit = $pdo->query('SELECT action,context_json FROM audit_logs')->fetch(PDO::FETCH_ASSOC);
        test_assert_same('email.forwarder_destination_changed',$audit['action']);
        test_assert_same(['service_id'=>11,'mailbox_id'=>51],json_decode($audit['context_json'],true,flags:JSON_THROW_ON_ERROR));
    },
];
