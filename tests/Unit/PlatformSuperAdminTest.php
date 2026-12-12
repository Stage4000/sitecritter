<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\PlatformSuperAdminController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\PlatformSuperAdmin;

return [
    'platform owner adoption is explicit first-active-admin only and immutable' => static function (): void {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY,email TEXT,is_active INTEGER);
            CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY,user_id INTEGER,bound_at TEXT);
            INSERT INTO platform_owner VALUES (1,NULL,NULL);
            CREATE TABLE roles (id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER);
            INSERT INTO roles VALUES (1,'admin');
            INSERT INTO users VALUES (10,'first@example.test',1),(11,'second@example.test',1);
            INSERT INTO user_roles VALUES (10,1),(11,1);");
        test_assert_same(['first_user_id'=>10,'active'=>true,'admin'=>true,'binding'=>'unbound'],
            PlatformSuperAdmin::firstAccountStatus($db));
        $db->beginTransaction();
        test_assert_throws(fn () => PlatformSuperAdmin::bindFirstActiveAdmin($db, 11, 'second@example.test', true), RuntimeException::class);
        test_assert_throws(fn () => PlatformSuperAdmin::bindFirstActiveAdmin($db, 10, 'wrong@example.test', true), RuntimeException::class);
        $db->exec('UPDATE users SET is_active=0 WHERE id=10');
        test_assert_throws(fn () => PlatformSuperAdmin::bindFirstActiveAdmin($db, 11, 'second@example.test', true), RuntimeException::class);
        $db->exec('UPDATE users SET is_active=1 WHERE id=10');
        PlatformSuperAdmin::bindFirstActiveAdmin($db, 10, 'first@example.test', false);
        test_assert_same(null, PlatformSuperAdmin::ownerId($db));
        PlatformSuperAdmin::bindFirstActiveAdmin($db, 10, 'first@example.test', true);
        test_assert_same(10, PlatformSuperAdmin::ownerId($db));
        test_assert_same('bound-to-first', PlatformSuperAdmin::firstAccountStatus($db)['binding']);
        test_assert_throws(fn () => PlatformSuperAdmin::bindFirstActiveAdmin($db, 11, 'second@example.test', true), RuntimeException::class);
        $db->commit();
    },

    'super admin gate protects settings and audit while only the direct owner can manage grants' => static function (): void {
        $identity = new class extends AuthService {
            public ?array $fresh = null;
            public function __construct() {}
            public function user(): ?array { return $this->fresh; }
            public function refreshUser(): ?array { return $this->fresh; }
        };
        $app = new class($identity) extends Application {
            public function __construct(private readonly AuthService $identity) {
                parent::__construct([
                    'name' => 'Synthetic platform',
                    'url' => 'https://test.sitecritter.com',
                    'stripe' => ['secret_key' => 'SYNTHETIC_SECRET_DO_NOT_RENDER','webhook_secret'=>'synthetic-independent-webhook-fallback'],
                    'pixabay' => ['api_key' => 'fixture-environment-value', 'base_url' => 'https://fixture.invalid/api/'],
                    'registrar' => ['provider' => 'namesilo', 'api_key' => 'fixture-registrar-fallback', 'namesilo_endpoint' => 'https://www.namesilo.com/api'],
                    'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
                    'db' => ['dsn' => 'sqlite::memory:', 'user' => null, 'pass' => null,
                        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
                ]);
            }
            public function auth(): AuthService { return $this->identity; }
        };
        $db = $app->db()->pdo();
        $db->sqliteCreateFunction('NOW', static fn (): string => '2026-12-01 00:00:00');
        $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY,name TEXT,email TEXT,is_active INTEGER,password_hash TEXT);
            CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY,user_id INTEGER,bound_at TEXT);
            CREATE TABLE platform_super_admin_grants (user_id INTEGER PRIMARY KEY,granted_at TEXT);
            CREATE TABLE platform_public_settings (singleton INTEGER PRIMARY KEY,display_name TEXT,updated_at TEXT);
            INSERT INTO platform_public_settings VALUES (1,NULL,NULL);
            CREATE TABLE platform_integration_credentials (setting_name TEXT PRIMARY KEY,key_version TEXT,nonce_base64 TEXT,ciphertext_base64 TEXT,updated_at TEXT);
            CREATE TABLE roles (id INTEGER PRIMARY KEY,name TEXT);
            CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER);
            CREATE TABLE audit_logs (id INTEGER PRIMARY KEY,actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
            INSERT INTO platform_owner VALUES (1,NULL,NULL);
            INSERT INTO roles VALUES (1,'admin'),(2,'customer');
            INSERT INTO user_roles VALUES (1,1),(2,1),(3,1),(4,2);");
        $insert = $db->prepare('INSERT INTO users VALUES (?,?,?,?,?)');
        foreach ([1,2,3,4] as $id) { $insert->execute([$id,'Synthetic person','a'.$id.'@example.test',1,password_hash('test only password', PASSWORD_DEFAULT)]); }
        $policy = new PlatformSuperAdmin($app);
        $controller = new PlatformSuperAdminController($app);
        $request = new Request('GET','/admin/platform-settings',[],[],'',[]);
        $status = static fn (Response $r): int => (new ReflectionProperty(Response::class, 'status'))->getValue($r);
        $body = static fn (Response $r): string => (new ReflectionProperty(Response::class, 'body'))->getValue($r);
        $prior = $_SESSION ?? [];
        $envNames = ['SC_SETTINGS_MASTER_VERSION','SC_SETTINGS_MASTER_KEY_V1','SC_SETTINGS_CRYPTO_SCOPE'];
        $priorEnv = [];
        foreach ($envNames as $name) { $priorEnv[$name] = getenv($name); putenv($name); }
        try {
            $_SESSION = [];
            $identity->fresh = ['id' => 1, 'name' => 'First', 'roles' => ['admin']];
            test_assert_same(403, $status($controller->index($request)));
            test_assert_throws(fn () => $app->audit()->recent(), RuntimeException::class);
            $db->beginTransaction();
            PlatformSuperAdmin::bindFirstActiveAdmin($db,1,'a1@example.test',true);
            $db->commit();
            $summary = $controller->index($request);
            test_assert_same(200, $status($summary));
            test_assert_true(str_contains($body($summary),'Configured'));
            test_assert_true(!str_contains($body($summary),'SYNTHETIC_SECRET_DO_NOT_RENDER'));
            test_assert_true(str_contains($body($summary),'Grant Super admin'));
            test_assert_same(403, $status($controller->changeGrant(new Request('POST','/admin/platform-settings/super-admins',[],[],'',[]))));
            test_assert_throws(fn () => $policy->changeGrant(1,false,'test only password'), RuntimeException::class);
            test_assert_throws(fn () => $policy->changeGrant(2,true,'wrong'), RuntimeException::class);
            test_assert_throws(fn () => $policy->changeGrant(4,true,'test only password'), RuntimeException::class);
            $policy->changeGrant(2,true,'test only password');
            $identity->fresh = ['id' => 2,'name' => 'Delegate', 'roles' => ['admin']];
            test_assert_same(PlatformSuperAdmin::DELEGATE,$policy->currentAccess());
            test_assert_true(!str_contains($body($controller->index($request)),'Grant Super admin'));
            test_assert_same('platform.super_admin_granted',$app->audit()->recent()[0]['action']);
            $path = '/admin/platform-settings/display-name';
            $post = static fn (array $body): Request => new Request('POST',$path,[],$body,'',[]);
            test_assert_same(403,$status($controller->changeDisplayName($post(['display_name'=>'Not saved','current_password'=>'test only password']))));
            test_assert_same(null,$policy->configuredDisplayName());
            $_SESSION['_csrf_token'] = 'fixture-csrf';
            test_assert_same(303,$status($controller->changeDisplayName($post([
                '_csrf'=>'fixture-csrf','display_name'=>'A & B Sites','current_password'=>'test only password',
            ]))));
            test_assert_same('A & B Sites',$policy->configuredDisplayName());
            $rendered = $body($controller->index($request));
            test_assert_true(str_contains($rendered,'<title>A &amp; B Sites</title>'));
            test_assert_true(str_contains($rendered,'<span>A &amp; B Sites</span>'));
            $event = $app->audit()->recent()[0];
            test_assert_same('platform.display_name_changed',$event['action']);
            test_assert_same(2,(int)$event['actor_user_id']);
            test_assert_same('{"setting":"display_name"}',$event['context_json']);
            test_assert_throws(fn () => $policy->changeDisplayName('Wrong password edit','wrong'), RuntimeException::class);
            test_assert_throws(fn () => $policy->changeDisplayName("Control\nName",'test only password'), RuntimeException::class);
            test_assert_same('A & B Sites',$policy->configuredDisplayName());
            $credentials = new App\Services\PlatformIntegrationCredentials($app);
            $pixabayKey = new ReflectionProperty(App\Services\PixabayService::class, 'apiKey');
            $resetClient = static function () use ($app): void {
                (new ReflectionProperty(Application::class, 'pixabay'))->setValue($app, null);
            };
            test_assert_same('Configured by deployment · hidden', $credentials->pixabayStatus()['label']);
            test_assert_true(!$credentials->pixabayStatus()['canReplace']);
            test_assert_true(hash_equals('fixture-environment-value', $credentials->pixabayConfig()['api_key']));
            test_assert_same(false, $app->pixabay()->enabled());
            test_assert_same('', $pixabayKey->getValue($app->pixabay()));
            test_assert_throws(fn () => $credentials->replacePixabayKey('fixture-secret-override','test only password'), RuntimeException::class);
            $syntheticMaster = base64_encode(random_bytes(32));
            putenv('SC_SETTINGS_MASTER_VERSION=V1');
            putenv('SC_SETTINGS_MASTER_KEY_V1=' . $syntheticMaster);
            putenv('SC_SETTINGS_CRYPTO_SCOPE=synthetic-fixture-1');
            $keyRequest = static fn (array $args): Request => new Request('POST','/admin/platform-settings/pixabay-key',[],$args,'',[]);
            $params = ['replacement'=>'fixture-secret-override','current_password'=>'test only password'];
            test_assert_same(403,$status($controller->replacePixabayKey($keyRequest($params))));
            test_assert_same(303,$status($controller->replacePixabayKey($keyRequest($params+['_csrf'=>'fixture-csrf']))));
            $row = $db->query('SELECT * FROM platform_integration_credentials')->fetch(PDO::FETCH_ASSOC);
            test_assert_same('V1',$row['key_version']);
            test_assert_true(!str_contains(json_encode($row,JSON_THROW_ON_ERROR),$params['replacement']));
            $resetClient();
            test_assert_true(hash_equals($params['replacement'],$pixabayKey->getValue($app->pixabay())));
            test_assert_same('https://pixabay.com/api/', $credentials->pixabayConfig()['base_url']);
            test_assert_true($app->pixabay()->enabled());
            $screen = $body($controller->index($request));
            test_assert_true(str_contains($screen,'Encrypted override configured'));
            test_assert_true(str_contains($screen,'action="/admin/platform-settings/save"'));
            test_assert_true(str_contains($screen,'name="pixabay_key"'));
            test_assert_true(!str_contains($screen,$params['replacement']) && !str_contains($screen,$syntheticMaster));
            $event = $app->audit()->recent()[0];
            test_assert_same('platform.integration_credential_replaced',$event['action']);
            test_assert_same(2,(int)$event['actor_user_id']);
            test_assert_same('{"setting":"pixabay_api_key"}',$event['context_json']);
            $db->exec("CREATE TRIGGER fail_credential_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'synthetic failure'); END");
            test_assert_throws(fn () => $credentials->replacePixabayKey('fixture-rollback-proof','test only password'),RuntimeException::class);
            $db->exec('DROP TRIGGER fail_credential_audit');
            test_assert_true(hash_equals($params['replacement'],$credentials->pixabayConfig()['api_key']));
            $key = new ReflectionProperty(App\Services\RegistrarService::class, 'apiKey');
            test_assert_true(hash_equals('fixture-registrar-fallback',$key->getValue($app->registrar())));
            $simApp = new class($identity, $app->db()) extends Application {
                public function __construct(private readonly AuthService $identity, private readonly App\Database\Database $fixtureDb) {
                    parent::__construct(['registrar'=>['provider'=>'simulated','namesilo_endpoint'=>'https://www.namesilo.com/api']]);
                }
                public function auth(): AuthService { return $this->identity; }
                public function db(): App\Database\Database { return $this->fixtureDb; }
            };
            $simCred = new App\Services\PlatformIntegrationCredentials($simApp);
            test_assert_true($simCred->namesiloStatus()['canReplace']);
            test_assert_true(str_contains($simCred->namesiloStatus()['label'],'inactive'));
            $simCred->replaceNameSiloKey('fixture-staged-namesilo-key','test only password');
            test_assert_same('simulated',$simApp->registrar()->provider());
            test_assert_same('',$key->getValue($simApp->registrar()));
            test_assert_true(hash_equals('fixture-staged-namesilo-key',$key->getValue($app->registrar())));
            $regRequest = static fn (array $args): Request => new Request('POST','/admin/platform-settings/namesilo-key',[],$args,'',[]);
            $regParams = ['replacement'=>'fixture-registrar-override','current_password'=>'test only password'];
            test_assert_same(403,$status($controller->replaceNameSiloKey($regRequest($regParams))));
            test_assert_same(303,$status($controller->replaceNameSiloKey($regRequest($regParams+['_csrf'=>'fixture-csrf']))));
            test_assert_true(hash_equals($regParams['replacement'],$key->getValue($app->registrar())));
            $registrarAudit = $app->audit()->recent()[0];
            test_assert_same('{"setting":"namesilo_api_key"}',$registrarAudit['context_json']);
            test_assert_same(2,(int)$registrarAudit['actor_user_id']);
            $nameScreen = $body($controller->index($request));
            test_assert_true(str_contains($nameScreen,'name="namesilo_key"'));
            test_assert_true(!str_contains($nameScreen,$regParams['replacement']));
            $db->exec("UPDATE platform_integration_credentials SET ciphertext_base64 =
                (SELECT ciphertext_base64 FROM platform_integration_credentials WHERE setting_name='pixabay_api_key'),
                nonce_base64 = (SELECT nonce_base64 FROM platform_integration_credentials WHERE setting_name='pixabay_api_key')
                WHERE setting_name='namesilo_api_key'");
            test_assert_true(!$app->registrar()->isConfigured());
            $stripe = $credentials->stripeConfig();
            test_assert_true(hash_equals('SYNTHETIC_SECRET_DO_NOT_RENDER',$stripe['secret_key']));
            test_assert_true(hash_equals('synthetic-independent-webhook-fallback',$stripe['webhook_secret']));
            $stripeRequest = static fn (string $suffix,array $args): Request => new Request('POST','/admin/platform-settings/'.$suffix,[],$args,'',[]);
            $stripePay = ['replacement'=>'sk_test_FixtureOnly17382','current_password'=>'test only password'];
            $stripeWeb = ['replacement'=>'whsec_FixtureOnly90112','current_password'=>'test only password'];
            test_assert_same(403,$status($controller->replaceStripeSecretKey($stripeRequest('stripe-payment-key',$stripePay))));
            test_assert_throws(fn()=>$credentials->replaceStripeSecretKey('sk_live_FixtureForbidden','test only password'),RuntimeException::class);
            test_assert_throws(fn()=>$credentials->replaceStripeSecretKey('rk_live_FixtureForbidden','test only password'),RuntimeException::class);
            test_assert_same(303,$status($controller->replaceStripeSecretKey($stripeRequest('stripe-payment-key',$stripePay+['_csrf'=>'fixture-csrf']))));
            test_assert_true(hash_equals($stripePay['replacement'],$credentials->stripeConfig()['secret_key']));
            test_assert_true(hash_equals('synthetic-independent-webhook-fallback',$credentials->stripeConfig()['webhook_secret']));
            $credentials->replaceStripeSecretKey('rk_test_FixtureOnly12489','test only password');
            test_assert_true(hash_equals('rk_test_FixtureOnly12489',$credentials->stripeConfig()['secret_key']));
            test_assert_same(303,$status($controller->replaceStripeWebhookSecret($stripeRequest('stripe-webhook-secret',$stripeWeb+['_csrf'=>'fixture-csrf']))));
            test_assert_true(hash_equals($stripeWeb['replacement'],$credentials->stripeConfig()['webhook_secret']));
            $stripeScreen = $body($controller->index($request));
            test_assert_true(str_contains($stripeScreen,'name="stripe_payment_key"'));
            test_assert_true(str_contains($stripeScreen,'name="stripe_webhook_secret"'));
            test_assert_true(!str_contains($stripeScreen,$stripeWeb['replacement']) && !str_contains($stripeScreen,$stripePay['replacement']));
            $stripeAudit = $app->audit()->recent()[0];
            test_assert_same('{"setting":"stripe_webhook_secret"}',$stripeAudit['context_json']);
            test_assert_same(2,(int)$stripeAudit['actor_user_id']);
            $db->exec("UPDATE platform_integration_credentials SET ciphertext_base64='broken' WHERE setting_name='stripe_webhook_secret'");
            test_assert_same('',$credentials->stripeConfig()['webhook_secret']);
            test_assert_true(hash_equals('rk_test_FixtureOnly12489',$credentials->stripeConfig()['secret_key']));
            $credentials->replacePixabayKey($params['replacement'],'test only password');
            $secondRow = $db->query("SELECT * FROM platform_integration_credentials WHERE setting_name='pixabay_api_key'")->fetch(PDO::FETCH_ASSOC);
            test_assert_true($row['nonce_base64'] !== $secondRow['nonce_base64']);
            putenv('SC_SETTINGS_MASTER_KEY_V1');
            $resetClient();
            test_assert_true(!$app->pixabay()->enabled());
            putenv('SC_SETTINGS_MASTER_KEY_V1=' . $syntheticMaster);
            $db->exec("UPDATE platform_integration_credentials SET ciphertext_base64='broken'");
            $resetClient();
            test_assert_true(!$app->pixabay()->enabled());
            $rejected = new App\Services\PixabayService($params['replacement'], 'https://pixabay.com/api/',
                static function (string $method, string $url): never { throw new RuntimeException($url); });
            test_assert_true(!str_contains($rejected->search('fixture')['error'] ?? '',$params['replacement']));
            test_assert_throws(fn () => $policy->changeGrant(3,true,'test only password'), RuntimeException::class);
            $_SESSION['customer_support_session'] = ['test' => true];
            test_assert_same(403,$status($controller->index($request)));
            test_assert_throws(fn () => $app->audit()->recent(), RuntimeException::class);
            unset($_SESSION['customer_support_session']);
            $identity->fresh = ['id' => 1,'name' => 'Owner', 'roles' => ['admin']];
            $db->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'synthetic unavailable audit'); END");
            test_assert_throws(fn () => $policy->changeGrant(2,false,'test only password'), RuntimeException::class);
            test_assert_throws(fn () => $policy->changeDisplayName('Unconfirmed change','test only password'), RuntimeException::class);
            test_assert_same('A & B Sites',$policy->configuredDisplayName());
            test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM platform_super_admin_grants')->fetchColumn());
            $db->exec('DROP TRIGGER fail_audit');
            $policy->changeGrant(2,false,'test only password');
            $identity->fresh = ['id' => 2,'name' => 'Revoked', 'roles' => ['admin']];
            test_assert_same(403,$status($controller->replacePixabayKey($keyRequest($params+['_csrf'=>'fixture-csrf']))));
            test_assert_same(403,$status($controller->replaceNameSiloKey($regRequest($regParams+['_csrf'=>'fixture-csrf']))));
            test_assert_same(403,$status($controller->replaceStripeWebhookSecret($stripeRequest('stripe-webhook-secret',$stripeWeb+['_csrf'=>'fixture-csrf']))));
            test_assert_same(403,$status($controller->changeDisplayName($post(['_csrf'=>'fixture-csrf','display_name'=>'Revoked','current_password'=>'test only password']))));
            test_assert_same(403,$status($controller->index($request)));
            test_assert_throws(fn () => $app->audit()->recent(), RuntimeException::class);
        } finally {
            $_SESSION = $prior;
            foreach ($priorEnv as $name => $value) { putenv($value === false ? $name : $name . '=' . $value); }
        }
    },
];
