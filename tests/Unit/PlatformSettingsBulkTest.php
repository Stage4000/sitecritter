<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\PlatformSuperAdminController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\PlatformIntegrationCredentials;
use App\Services\PlatformSuperAdmin;

return [
    'bulk settings validates a single direct Super admin save and preserves omitted credentials' => static function (): void {
        $identity = new class extends AuthService {
            public array $fresh = ['id' => 1, 'roles' => ['admin']];
            public function __construct() {}
            public function refreshUser(): ?array { return $this->fresh; }
        };
        $app = new class($identity) extends Application {
            public function __construct(private readonly AuthService $identity)
            {
                parent::__construct([
                    'url' => 'https://test.sitecritter.com',
                    'name' => 'Fixture Deployment Name',
                    'db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null,
                        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
                    'registrar' => ['provider' => 'simulated', 'namesilo_endpoint' => 'https://www.namesilo.com/api'],
                ]);
            }
            public function auth(): AuthService { return $this->identity; }
        };
        $db = $app->db()->pdo();
        $db->sqliteCreateFunction('NOW', static fn (): string => '2026-12-01 00:00:00');
        $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, is_active INTEGER, password_hash TEXT);
            CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY, user_id INTEGER);
            CREATE TABLE platform_super_admin_grants (user_id INTEGER PRIMARY KEY);
            CREATE TABLE platform_public_settings (singleton INTEGER PRIMARY KEY, display_name TEXT, namesilo_markup_bps INTEGER, updated_at TEXT);
            CREATE TABLE platform_integration_credentials (setting_name TEXT PRIMARY KEY, key_version TEXT, nonce_base64 TEXT, ciphertext_base64 TEXT, updated_at TEXT);
            CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER);
            CREATE TABLE audit_logs (actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT);
            INSERT INTO platform_owner VALUES (1,1);
            INSERT INTO platform_super_admin_grants VALUES (2);
            INSERT INTO platform_public_settings VALUES (1,'Original',1400,NULL);
            INSERT INTO roles VALUES (1,'admin'),(2,'customer');
            INSERT INTO user_roles VALUES (1,1),(2,1),(3,2),(4,1);");
        $insert = $db->prepare('INSERT INTO users VALUES (?, 1, ?)');
        $password = 'synthetic current password';
        $hash = password_hash($password, PASSWORD_DEFAULT);
        foreach ([1, 2, 3, 4] as $id) {
            $insert->execute([$id, $hash]);
        }
        $prior = $_SESSION ?? [];
        $env = [];
        foreach (['SC_SETTINGS_MASTER_VERSION' => 'V1', 'SC_SETTINGS_MASTER_KEY_V1' => base64_encode(random_bytes(32)),
            'SC_SETTINGS_CRYPTO_SCOPE' => 'synthetic-bulk-fixture'] as $name => $value) {
            $env[$name] = getenv($name);
            putenv($name . '=' . $value);
        }
        try {
            $_SESSION = ['_csrf_token' => 'fixture-bulk-csrf'];
            $bus = new PlatformIntegrationCredentials($app);
            $policy = new PlatformSuperAdmin($app);
            $app->router()->post('/admin/platform-settings/save', [PlatformSuperAdminController::class, 'save']);
            $path = '/admin/platform-settings/save';
            $submit = static function (array $params) use ($app, $path): int {
                $r = $app->router()->dispatch(new Request('POST', $path, [], $params, '', []), $app);
                return (new ReflectionProperty(Response::class, 'status'))->getValue($r);
            };
            $tokens = ['_csrf' => 'fixture-bulk-csrf', 'current_password' => $password];
            $all = [
                'display_name' => 'Synthetic Sites', 'namesilo_markup' => '0.00',
                'pixabay_key' => 'synthetic_pixabay_key', 'namesilo_key' => 'synthetic_namesilo_key',
                'stripe_payment_key' => 'rk_test_SyntheticEditor456', 'stripe_webhook_secret' => 'whsec_synthetic_editor_987',
            ];
            $events = static fn (): array => $db->query('SELECT actor_user_id, action, context_json FROM audit_logs')->fetchAll(PDO::FETCH_ASSOC);
            test_assert_same(403, $submit($all));
            foreach ([3, 4] as $deniedId) {
                $identity->fresh = ['id' => $deniedId, 'roles' => ['admin']];
                test_assert_same(403, $submit($tokens + $all));
            }
            $identity->fresh = ['id' => 1, 'roles' => ['admin']];
            $_SESSION['customer_support_session'] = ['customer_id' => 3];
            test_assert_same(403, $submit($tokens + $all));
            unset($_SESSION['customer_support_session']);
            test_assert_same(303, $submit(['current_password' => 'wrong'] + $tokens + $all));
            test_assert_count(0, $events());
            test_assert_same('Original', $policy->configuredDisplayName());
            test_assert_same(1400, $policy->configuredNameSiloMarkup());

            $db->exec('UPDATE platform_public_settings SET display_name=NULL');
            test_assert_same(303, $submit($tokens + ['display_name' => 'Fixture Deployment Name']));
            test_assert_same(null, $policy->configuredDisplayName());
            test_assert_count(0, $events());

            $identity->fresh = ['id' => 2, 'roles' => ['admin']];
            test_assert_same(303, $submit($tokens + $all));
            test_assert_same('Synthetic Sites', $policy->configuredDisplayName());
            test_assert_same(0, $policy->configuredNameSiloMarkup());
            test_assert_true(hash_equals($all['pixabay_key'], $bus->pixabayConfig()['api_key']));
            test_assert_true(hash_equals($all['stripe_payment_key'], $bus->stripeConfig()['secret_key']));
            test_assert_true(hash_equals($all['stripe_webhook_secret'], $bus->stripeConfig()['webhook_secret']));
            test_assert_same('simulated', $bus->registrarConfig()['provider']);
            test_assert_true(!array_key_exists('api_key', $bus->registrarConfig()));
            $audit = $events();
            test_assert_count(6, $audit);
            foreach ($audit as $e) {
                test_assert_same(2, $e['actor_user_id']);
                test_assert_same(['setting'], array_keys(json_decode($e['context_json'], true, flags: JSON_THROW_ON_ERROR)));
            }
            $stored = $db->query('SELECT * FROM platform_integration_credentials ORDER BY setting_name')->fetchAll(PDO::FETCH_ASSOC);
            foreach (array_slice($all, 2) as $secret) {
                test_assert_true(!str_contains(json_encode($stored, JSON_THROW_ON_ERROR), $secret));
                test_assert_true(!str_contains(json_encode($audit, JSON_THROW_ON_ERROR), $secret));
            }
            test_assert_same(303, $submit($tokens + $all)); // Re-entered identical keys create no new ciphertext or audit.
            test_assert_same(303, $submit($tokens + array_fill_keys(array_keys(array_slice($all, 1)), '')));
            test_assert_same($stored, $db->query('SELECT * FROM platform_integration_credentials ORDER BY setting_name')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($audit, $events());

            foreach ([
                ['stripe_payment_key' => 'sk_live_SyntheticEditor123'],
                ['namesilo_markup' => '100.001'],
                ['pixabay_key' => ['unexpected']],
            ] as $invalid) {
                test_assert_same(303, $submit($invalid + $tokens + ['display_name' => 'Must not persist']));
                test_assert_same('Synthetic Sites', $policy->configuredDisplayName());
                test_assert_same($audit, $events());
            }

            $db->exec("CREATE TRIGGER fail_late_audit BEFORE INSERT ON audit_logs
                WHEN NEW.context_json LIKE '%stripe_webhook_secret%' BEGIN SELECT RAISE(ABORT,'fixture audit failure'); END");
            $failed = [
                'display_name' => 'Rolled back', 'namesilo_markup' => '27.90', 'pixabay_key' => 'rollback_pixabay_key',
                'stripe_webhook_secret' => 'whsec_rollback_fixture_key',
            ];
            test_assert_same(303, $submit($tokens + $failed));
            test_assert_same('Synthetic Sites', $policy->configuredDisplayName());
            test_assert_same(0, $policy->configuredNameSiloMarkup());
            test_assert_same($stored, $db->query('SELECT * FROM platform_integration_credentials ORDER BY setting_name')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($audit, $events());
            test_assert_true(!$db->inTransaction());
            $db->exec('DELETE FROM platform_super_admin_grants WHERE user_id = 2');
            test_assert_throws(fn () => $bus->savePlatformSettings($all, $password), RuntimeException::class);
            test_assert_same(403, $submit($tokens + $all));
            test_assert_same($audit, $events());
        } finally {
            $_SESSION = $prior;
            foreach ($env as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    },
];
