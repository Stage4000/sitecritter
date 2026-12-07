<?php

declare(strict_types=1);

use App\Application;

return [
    'owner can pause a forwarder without changing inboxes or destination and resume only a current active route' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:','user'=>null,'pass'=>null,'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-07 12:00:00');
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,parent_service_id INTEGER);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT);
            CREATE TABLE mail_forwarders(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,source_address TEXT,destination_address TEXT,status TEXT,updated_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER);
            INSERT INTO services VALUES (10,1,'website_hosting','active',NULL),(11,1,'email_service','active',10),
                (20,2,'website_hosting','active',NULL),(21,2,'email_service','active',20);
            INSERT INTO domains VALUES (30,10,1,'owned.example.test'),(31,20,2,'foreign.example.test');
            INSERT INTO mail_forwarders VALUES
                (40,11,30,'hello@owned.example.test','inbox@owned.example.test','active','2026-12-01'),
                (41,21,31,'hello@foreign.example.test','inbox@foreign.example.test','active','2026-12-01');
            INSERT INTO mailboxes VALUES (55,11);");
        $email = $app->email();
        $states = static fn (): array => $pdo->query('SELECT status FROM mail_forwarders ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $audits = static fn (): array => $pdo->query('SELECT action FROM audit_logs ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
        test_assert_throws(fn () => $email->setForwarderPaused(1, 11, 41, true, 7), DomainException::class);
        test_assert_throws(fn () => $email->setForwarderPaused(2, 11, 40, true, 8), DomainException::class);
        test_assert_same(['active','active'], $states());
        $email->setForwarderPaused(1, 11, 40, true, 7);
        test_assert_same(['paused','active'], $states());
        test_assert_same(['email.forwarder_paused'], $audits());
        test_assert_throws(fn () => $email->setForwarderPaused(1, 11, 40, true, 7), DomainException::class);

        foreach (["UPDATE services SET status='suspended' WHERE id=10", "UPDATE services SET status='suspended' WHERE id=11",
            "UPDATE domains SET service_id=20 WHERE id=30", "UPDATE domains SET customer_id=2 WHERE id=30", "UPDATE domains SET domain_name='moved.owned.example.test' WHERE id=30"] as $fault) {
            $pdo->exec($fault);
            test_assert_throws(fn () => $email->setForwarderPaused(1, 11, 40, false, 7), DomainException::class);
            test_assert_same(['paused','active'], $states());
            $pdo->exec("UPDATE services SET status='active'; UPDATE domains SET service_id=10,customer_id=1,domain_name='owned.example.test' WHERE id=30");
        }

        $pdo->exec("CREATE TRIGGER fail_forwarder_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture audit failure'); END");
        test_assert_throws(fn () => $email->setForwarderPaused(1, 11, 40, false, 7), PDOException::class);
        test_assert_same(false, $pdo->inTransaction());
        test_assert_same(['paused','active'], $states());
        test_assert_same(['email.forwarder_paused'], $audits());
        $pdo->exec('DROP TRIGGER fail_forwarder_audit');

        $email->setForwarderPaused(1, 11, 40, false, 7);
        test_assert_same(['active','active'], $states());
        test_assert_same(['email.forwarder_paused','email.forwarder_resumed'], $audits());
        test_assert_same('inbox@owned.example.test', $pdo->query('SELECT destination_address FROM mail_forwarders WHERE id=40')->fetchColumn());
        test_assert_same(1, (int)$pdo->query('SELECT COUNT(*) FROM mailboxes WHERE service_id=11')->fetchColumn());
    },
];
