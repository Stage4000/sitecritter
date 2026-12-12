<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Unit/RegistrarSyncBindingTest.php';

use App\Application;

$dsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
    || !str_starts_with($dsn,'mysql:') || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    throw new RuntimeException('Explicit disposable MariaDB fixture configuration is required.');
}
$user=(string)getenv('MIGRATION_TEST_USER');$pass=(string)getenv('MIGRATION_TEST_PASSWORD');
$opts=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$server=new PDO($dsn,$user,$pass,$opts);
$name='sitecritter_registrar_sync_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$name.'`');
try {
    $configuration=['url'=>'https://fixture.invalid','notifications'=>['email_transport'=>'log'],
        'db'=>['dsn'=>$dsn.';dbname='.$name,'user'=>$user,'pass'=>$pass,'options'=>$opts]];
    $app=new Application($configuration); $pdo=$app->db()->pdo();
    $other=(new Application($configuration))->db()->pdo();
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $migration) {
        $contents=file_get_contents($migration);
        test_assert_true(is_string($contents));
        $pdo->exec($contents);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at)
        VALUES(1,'Synthetic old','one@example.invalid',NOW(),NOW()),(2,'Synthetic new','two@example.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES(1,1,'Fixture',9,'USD',NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES(10,1,1,'Old','website_hosting','active','current',NOW(),NOW()),
              (11,2,1,'New','website_hosting','active','current',NOW(),NOW());
        INSERT INTO domains(id,service_id,customer_id,domain_name,status,registrar_provider,registrar_domain_id,
            registrar_status,expires_at,created_at,updated_at) VALUES(21,10,1,'first.example.invalid','active','simulated','one',
            'active','2099-01-01',NOW(),NOW());");
    $result=['status'=>'expired','expires_at'=>'2020-01-01','provider'=>'simulated','auto_renew'=>false];
    $notify=static fn():int=>(int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE event_type='domain.expired'")->fetchColumn();
    $events=static fn():int=>(int)$pdo->query('SELECT COUNT(*) FROM domain_registrar_events WHERE domain_id=21')->fetchColumn();
    $row=static fn():array=>$pdo->query('SELECT * FROM domains WHERE id=21')->fetch(PDO::FETCH_ASSOC);
    $reassigned=registrar_sync_worker($app,static function(string $domain) use($pdo,$other,$result):array {
        test_assert_same('first.example.invalid',$domain);
        test_assert_same(false,$pdo->inTransaction());
        $other->exec("UPDATE domains SET service_id=11,customer_id=2,domain_name='next.example.invalid',registrar_domain_id='two' WHERE id=21");
        return $result;
    });
    $reassigned->handleDomainSync(registrar_sync_job());
    test_assert_same('2099-01-01 00:00:00',$row()['expires_at']);
    test_assert_same(0,$notify()); test_assert_same(0,$events());

    $pdo->exec("UPDATE domains SET service_id=10,customer_id=1,domain_name='first.example.invalid',registrar_domain_id='one' WHERE id=21");
    $renewal=registrar_sync_worker($app,static function() use($other):never {
        $other->exec("UPDATE domains SET expires_at='2100-01-01',registrar_last_error=NULL WHERE id=21");
        throw new RuntimeException('Fixture provider response is unavailable.');
    });
    $renewal->handleDomainSync(registrar_sync_job());
    test_assert_same('2100-01-01 00:00:00',$row()['expires_at']);
    test_assert_same(null,$row()['registrar_last_error']);
    test_assert_same(0,$notify()); test_assert_same(0,$events());

    $worker=registrar_sync_worker($app,static fn():array=>$result);
    $pdo->exec("CREATE TRIGGER fail_expiry_notice BEFORE INSERT ON notifications
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic notice write failure'");
    test_assert_throws(fn()=>$worker->handleDomainSync(registrar_sync_job()),PDOException::class);
    test_assert_same('active',$row()['registrar_status']);
    test_assert_same(null,$row()['registrar_last_error']);
    test_assert_same(0,$notify()); test_assert_same(0,$events());
    $pdo->exec('DROP TRIGGER fail_expiry_notice');
    $worker->handleDomainSync(registrar_sync_job());
    $worker->handleDomainSync(registrar_sync_job());
    test_assert_same('expired',$row()['registrar_status']);
    test_assert_same(1,$notify()); test_assert_same(2,$events());
    test_assert_same(1,(int)$pdo->query("SELECT customer_id FROM notifications WHERE event_type='domain.expired'")->fetchColumn());

    $unavailable=registrar_sync_worker($app,static fn():never=>throw new RuntimeException('Private payload FIXTURE only'));
    test_assert_throws(fn()=>$unavailable->handleDomainSync(registrar_sync_job()),RuntimeException::class,'Registrar status could not be verified.');
    test_assert_same('expired',$row()['registrar_status']);
    test_assert_same('Registrar status could not be verified.',$row()['registrar_last_error']);
    test_assert_same(1,$notify()); test_assert_same(3,$events());
    // Freeze the database clock and use a second connection. The later
    // refresh changes only its atomic registrar event, not the saved row.
    $pdo->exec('SET timestamp=1797000000');
    $otherApp=new Application($configuration);
    $otherApp->db()->pdo()->exec('SET timestamp=1797000000');
    $pdo->exec("UPDATE domains SET registrar_status='active',expires_at='2100-01-01',
        registrar_auto_renew=0,registrar_last_error=NULL WHERE id=21");
    $current=['status'=>'active','expires_at'=>'2100-01-01 00:00:00','provider'=>'simulated','auto_renew'=>false];
    $fresh=registrar_sync_worker($otherApp,static fn():array=>$current);
    $fresh->handleDomainSync(registrar_sync_job());
    $beforeSameSecond=$row();
    $old=registrar_sync_worker($app,static function() use($fresh,$row,$beforeSameSecond,$result):array {
        $fresh->handleDomainSync(registrar_sync_job());
        test_assert_same($beforeSameSecond,$row());
        return $result;
    });
    $old->handleDomainSync(registrar_sync_job());
    test_assert_same($beforeSameSecond,$row());
    test_assert_same(1,$notify()); test_assert_same(5,$events());
    echo "PASS: owner and provider state are rechecked, stale results discarded, exact expiry recorded and notified once.\n";
} finally {
    $server->exec('DROP DATABASE `'.$name.'`');
}
