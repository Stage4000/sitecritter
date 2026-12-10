<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
    || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;charset=utf8mb4\z~D',$dsn) !== 1) {
    throw new RuntimeException('Use an explicitly disposable local MariaDB socket.');
}
$root = (string)getenv('MIGRATION_TEST_USER');
$rootPassword = (string)getenv('MIGRATION_TEST_PASSWORD');
$nonce = bin2hex(random_bytes(8));
$database = 'sitecritter_held_plan_' . $nonce;
$user = 'held_reader_' . $nonce;
$password = bin2hex(random_bytes(24));
$account = "'" . $user . "'@'localhost'";
$opts = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$server = new PDO($dsn,$root,$rootPassword,$opts);
$server->exec("CREATE DATABASE `$database`");
try {
    $server->exec("CREATE USER $account IDENTIFIED BY " . $server->quote($password));
    $scoped = str_replace(';charset=utf8mb4',";dbname=$database;charset=utf8mb4",$dsn);
    $pdo = new PDO($scoped,$root,$rootPassword,$opts);
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql') ?: [] as $file) {
        $sql=file_get_contents($file);
        test_assert_true(is_string($sql));
        $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES (1,'Fixture','owner@one.example',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES (1,'Fixture','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,currency,created_at,updated_at) VALUES (1,1,'Fixture',9,'USD',NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,parent_service_id,created_at,updated_at)
        VALUES (11,1,1,'First site','website_hosting','active','current',NULL,NOW(),NOW()),
               (12,1,1,'First email','email_service','active','current',11,NOW(),NOW());
        INSERT INTO domains(id,customer_id,service_id,domain_name,status,created_at,updated_at)
        VALUES (101,1,11,'one.example','active',NOW(),NOW());
        INSERT INTO mailboxes(id,service_id,domain_id,local_part,email_address,password_hash,status,service_hold,mailbox_path,provisioned_at,created_at,updated_at)
        VALUES (301,12,101,'sales','sales@one.example','fixture-secret','suspended',1,'/never-mounted',NOW(),NOW(),NOW());");
    $pdo->exec("GRANT SELECT(id,customer_id,parent_service_id,service_type) ON `$database`.services TO $account");
    $pdo->exec("GRANT SELECT(id,service_id,customer_id,domain_name) ON `$database`.domains TO $account");
    $pdo->exec("GRANT SELECT(id,service_id,domain_id,email_address,local_part,status,service_hold,provisioned_at)
        ON `$database`.mailboxes TO $account");
    $reader = new PDO($scoped,$user,$password,$opts);
    test_assert_throws(fn()=>$reader->query('SELECT password_hash,mailbox_path FROM mailboxes'),PDOException::class);
    test_assert_throws(fn()=>$reader->exec("UPDATE mailboxes SET service_hold=0 WHERE id=301"),PDOException::class);

    $cli = static function (int $requestedService) use ($scoped,$user,$password): array {
        $cmd = proc_open([PHP_BINARY,dirname(__DIR__,2).'/bin/mailbox-hold-session-plan.php','1',(string)$requestedService,'301'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,[
                'SITECRITTER_PRIVATE_MAIL_HOLD_PREVIEW'=>'1','SITECRITTER_PRIVATE_MAIL_HOLD_SERVICE'=>'12',
                'SITECRITTER_PILOT_MAIL_DSN'=>$scoped,'SITECRITTER_PILOT_MAIL_DB_USER'=>$user,'SITECRITTER_PILOT_MAIL_DB_PASSWORD'=>$password,
            ]);
        test_assert_true(is_resource($cmd));
        fwrite($pipes[0],"sales@one.example\n"); fclose($pipes[0]);
        $out=(string)stream_get_contents($pipes[1]); $err=(string)stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($cmd),$out,$err];
    };
    [$code,$out,$err]=$cli(12);
    test_assert_same(0,$code,$err);
    test_assert_same(['previewOnly'=>true,'currentHeldIdentity'=>['customerId'=>1,'serviceId'=>12,'mailboxId'=>301,'recipient'=>'sales@one.example']],
        json_decode($out,true,512,JSON_THROW_ON_ERROR));
    test_assert_same('', $err);
    [$code,$out]=$cli(13);
    test_assert_same(78,$code);
    test_assert_same('',$out);
    $pdo->exec("UPDATE mailboxes SET status='active',service_hold=0 WHERE id=301");
    [$code,$out,$err]=$cli(12);
    test_assert_same(0,$code,$err);
    test_assert_same(['previewOnly'=>true,'currentHeldIdentity'=>null],json_decode($out,true,512,JSON_THROW_ON_ERROR));
    echo "PASS Hold preview verifies current owned mailbox identity using password-blind MariaDB grants.\n";
} finally {
    $server->exec("DROP USER IF EXISTS $account");
    $server->exec("DROP DATABASE `$database`");
}
