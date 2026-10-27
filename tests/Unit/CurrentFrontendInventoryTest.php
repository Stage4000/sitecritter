<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/native/current-fpm.php';
require_once dirname(__DIR__,2).'/native/current-frontend-inventory.php';

require_once dirname(__DIR__).'/Support/FrontendPrimaryFixture.php';
$fixture=frontend_primary_fixture(...);

return [
    'Frontend inventory rechecks mutable transaction state after fetching rows' => static function() use($fixture): void {
        $pdo=$fixture();
        $pdo->afterInventory=static function() use($pdo): void { $pdo->beginTransaction(); };
        try {
            test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'start'),RuntimeException::class,'frontend_inventory_limit');
        } finally {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
        }
    },
    'Frontend inventory brackets global rows with existing exact-pair authority on the same synthetic PDO' => static function() use($fixture): void {
        $pdo=$fixture();$reader=new SiteCritter\Native\CurrentFrontendInventory($pdo);
        $pdo->exec("INSERT INTO domains VALUES(2,'a.other.invalid',3,4,'pending_dns',0)");
        $value=$reader->read(10,20,'start');
        test_assert_same((new SiteCritter\Native\CurrentFpmAuthority($pdo))->current(10,20,'start'),$value['authority']);
        test_assert_same(['a.other.invalid','site.customer.invalid'],array_column($value['inventory'],'domain_name'));
        test_assert_same(3,$value['inventory'][0]['service_id']);test_assert_same(0,$value['inventory'][0]['is_primary']);
        test_assert_same(false,$pdo->inTransaction());
    },
    'Frontend inventory rejects changed epochs including foreign-domain ABA on its own PDO' => static function() use($fixture): void {
        $pdo=$fixture();$pdo->exec("INSERT INTO domains VALUES(2,'a.other.invalid',3,4,'dns_ready',1)");
        $pdo->afterInventory=static function() use($pdo): void {
            $pdo->exec("UPDATE domains SET domain_name='b.other.invalid' WHERE id=2; UPDATE domains SET domain_name='a.other.invalid' WHERE id=2");
        };
        test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'start'),RuntimeException::class,'epoch_changed');
    },
    'Frontend inventory refuses ambient snapshots wrong identities stale attempts and completed authority' => static function() use($fixture): void {
        $pdo=$fixture();$reader=new SiteCritter\Native\CurrentFrontendInventory($pdo);
        foreach ([[true,20,'start'],['10',20,'start'],[10,20.0,'start'],[0,20,'start'],[10,21,'start'],[10,20,'refresh'],[10,20,'admit']] as [$job,$attempt,$op]) {
            test_assert_throws(static fn()=>$reader->read($job,$attempt,$op),RuntimeException::class);
        }
        $pdo->beginTransaction();test_assert_throws(static fn()=>$reader->read(10,20,'start'),RuntimeException::class);$pdo->rollBack();
        $pdo->exec("UPDATE jobs SET status='completed'; UPDATE job_attempts SET status='completed'; UPDATE services SET status='active'");
        test_assert_throws(static fn()=>$reader->read(10,20,'start'),RuntimeException::class);
    },
    'Frontend readonly refresh accepts only the exact completed held provision and never start authority' => static function() use($fixture): void {
        $pdo=$fixture();$reader=new SiteCritter\Native\CurrentFrontendInventory($pdo);
        test_assert_throws(static fn()=>$reader->read(10,20,'refresh'),RuntimeException::class);
        $pdo->exec("UPDATE services SET status='runtime_ready'; UPDATE jobs SET status='completed'; UPDATE job_attempts SET status='completed'");
        test_assert_same('completed',$reader->read(10,20,'refresh')['authority']['status']);
        test_assert_throws(static fn()=>$reader->read(10,20,'start'),RuntimeException::class);
        test_assert_throws(static fn()=>$reader->read(10,21,'refresh'),RuntimeException::class);
    },
    'Frontend inventory stop preserves empty current host set without claiming historical ownership' => static function() use($fixture): void {
        $pdo=$fixture();$pdo->exec("UPDATE jobs SET type='service.suspend'; UPDATE services SET status='suspending',billing_status='overdue'; UPDATE customers SET status='suspended'; DELETE FROM domains");
        $value=(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'stop');
        test_assert_same([],$value['inventory']);test_assert_same(hash('sha256','[]'),$value['authority']['hosts_sha256']);
    },
    'Frontend inventory refuses duplicate noncanonical foreign rows and bounded overflow' => static function() use($fixture): void {
        foreach (["INSERT INTO domains VALUES(2,'SITE.other.invalid',3,4,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'site.customer.invalid',3,4,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'site.other.invalid',0,4,'dns_ready',1)",
            "INSERT INTO domains VALUES(2,'site.other.invalid',3,4,'dns_ready',2)",
            "INSERT INTO domains VALUES(2,'site.other.invalid',3,4,'".str_repeat('x',65)."',1)"] as $sql) {
            $pdo=$fixture();$pdo->exec($sql);test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'start'),RuntimeException::class);
        }
        $pdo=$fixture();$q=$pdo->prepare("INSERT INTO domains VALUES(:id,:name,3,4,'dns_ready',0)");
        for ($i=2;$i<=10001;$i++) { $q->execute(['id'=>$i,'name'=>'h'.$i.'.other.invalid']); }
        test_assert_throws(static fn()=>(new SiteCritter\Native\CurrentFrontendInventory($pdo))->read(10,20,'start'),RuntimeException::class,'limit');
    },
];
