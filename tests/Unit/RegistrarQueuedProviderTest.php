<?php

declare(strict_types=1);

use App\Services\DomainService;
use App\Services\RegistrarService;

require_once dirname(__DIR__) . '/Support/RegistrarLedgerFixture.php';

/** @return array{RegistrarLedgerApplication, PDO} */
function registrar_provider_fixture(string $operation): array
{
    [$app, $pdo] = registrar_ledger_fixture();
    $renew = $operation === 'renew';
    $pdo->prepare('INSERT INTO domains VALUES(1, 1, 2, ?, ?, ?, ?, ?)')->execute([
        'synthetic-example.invalid', $renew ? 'namesilo' : null,
        $renew ? 'active' : 'external', $renew ? 'fixture-reference' : null,
        $renew ? '2099-01-01' : null,
    ]);

    // Allow the full simulated success path on an already attached test domain.
    $pdo->exec('ALTER TABLE domains ADD registrar_auto_renew INTEGER;
        ALTER TABLE domains ADD registered_at TEXT;
        ALTER TABLE domains ADD registrar_last_synced_at TEXT;
        ALTER TABLE domains ADD registrar_last_error TEXT;
        ALTER TABLE domains ADD updated_at TEXT;
        CREATE TABLE domain_registrar_events (domain_id INTEGER, operation TEXT, status TEXT, provider TEXT,
            provider_reference TEXT, payload_json TEXT, error_message TEXT, created_at TEXT);
        CREATE TABLE service_events (service_id INTEGER, event_type TEXT, message TEXT, created_at TEXT)');
    return [$app, $pdo];
}

function registrar_provider_effects(RegistrarLedgerApplication $app, PDO $pdo): array
{
    $effects = [];
    foreach (['domains', 'domain_registrar_operations', 'domain_registrar_operation_attempts',
        'domain_registrar_operation_reviews', 'domain_registrar_events', 'service_events', 'jobs'] as $table) {
        $effects[$table] = $pdo->query('SELECT * FROM ' . $table)->fetchAll(PDO::FETCH_ASSOC);
    }
    return [$effects, $app->messages->notifications, $app->audit()->logs];
}

return [
    'Unresolved registrar records cannot queue another renewal' => static function (): void {
        foreach ([
            ['active', '2099-01-01', 'PRIVATE_PROVIDER_FAILURE'],
            ['pending', '2099-01-01', null],
            ['active', '0000-00-00', null],
        ] as [$status, $expiry, $error]) {
            [$app, $pdo] = registrar_provider_fixture('renew');
            $pdo->prepare('UPDATE domains SET registrar_status=?, expires_at=?, registrar_last_error=? WHERE id=1')
                ->execute([$status, $expiry, $error]);
            $calls = 0;
            $registrar = new RegistrarService('namesilo', 'fixture-only', '', static function () use (&$calls): never {
                $calls++;
                throw new RuntimeException('Unexpected provider call.');
            });
            $service = new DomainService($app, $registrar);
            $before = registrar_provider_effects($app, $pdo);
            test_assert_throws(static fn () => $service->queueRenewal(3, 1, 1, 1, 11), RuntimeException::class, 'Service not found.');
            test_assert_throws(static fn () => $service->queueRenewal(2, 1, 1, 1, 11), RuntimeException::class,
                'Confirm the saved registrar status and expiry before requesting renewal.');
            test_assert_same($before, registrar_provider_effects($app, $pdo));
            test_assert_same(0, $calls);
            $pdo->exec("UPDATE domains SET registrar_status='active', expires_at='2099-01-01', registrar_last_error=NULL WHERE id=1");
            $id = $service->queueRenewal(2, 1, 1, 1, 11);
            test_assert_true($id > 0);
            test_assert_same(0, $calls);
        }
    },
    'Simulated registration and renewal failures record safe guidance without changing expiry' => static function (): void {
        foreach (['register' => 'handleDomainRegistration', 'renew' => 'handleDomainRenewal'] as $action => $method) {
            [$app, $pdo] = registrar_provider_fixture($action);
            if ($action === 'renew') {
                $pdo->exec("UPDATE domains SET registrar_provider = 'simulated'");
            }
            $domain = $pdo->query('SELECT expires_at FROM domains WHERE id=1')->fetchColumn();
            $registrar = new class('simulated', '', '') extends RegistrarService {
                public function purchase(string $domainName, int $years, array $nameservers = []): array
                { throw new RuntimeException('Provider fixture operation unavailable'); }
                public function renew(string $domainName, int $years, ?string $currentExpiresAt = null): array
                { throw new RuntimeException('Provider fixture operation unavailable'); }
            };
            $job = registrar_ledger_claim($app, [
                'service_id' => 1, 'domain_id' => 1, 'domain_name' => 'synthetic-example.invalid',
                'years' => 1, 'expected_provider' => 'simulated',
            ], 'domain.' . $action);
            $service = new DomainService($app, $registrar);
            test_assert_throws(static fn () => $service->{$method}($job), RuntimeException::class, 'Provider fixture operation unavailable');
            $message = $action === 'renew'
                ? 'Domain renewal could not be confirmed. Review registrar status before retrying.'
                : 'Domain registration could not be confirmed. Review registrar status before retrying.';
            test_assert_same('failed', $pdo->query('SELECT registrar_status FROM domains WHERE id=1')->fetchColumn());
            test_assert_same($domain, $pdo->query('SELECT expires_at FROM domains WHERE id=1')->fetchColumn());
            test_assert_same($message, $pdo->query('SELECT registrar_last_error FROM domains WHERE id=1')->fetchColumn());
            test_assert_same([$message], $pdo->query("SELECT error_message FROM domain_registrar_events WHERE status='failed'")->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same([], $app->messages->notifications);
        }
    },
    'A held NameSilo purchase or renewal cannot publish simulated success after a provider change' => static function (): void {
        foreach (['register' => 'handleDomainRegistration', 'renew' => 'handleDomainRenewal'] as $operation => $handler) {
            [$app, $pdo] = registrar_provider_fixture($operation);
            $calls = 0;
            $registrar = new RegistrarService('namesilo', 'fixture-only', '', static function () use (&$calls): never {
                $calls++;
                throw new RuntimeException('Unexpected provider call.');
            });
            $type = 'domain.' . $operation;
            $job = registrar_ledger_claim($app, registrar_ledger_payload($type), $type);
            $nameSilo = new DomainService($app, $registrar);
            test_assert_throws(static fn () => $nameSilo->{$handler}($job), RuntimeException::class, 'No request was sent');
            test_assert_same(0, $calls);
            test_assert_same('held', $pdo->query('SELECT state FROM domain_registrar_operations')->fetchColumn());
            test_assert_true($app->queue()->fail((int) $job['id'], 'held fixture', true, (int) $job['attempt_id']));
            $pdo->exec("UPDATE jobs SET available_at = '2000-01-01'");
            $retry = $app->queue()->claimNext('provider-change-worker');
            test_assert_true(is_array($retry));
            test_assert_same($job['id'], $retry['id']);

            if ($operation === 'renew') {
                // A matching current domain provider cannot reauthorize the old job.
                $pdo->exec("UPDATE domains SET registrar_provider = 'simulated'");
            }
            $before = registrar_provider_effects($app, $pdo);
            $simulated = new DomainService($app, new RegistrarService('simulated', '', ''));
            test_assert_throws(static fn () => $simulated->{$handler}($retry), RuntimeException::class,
                'Registrar operation does not match the queued provider.');
            test_assert_same($before, registrar_provider_effects($app, $pdo));
        }
    },
    'Historical unbound simulated jobs still complete and new simulated jobs bind their provider' => static function (): void {
        [$app, $pdo] = registrar_provider_fixture('register');
        $simulated = new DomainService($app, new RegistrarService('simulated', '', ''));
        $oldRegistration = registrar_ledger_claim($app, ['service_id' => 1, 'domain_name' => 'synthetic-example.invalid', 'years' => 1]);
        $simulated->handleDomainRegistration($oldRegistration);
        test_assert_same('simulated', $pdo->query('SELECT registrar_provider FROM domains')->fetchColumn());

        $oldRenewal = registrar_ledger_claim($app, ['service_id' => 1, 'domain_id' => 1, 'years' => 1], 'domain.renew');
        $simulated->handleDomainRenewal($oldRenewal);
        test_assert_same(['purchase', 'renew'], $pdo->query('SELECT operation FROM domain_registrar_events')->fetchAll(PDO::FETCH_COLUMN));

        foreach ([$simulated->queueRegistration(2, 1, 'another-fixture.invalid', 1, 11), $simulated->queueRenewal(2, 1, 1, 1, 11)] as $jobId) {
            $query = $pdo->prepare('SELECT payload_json FROM jobs WHERE id = ?');
            $query->execute([$jobId]);
            $payload = json_decode((string) $query->fetchColumn(), true, 16, JSON_THROW_ON_ERROR);
            test_assert_same('simulated', $payload['expected_provider']);
        }
    },
    'An explicit malformed provider cannot be treated as a historical simulated registration' => static function (): void {
        foreach ([null, '', false, ['simulated'], 'SIMULATED'] as $invalid) {
            [$app, $pdo] = registrar_provider_fixture('register');
            $simulated = new DomainService($app, new RegistrarService('simulated', '', ''));
            $job = registrar_ledger_claim($app, [
                'service_id' => 1, 'domain_name' => 'synthetic-example.invalid', 'years' => 1, 'expected_provider' => $invalid,
            ]);
            $before = registrar_provider_effects($app, $pdo);
            test_assert_throws(static fn () => $simulated->handleDomainRegistration($job), RuntimeException::class,
                'Registrar operation does not match the queued provider.');
            test_assert_same($before, registrar_provider_effects($app, $pdo));
        }
    },
    'A payload missing its provider cannot disguise the remaining NameSilo bindings as simulation' => static function (): void {
        foreach (['register' => 'handleDomainRegistration', 'renew' => 'handleDomainRenewal'] as $operation => $handler) {
            [$app, $pdo] = registrar_provider_fixture($operation);
            if ($operation === 'renew') {
                $pdo->exec("UPDATE domains SET registrar_provider = 'simulated'");
            }
            $type = 'domain.' . $operation;
            $payload = registrar_ledger_payload($type);
            unset($payload['expected_provider']);
            $job = registrar_ledger_claim($app, $payload, $type);
            $before = registrar_provider_effects($app, $pdo);
            $simulated = new DomainService($app, new RegistrarService('simulated', '', ''));
            test_assert_throws(static fn () => $simulated->{$handler}($job), RuntimeException::class,
                'Registrar operation does not match the queued provider.');
            test_assert_same($before, registrar_provider_effects($app, $pdo));
        }
    },
    'A simulated job cannot be rerouted to NameSilo' => static function (): void {
        [$app, $pdo] = registrar_provider_fixture('register');
        $calls = 0;
        $registrar = new RegistrarService('namesilo', 'fixture-only', '', static function () use (&$calls): never {
            $calls++;
            throw new RuntimeException('Unexpected provider call.');
        });
        $job = registrar_ledger_claim($app, [
            'service_id' => 1, 'domain_name' => 'synthetic-example.invalid', 'years' => 1, 'expected_provider' => 'simulated',
        ]);
        $before = registrar_provider_effects($app, $pdo);
        $nameSilo = new DomainService($app, $registrar);
        test_assert_throws(static fn () => $nameSilo->handleDomainRegistration($job), RuntimeException::class,
            'Registrar operation does not match the queued provider.');
        test_assert_same(0, $calls);
        test_assert_same($before, registrar_provider_effects($app, $pdo));
    },
    'Simulated registration cannot replace or acknowledge a NameSilo-managed domain on the same service' => static function (): void {
        foreach (['active', 'failed'] as $status) {
            [$app, $pdo] = registrar_provider_fixture('renew');
            $pdo->prepare('UPDATE domains SET registrar_status = ?')->execute([$status]);
            $simulated = new DomainService($app, new RegistrarService('simulated', '', ''));
            $job = registrar_ledger_claim($app, [
                'service_id' => 1, 'domain_name' => 'synthetic-example.invalid', 'years' => 1, 'expected_provider' => 'simulated',
            ]);
            $before = registrar_provider_effects($app, $pdo);
            test_assert_throws(static fn () => $simulated->handleDomainRegistration($job), RuntimeException::class);
            test_assert_same($before, registrar_provider_effects($app, $pdo));
        }
    },
];
