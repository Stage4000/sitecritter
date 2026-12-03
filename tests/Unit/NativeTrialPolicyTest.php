<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/NativePrimaryFactoryFixture.php';

use SiteCritter\Native\NativeGrantPolicy;
use SiteCritter\Native\NativePrimaryFactory;

/** @return list<string> */
function trial_policy_grants(string $policy, string $role): array
{
    $tables = ['services', 'customers', 'domains', 'websites', 'jobs', 'job_attempts',
        'hosting_admission_fences', 'hosting_admission_acceptance', 'signup_trial_enrollments',
        'subscriptions', 'service_events'];
    if ($policy === 'activation-read-trial-v1') {
        $tables = [...$tables, 'hosting_frontend_activations', 'hosting_frontend_activation_notices'];
    } elseif ($policy === 'activation-admission-trial-v1') { $tables[] = 'hosting_frontend_activations'; }
    $grants = [];
    foreach ($tables as $table) {
        $privilege = $policy === 'legacy-trial-v1' && $role === 'db'
            ? match ($table) { 'hosting_admission_acceptance' => 'SELECT, INSERT, UPDATE',
                'hosting_admission_fences' => 'SELECT, UPDATE', default => 'SELECT' } : 'SELECT';
        $grants[] = 'GRANT '.$privilege.' ON `synthetic_fixture`.`'.$table.'` TO `synthetic_uncreated`@`localhost`';
    }
    return $grants;
}

return [
    'Accepted protected trial policy composes separate native reader roles without protocol enablement' => static function(): void {
        foreach (['db', 'admission'] as $role) {
            $pdo = native_factory_fixture_pdo();
            [$legacy, $io] = native_factory_fixture_context($pdo, new NativeFactoryFixtureIO('primary', $role));
            $config = json_decode($io->data['/etc/sitecritter/native.json'], true, 16, JSON_THROW_ON_ERROR);
            $config['trial_entitlements_version'] = 1;
            $io->data['/etc/sitecritter/native.json'] = json_encode($config, JSON_THROW_ON_ERROR);
            $accepted = json_decode($io->data['/etc/sitecritter/native.accepted.json'], true, 16, JSON_THROW_ON_ERROR);
            $accepted['config_sha256'] = hash('sha256', $io->data['/etc/sitecritter/native.json']);
            $io->data['/etc/sitecritter/native.accepted.json'] = json_encode($accepted, JSON_THROW_ON_ERROR);
            $user = $role === 'db' ? 'sitecritter_native' : 'sitecritter_admission';
            foreach (['signup_trial_enrollments', 'subscriptions', 'service_events'] as $table) {
                $pdo->grants[] = 'GRANT SELECT ON `synthetic_fixture`.`'.$table.'` TO `'.$user.'`@`localhost`';
            }
            $trial = (new NativePrimaryFactory($io, new NativeFactoryFixtureConnector($pdo)))->open();
            test_assert_same(true, $trial->trialEntitlements());
            test_assert_same('legacy-trial-v1', $trial->grantPolicy());
            $trial->assertCurrent();
            test_assert_throws(static fn() => $legacy->assertCurrent(), RuntimeException::class, 'native_primary_changed');
        }
    },
    'Trial native grant profiles add only consent subscription and event reads to their exact parent privileges' => static function(): void {
        foreach (['legacy-trial-v1' => ['db', 'admission'], 'activation-read-trial-v1' => ['db', 'frontend'],
            'activation-admission-trial-v1' => ['admission']] as $policy => $roles) {
            foreach ($roles as $role) {
                $grants = trial_policy_grants($policy, $role);
                NativeGrantPolicy::validate($grants, [], 'synthetic_fixture', 'synthetic_uncreated', $role, $policy);
                foreach (['signup_trial_enrollments', 'subscriptions', 'service_events'] as $table) {
                    $missing = array_values(array_filter($grants, static fn(string $g): bool => !str_contains($g, '`.`'.$table.'`')));
                    test_assert_throws(static fn() => NativeGrantPolicy::validate($missing, [], 'synthetic_fixture',
                        'synthetic_uncreated', $role, $policy), RuntimeException::class);
                    foreach (['INSERT', 'UPDATE', 'DELETE'] as $write) {
                        $excess = 'GRANT '.$write.' ON `synthetic_fixture`.`'.$table.'` TO `synthetic_uncreated`@`localhost`';
                        test_assert_throws(static fn() => NativeGrantPolicy::validate([...$grants, $excess], [], 'synthetic_fixture',
                            'synthetic_uncreated', $role, $policy), RuntimeException::class);
                    }
                }
            }
        }
    },
    'Trial grant profiles cannot be substituted into legacy policy or used to access identity and payment data' => static function(): void {
        $grants = trial_policy_grants('activation-read-trial-v1', 'frontend');
        foreach (['legacy-v1', 'activation-read-v1', 'activation-admission-v2', 'trial', 'activation-read-trial-v2'] as $policy) {
            test_assert_throws(static fn() => NativeGrantPolicy::validate($grants, [], 'synthetic_fixture',
                'synthetic_uncreated', 'frontend', $policy), RuntimeException::class);
        }
        foreach (['users', 'invoices', 'payments', 'audit_logs', 'plans'] as $table) {
            $extra = 'GRANT SELECT ON `synthetic_fixture`.`'.$table.'` TO `synthetic_uncreated`@`localhost`';
            test_assert_throws(static fn() => NativeGrantPolicy::validate([...$grants, $extra], [], 'synthetic_fixture',
                'synthetic_uncreated', 'frontend', 'activation-read-trial-v1'), RuntimeException::class);
        }
        test_assert_throws(static fn() => NativeGrantPolicy::validate($grants, ['GRANT SELECT ON *.* TO PUBLIC'],
            'synthetic_fixture', 'synthetic_uncreated', 'frontend', 'activation-read-trial-v1'), RuntimeException::class);
    },
    'Protected native configuration requires exact integer trial policy and repinned helper bytes' => static function(): void {
        foreach ([true, false, '1', 0, 2, null, []] as $bad) {
            $pdo = native_factory_fixture_pdo();
            $io = new NativeFactoryFixtureIO();
            $config = json_decode($io->data['/etc/sitecritter/native.json'], true, 16, JSON_THROW_ON_ERROR);
            $config['trial_entitlements_version'] = $bad;
            $io->data['/etc/sitecritter/native.json'] = json_encode($config, JSON_THROW_ON_ERROR);
            $accepted = json_decode($io->data['/etc/sitecritter/native.accepted.json'], true, 16, JSON_THROW_ON_ERROR);
            $accepted['config_sha256'] = hash('sha256', $io->data['/etc/sitecritter/native.json']);
            $io->data['/etc/sitecritter/native.accepted.json'] = json_encode($accepted, JSON_THROW_ON_ERROR);
            test_assert_throws(static fn() => (new NativePrimaryFactory($io, new NativeFactoryFixtureConnector($pdo)))->open(),
                RuntimeException::class, 'native_trial_policy');
        }
        [$primary, $io] = native_factory_fixture_context(native_factory_fixture_pdo());
        test_assert_same(false, $primary->trialEntitlements());
        test_assert_same('legacy-v1', $primary->grantPolicy());
        $io->data['/usr/lib/sitecritter/native/trial-entitlement.php'] .= "\n// changed helper\n";
        test_assert_throws(static fn() => $primary->assertCurrent(), RuntimeException::class, 'native_primary_changed');
    },
];
