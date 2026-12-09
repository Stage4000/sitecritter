<?php

declare(strict_types=1);

use App\Application;
use App\Services\StoreWritePermissionChanged;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER'); $password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_stock_history_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`'); $passed = 0;
try {
    $app = new Application(['db'=>['dsn'=>$dsn . ';dbname=' . $database,'user'=>$user,'pass'=>$password,
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]]);
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__,2) . '/migrations/*.sql') ?: [] as $migration) { $sql=file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql); }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic customer','fixture@example.invalid',NOW(),NOW()),(2,'Other customer','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES(1,1,'Synthetic owner','owner@example.invalid','unused',NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Second site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'First','/synthetic-unused','draft','{}',1,NOW(),NOW()),(21,11,'Second','/synthetic-unused-second','draft','{}',1,NOW(),NOW())");
    $store=$app->storeProducts();
    $product=$store->saveDraft(1,10,null,0,['name'=>'Synthetic product','sku'=>'ITEM','description'=>'','price'=>'2.00','available'=>'1'],1);
    $variant=$store->saveVariant(1,10,$product,null,0,['name'=>'Blue','sku'=>'ITEM-BLUE','stock_quantity'=>'7','available'=>'1'],1);
    $store->saveVariant(1,10,$product,$variant,1,['name'=>'Blue','sku'=>'ITEM-BLUE','stock_quantity'=>'0','available'=>'1'],1);
    $store->saveVariant(1,10,$product,$variant,2,['name'=>'Renamed','sku'=>'ITEM-BLUE','stock_quantity'=>'0','available'=>'1'],1);
    $snapshot=static fn():array=>[$pdo->query('SELECT * FROM website_store_variants')->fetchAll(),$pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll()];
    $before=$snapshot();$history=$store->stockHistoryWorkspace(1,10,$product,$variant,1);
    test_assert_same(3,count($history['history']));
    test_assert_same(['Option saved without changing stock','Stock changed','Initial stock recorded'],array_column($history['history'],'title'));
    test_assert_same('-7',$history['history'][1]['change']);test_assert_same($before,$snapshot());
    echo "[PASS] MariaDB projects existing atomic save records without modifying stock or audit rows\n";++$passed;

    $insert=$pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,context_json,created_at) VALUES(1,?,?,?,?,NOW())');
    $context=['website_id'=>20,'product_id'=>$product,'revision'=>4,'stock_quantity'=>5,'previous_stock_quantity'=>0];
    foreach([array_replace($context,['website_id'=>21]),array_replace($context,['product_id'=>999]),[], '{malformed'] as $entry) {
        $insert->execute(['store.variant_draft_saved','website_store_variant',$variant,is_string($entry)?$entry:json_encode($entry,JSON_THROW_ON_ERROR)]);
    }
    $insert->execute(['unrelated','website_store_variant',$variant,json_encode($context,JSON_THROW_ON_ERROR)]);
    $insert->execute(['store.variant_draft_saved','unrelated',$variant,json_encode($context,JSON_THROW_ON_ERROR)]);
    $insert->execute(['store.variant_draft_saved','website_store_variant',999,json_encode($context,JSON_THROW_ON_ERROR)]);
    test_assert_same(3,count($store->stockHistoryWorkspace(1,10,$product,$variant,1)['history']));
    echo "[PASS] MariaDB JSON scope excludes foreign and malformed context before paging\n";++$passed;

    $pdo->beginTransaction();
    for($n=4;$n<=33;$n++)$insert->execute(['store.variant_draft_saved','website_store_variant',$variant,json_encode(array_replace($context,['revision'=>$n]),JSON_THROW_ON_ERROR)]);
    $pdo->commit();
    $first=$store->stockHistoryWorkspace(1,10,$product,$variant,1);
    $older=$store->stockHistoryWorkspace(1,10,$product,$variant,1,$first['historyNextBefore']);
    test_assert_same(25,count($first['history']));test_assert_same(8,count($older['history']));test_assert_same(null,$older['historyNextBefore']);
    test_assert_same([],array_intersect(array_column($first['history'],'id'),array_column($older['history'],'id')));
    $insert->execute(['store.variant_draft_saved','website_store_variant',$variant,json_encode(array_replace($context,['revision'=>34]),JSON_THROW_ON_ERROR)]);
    test_assert_same($older['history'],$store->stockHistoryWorkspace(1,10,$product,$variant,1,$first['historyNextBefore'])['history']);
    test_assert_true(is_int($first['historyThrough']) && $first['historyThrough'] > 0);
    $pinned=$store->stockHistoryWorkspace(1,10,$product,$variant,1,null,$first['historyThrough']);
    test_assert_same($first['history'],$pinned['history']);
    $latest=$store->stockHistoryWorkspace(1,10,$product,$variant,1);
    test_assert_same('34',$latest['history'][0]['revision']);
    test_assert_same('33',$pinned['history'][0]['revision']);
    echo "[PASS] MariaDB bounded history cursors remain stable after later records\n";++$passed;

    foreach(['UPDATE users SET is_active=0 WHERE id=1','DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,2,NOW())'] as $change) {
        $pdo->beginTransaction();$pdo->exec($change);
        try{test_assert_throws(fn()=>$store->stockHistoryWorkspace(1,10,$product,$variant,1),StoreWritePermissionChanged::class);}finally{$pdo->rollBack();}
    }
    test_assert_throws(fn()=>$store->stockHistoryWorkspace(1,11,$product,$variant,1),DomainException::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
    test_assert_throws(fn()=>$store->stockHistoryWorkspace(1,10,$product,$variant,1),DomainException::class);
    echo "[PASS] MariaDB current actor site and enrollment fences also protect reads\n";++$passed;

    $index=$pdo->query("SHOW INDEX FROM audit_logs WHERE Key_name='idx_audit_store_variant_history'")->fetchAll();
    test_assert_same(['entity_type','entity_id','action','id'],array_column($index,'Column_name'));
    echo "[PASS] MariaDB migration creates the bounded entity history lookup index\n";++$passed;
    echo 'Cases: '.$passed."\n";
} finally {
    unset($store,$app,$pdo,$insert);
    $server->exec('DROP DATABASE `'.$database.'`');
}
