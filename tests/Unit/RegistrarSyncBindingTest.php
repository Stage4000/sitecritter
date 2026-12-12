<?php
declare(strict_types=1);

use App\Application;
use App\Services\DomainService;
use App\Services\NotificationService;
use App\Services\RegistrarService;

function registrar_sync_fixture(): Application
{
    $app=new class (['db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]) extends Application {
        public function notifications(): NotificationService
        {
            return new class($this->db()->pdo()) extends NotificationService {
                public function __construct(private readonly PDO $connection) {}
                public function notifyService(int $serviceId,string $type,string $title,string $message,array $context=[],string $channel='email'):int
                {
                    $this->connection->prepare('INSERT INTO fixture_notices(service_id,event_type) VALUES(?,?)')->execute([$serviceId,$type]);
                    return 1;
                }
            };
        }
    };
    $pdo=$app->db()->pdo();
    $pdo->sqliteCreateFunction('NOW', static fn ():string=>'2026-12-10 12:00:00');
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER);
        CREATE TABLE domains(id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER, domain_name TEXT,
        registrar_provider TEXT, registrar_domain_id TEXT, registrar_status TEXT, registrar_auto_renew INTEGER,
        registered_at TEXT, expires_at TEXT, registrar_last_synced_at TEXT, registrar_last_error TEXT, updated_at TEXT);
        CREATE TABLE domain_registrar_events(id INTEGER PRIMARY KEY,domain_id INTEGER,operation TEXT,status TEXT,provider TEXT,provider_reference TEXT,payload_json TEXT,error_message TEXT,created_at TEXT);
        CREATE TABLE fixture_notices(service_id INTEGER,event_type TEXT);
        INSERT INTO services VALUES(10,1),(11,2);
        INSERT INTO domains VALUES (21,10,1,'first.example.invalid','simulated','one','active',0,
        '2024-01-01','2099-01-01',NULL,NULL,'2026-12-10 10:00:00');");
    return $app;
}

function registrar_sync_worker(Application $app,Closure $handler):DomainService
{
    return new DomainService($app,new class($handler) extends RegistrarService {
        public function __construct(private readonly Closure $handler) { parent::__construct('simulated','',''); }
        public function sync(string $domainName,?string $currentExpiresAt=null):array
        {
            return ($this->handler)($domainName,$currentExpiresAt);
        }
    });
}

function registrar_sync_job():array { return ['payload'=>['service_id'=>10,'domain_id'=>21]]; }

return [
    'In-flight registrar answers cannot overwrite a reattached domain or notify another owner' => static function():void {
        $app=registrar_sync_fixture();$pdo=$app->db()->pdo();
        $worker=registrar_sync_worker($app,static function(string $name) use($pdo):array {
            test_assert_same('first.example.invalid',$name);
            test_assert_same(false,$pdo->inTransaction());
            $pdo->exec("UPDATE domains SET service_id=11,customer_id=2,domain_name='second.example.invalid',registrar_domain_id='two'");
            return ['status'=>'expired','expires_at'=>'2020-01-01','provider'=>'simulated','auto_renew'=>true];
        });
        $worker->handleDomainSync(registrar_sync_job());
        test_assert_same('2099-01-01',$pdo->query('SELECT expires_at FROM domains')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM domain_registrar_events')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM fixture_notices')->fetchColumn());
    },
    'A provider failure cannot erase new registrar state after an overlapping renewal' => static function():void {
        $app=registrar_sync_fixture();$pdo=$app->db()->pdo();
        $worker=registrar_sync_worker($app,static function() use($pdo):never {
            $pdo->exec("UPDATE domains SET expires_at='2100-01-01',registrar_last_error='Prior exact state'");
            throw new RuntimeException('Old provider observation unavailable');
        });
        $worker->handleDomainSync(registrar_sync_job());
        test_assert_same('Prior exact state',$pdo->query('SELECT registrar_last_error FROM domains')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM domain_registrar_events')->fetchColumn());
    },
    'An older refresh cannot undo a successful same-second refresh with unchanged fields' => static function():void {
        $app=registrar_sync_fixture();$pdo=$app->db()->pdo();
        $current=['status'=>'active','expires_at'=>'2099-01-01','provider'=>'simulated','auto_renew'=>false];
        $later=registrar_sync_worker($app,static fn():array=>$current);
        $later->handleDomainSync(registrar_sync_job());
        $before=$pdo->query('SELECT * FROM domains')->fetch(PDO::FETCH_ASSOC);
        $old=registrar_sync_worker($app,static function() use($pdo,$later,$before):array {
            $later->handleDomainSync(registrar_sync_job());
            test_assert_same($before,$pdo->query('SELECT * FROM domains')->fetch(PDO::FETCH_ASSOC));
            return ['status'=>'expired','expires_at'=>'2020-01-01','provider'=>'simulated','auto_renew'=>false];
        });
        $old->handleDomainSync(registrar_sync_job());
        test_assert_same($before,$pdo->query('SELECT * FROM domains')->fetch(PDO::FETCH_ASSOC));
        test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM domain_registrar_events')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM fixture_notices')->fetchColumn());
    },
    'Expiry notification is atomic with the exact result and is sent only on entry into expired' => static function():void {
        $app=registrar_sync_fixture();$pdo=$app->db()->pdo();
        $worker=registrar_sync_worker($app,static fn():array=>['status'=>'expired','expires_at'=>'2020-01-01','provider'=>'simulated','auto_renew'=>false]);
        $pdo->exec("CREATE TRIGGER deny_notice BEFORE INSERT ON fixture_notices BEGIN SELECT RAISE(ABORT,'Storage fixture failed'); END");
        test_assert_throws(fn()=>$worker->handleDomainSync(registrar_sync_job()),PDOException::class);
        test_assert_same('active',$pdo->query('SELECT registrar_status FROM domains')->fetchColumn());
        test_assert_same(null,$pdo->query('SELECT registrar_last_error FROM domains')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM domain_registrar_events')->fetchColumn());
        $pdo->exec('DROP TRIGGER deny_notice');
        $worker->handleDomainSync(registrar_sync_job());
        $worker->handleDomainSync(registrar_sync_job());
        test_assert_same('expired',$pdo->query('SELECT registrar_status FROM domains')->fetchColumn());
        test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM fixture_notices')->fetchColumn());
        test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM domain_registrar_events')->fetchColumn());
    },
];
