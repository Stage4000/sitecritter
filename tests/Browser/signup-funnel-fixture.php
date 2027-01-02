<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SyntheticMail.php';
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/bootstrap.php';
$root = sys_get_temp_dir() . '/sitecritter-signup-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$pilotRuntime = new class implements App\Hosting\HostingRuntimeAdapter {
    public function capabilities(): App\Hosting\RuntimeCapabilities {
        return new App\Hosting\RuntimeCapabilities(isolated: true, provision: true, suspend: true, reactivate: true,
            filesRecovery: true, databaseRecovery: true);
    }
    public function reconcile(App\Hosting\RuntimeTarget $target, string $state, string $operationId,
        ?App\Hosting\ClaimedJobAttempt $attempt = null): App\Hosting\RuntimeReceipt {
        throw new RuntimeException('Signup fixtures never execute hosting operations.');
    }
};
$app = new class(['name'=>'SiteCritter', 'url'=>'https://signup.example.test',
    'public_support_email'=>match ($argv[1] ?? '') {
        'public-contact', 'public-contact-reset-down' => 'help+access@example.invalid',
        'invalid-public-contact' => 'help@example.invalid?subject=SYNTHETIC-PRIVATE',
        default => '',
    },
    'paths'=>['views'=>dirname(__DIR__,2).'/views','storage'=>$root],
    'db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]],
    'security'=>['auth_rate_limit'=>['login_attempts'=>20,'register_attempts'=>20,
        'register_admission_attempts'=>($argv[1] ?? '') === 'registration-admission' ? 2 : 12]],
    'stripe'=>['secret_key'=>'sk_live_123','webhook_secret'=>($argv[1] ?? '') === 'missing-webhook' ? '' : 'whsec_fixture_123'],
    'billing'=>['raw_hosting_pilot_sales_enabled'=>true,'raw_hosting_pilot_plan_id'=>28]], match ($argv[1] ?? '') {
        'no-runtime' => null,
        'builder-only' => new Tests\Support\BuilderOfferRuntime(),
        default => $pilotRuntime,
    }) extends App\Application {
    public function auth(): App\Services\AuthService {
        return new class($this) extends App\Services\AuthService {
            public function __construct(private readonly App\Application $fixture) { parent::__construct($fixture); }
            // SQLite replaces only MySQL's GROUP_CONCAT syntax. Password checks,
            // registration transactions, catalog queries and controllers are real.
            public function user(): ?array {
                $q=$this->fixture->db()->pdo()->prepare('SELECT id,customer_id,name,email,is_active FROM users WHERE id=? AND is_active=1');
                $q->execute([$_SESSION['auth_user_id']??0]);$user=$q->fetch();if(!$user)return null;
                $r=$this->fixture->db()->pdo()->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON r.id=ur.role_id WHERE ur.user_id=?');
                $r->execute([$user['id']]);$user['roles']=$r->fetchAll(PDO::FETCH_COLUMN);return $user;
            }
        };
    }
};
$pdo=$app->db()->pdo();$pdo->sqliteCreateFunction('NOW',static fn()=>gmdate('Y-m-d H:i:s'));
$pdo->exec("CREATE TABLE platform_integration_credentials(setting_name TEXT PRIMARY KEY,key_version TEXT,nonce_base64 TEXT,ciphertext_base64 TEXT);
CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,billing_email TEXT,status TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT,email TEXT UNIQUE,password_hash TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT,auth_generation INTEGER NOT NULL DEFAULT 0);
CREATE TABLE account_password_resets(id INTEGER PRIMARY KEY AUTOINCREMENT,token_hash TEXT UNIQUE,request_nonce TEXT,requested_email_hash TEXT,delivery_state TEXT,user_id INTEGER,expires_at INTEGER,created_at INTEGER,delivered_at INTEGER);
CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT); CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER,created_at TEXT);
CREATE TABLE audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT,description TEXT,service_type TEXT,is_active INTEGER);
CREATE TABLE plans(id INTEGER PRIMARY KEY,product_id INTEGER,name TEXT,price_monthly TEXT,billing_model TEXT,billing_unit_amount TEXT,currency TEXT,storage_gb INTEGER,email_accounts INTEGER,builder_enabled INTEGER,is_active INTEGER);
CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,plan_id INTEGER,name TEXT,status TEXT,service_type TEXT);
CREATE TABLE invoices(id INTEGER PRIMARY KEY); CREATE TABLE jobs(id INTEGER PRIMARY KEY);
INSERT INTO roles VALUES(1,'customer'),(2,'admin');
INSERT INTO customers VALUES(1,'Existing business','existing@example.invalid','active',NOW(),NOW());
INSERT INTO user_roles VALUES(1,1,NOW());
INSERT INTO products VALUES(1,'Website Hosting','Synthetic hosting','website_hosting',1),(2,'Business Email','Synthetic email','email_service',1),(3,'Domains','Synthetic domains','domain_service',1),(4,'Hidden product','Inactive','website_hosting',0);
INSERT INTO plans VALUES(22,1,'Starter','12.00',NULL,NULL,'USD',10,0,1,1),(23,1,'Your own site','20.00',NULL,NULL,'USD',25,0,1,1),(24,2,'Team email','0.00','email_per_inbox_month','4.17','USD',5,10,0,1),(25,3,'Domain','0.00','domain_annual','15.00','USD',0,0,0,1),(26,1,'Retired','9.00',NULL,NULL,'USD',1,0,0,0),(27,4,'Hidden','9.00',NULL,NULL,'USD',1,0,0,1);
INSERT INTO services VALUES(701,1,22,'Existing site','active','website_hosting');
ALTER TABLE services ADD COLUMN parent_hold_service_id INTEGER;
ALTER TABLE services ADD COLUMN billing_status TEXT;
ALTER TABLE services ADD COLUMN suspension_reason TEXT;
CREATE TABLE service_events(service_id INTEGER,event_type TEXT);
CREATE TABLE free_website_enrollments(customer_id INTEGER,plan_id INTEGER,consumed_at TEXT,service_id INTEGER,
    PRIMARY KEY(customer_id,plan_id),UNIQUE(service_id));
CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER,name TEXT,builder_enrolled INTEGER);
CREATE TABLE domains(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,domain_name TEXT,is_primary INTEGER);");
// Keep the disposable SQLite schema in step with the production plan designation.
$freePlanMigration = file_get_contents(dirname(__DIR__, 2).'/migrations/062_free_website_signup.sql');
if (!is_string($freePlanMigration)) { throw new RuntimeException('Free plan fixture migration is missing'); }
$pdo->exec($freePlanMigration);
$pdo->exec('ALTER TABLE plans ADD COLUMN raw_hosting_pilot INTEGER NOT NULL DEFAULT 0');
$pdo->exec("CREATE TABLE customer_raw_hosting_access(customer_id INTEGER PRIMARY KEY);
INSERT INTO plans(id,product_id,name,price_monthly,currency,storage_gb,email_accounts,builder_enabled,is_active,free_website_signup,raw_hosting_pilot)
VALUES(28,1,'Raw web hosting','12.50','USD',25,0,0,1,0,1)");
$q=$pdo->prepare('INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,1,?,?,?,1,NOW(),NOW())');
$q->execute(['Existing Owner','existing@example.invalid',password_hash('SYNTHETIC-FUNNEL-PASSWORD',PASSWORD_DEFAULT)]);
$app->router()->get('/',[App\Controllers\HomeController::class,'index']);
$app->router()->get('/learn', static fn (App\Http\Request $request, App\Application $app) =>
    (new App\Controllers\HomeController($app))->learning($request));
$app->router()->get('/learn/{key}', static fn (App\Http\Request $request, App\Application $app) =>
    (new App\Controllers\HomeController($app))->learning($request));
$app->router()->get('/designs/{key}/preview', static fn (App\Http\Request $request, App\Application $app) =>
    (new App\Controllers\HomeController($app))->designPreview($request));
$app->router()->get('/designs/{key}/review', static fn (App\Http\Request $request, App\Application $app) =>
    (new App\Controllers\HomeController($app))->designReview($request));
foreach(['/login'=>['showLogin','login'],'/register'=>['showRegister','register']] as $path=>[$get,$post]) {
    $app->router()->get($path,[App\Controllers\AuthController::class,$get]);$app->router()->post($path,[App\Controllers\AuthController::class,$post]);
}
$app->router()->get('/catalog',[App\Controllers\CustomerController::class,'catalog']);
if (($argv[1] ?? '') === 'inbox-correction') {
    $pdo->exec("INSERT INTO services (id,customer_id,plan_id,name,status,service_type)
        VALUES (702,1,22,'Studio','active','website_hosting'), (703,2,22,'Other workspace','active','website_hosting')");
    $app->router()->post('/orders', [App\Controllers\CustomerController::class, 'createOrder']);
}
$app->router()->get('/websites',[App\Controllers\CustomerController::class,'websites']);
$app->router()->get('/dashboard',static fn()=>new App\Http\Response('Synthetic dashboard'));
$resetMail=[];
$resetJobs=[];
$resetSender=\Tests\Support\SyntheticMail::notices('mail','no-reply@example.invalid','SiteCritter',$root.'/mail.log',
    static function(string $to,string $subject,string $body) use (&$resetMail): bool {$resetMail[]=$body;return true;});
if (($argv[2] ?? '') === 'unbound') {
    $resetSender = App\Services\TransactionalEmailService::fromConfig([
        'email_transport' => 'mail', 'mail_from_address' => 'no-reply@example.invalid',
    ], []);
}
$resetService=new App\Services\AccountPasswordRecovery($pdo,$resetSender,'https://signup.example.test',true,null,
    static function(int $id) use (&$resetJobs): int {$resetJobs[]=$id;return $id;},str_repeat('ab',32));
if (($argv[1] ?? '') === 'public-contact-reset-down') {
    $pdo->exec('ALTER TABLE account_password_resets RENAME TO synthetic_unavailable_resets');
}
$resetController=new App\Controllers\PasswordRecoveryController($app,$resetService);
foreach(['/forgot-password'=>['showRequest','request'],'/reset-password'=>['showReset','reset']] as $path=>[$get,$post]) {
    $app->router()->get($path,static fn($r)=>$resetController->{$get}($r));
    $app->router()->post($path,static fn($r)=>$resetController->{$post}($r));
}
$_SESSION=['_csrf_token'=>'synthetic-signup-csrf'];
try {
    echo json_encode(['ready'=>true],JSON_THROW_ON_ERROR)."\n";
    while(($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,16,JSON_THROW_ON_ERROR);
        if(isset($input['control'])) {
            if (($argv[1] ?? '') === 'registration-admission' && $input['control'] === 'reset-registration-session') {
                $_SESSION=['_csrf_token'=>'synthetic-signup-csrf'];
                echo json_encode(['controlled'=>true])."\n";continue;
            }
            if($input['control']==='last-reset-token') {
                foreach($resetJobs as $id)$resetService->deliver(['payload'=>['reset_id'=>$id]]);
                $resetJobs=[];
                preg_match('/token=([a-f0-9]{64})/',(string)end($resetMail),$match);
                echo json_encode(['token'=>$match[1]??null],JSON_THROW_ON_ERROR)."\n";continue;
            }
            if ($input['control'] === 'website-inventory') {
                // Leave both ordinary website plans active, including hosting-only.
                $pdo->exec('UPDATE products SET is_active=0 WHERE id IN (2,3); UPDATE plans SET builder_enabled=0 WHERE id=23');
            }
            elseif ($input['control'] === 'interrupt-catalog') {
                $pdo->exec('ALTER TABLE products RENAME COLUMN description TO unavailable_description');
            }
            elseif ($input['control'] === 'restore-catalog') {
                $pdo->exec('ALTER TABLE products RENAME COLUMN unavailable_description TO description');
            }
            elseif($input['control']==='remove-plan')$pdo->exec('UPDATE plans SET is_active=0 WHERE id=22');
            elseif($input['control']==='remove-all-plans')$pdo->exec('UPDATE plans SET is_active=0 WHERE product_id=1');
            elseif($input['control']==='approval-plan')$pdo->exec("INSERT INTO plans(id,product_id,name,price_monthly,currency,storage_gb,email_accounts,builder_enabled,is_active,free_website_signup,raw_hosting_pilot) VALUES(29,1,'Private team name','0.00','USD',10,0,1,1,1,0)");
            elseif($input['control']==='flat-mail')$pdo->exec("UPDATE plans SET price_monthly='12.00',billing_model=NULL,billing_unit_amount=NULL WHERE id=24");
            elseif($input['control']==='no-builder')$pdo->exec('UPDATE plans SET builder_enabled=0 WHERE product_id=1 AND free_website_signup=0');
            elseif($input['control']==='price')$pdo->exec("UPDATE plans SET price_monthly='19.25' WHERE id=22");
            elseif($input['control']==='long-name')$pdo->exec("UPDATE plans SET name='A very long <script>window.badPlan=true</script> website plan name that needs to wrap safely' WHERE id=22");
            elseif ($input['control'] === 'approve-raw' || $input['control'] === 'revoke-raw') {
                $customer = (int) ($app->auth()->user()['customer_id'] ?? 0);
                if ($customer < 1) throw new RuntimeException('Sign in to a fixture account first.');
                $statement = $pdo->prepare($input['control'] === 'approve-raw'
                    ? 'INSERT INTO customer_raw_hosting_access (customer_id) VALUES (?)'
                    : 'DELETE FROM customer_raw_hosting_access WHERE customer_id = ?');
                $statement->execute([$customer]);
            }
            else throw new RuntimeException('Unknown fixture control');
            echo json_encode(['controlled'=>true])."\n";continue;
        }
        $url=parse_url($input['path']);parse_str($url['query']??'',$query);$_SERVER['REQUEST_URI']=$input['path'];
        $peer = ($argv[1] ?? '') === 'registration-admission' && ($input['peer'] ?? '') === 'second'
            ? '198.51.100.75' : '192.0.2.75';
        $request=new App\Http\Request($input['method']??'GET',$url['path'],$query,$input['form']??[],'',['REMOTE_ADDR'=>$peer]);
        $response=$app->router()->dispatch($request,$app);
        $field=static fn($key)=>(new ReflectionProperty(App\Http\Response::class,$key))->getValue($response);
        $counts=[];foreach(['users','customers','services','invoices','jobs'] as $table)$counts[$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
        echo json_encode(['status'=>$field('status'),'headers'=>$field('headers'),'body'=>$field('body'),'state'=>$counts,
            'session_retains_password'=>str_contains(serialize($_SESSION),'SYNTHETIC-FUNNEL-PASSWORD')],JSON_THROW_ON_ERROR)."\n";
    }
} finally {
    $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($entries as $entry){if($entry->isDir())rmdir($entry->getPathname());else unlink($entry->getPathname());}rmdir($root);
}
