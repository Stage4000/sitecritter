<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Services\SignupTrialEnrollment;
use App\Services\SignupTrialTerms;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB configuration is required.\n"); exit(1);
}
$config = static fn (string $database, bool $enabled = true): array => [
    'billing'=>['signup_trials_enabled'=>$enabled],
    'db'=>['dsn'=>$dsn.';dbname='.$database, 'user'=>(string)getenv('MIGRATION_TEST_USER'),
        'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]],
];
// Concurrent claims run in independent PHP processes/connections, never fork a live PDO.
if (($argv[1] ?? null) === '--order') {
    $app = new Application($config($argv[2]), new Tests\Support\BuilderOfferRuntime());
    $app->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=1');
    try {
        echo json_encode(['invoice_id'=>$app->billing()->createOrderFromPlan((int)$argv[3],2,null)],JSON_THROW_ON_ERROR);
    } catch (PDOException $error) {
        echo json_encode(['mysql_error'=>$error->errorInfo[1] ?? null],JSON_THROW_ON_ERROR);
    }
    exit;
}
if (($argv[1] ?? null) === '--claim') {
    $app = new Application($config($argv[2]), new Tests\Support\BuilderOfferRuntime());
    $_SESSION = ['auth_user_id'=>(int)$argv[3]+100];
    file_put_contents($argv[6], 'ready');
    try {
        $id = (new SignupTrialEnrollment($app))->start((int)$argv[3], (int)$argv[4], (int)$argv[3]+100, '1', $argv[5]);
        echo json_encode(['service_id'=>$id], JSON_THROW_ON_ERROR);
    } catch (Throwable $error) { echo json_encode(['error'=>$error->getMessage()], JSON_THROW_ON_ERROR); }
    exit;
}

$server = new PDO($dsn, (string)getenv('MIGRATION_TEST_USER'), (string)getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_signup_trial_fixture_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$database.'`');
try {
    $app = new Application($config($database), new Tests\Support\BuilderOfferRuntime()); $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2).'/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO roles (id,name) VALUES (1,'admin'),(2,'customer');
        INSERT INTO users(id,name,email,password_hash,created_at,updated_at) VALUES(1,'Owner','owner@example.invalid','fixture',NOW(),NOW());
        INSERT INTO user_roles VALUES(1,1,NOW());
        UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Trial website','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES
            (1,1,'Standard',12.70,NOW(),NOW()),(2,1,'Other plan',25.25,NOW(),NOW()),(3,1,'No trial',20.00,NOW(),NOW());
        INSERT INTO signup_trial_offers(plan_id,trial_days,revision,enabled,updated_by,created_at,updated_at)
            VALUES(1,14,1,1,1,NOW(),NOW()),(2,7,1,1,1,NOW(),NOW())");
    for ($id = 1; $id <= 20; $id++) {
        $pdo->prepare('INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())')->execute([$id,'Fixture '.$id,'customer'.$id.'@example.invalid']);
        $pdo->prepare('INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(?,?,?,?,?,NOW(),NOW())')->execute([$id+100,$id,'Fixture '.$id,'user'.$id.'@example.invalid','fixture']);
        $pdo->prepare('INSERT INTO user_roles VALUES(?,2,NOW())')->execute([$id+100]);
    }
    $hash = static function (int $planId) use ($pdo): string {
        $query=$pdo->prepare('SELECT pl.*, pl.is_active AS plan_active, p.is_active AS product_active, p.service_type,
            p.name AS product_name, t.trial_days, t.revision FROM plans pl JOIN products p ON p.id=pl.product_id
            JOIN signup_trial_offers t ON t.plan_id=pl.id WHERE pl.id=?');
        $query->execute([$planId]);$plan=$query->fetch();
        return (string)SignupTrialTerms::fromPlan($plan,(int)$plan['trial_days'],(int)$plan['revision'])->snapshot()['terms_sha256'];
    };
    $start = static function (int $customer, int $plan, string $terms) use ($app): int {
        $_SESSION=['auth_user_id'=>$customer+100];
        return (new SignupTrialEnrollment($app))->start($customer,$plan,$customer+100,'1',$terms);
    };
    $counts = static function () use ($pdo): array {
        $out=[];foreach(['services','subscriptions','signup_trial_enrollments','service_events','audit_logs','orders','invoices','payments','jobs'] as $table) {
            $out[$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
        } return $out;
    };
    $originalHash=$hash(1); $otherHash=$hash(2); $empty=$counts();
    $_SESSION = ['auth_user_id' => 101];
    $held = new SignupTrialEnrollment(new Application($config($database)));
    test_assert_throws(fn() => $held->start(1, 1, 101, '1', $originalHash), RuntimeException::class, 'no longer available');
    test_assert_same($empty, $counts());
    test_assert_throws(static fn()=>(new SignupTrialEnrollment(new Application($config($database,false))))->start(1,1,101,'1',$originalHash),RuntimeException::class,'not available');
    $_SESSION=['auth_user_id'=>102];
    test_assert_throws(static fn()=>(new SignupTrialEnrollment($app))->start(1,1,102,'1',$originalHash),RuntimeException::class,'active direct customer');
    $pdo->exec('UPDATE users SET is_active=0 WHERE id=101');
    test_assert_throws(static fn()=>$start(1,1,$originalHash),RuntimeException::class,'active direct customer');
    $pdo->exec('UPDATE users SET is_active=1 WHERE id=101; UPDATE customers SET status="suspended" WHERE id=1');
    test_assert_throws(static fn()=>$start(1,1,$originalHash),RuntimeException::class,'active direct customer');
    $pdo->exec('UPDATE customers SET status="active" WHERE id=1; INSERT INTO user_roles VALUES(101,1,NOW())');
    test_assert_throws(static fn()=>$start(1,1,$originalHash),RuntimeException::class,'active direct customer');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=101');
    test_assert_throws(static fn()=>$start(1,1,$originalHash),RuntimeException::class,'active direct customer');
    $pdo->exec('INSERT INTO user_roles VALUES(101,2,NOW())');
    test_assert_same($empty,$counts());
    echo "Direct activation/membership/customer/tenant authority and default-disabled gate verified.\n";

    foreach (["UPDATE signup_trial_offers SET enabled=0 WHERE plan_id=1", "UPDATE plans SET is_active=0 WHERE id=1",
        "UPDATE products SET is_active=0 WHERE id=1"] as $change) {
        $pdo->beginTransaction();$pdo->exec($change);$pdo->commit();
        test_assert_throws(static fn()=>$start(1,1,$originalHash),RuntimeException::class);
        $pdo->exec('UPDATE signup_trial_offers SET enabled=1 WHERE plan_id=1; UPDATE plans SET is_active=1 WHERE id=1; UPDATE products SET is_active=1 WHERE id=1');
    }
    $pdo->exec('UPDATE plans SET price_monthly=13.00 WHERE id=1');
    test_assert_throws(static fn()=>$start(1,1,$originalHash),RuntimeException::class,'current trial');
    $pdo->exec('UPDATE plans SET price_monthly=12.70 WHERE id=1');
    $pdo->exec('UPDATE signup_trial_offers SET revision=2,trial_days=15 WHERE plan_id=1');
    test_assert_throws(static fn()=>$start(1,1,$originalHash),RuntimeException::class,'current trial');
    $pdo->exec('UPDATE signup_trial_offers SET revision=1,trial_days=14 WHERE plan_id=1');
    test_assert_throws(static fn()=>$start(1,3,$originalHash),RuntimeException::class,'no longer available');
    test_assert_same($empty,$counts());
    echo "Retired/disabled/absent offers and stale price/revision/duration denied without partial writes.\n";

    $service=$start(1,1,$originalHash);
    $record=$pdo->query('SELECT * FROM signup_trial_enrollments WHERE customer_id=1')->fetch();
    $accepted=json_decode($record['accepted_terms'],true,512,JSON_THROW_ON_ERROR);
    test_assert_same($originalHash,$accepted['terms_sha256']); test_assert_same(true,$accepted['accepted_paid_conversion']);
    test_assert_same(101,$accepted['actor_user_id']);test_assert_same('12.70',$accepted['paid_amount']);
    test_assert_same($record['trial_ends_at'],$accepted['paid_billing_starts_at']);
    test_assert_same($record['trial_ends_at'],(new DateTimeImmutable($record['trial_starts_at'],new DateTimeZone('UTC')))->modify('+14 days')->format('Y-m-d H:i:s'));
    $sub=$pdo->query('SELECT * FROM subscriptions WHERE service_id='.$service)->fetch();
    test_assert_same('trialing',$sub['status']);test_assert_same('12.70',$sub['current_amount']);
    test_assert_same($record['trial_ends_at'],$sub['next_invoice_at']);test_assert_same(null,$sub['activated_at']);
    $state=$pdo->query('SELECT status,billing_status FROM services WHERE id='.$service)->fetch();
    test_assert_same(['status'=>'trial_pending','billing_status'=>'trialing'],$state);
    foreach (["trial_days=91", "paid_amount=0", "currency='EUR'", "accepted_terms='invalid'",
        "trial_ends_at=trial_starts_at", "status='paid'"] as $invalid) {
        test_assert_throws(static fn()=>$pdo->exec('UPDATE signup_trial_enrollments SET '.$invalid.' WHERE customer_id=1'),PDOException::class);
        test_assert_same($record,$pdo->query('SELECT * FROM signup_trial_enrollments WHERE customer_id=1')->fetch());
    }
    $once=$counts();
    // Holding new setup must not strand a customer retrying accepted terms.
    test_assert_same($service, $held->start(1, 1, 101, '1', $originalHash));
    test_assert_throws(fn() => $held->start(1, 2, 101, '1', $otherHash), RuntimeException::class, 'already used');
    test_assert_same($once, $counts());
    foreach(['orders','invoices','payments','jobs'] as $table) { test_assert_same(0,$once[$table]); }
    test_assert_same($service,$start(1,1,$originalHash));test_assert_same($once,$counts());
    $pdo->exec('UPDATE plans SET price_monthly=30.00,name="Changed" WHERE id=1; UPDATE signup_trial_offers SET enabled=0,revision=3,trial_days=2 WHERE plan_id=1');
    test_assert_same($service,$start(1,1,$originalHash));
    test_assert_same($record,$pdo->query('SELECT * FROM signup_trial_enrollments WHERE customer_id=1')->fetch());
    test_assert_same($sub,$pdo->query('SELECT * FROM subscriptions WHERE service_id='.$service)->fetch());
    test_assert_throws(static fn()=>$start(1,2,$otherHash),RuntimeException::class,'already used');
    test_assert_same($once,$counts());
    $pdo->exec('UPDATE plans SET price_monthly=12.70,name="Standard" WHERE id=1; UPDATE signup_trial_offers SET enabled=1,revision=1,trial_days=14 WHERE plan_id=1');
    echo "Immutable accepted price/time/subscription snapshot and repeated request idempotence verified.\n";

    // Audit is part of the same transaction; no partial service, trial, event or subscription survives.
    $pdo->exec("CREATE TRIGGER fixture_refuse_trial_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture audit refusal'");
    test_assert_throws(static fn()=>$start(2,1,$originalHash),PDOException::class,'Fixture audit refusal');
    $pdo->exec('DROP TRIGGER fixture_refuse_trial_audit'); test_assert_same($once,$counts());
    $pdo->exec('RENAME TABLE audit_logs TO fixture_saved_audit_logs');
    test_assert_throws(static fn()=>$start(2,1,$originalHash),RuntimeException::class,'transactional');
    $pdo->exec('RENAME TABLE fixture_saved_audit_logs TO audit_logs');test_assert_same($once,$counts());
    $pdo->beginTransaction();$_SESSION=['auth_user_id'=>102];
    test_assert_throws(static fn()=>(new SignupTrialEnrollment($app))->start(2,1,102,'1',$originalHash),RuntimeException::class,'available transaction');
    test_assert_true($pdo->inTransaction());$pdo->rollBack();
    $pdo->exec('DELETE FROM services WHERE id='.$service);
    test_assert_same(null,$pdo->query('SELECT service_id FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    test_assert_throws(static fn()=>$start(1,1,$originalHash),RuntimeException::class,'already used');
    // A pre-existing paid/pending service prevents a fresh trial; it is never converted or repriced.
    $pdo->exec("INSERT INTO services(customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES(3,1,'Existing','website_hosting','awaiting_payment','unpaid',NOW(),NOW())");
    test_assert_throws(static fn()=>$start(3,1,$originalHash),RuntimeException::class,'before your first service');
    echo "Atomic audit/storage failure, nested transaction ownership and consumed/missing-service denial verified.\n";

    foreach ([4=>[[1,$originalHash],[1,$originalHash]],5=>[[1,$originalHash],[2,$otherHash]]] as $customer=>$claims) {
        $tmp=sys_get_temp_dir().'/sc-trial-claims-'.bin2hex(random_bytes(8));mkdir($tmp,0700);
        $children=[];$pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT id FROM customers WHERE id=? FOR UPDATE');$lock->execute([$customer]);
        try {
            foreach ($claims as $index=>[$plan,$terms]) {
                $pipes=[];$ready=$tmp.'/'.$index;
                $process=proc_open([PHP_BINARY,__FILE__,'--claim',$database,(string)$customer,(string)$plan,$terms,$ready],
                    [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
                test_assert_true(is_resource($process));fclose($pipes[0]);$children[]=[$process,$pipes,$ready];
            }
            $deadline=microtime(true)+10;
            while ((!is_file($children[0][2]) || !is_file($children[1][2])) && microtime(true)<$deadline) { usleep(10000); }
            test_assert_true(is_file($children[0][2]) && is_file($children[1][2]),'Concurrent claims failed to start.');
            $pdo->commit();$results=[];
            foreach ($children as [$process,$pipes,$ready]) {
                $output=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
                fclose($pipes[1]);fclose($pipes[2]);test_assert_same(0,proc_close($process),$err);
                $results[]=json_decode($output,true,512,JSON_THROW_ON_ERROR);unlink($ready);
            }
            $ids=array_column($results,'service_id');
            test_assert_same($customer===4?2:1,count($ids));test_assert_same(1,count(array_unique($ids)));
            if ($customer===5) { test_assert_true(str_contains(implode(' ',array_column($results,'error')),'already used')); }
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM services WHERE customer_id='.$customer)->fetchColumn());
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM signup_trial_enrollments WHERE customer_id='.$customer)->fetchColumn());
        } finally {
            if($pdo->inTransaction()){$pdo->rollBack();}
            foreach($children as [$process,$pipes,$ready]){if(is_resource($process)){proc_terminate($process);proc_close($process);}if(is_file($ready)){unlink($ready);}}
            rmdir($tmp);
        }
    }
    echo "Two real connection races verified: same terms return one service; different offers claim one customer trial.\n";

    $paidWorker = static function (int $customer) use ($database): array {
        $pipes=[];
        $process=proc_open([PHP_BINARY,__FILE__,'--order',$database,(string)$customer],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        test_assert_true(is_resource($process));fclose($pipes[0]);
        stream_set_timeout($pipes[1],10);
        $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);test_assert_same(0,proc_close($process),$error);
        return json_decode($output,true,512,JSON_THROW_ON_ERROR);
    };
    // The paid order's customer foreign key takes a shared InnoDB record lock.
    // It cannot insert the order while trial eligibility holds an exclusive lock,
    // even when the paid order selected a different plan.
    $pdo->beginTransaction();$pdo->query('SELECT id FROM customers WHERE id=6 FOR UPDATE');
    $before=$counts();
    test_assert_same(['mysql_error'=>1205],$paidWorker(6));
    test_assert_same($before,$counts());
    $unrelated=$paidWorker(8);test_assert_true(isset($unrelated['invoice_id']));
    $pdo->commit();
    // Trial wins first: a later ordinary paid order remains allowed.
    test_assert_true($start(6,1,$originalHash)>0);
    test_assert_true(isset($paidWorker(6)['invoice_id']));
    test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM services WHERE customer_id=6')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM signup_trial_enrollments WHERE customer_id=6')->fetchColumn());
    // Paid order wins first: its committed service removes first-service eligibility.
    test_assert_true(isset($paidWorker(7)['invoice_id']));
    test_assert_throws(static fn()=>$start(7,1,$originalHash),RuntimeException::class,'before your first service');
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM signup_trial_enrollments WHERE customer_id=7')->fetchColumn());
    echo "Existing paid-order foreign-key lock blocks behind trial eligibility across plans; unrelated customers proceed and both admission orderings are safe.\n";
} finally {
    if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollBack();}
    $server->exec('DROP DATABASE `'.$database.'`');
}
