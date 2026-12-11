<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Services\SavedMailboxStorage;

$dsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn)
    || preg_match('~\Amysql:(?:unix_socket=/[a-zA-Z0-9_./-]+|host=127[.]0[.]0[.]1;port=[1-9][0-9]{0,4});charset=utf8mb4\z~D',$dsn)!==1) {
    throw new RuntimeException('An explicitly disposable MariaDB fixture is required.');
}
$user=(string)getenv('MIGRATION_TEST_USER');
$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$opts=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$server=new PDO($dsn,$user,$password,$opts);
$database='sc_mail_storage_'.bin2hex(random_bytes(7));
$sampleUser='sc_mail_usage_'.bin2hex(random_bytes(6));
// The client DSN stays local, but a container's MariaDB observes its
// bridge peer, not necessarily loopback. Use the server's exact peer;
// do not give the temporary account a wildcard host.
$peer=$server->query('SELECT USER()')->fetchColumn();
if (!is_string($peer) || preg_match('/@([a-zA-Z0-9_.:-]{1,255})\z/D',$peer,$match)!==1) {
    throw new RuntimeException('The disposable fixture connection peer is unavailable.');
}
$login=$server->quote($sampleUser).'@'.$server->quote($match[1]);
$fixturePassword=bin2hex(random_bytes(16));
$server->exec("CREATE DATABASE `$database`");
try {
    $scoped=$dsn.';dbname='.$database;
    $admin=new PDO($scoped,$user,$password,$opts);
    $other=new PDO($scoped,$user,$password,$opts);
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $file) {
        $sql=file_get_contents($file);
        test_assert_true(is_string($sql));
        $admin->exec($sql);
    }
    $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
    $clock=$now->modify('-2 hours')->format('Y-m-d H:i:s');
    $admin->exec("INSERT INTO customers(id,name,billing_email,status,created_at,updated_at)
        VALUES(1,'Fixture owner','owner@one.example','active',NOW(),NOW()),(2,'Other owner','owner@two.example','active',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture','email_service',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES(1,1,'Fixture',9,'USD',NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,created_at,updated_at)
        VALUES(11,1,1,'First website','website_hosting','active','current',NULL,NOW(),NOW()),
              (12,1,1,'First inbox plan','email_service','active','current',11,NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at)
        VALUES(101,1,11,'one.example','active',NOW(),NOW());");
    $admin->prepare("INSERT INTO mailboxes(id,service_id,domain_id,local_part,email_address,password_hash,status,service_hold,
        mailbox_path,provisioned_at,quota_mb,created_at,updated_at)
        VALUES(301,12,101,'sales','sales@one.example','unused-fixture-hash','active',0,'/synthetic-unmounted-path',?,1,NOW(),NOW())")
        ->execute([$clock]);
    $server->exec("CREATE USER $login IDENTIFIED BY ".$server->quote($fixturePassword));
    $server->exec("GRANT SELECT(id,status) ON `$database`.customers TO $login");
    $server->exec("GRANT SELECT(id,customer_id,parent_service_id,service_type,status,parent_hold_service_id,suspension_reason)
        ON `$database`.services TO $login");
    $server->exec("GRANT SELECT(id,service_id,customer_id,domain_name,status) ON `$database`.domains TO $login");
    $server->exec("GRANT SELECT(id,service_id,domain_id,email_address,mailbox_path,status,service_hold,provisioned_at,quota_mb)
        ON `$database`.mailboxes TO $login");
    $server->exec("GRANT SELECT, INSERT, UPDATE ON `$database`.mailbox_storage_observations TO $login");
    $connection=new PDO($scoped,$sampleUser,$fixturePassword,$opts);
    test_assert_throws(fn()=>$connection->query('SELECT password_hash FROM mailboxes'),PDOException::class);
    test_assert_throws(fn()=>$connection->exec("UPDATE mailboxes SET service_hold=0 WHERE id=301"),PDOException::class);

    $samples=new SavedMailboxStorage($connection);
    $binding=$samples->binding(1,12,301);
    test_assert_true(is_array($binding));
    test_assert_true(!str_contains(json_encode($binding,JSON_THROW_ON_ERROR),'/synthetic-unmounted-path'));
    $scheduled=$binding+['usage_kib'=>980,'limit_kib'=>1024,'observed_at'=>$now->modify('-20 minutes')->format('Y-m-d\TH:i:s\Z')];
    test_assert_same('saved',$samples->record(1,12,$scheduled,$now));
    $before=$admin->query('SELECT * FROM mailbox_storage_observations')->fetchAll(PDO::FETCH_ASSOC);
    $reading=$samples->read(1,12,$now);
    test_assert_same('near',$reading[301]['capacityWarning']);
    test_assert_same([],$samples->read(2,12,$now));
    test_assert_same(null,$samples->binding(2,12,301));
    foreach ([
        ["UPDATE services SET suspension_reason='private website hold' WHERE id=11","UPDATE services SET suspension_reason=NULL WHERE id=11"],
        ["UPDATE services SET suspension_reason='private email hold' WHERE id=12","UPDATE services SET suspension_reason=NULL WHERE id=12"],
        ["UPDATE customers SET status='inactive' WHERE id=1","UPDATE customers SET status='active' WHERE id=1"],
    ] as [$hold,$release]) {
        // A legitimate collection had already reserved this identity before
        // the staff change. Neither a new reservation nor an old write is eligible now.
        $other->exec($hold);
        test_assert_same(null,$samples->binding(1,12,301));
        test_assert_same([],$samples->read(1,12,$now));
        $later=array_replace($scheduled,['usage_kib'=>1001,'observed_at'=>$now->modify('-10 minutes')->format('Y-m-d\TH:i:s\Z')]);
        test_assert_same('unchanged',$samples->record(1,12,$later,$now));
        test_assert_same($before,$admin->query('SELECT * FROM mailbox_storage_observations')->fetchAll(PDO::FETCH_ASSOC));
        $other->exec($release);
        test_assert_same($binding,$samples->binding(1,12,301));
        test_assert_same($reading,$samples->read(1,12,$now));
    }
    $fresh=array_replace($scheduled,['usage_kib'=>1025,'observed_at'=>$now->modify('-5 minutes')->format('Y-m-d\TH:i:s\Z')]);
    test_assert_same('saved',$samples->record(1,12,$fresh,$now));
    test_assert_same('reached',$samples->read(1,12,$now)[301]['capacityWarning']);
    test_assert_same('unchanged',$samples->record(1,12,$fresh,$now));

    // The real operator importer intentionally accepts only a Unix socket.
    if (str_starts_with($dsn,'mysql:unix_socket=')) {
        $cli=static function () use ($dsn,$database,$sampleUser,$fixturePassword): array {
            $socketDsn=str_replace(';charset=utf8mb4',";dbname=$database;charset=utf8mb4",$dsn);
            $cmd=proc_open([PHP_BINARY,dirname(__DIR__,2).'/bin/mailbox-storage-sample.php','--binding','301'],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,[
                    'SITECRITTER_PRIVATE_MAIL_STORAGE_IMPORT'=>'1','MAIL_STORAGE_PILOT_CUSTOMER'=>'1','MAIL_STORAGE_PILOT_SERVICE'=>'12',
                    'SITECRITTER_PILOT_MAIL_STORAGE_DSN'=>$socketDsn,'SITECRITTER_PILOT_MAIL_STORAGE_DB_USER'=>$sampleUser,
                    'SITECRITTER_PILOT_MAIL_STORAGE_DB_PASSWORD'=>$fixturePassword,
                ]);
            test_assert_true(is_resource($cmd));
            fclose($pipes[0]);
            $out=(string)stream_get_contents($pipes[1]);$error=(string)stream_get_contents($pipes[2]);
            fclose($pipes[1]);fclose($pipes[2]);
            return [proc_close($cmd),$out,$error];
        };
        [$status,$out,$error]=$cli();
        test_assert_same(0,$status,$error);
        test_assert_same($binding,json_decode($out,true,8,JSON_THROW_ON_ERROR));
        $other->exec("UPDATE services SET suspension_reason='private website hold' WHERE id=11");
        [$status,$out,$error]=$cli();
        test_assert_same(65,$status);
        test_assert_same('',$out);
        test_assert_true(!str_contains($error,'private website hold') && !str_contains($error,'synthetic-unmounted-path'));
    }
    echo "PASS: saved storage uses the exact active owner and both active delivery scopes; denied samples leave history unchanged.\n";
} finally {
    $server->exec("DROP USER IF EXISTS $login");
    $server->exec("DROP DATABASE `$database`");
}
