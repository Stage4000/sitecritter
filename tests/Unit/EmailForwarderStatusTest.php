<?php

declare(strict_types=1);

use App\Application;

return [
    'owner can pause a forwarder without changing inboxes or destination and resume only a current active route' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:','user'=>null,'pass'=>null,'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-07 12:00:00');
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,parent_service_id INTEGER,parent_hold_service_id INTEGER,suspension_reason TEXT);
            CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT,status TEXT);
            CREATE TABLE mail_forwarders(id INTEGER PRIMARY KEY,service_id INTEGER,domain_id INTEGER,source_address TEXT,destination_address TEXT,status TEXT,updated_at TEXT);
            CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER);
            INSERT INTO services VALUES (10,1,'website_hosting','active',NULL,NULL,NULL),(11,1,'email_service','active',10,NULL,NULL),
                (20,2,'website_hosting','active',NULL,NULL,NULL),(21,2,'email_service','active',20,NULL,NULL);
            INSERT INTO domains VALUES (30,10,1,'owned.example.test','dns_ready'),(31,20,2,'foreign.example.test','dns_ready');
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
        // Pausing is always safe even if the routing prerequisites went away.
        $pdo->exec("UPDATE services SET parent_hold_service_id=10,suspension_reason='synthetic hold' WHERE id=11; UPDATE domains SET status='pending_dns' WHERE id=30");
        $email->setForwarderPaused(1, 11, 40, true, 7);
        $pdo->exec("UPDATE services SET parent_hold_service_id=NULL,suspension_reason=NULL WHERE id=11; UPDATE domains SET status='dns_ready' WHERE id=30");
        test_assert_same(['paused','active'], $states());
        test_assert_same(['email.forwarder_paused'], $audits());
        test_assert_throws(fn () => $email->setForwarderPaused(1, 11, 40, true, 7), DomainException::class);

        foreach ([10, 11] as $heldService) {
            $hold = $pdo->prepare('UPDATE services SET suspension_reason=? WHERE id=?');
            $hold->execute(['private fixture note', $heldService]);
            test_assert_throws(fn () => $email->setForwarderPaused(1, 11, 40, false, 7), DomainException::class,
                'Clear any service hold and confirm the domain is ready before resuming this forwarder.');
            test_assert_same(['paused','active'], $states());
            test_assert_same(['email.forwarder_paused'], $audits());
            $hold->execute([" \t ", $heldService]);
        }

        foreach (["UPDATE services SET status='suspended' WHERE id=10", "UPDATE services SET status='suspended' WHERE id=11",
            "UPDATE services SET parent_hold_service_id=10 WHERE id=11", "UPDATE services SET parent_hold_service_id=20 WHERE id=10",
            "UPDATE domains SET status='pending_dns' WHERE id=30", "UPDATE domains SET status='failed' WHERE id=30",
            "UPDATE domains SET service_id=20 WHERE id=30", "UPDATE domains SET customer_id=2 WHERE id=30", "UPDATE domains SET domain_name='moved.owned.example.test' WHERE id=30"] as $fault) {
            $pdo->exec($fault);
            test_assert_throws(fn () => $email->setForwarderPaused(1, 11, 40, false, 7), DomainException::class);
            test_assert_same(['paused','active'], $states());
            $pdo->exec("UPDATE services SET status='active',parent_hold_service_id=NULL;
                UPDATE domains SET service_id=10,customer_id=1,domain_name='owned.example.test',status='dns_ready' WHERE id=30");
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
