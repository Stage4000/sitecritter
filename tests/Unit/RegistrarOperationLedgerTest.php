<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/RegistrarLedgerFixture.php';

use App\Services\RegistrarOperationLedger;

return [
    'A rooted registration blocks a new hold even beside an exact same-site spelling' => static function (): void {
        foreach ([false, true] as $ambiguous) {
            [$app, $pdo] = registrar_ledger_fixture();
            if ($ambiguous) {
                $pdo->exec("INSERT INTO domains (service_id,customer_id,domain_name) VALUES (1,2,'synthetic-example.invalid')");
            }
            $pdo->exec("INSERT INTO domains (service_id,customer_id,domain_name) VALUES (2,3,'Synthetic-Example.INVALID.')");
            $before = $pdo->query('SELECT * FROM domains ORDER BY id')->fetchAll();
            $job = registrar_ledger_claim($app);
            test_assert_throws(static fn() => (new RegistrarOperationLedger($pdo))->hold($job), RuntimeException::class, 'already attached');
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());
            test_assert_same($before, $pdo->query('SELECT * FROM domains ORDER BY id')->fetchAll());
            test_assert_same(false, $pdo->inTransaction());
        }
    },
    'Review refuses a coherent same-customer operation rebind after the unlocked service lookup' => static function (): void {
        foreach (['quarantine', 'cancel-unexecuted'] as $action) {
            [$app, $pdo] = registrar_ledger_fixture();$ledger = new RegistrarOperationLedger($pdo);$held = $ledger->hold(registrar_ledger_claim($app));
            $pdo->exec('UPDATE services SET customer_id=2 WHERE id=2');
            $before = $pdo->query('SELECT * FROM domain_registrar_operations')->fetch(PDO::FETCH_ASSOC);
            $context = json_decode($before['context_json'], true, 16, JSON_THROW_ON_ERROR);$context['service_id'] = 2;
            $raw = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            // Fixture-only interleaving: the existing SQLite writer reservation
            // runs after review's initial service-id lookup, before locked reads.
            // Rebind both record and canonical context so only exact lock identity
            // distinguishes the operation from another service of the same owner.
            $pdo->exec('CREATE TRIGGER rebind_review_operation AFTER UPDATE OF id ON services WHEN NEW.id=1 BEGIN
                UPDATE domain_registrar_operations SET service_id=2,context_json=' . $pdo->quote($raw) . ',context_sha256=' . $pdo->quote(hash('sha256', $raw)) . ' WHERE id=' . $held['operation_id'] . '; END');
            test_assert_throws(static fn () => $ledger->review($held['operation_id'], 1, 10, $action, str_repeat('a', 64)), RuntimeException::class, 'review changed');
            test_assert_same(false, $pdo->inTransaction());
            test_assert_same($before, $pdo->query('SELECT * FROM domain_registrar_operations')->fetch(PDO::FETCH_ASSOC));
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operation_reviews')->fetchColumn());
            test_assert_same([], $app->messages->notifications);
            $pdo->exec('DROP TRIGGER rebind_review_operation');
            test_assert_same($action === 'quarantine' ? 'uncertain' : 'cancelled', $ledger->review($held['operation_id'], 1, 10, $action, str_repeat('a', 64))['state']);
        }
    },
    'Actual claimed NameSilo registration handler persists a held immutable intent without transport or success notice' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);
        test_assert_same('synthetic-registrar-worker', $job['reserved_by']);
        test_assert_throws(static fn () => $app->domains()->handleDomainRegistration($job), RuntimeException::class, 'No request was sent');
        $row = $pdo->query('SELECT * FROM domain_registrar_operations')->fetch(PDO::FETCH_ASSOC);
        test_assert_same('held', $row['state']);test_assert_same(null, $row['dispatch_fenced_at']);test_assert_same((int) $job['id'], (int) $row['job_id']);
        $context = json_decode($row['context_json'], true, 16, JSON_THROW_ON_ERROR);test_assert_same(2, $context['customer_id']);test_assert_same(hash('sha256', $job['payload_json']), $context['payload_sha256']);
        test_assert_same([], $app->messages->notifications);test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domains')->fetchColumn());
        test_assert_true(!str_contains($row['context_json'], 'FIXTURE-ONLY'));test_assert_same(false, $pdo->inTransaction());
    },
    'Held operation identity is stable across exact queue retries while stale attempts cannot adopt or publish it' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$first = registrar_ledger_claim($app);$ledger = new RegistrarOperationLedger($pdo);$before = $ledger->hold($first);test_assert_same($before, $ledger->hold($first));
        test_assert_same(true, $app->queue()->fail((int) $first['id'], 'held fixture', true, (int) $first['attempt_id']));$pdo->exec("UPDATE jobs SET available_at='2000-01-01'");
        $next = $app->queue()->claimNext('replacement-registrar-worker');$after = $ledger->hold($next);test_assert_same($before, $after);
        test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operation_attempts')->fetchColumn());
        test_assert_same(['synthetic-registrar-worker','replacement-registrar-worker'], $pdo->query('SELECT worker_name FROM domain_registrar_operation_attempts ORDER BY attempt_number')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_same((int) $next['attempt_id'], (int) $pdo->query('SELECT latest_attempt_id FROM domain_registrar_operations')->fetchColumn());
        test_assert_throws(static fn () => $ledger->hold($first), RuntimeException::class, 'claim changed');test_assert_same(false, $app->queue()->complete((int) $first['id'], (int) $first['attempt_id']));
    },
    'Missing foreign malformed worker or payload claims fail before a ledger intent is written' => static function (): void {
        foreach (['missing','foreign','worker','payload','snapshot','unbound','float-attempt','boolean-attempt'] as $case) {
            [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);
            if ($case === 'missing') { unset($job['attempt_id']); }
            elseif ($case === 'foreign') { $job['attempt_id'] = 999; }
            elseif ($case === 'worker') { $job['reserved_by'] = 'foreign-worker'; }
            elseif ($case === 'payload') { $job['payload']['years'] = 2; }
            elseif ($case === 'snapshot') { $job['payload_json'] = '{}'; }
            elseif ($case === 'float-attempt') { $job['attempts'] = 1.5; }
            elseif ($case === 'boolean-attempt') { $job['attempts'] = true; }
            else { $p = $job['payload'];unset($p['expected_customer_id']);$raw = json_encode($p, JSON_THROW_ON_ERROR);$pdo->prepare('UPDATE jobs SET payload_json=:p')->execute(['p' => $raw]);$pdo->prepare('UPDATE job_attempts SET payload_json=:p')->execute(['p' => $raw]);$job['payload'] = $p;$job['payload_json'] = $raw; }
            test_assert_throws(static fn () => (new RegistrarOperationLedger($pdo))->hold($job), RuntimeException::class);
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());test_assert_same(false, $pdo->inTransaction());
        }
    },
    'Suspension customer revocation owner rebinding and foreign same-service domain revoke a held request' => static function (): void {
        foreach (["UPDATE services SET status='suspending' WHERE id=1", "UPDATE customers SET status='suspended' WHERE id=2", 'UPDATE services SET customer_id=3 WHERE id=1', "INSERT INTO domains VALUES(1,1,3,'synthetic-example.invalid',NULL,'external',NULL,NULL)"] as $change) {
            [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);$pdo->exec($change);
            test_assert_throws(static fn () => (new RegistrarOperationLedger($pdo))->hold($job), RuntimeException::class);test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());
        }
    },
    'Global domain hold prevents a different service or queued job from allocating a second unresolved operation' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$first = registrar_ledger_claim($app);$ledger = new RegistrarOperationLedger($pdo);$ledger->hold($first);
        $second = registrar_ledger_claim($app, registrar_ledger_payload(service: 2));test_assert_throws(static fn () => $ledger->hold($second), RuntimeException::class, 'domain already held');
        test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operation_attempts')->fetchColumn());
    },
    'Actual renewal queue snapshots ownership and expiry and handler holds without changing registrar state' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$pdo->exec("INSERT INTO domains VALUES(1,1,2,'synthetic-example.invalid','namesilo','active','local-reference','2099-01-01')");
        $before = $pdo->query('SELECT * FROM domains')->fetchAll(PDO::FETCH_ASSOC);$id = $app->domains()->queueRenewal(2, 1, 1, 2, 10);$job = $app->queue()->claimNext('renew-worker');test_assert_same($id, (int) $job['id']);
        test_assert_same(2, $job['payload']['expected_customer_id']);test_assert_same('2099-01-01', $job['payload']['expected_expires_at']);
        test_assert_throws(static fn () => $app->domains()->handleDomainRenewal($job), RuntimeException::class, 'No request was sent');test_assert_same($before, $pdo->query('SELECT * FROM domains')->fetchAll(PDO::FETCH_ASSOC));test_assert_same([], $app->messages->notifications);
        $context = json_decode($pdo->query('SELECT context_json FROM domain_registrar_operations')->fetchColumn(), true, 16, JSON_THROW_ON_ERROR);test_assert_same('2099-01-01', $context['expected_expires_at']);
        $pdo->exec("UPDATE domains SET expires_at='2100-01-01'");test_assert_throws(static fn () => (new RegistrarOperationLedger($pdo))->hold($job), RuntimeException::class, 'domain changed');
    },
    'Actual registration queue binds the customer and provider using one explicit availability fixture only' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$calls = 0;
        $registrar = new App\Services\RegistrarService('namesilo', 'FIXTURE', '', static function () use (&$calls): array {
            $calls++;return ['status' => 200, 'body' => '<namesilo><request><operation>checkRegisterAvailability</operation></request><reply><code>300</code><available><domain price="12" premium="0">synthetic-example.invalid</domain></available></reply></namesilo>'];
        });
        $domains = new App\Services\DomainService($app, $registrar);$id = $domains->queueRegistration(2, 1, 'synthetic-example.invalid', 1, 10);$job = $app->queue()->claimNext('registration-worker');test_assert_same($id, (int) $job['id']);test_assert_same('namesilo', $job['payload']['expected_provider']);
        test_assert_throws(static fn () => $domains->handleDomainRegistration($job), RuntimeException::class, 'No request was sent');test_assert_same(1, $calls);
    },
    'Administrative quarantine preserves uncertainty and cannot be cleared by unexecuted assertion or a receipt digest' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$ledger = new RegistrarOperationLedger($pdo);$held = $ledger->hold(registrar_ledger_claim($app));
        $review = $ledger->review($held['operation_id'], 1, 10, 'quarantine', str_repeat('a', 64));test_assert_same('uncertain', $review['state']);
        test_assert_throws(static fn () => $ledger->review($held['operation_id'], 2, 10, 'cancel-unexecuted', str_repeat('b', 64)), RuntimeException::class, 'cannot be cleared');
        test_assert_same('synthetic-example.invalid', $pdo->query('SELECT active_domain FROM domain_registrar_operations')->fetchColumn());test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operation_reviews')->fetchColumn());
    },
    'Cancellation only releases an explicitly never-fenced hold and old job cannot reopen it' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$ledger = new RegistrarOperationLedger($pdo);$job = registrar_ledger_claim($app);$held = $ledger->hold($job);
        test_assert_same('cancelled', $ledger->review($held['operation_id'], 1, 10, 'cancel-unexecuted', str_repeat('a', 64))['state']);
        test_assert_throws(static fn () => $ledger->hold($job), RuntimeException::class, 'reconciliation');test_assert_same(null, $pdo->query('SELECT active_domain FROM domain_registrar_operations')->fetchColumn());
        $next = registrar_ledger_claim($app);test_assert_true($ledger->hold($next)['operation_id'] !== $held['operation_id']);
    },
    'Fenced pending evidence corruption stale revision and inactive or nonadmin review fail closed' => static function (): void {
        foreach (['fenced','hash','revision','customer','inactive','unknown-action','secret'] as $case) {
            [$app, $pdo] = registrar_ledger_fixture();$ledger = new RegistrarOperationLedger($pdo);$held = $ledger->hold(registrar_ledger_claim($app));
            if ($case === 'fenced') { $pdo->exec('UPDATE domain_registrar_operations SET dispatch_fenced_at=NOW()'); }
            if ($case === 'hash') { $pdo->exec("UPDATE domain_registrar_operations SET context_sha256='bad'"); }
            $actor = $case === 'customer' ? 11 : ($case === 'inactive' ? 12 : 10);$revision = $case === 'revision' ? 2 : 1;$action = $case === 'unknown-action' ? 'accept-paid-success' : 'cancel-unexecuted';$digest = $case === 'secret' ? 'DO-NOT-STORE-RAW-PROVIDER-CONTENT' : str_repeat('a', 64);
            test_assert_throws(static fn () => $ledger->review($held['operation_id'], $revision, $actor, $action, $digest), RuntimeException::class);test_assert_same('held', $pdo->query('SELECT state FROM domain_registrar_operations')->fetchColumn());test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operation_reviews')->fetchColumn());
        }
    },
    'Coherently hashed malformed contexts cannot release a global hold during administrative review' => static function (): void {
        foreach (['missing','extra','operation','years','domain-id','payload-hash','expiry'] as $case) {
            [$app, $pdo] = registrar_ledger_fixture();$ledger = new RegistrarOperationLedger($pdo);$held = $ledger->hold(registrar_ledger_claim($app));
            $context = json_decode($pdo->query('SELECT context_json FROM domain_registrar_operations')->fetchColumn(), true, 16, JSON_THROW_ON_ERROR);
            if ($case === 'missing') { unset($context['years']); }
            elseif ($case === 'extra') { $context['accepted'] = true; }
            elseif ($case === 'operation') { $context['operation'] = 'restore'; }
            elseif ($case === 'years') { $context['years'] = '1'; }
            elseif ($case === 'domain-id') { $context['domain_id'] = 1; }
            elseif ($case === 'expiry') { $context['expected_expires_at'] = 'unexpected-registration-expiry'; }
            else { $context['payload_sha256'] = 'bad'; }
            $raw = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);$pdo->prepare('UPDATE domain_registrar_operations SET context_json=:raw,context_sha256=:digest')->execute(['raw' => $raw, 'digest' => hash('sha256', $raw)]);
            test_assert_throws(static fn () => $ledger->review($held['operation_id'], 1, 10, 'cancel-unexecuted', str_repeat('a', 64)), RuntimeException::class, 'inconsistent');
            test_assert_same('synthetic-example.invalid', $pdo->query('SELECT active_domain FROM domain_registrar_operations')->fetchColumn());
        }
    },
    'Review audit failure rolls back state and name release rather than publishing a partial reconciliation' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$ledger = new RegistrarOperationLedger($pdo);$held = $ledger->hold(registrar_ledger_claim($app));
        $pdo->exec("CREATE TRIGGER refuse_review BEFORE INSERT ON domain_registrar_operation_reviews BEGIN SELECT RAISE(ABORT,'fixture-interruption'); END");
        test_assert_throws(static fn () => $ledger->review($held['operation_id'], 1, 10, 'cancel-unexecuted', str_repeat('a', 64)), PDOException::class);
        test_assert_same('held', $pdo->query('SELECT state FROM domain_registrar_operations')->fetchColumn());test_assert_same('synthetic-example.invalid', $pdo->query('SELECT active_domain FROM domain_registrar_operations')->fetchColumn());test_assert_same(false, $pdo->inTransaction());
    },
    'Interrupted attempt-history write rolls back the initial hold and permits only a fresh durable transaction' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$ledger = new RegistrarOperationLedger($pdo);$job = registrar_ledger_claim($app);
        $pdo->exec("CREATE TRIGGER refuse_operation_attempt BEFORE INSERT ON domain_registrar_operation_attempts BEGIN SELECT RAISE(ABORT,'fixture-interruption'); END");
        test_assert_throws(static fn () => $ledger->hold($job), RuntimeException::class, 'unavailable');
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());test_assert_same(false, $pdo->inTransaction());
        $pdo->exec('DROP TRIGGER refuse_operation_attempt');test_assert_same('held', $ledger->hold($job)['state']);
    },
    'A preexisting transactional table without its unique domain fence is refused before mutation' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);
        $sql = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='domain_registrar_operations'")->fetchColumn();
        $sql = str_replace('active_domain VARCHAR(253) NULL UNIQUE', 'active_domain VARCHAR(253) NULL', $sql);
        $pdo->exec('DROP TABLE domain_registrar_operations');$pdo->exec($sql);
        test_assert_throws(static fn () => (new RegistrarOperationLedger($pdo))->hold($job), RuntimeException::class, 'unique identity and domain fences');
        test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM domain_registrar_operations')->fetchColumn());
    },
    'Ambient transactions and missing ledger never permit effects and preserve caller work' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);$pdo->beginTransaction();$pdo->exec("UPDATE customers SET status='caller-work' WHERE id=3");
        test_assert_throws(static fn () => (new RegistrarOperationLedger($pdo))->hold($job), RuntimeException::class, 'ambient');test_assert_same(true, $pdo->inTransaction());test_assert_same('caller-work', $pdo->query('SELECT status FROM customers WHERE id=3')->fetchColumn());$pdo->rollBack();
        $pdo->exec('DROP TABLE domain_registrar_operations');test_assert_throws(static fn () => $app->domains()->handleDomainRegistration($job), RuntimeException::class, 'unavailable');test_assert_same([], $app->messages->notifications);
    },
];
