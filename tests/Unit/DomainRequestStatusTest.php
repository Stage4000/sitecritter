<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/RegistrarLedgerFixture.php';

use App\Services\RegistrarOperationLedger;

return [
    'A registration or renewal already held cannot be queued again from an older page' => static function (): void {
        foreach (['held', 'uncertain', 'missing'] as $mode) {
            [$app, $pdo] = registrar_ledger_fixture();
            $ledger = new RegistrarOperationLedger($pdo);
            $calls = 0;
            $registrar = new App\Services\RegistrarService('namesilo', 'FIXTURE', '', static function () use (&$calls): never {
                ++$calls;
                throw new LogicException('A repeated request must stop before the availability check.');
            });
            $domains = new App\Services\DomainService($app, $registrar);
            $pdo->exec("INSERT INTO domains VALUES(1,1,2,'studio.example.invalid','namesilo','active','local-reference','2099-01-01')");
            $first = $ledger->hold(registrar_ledger_claim($app, registrar_ledger_payload('domain.register', 'first.example.invalid')));
            $second = $ledger->hold(registrar_ledger_claim($app, registrar_ledger_payload('domain.renew', 'studio.example.invalid'), 'domain.renew'));
            if ($mode === 'uncertain') {
                foreach ([$first, $second] as $hold) {
                    $ledger->review($hold['operation_id'], 1, 10, 'quarantine', str_repeat('f', 64));
                }
            } elseif ($mode === 'missing') {
                $pdo->exec('DROP TABLE domain_registrar_operations');
            }
            $reason = $mode === 'missing' ? 'could not be checked' : 'already open';
            $before = $pdo->query('SELECT total_changes()')->fetchColumn();
            test_assert_throws(static fn () => $domains->queueRenewal(2, 1, 1, 2, 11), RuntimeException::class, $reason);
            test_assert_throws(static fn () => $domains->queueRegistration(2, 1, 'FIRST.example.invalid', 3, 11), RuntimeException::class, $reason);
            test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(0, $calls);
            if ($mode === 'held') {
                $ledger->review($second['operation_id'], 1, 10, 'cancel-unexecuted', str_repeat('a', 64));
                test_assert_true($domains->queueRenewal(2, 1, 1, 2, 11) > 0);
            }
        }
    },
    'Customer request history distinguishes a held registration from an uncertain renewal without dispatch' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();
        $ledger = new RegistrarOperationLedger($pdo);
        $ledger->hold(registrar_ledger_claim($app, registrar_ledger_payload('domain.register', 'other.example.invalid', 2)));
        $ledger->hold(registrar_ledger_claim($app, registrar_ledger_payload('domain.register', 'studio.example.invalid')));
        $pdo->exec("INSERT INTO domains VALUES(1,1,2,'workshop.example.invalid','namesilo','active','local-reference','2099-01-01')");
        $app->domains()->queueRenewal(2, 1, 1, 3, 10);
        $job = $app->queue()->claimNext('renew-worker');
        test_assert_throws(static fn () => $app->domains()->handleDomainRenewal($job), RuntimeException::class, 'No request was sent');
        $renewal = $ledger->summaryForJob((int) $job['id']);
        $ledger->review($renewal['operation_id'], 1, 10, 'quarantine', str_repeat('a', 64));

        $before = $pdo->query('SELECT total_changes()')->fetchColumn();
        $pdo->exec('PRAGMA query_only=ON');
        test_assert_same(['items' => [
            ['name' => 'workshop.example.invalid', 'renewal' => true, 'years' => 3, 'uncertain' => true],
            ['name' => 'studio.example.invalid', 'renewal' => false, 'years' => 1, 'uncertain' => false],
        ], 'nextBefore' => null], $ledger->customerRequests(2, 1));
        foreach ([[3,1], [2,2], [2,999]] as [$owner, $service]) {
            test_assert_same(['items' => [], 'nextBefore' => null], $ledger->customerRequests($owner, $service));
        }
        test_assert_same(null, $ledger->customerRequests(0, 1));
        test_assert_same(null, $ledger->customerRequests(2, 1, 0));
        test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
        test_assert_same([], $app->messages->notifications);
    },
    'Customer request history withholds unverifiable requests and never follows ownership changes' => static function (): void {
        foreach ([
            "UPDATE jobs SET payload_json='{}'",
            "UPDATE jobs SET type='domain.renew'",
            'DELETE FROM jobs',
            "UPDATE domain_registrar_operations SET active_domain='other.invalid'",
            "UPDATE domain_registrar_operations SET context_sha256='changed'",
            "UPDATE domain_registrar_operations SET dispatch_fenced_at='2030-01-01 01:00:00'",
            'DROP TABLE domain_registrar_operations',
        ] as $drift) {
            [$app, $pdo] = registrar_ledger_fixture();
            $ledger = new RegistrarOperationLedger($pdo);
            $ledger->hold(registrar_ledger_claim($app));
            $pdo->exec($drift);
            test_assert_same(null, $ledger->customerRequests(2, 1));
        }
        [$app, $pdo] = registrar_ledger_fixture();
        $ledger = new RegistrarOperationLedger($pdo);
        $ledger->hold(registrar_ledger_claim($app));
        $pdo->exec('UPDATE services SET customer_id=3 WHERE id=1');
        foreach ([2, 3] as $owner) {
            test_assert_same(['items' => [], 'nextBefore' => null], $ledger->customerRequests($owner, 1));
        }
    },
];
