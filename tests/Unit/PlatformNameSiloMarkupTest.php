<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\PlatformSuperAdminController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\PlatformSuperAdmin;

return [
    'NameSilo markup is stored in basis points by a direct super admin with password and audited without the value' => static function (): void {
        $auth = new class extends AuthService {
            /** @var array<mixed> */
            public array $identity = ['id'=>1, 'roles'=>['admin']];
            public function __construct() {}
            public function refreshUser(): ?array { return $this->identity; }
        };
        $app = new class($auth) extends Application {
            public function __construct(private readonly AuthService $identity) {
                parent::__construct(['db'=>['dsn'=>'sqlite::memory:', 'user'=>null, 'pass'=>null, 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
            }
            public function auth(): AuthService { return $this->identity; }
        };
        $db = $app->db()->pdo();
        $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, is_active INTEGER, password_hash TEXT);
            CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
            INSERT INTO roles VALUES (1,'admin');
            CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER);
            INSERT INTO user_roles VALUES (1,1),(2,1),(3,1);
            CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY, user_id INTEGER);
            INSERT INTO platform_owner VALUES(1,1);
            CREATE TABLE platform_super_admin_grants (user_id INTEGER PRIMARY KEY);
            INSERT INTO platform_super_admin_grants VALUES (2);
            CREATE TABLE platform_public_settings (singleton INTEGER PRIMARY KEY, namesilo_markup_bps INTEGER, updated_at TEXT);
            INSERT INTO platform_public_settings VALUES (1,NULL,NULL);
            CREATE TABLE audit_logs (actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT);");
        $db->sqliteCreateFunction('NOW', static fn (): string => '2026-12-01', 0);
        $insert = $db->prepare('INSERT INTO users VALUES (?, 1, ?)');
        foreach ([1,2,3] as $id) { $insert->execute([$id,password_hash('synthetic-password', PASSWORD_DEFAULT)]); }
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = ['_csrf_token'=>'fixture'];
            $policy = new PlatformSuperAdmin($app);
            $controller = new PlatformSuperAdminController($app);
            $status = static fn (Response $r): mixed => (new ReflectionProperty(Response::class,'status'))->getValue($r);
            $call = static fn (array $input): Response => $controller->changeNameSiloMarkup(new Request('POST','/admin/platform-settings/namesilo-markup',[],$input,'',[]));
            $valid = ['_csrf'=>'fixture','current_password'=>'synthetic-password','namesilo_markup'=>'12.50'];
            test_assert_same(null, $policy->configuredNameSiloMarkup());
            test_assert_same(403, $status($call(['namesilo_markup'=>'12.50'])));
            test_assert_throws(fn ()=>$policy->changeNameSiloMarkup('12.50','wrong'), RuntimeException::class);
            test_assert_throws(fn ()=>$policy->changeNameSiloMarkup('101','synthetic-password'), RuntimeException::class);
            $auth->identity['id'] = 3;
            test_assert_same(403, $status($call($valid)));
            $auth->identity['id'] = 2;
            $_SESSION['customer_support_session'] = ['fixture'=>true];
            test_assert_same(403, $status($call($valid)));
            unset($_SESSION['customer_support_session']);
            test_assert_same(303, $status($call($valid)));
            test_assert_same(1250, $policy->configuredNameSiloMarkup());
            $log = $db->query('SELECT actor_user_id, action, context_json FROM audit_logs')->fetch(PDO::FETCH_ASSOC);
            test_assert_same(2, (int) $log['actor_user_id']);
            test_assert_same('platform.namesilo_markup_changed', $log['action']);
            test_assert_true(!str_contains($log['context_json'], '1250') && !str_contains($log['context_json'], 'synthetic-password'));
            $db->exec('DELETE FROM platform_super_admin_grants WHERE user_id=2');
            test_assert_same(403, $status($call($valid)));
            $auth->identity['id'] = 1;
            $policy->changeNameSiloMarkup('0','synthetic-password');
            test_assert_same(0, $policy->configuredNameSiloMarkup());
        } finally { $_SESSION = $prior; }
    },
];
