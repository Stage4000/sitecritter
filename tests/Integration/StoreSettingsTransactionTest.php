<?php

declare(strict_types=1);

use App\Application;
use App\Services\StoreProductConflict;
use App\Services\StoreWritePermissionChanged;

require dirname(__DIR__) . '/bootstrap.php';

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER'); $password = (string) getenv('MIGRATION_TEST_PASSWORD');
$server = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_store_settings_test_' . bin2hex(random_bytes(8));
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
    $store=$app->storeProducts(); $second=new Application($app->config()); $other=$second->storeProducts();
    $rows=static fn():array=>$pdo->query('SELECT * FROM website_store_settings ORDER BY website_id')->fetchAll();
    $audits=static fn():int=>(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='store.stock_threshold_saved'")->fetchColumn();
    test_assert_same(0,$store->saveStockThreshold(1,10,0,'0',1,20)); test_assert_same([],$rows()); test_assert_same(0,$audits());
    test_assert_same(1,$store->saveStockThreshold(1,10,0,'0005',1,20)); $before=$rows();
    test_assert_same(1,$other->saveStockThreshold(1,10,0,'5',1,20)); test_assert_same($before,$rows()); test_assert_same(1,$audits());
    test_assert_throws(fn()=>$other->saveStockThreshold(1,10,0,'5',1),StoreProductConflict::class);
    test_assert_throws(fn()=>$other->saveStockThreshold(1,10,2,'5',1,20),StoreProductConflict::class);
    test_assert_throws(fn()=>$other->saveStockThreshold(1,10,0,'9',1,20),StoreProductConflict::class);
    echo "[PASS] MariaDB scoped repeats preserve revision and audit; stale different and future revisions conflict\n"; ++$passed;

    $pdo->exec("CREATE TRIGGER deny_store_settings_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic store settings failure'");
    try {
        test_assert_throws(fn()=>$other->saveStockThreshold(1,11,0,'9',1,21),PDOException::class);
        test_assert_throws(fn()=>$other->saveStockThreshold(1,10,1,'9',1,20),PDOException::class);
    } finally { $pdo->exec('DROP TRIGGER deny_store_settings_audit'); }
    test_assert_same($before,$rows()); test_assert_same(1,$audits());
    echo "[PASS] MariaDB audit failure rolls back first insert and later threshold update\n"; ++$passed;

    $second->db()->pdo()->exec('SET SESSION innodb_lock_wait_timeout=1');
    foreach (['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE',
        'SELECT id FROM websites WHERE id=20 FOR UPDATE','SELECT website_id FROM website_store_settings WHERE website_id=20 FOR UPDATE'] as $lock) {
        $pdo->beginTransaction();
        try { $pdo->query($lock)->fetchAll(); test_assert_throws(fn()=>$other->saveStockThreshold(1,10,1,'9',1,20),PDOException::class); }
        finally { $pdo->rollBack(); }
        test_assert_same($before,$rows()); test_assert_same(1,$audits());
    }
    echo "[PASS] MariaDB actor role website and settings contention refuse writes on a second connection\n"; ++$passed;

    $pdo->beginTransaction();
    try { $pdo->exec('UPDATE users SET is_active=0 WHERE id=1'); test_assert_throws(fn()=>$other->saveStockThreshold(1,10,1,'9',1,20),PDOException::class); }
    finally { $pdo->rollBack(); }
    foreach (['UPDATE users SET is_active=0 WHERE id=1','DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,2,NOW())','UPDATE users SET customer_id=2 WHERE id=1'] as $change) {
        $pdo->exec($change); test_assert_throws(fn()=>$other->saveStockThreshold(1,10,1,'9',1,20),StoreWritePermissionChanged::class);
        $pdo->exec('UPDATE users SET is_active=1,customer_id=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW())');
    }
    test_assert_same($before,$rows()); test_assert_same(1,$audits());
    echo "[PASS] MariaDB pending and committed actor authority changes cannot write settings\n"; ++$passed;

    $pdo->beginTransaction();
    try { $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10'); test_assert_throws(fn()=>$other->saveStockThreshold(1,10,1,'9',1,20),PDOException::class); }
    finally { $pdo->rollBack(); }
    $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10'); test_assert_throws(fn()=>$other->saveStockThreshold(1,10,1,'9',1,20),DomainException::class);
    $pdo->exec('UPDATE services SET customer_id=1 WHERE id=10');
    test_assert_throws(fn()=>$other->saveStockThreshold(1,10,1,'9',1,21),StoreWritePermissionChanged::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20'); test_assert_throws(fn()=>$other->saveStockThreshold(1,10,1,'9',1,20),DomainException::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');
    test_assert_same($before,$rows()); test_assert_same(1,$audits());
    echo "[PASS] MariaDB ownership transfer expected-site mismatch and revoked enrollment preserve the threshold\n"; ++$passed;

    $called=false;
    test_assert_throws(function()use($other,$second,&$called):void { $other->saveStockThreshold(1,10,1,'9',1,20,function()use($second,&$called):void {
        $called=true; test_assert_true($second->db()->pdo()->inTransaction()); throw new StoreWritePermissionChanged('Synthetic session changed.');
    }); },StoreWritePermissionChanged::class);
    test_assert_true($called); test_assert_same($before,$rows()); test_assert_same(1,$audits());
    test_assert_same(2,$store->saveStockThreshold(1,10,1,'9',1,20)); test_assert_same(2,$audits());
    echo "[PASS] MariaDB session recheck executes within the transaction; a deliberate save advances once\n"; ++$passed;

    $pdo->exec('UPDATE website_store_settings SET revision=9007199254740993 WHERE website_id=20');
    test_assert_same(9007199254740994,$store->saveStockThreshold(1,10,9007199254740993,'7',1,20));
    test_assert_same(9007199254740994,$other->saveStockThreshold(1,10,0,'7',1,20));
    test_assert_same('9007199254740994',(string)$pdo->query('SELECT revision FROM website_store_settings WHERE website_id=20')->fetchColumn());
    echo "[PASS] MariaDB scoped receipts preserve full 64-bit revision precision\n"; ++$passed;

    foreach (['website_store_products','website_store_variants','website_store_checkout_drafts','jobs'] as $table) { test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn()); }
    test_assert_same('draft',$pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
    echo "[PASS] MariaDB threshold saves do not create stock checkout jobs or publication\n"; ++$passed;
    $fields=['name'=>'Synthetic mug','sku'=>'MUG','description'=>'Original details','price'=>'12.00','available'=>'1'];
    $product=$store->saveDraft(1,10,null,0,$fields,1);
    $variant=$store->saveVariant(1,10,$product,null,0,['name'=>'Blue','sku'=>'MUG-BLUE','stock_quantity'=>'7','available'=>'1'],1);
    $app->storeCheckoutDrafts()->save(1,10,1,$product,$variant,1,1,'2',str_repeat('d',64));
    $quotes=$pdo->query('SELECT * FROM website_store_checkout_drafts')->fetchAll();
    $variants=$pdo->query('SELECT * FROM website_store_variants')->fetchAll();
    $receipt=$store->saveDraftWithReceipt(1,10,$product,1,['name'=>' Canonical mug ','sku'=>' calm-mug ','description'=>" First paragraph.\n\nSecond paragraph. ",'price'=>'14.5','available'=>'0','image_asset_id'=>'','image_alt_text'=>'Unused caption'],1,20);
    test_assert_same('2',$receipt['revision']);test_assert_same('1',$receipt['previous_revision']);
    test_assert_same(['name'=>'Canonical mug','sku'=>'CALM-MUG','description'=>"First paragraph.\n\nSecond paragraph.",'price'=>'14.50','available'=>'0','image_asset_id'=>'','image_alt_text'=>''],$receipt['values']);
    test_assert_same($quotes,$pdo->query('SELECT * FROM website_store_checkout_drafts')->fetchAll());
    test_assert_same($variants,$pdo->query('SELECT * FROM website_store_variants')->fetchAll());
    test_assert_same($product,$other->saveDraft(1,10,$product,2,$fields+['image_asset_id'=>''],1));
    test_assert_same('2',$receipt['revision']);test_assert_same('Canonical mug',$receipt['values']['name']);
    test_assert_throws(fn()=>$store->saveDraftWithReceipt(1,10,$product,2,$fields,1,20),StoreProductConflict::class);
    echo "[PASS] MariaDB product receipt is canonical and immutable after a peer save while existing quote and stock snapshots stay unchanged\n";++$passed;

    $productRows=$pdo->query('SELECT * FROM website_store_products')->fetchAll();
    $productAudits=(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='store.product_draft_saved'")->fetchColumn();
    $pdo->exec("CREATE TRIGGER deny_product_receipt_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic product receipt failure'");
    try{test_assert_throws(fn()=>$other->saveDraftWithReceipt(1,10,$product,3,$fields,1,20),PDOException::class);}
    finally{$pdo->exec('DROP TRIGGER deny_product_receipt_audit');}
    test_assert_same($productRows,$pdo->query('SELECT * FROM website_store_products')->fetchAll());
    test_assert_same($productAudits,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='store.product_draft_saved'")->fetchColumn());
    echo "[PASS] MariaDB failed product receipt audit rolls back the row and revision without changing saved quotes or stock\n";++$passed;

    foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT id FROM websites WHERE id=20 FOR UPDATE',
        'SELECT id FROM website_store_products WHERE id='.$product.' FOR UPDATE'] as $lock){
        $pdo->beginTransaction();
        try{$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>$other->saveDraftWithReceipt(1,10,$product,3,$fields,1,20),PDOException::class);}
        finally{$pdo->rollBack();}
    }
    test_assert_same($productRows,$pdo->query('SELECT * FROM website_store_products')->fetchAll());
    echo "[PASS] MariaDB product receipt refuses actor site and product contention on a second connection\n";++$passed;

    test_assert_throws(fn()=>$other->saveDraftWithReceipt(1,10,$product,3,$fields,1,21),StoreWritePermissionChanged::class);
    $checked=false;
    test_assert_throws(function()use($other,$second,$product,$fields,&$checked):void{
        $other->saveDraftWithReceipt(1,10,$product,3,$fields,1,20,function()use($second,&$checked):void{
            $checked=true;test_assert_true($second->db()->pdo()->inTransaction());throw new StoreWritePermissionChanged('Synthetic session changed.');
        });
    },StoreWritePermissionChanged::class);
    test_assert_true($checked);test_assert_same($productRows,$pdo->query('SELECT * FROM website_store_products')->fetchAll());
    test_assert_same($quotes,$pdo->query('SELECT * FROM website_store_checkout_drafts')->fetchAll());
    test_assert_same($variants,$pdo->query('SELECT * FROM website_store_variants')->fetchAll());
    echo "[PASS] MariaDB product receipt checks the expected website and current session under the write transaction\n";++$passed;
    echo 'Passed: '.$passed."; Failed: 0\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `' . $database . '`');
}
