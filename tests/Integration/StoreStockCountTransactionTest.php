<?php
declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Services\StoreProductConflict;
use App\Services\StoreStockCounts;
use App\Services\StoreWritePermissionChanged;

require dirname(__DIR__) . '/bootstrap.php';

// This script never discovers application credentials or starts a server. The
// caller must separately establish ownership of an existing disposable fixture.
$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === ''
    || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB server fixture configuration is required.\n"); exit(1);
}
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>3];

final class StockCountNativePdo extends PDO
{
    public ?string $commitFault = null;
    public bool $beginFault = false;
    public function beginTransaction(): bool { return $this->beginFault ? false : parent::beginTransaction(); }
    public function commit(): bool
    {
        $fault = $this->commitFault; $this->commitFault = null;
        if ($fault === 'before') { return false; }
        $result = parent::commit();
        if ($fault === 'after') { throw new RuntimeException('Synthetic unconfirmed stock-count commit.'); }
        return $result;
    }
}

function stock_count_native_app(PDO $pdo): Application
{
    return new class($pdo) extends Application {
        private readonly Database $connection;
        public function __construct(PDO $pdo)
        {
            parent::__construct([]);
            $this->connection = new class($pdo) extends Database {
                public function __construct(private readonly PDO $connection) { parent::__construct([]); }
                public function pdo(): PDO { return $this->connection; }
            };
        }
        public function db(): Database { return $this->connection; }
    };
}

if (($argv[1] ?? '') === 'worker') {
    $input = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($input) || !is_string($input['database'] ?? null)
        || preg_match('/\Asitecritter_stock_count_test_[a-f0-9]{16}\z/D', $input['database']) !== 1) { exit(2); }
    $pdo = new PDO($dsn . ';dbname=' . $input['database'], $user, $password, $options);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=3');
    $service = new StoreStockCounts(stock_count_native_app($pdo));
    echo "ready\n"; flush();
    if (trim((string) fgets(STDIN)) !== 'go') { exit(2); }
    try {
        $result = $service->apply(1,10,100,1,$input['form']);
        echo json_encode(['state'=>'saved','result'=>$result], JSON_THROW_ON_ERROR), "\n";
    } catch (StoreProductConflict) { echo "{\"state\":\"conflict\"}\n"; }
    catch (Throwable $error) { echo json_encode(['state'=>'error','class'=>$error::class], JSON_THROW_ON_ERROR), "\n"; }
    exit;
}

$server = new PDO($dsn,$user,$password,$options);
$database = 'sitecritter_stock_count_test_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$passed = 0;
try {
    $pdo = new StockCountNativePdo($dsn . ';dbname=' . $database,$user,$password,$options);
    foreach (glob(dirname(__DIR__,2) . '/migrations/*.sql') ?: [] as $file) {
        $sql = file_get_contents($file); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
        (1,'Synthetic count owner','owner@example.invalid',NOW(),NOW()),(2,'Other owner','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES
        (1,1,'Synthetic count owner','count@example.invalid','unused',NOW(),NOW()),(2,1,'Second owner','second@example.invalid','unused',NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (10,1,1,'Count site','website_hosting','active','paid',NOW(),NOW()),(11,1,1,'Other site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES
        (20,10,'Count site','/synthetic-count-unused','draft','{}',1,NOW(),NOW()),(21,11,'Other site','/synthetic-count-other-unused','draft','{}',1,NOW(),NOW());
        INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at) VALUES
        (100,20,1,'Count mug','COUNT-MUG','Private product copy',12.34,1,NOW(),NOW()),(101,21,1,'Other mug','OTHER-MUG','Other site copy',9.00,1,NOW(),NOW());
        INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES
        (200,20,100,1,'Blue','COUNT-BLUE',7,1,NOW(),NOW()),(201,20,100,1,'Green','COUNT-GREEN',3,0,NOW(),NOW()),
        (202,20,100,1,'Red','COUNT-RED',5,1,NOW(),NOW()),(203,21,101,1,'Foreign','OTHER-BLUE',9,1,NOW(),NOW())");
    $app = stock_count_native_app($pdo); $service = new StoreStockCounts($app);
    $peerPdo = new PDO($dsn . ';dbname=' . $database,$user,$password,$options);
    $peerPdo->exec('SET SESSION innodb_lock_wait_timeout=1');
    $peer = new StoreStockCounts(stock_count_native_app($peerPdo));
    $state = static function () use ($pdo): array {
        $state=[];
        foreach (['website_store_products','website_store_variants','website_store_stock_count_operations','audit_logs',
            'website_store_checkout_drafts','website_store_estimates','store_catalog_publications','store_catalog_publication_media','websites','jobs'] as $table) {
            $state[$table]=$pdo->query('SELECT * FROM ' . $table . ' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
        }
        return $state;
    };
    $input = static function (array $counts,string $key) use ($pdo): array {
        $rows=[];
        foreach ($counts as $id=>$count) {
            $query=$pdo->prepare('SELECT revision,stock_quantity FROM website_store_variants WHERE id=?');$query->execute([$id]);$row=$query->fetch(PDO::FETCH_ASSOC);
            $rows[$id]=['revision'=>(string)$row['revision'],'recorded'=>(string)$row['stock_quantity'],'count'=>$count];
        }
        return ['website_id'=>'20','product_revision'=>(string)$pdo->query('SELECT revision FROM website_store_products WHERE id=100')->fetchColumn(),
            'rows'=>$rows,'note'=>'Synthetic private count note','operation_key'=>hash('sha256',$key)];
    };
    $reviewed = static function (array $form) use ($service): array {
        $review=$service->review(1,10,100,1,$form);return $form+['fingerprint'=>$review['fingerprint'],'confirm'=>'1'];
    };
    $pair = static function (array $left,array $right) use ($database): array {
        $workers=[]; $results=[];
        try {
            foreach ([$left,$right] as $form) {
                $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'worker'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
                test_assert_true(is_resource($process));$workers[]=[$process,$pipes];
                stream_set_timeout($pipes[1],12);stream_set_timeout($pipes[2],12);
                fwrite($pipes[0],json_encode(['database'=>$database,'form'=>$form],JSON_THROW_ON_ERROR)."\n");fflush($pipes[0]);
                test_assert_same("ready\n",fgets($pipes[1]));
            }
            foreach ($workers as [$process,$pipes]) {fwrite($pipes[0],"go\n");fflush($pipes[0]);}
            foreach ($workers as [$process,$pipes]) {$line=fgets($pipes[1]);test_assert_true(is_string($line));$results[]=json_decode($line,true,32,JSON_THROW_ON_ERROR);}
            return $results;
        } finally {
            foreach ($workers as [$process,$pipes]) {
                foreach ([0,1] as $i) {fclose($pipes[$i]);}
                $errors=stream_get_contents($pipes[2]);fclose($pipes[2]);
                $deadline=microtime(true)+3;
                do {$status=proc_get_status($process);if(!$status['running']) {break;}usleep(10000);} while(microtime(true)<$deadline);
                if($status['running']) {proc_terminate($process);}
                $exit=proc_close($process);
                test_assert_true($exit===0 || ($exit===-1 && $status['exitcode']===0), 'Native worker failed: ' . $errors);
                test_assert_same('', $errors);
            }
        }
    };
    $pass = static function (string $message) use (&$passed): void {echo '[PASS] MariaDB ' . $message . "\n";++$passed;};

    $before=$state();$form=$reviewed($input([200=>'0',201=>''],'zero-and-blank'));test_assert_same($before,$state());
    $result=$service->apply(1,10,100,1,$form);test_assert_same(false,$result['replayed']);
    test_assert_same(['0','3','5'],array_map('strval',$pdo->query('SELECT stock_quantity FROM website_store_variants WHERE product_id=100 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
    test_assert_same(1,count($result['receipt']['rows']));test_assert_same('-7',$result['receipt']['rows'][0]['delta']);
    test_assert_same($before['website_store_products'],$state()['website_store_products']);
    test_assert_same('12.34',$pdo->query('SELECT price_usd FROM website_store_products WHERE id=100')->fetchColumn());
    $pass('review is read-only; zero updates one option while blank and product metadata stay unchanged');

    $before=$state();$replay=$peer->apply(1,10,100,1,$form);test_assert_same(true,$replay['replayed']);
    test_assert_same($result['receipt'],$replay['receipt']);test_assert_same($before,$state());
    test_assert_same($result['receipt'],$service->receipt(1,10,100,1,$form['operation_key'])['receipt']);
    $altered=$form;$altered['note']='Altered payload';
    test_assert_throws(fn()=>$peer->apply(1,10,100,1,$altered),StoreProductConflict::class);
    test_assert_throws(fn()=>$peer->apply(1,10,100,2,$form),StoreProductConflict::class);test_assert_same($before,$state());
    $pass('same-key replay and receipt are immutable; altered payload and actor are refused');

    $form=$reviewed($input([200=>'2',201=>'4'],'stale-batch'));
    $pdo->exec('UPDATE website_store_variants SET revision=revision+1,stock_quantity=8 WHERE id=201');$before=$state();
    test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),StoreProductConflict::class);test_assert_same($before,$state());
    $pass('one stale option refuses the complete batch without partial stock audits or receipt');

    $left=$reviewed($input([200=>'3',201=>'4'],'race-left'));$right=$reviewed($input([200=>'4',201=>'6'],'race-right'));
    $results=$pair($left,$right);$states=array_column($results,'state');sort($states);test_assert_same(['conflict','saved'],$states);
    $pass('two actual PHP processes with distinct keys serialize one reviewed source version');
    $same=$reviewed($input([200=>'9',201=>'2'],'race-same'));$results=$pair($same,$same);
    test_assert_same(['saved','saved'],array_column($results,'state'));test_assert_same($results[0]['result']['receipt'],$results[1]['result']['receipt']);
    $flags=array_column(array_column($results,'result'),'replayed');sort($flags);test_assert_same([false,true],$flags);
    $pass('same-key process race saves one batch and returns the same durable receipt twice');

    $form=$reviewed($input([200=>'11',201=>'6'],'audit-fault'));$before=$state();
    $pdo->exec("CREATE TRIGGER deny_count_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic count audit fault'");
    try {test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),PDOException::class);} finally {$pdo->exec('DROP TRIGGER deny_count_audit');}
    test_assert_same($before,$state());
    $pdo->exec("CREATE TRIGGER deny_count_receipt BEFORE INSERT ON website_store_stock_count_operations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic count receipt fault'");
    try {test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),PDOException::class);} finally {$pdo->exec('DROP TRIGGER deny_count_receipt');}
    test_assert_same($before,$state());$pass('audit and receipt insertion faults roll back all stock revisions and history together');

    $form=$reviewed($input([200=>'12'],'commit-unknown'));$before=$state();
    $pdo->beginFault=true;try {test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),RuntimeException::class);} finally {$pdo->beginFault=false;}
    test_assert_same($before,$state());
    $pdo->commitFault='before';test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),RuntimeException::class);test_assert_same($before,$state());
    $pdo->commitFault='after';test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),RuntimeException::class);
    $committed=$state();test_assert_true($before!==$committed);
    test_assert_same(true,$peer->apply(1,10,100,1,$form)['replayed']);test_assert_same($committed,$state());
    $pass('begin and precommit failure preserve state; uncertain committed outcome recovers without duplicate changes');

    $form=$reviewed($input([200=>'13'],'authority-locks'));$before=$state();
    foreach (['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE',
        'SELECT id FROM services WHERE id=10 FOR UPDATE','SELECT id FROM plans WHERE id=1 FOR UPDATE',
        'SELECT id FROM websites WHERE id=20 FOR UPDATE','SELECT id FROM website_store_products WHERE id=100 FOR UPDATE',
        'SELECT id FROM website_store_variants WHERE id=200 FOR UPDATE'] as $lock) {
        $pdo->beginTransaction();try {$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>$peer->apply(1,10,100,1,$form),PDOException::class);}
        finally {$pdo->rollBack();}test_assert_same($before,$state());
    }
    $pass('actor membership service plan website product and selected-option locks prevent partial competing writes');

    foreach ([['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET is_active=1 WHERE id=1',StoreWritePermissionChanged::class],
        ['DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW())',StoreWritePermissionChanged::class],
        ['UPDATE services SET customer_id=2 WHERE id=10','UPDATE services SET customer_id=1 WHERE id=10',DomainException::class],
        ['UPDATE websites SET builder_enrolled=0 WHERE id=20','UPDATE websites SET builder_enrolled=1 WHERE id=20',DomainException::class]] as [$change,$restore,$error]) {
        $pdo->exec($change);
        try {test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),$error);} finally {$pdo->exec($restore);}
        test_assert_same($before,$state());
    }
    test_assert_throws(fn()=>$service->apply(1,10,100,1,$form,static function():void {throw new StoreWritePermissionChanged('Synthetic late session revocation.');}),StoreWritePermissionChanged::class);
    test_assert_same($before,$state());$pass('fresh authority and locked session callback refuse revoked reviewed operations');

    // This ledger has only one short ASCII composite key; unlike broad LIKE
    // clones, it fits MyISAM's 1000-byte index cap on both pinned server versions.
    $pdo->exec('ALTER TABLE website_store_stock_count_operations DROP FOREIGN KEY fk_stock_count_website');
    $pdo->exec('ALTER TABLE website_store_stock_count_operations ENGINE=MyISAM');
    try {test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),RuntimeException::class);}
    finally {$pdo->exec('ALTER TABLE website_store_stock_count_operations ENGINE=InnoDB');$pdo->exec('ALTER TABLE website_store_stock_count_operations ADD CONSTRAINT fk_stock_count_website FOREIGN KEY(website_id) REFERENCES websites(id) ON DELETE CASCADE');}
    test_assert_same($before,$state());
    $pdo->beginTransaction();try {test_assert_throws(fn()=>$service->apply(1,10,100,1,$form),RuntimeException::class);test_assert_true($pdo->inTransaction());}finally {$pdo->rollBack();}
    test_assert_same($before,$state());$pass('nontransactional receipt storage and caller-owned transactions fail closed');

    $last=$service->apply(1,10,100,1,$form);$historical=$last['receipt'];
    $app->storeProducts()->saveVariant(1,10,100,200,(int)$pdo->query('SELECT revision FROM website_store_variants WHERE id=200')->fetchColumn(),
        ['name'=>'Blue','sku'=>'COUNT-BLUE','stock_quantity'=>'15','available'=>'1'],1);
    $before=$state();test_assert_same($historical,$service->apply(1,10,100,1,$form)['receipt']);test_assert_same($before,$state());
    foreach (['website_store_checkout_drafts','website_store_estimates','store_catalog_publications','store_catalog_publication_media','jobs'] as $table) {
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
    }
    test_assert_same('draft',$pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
    test_assert_same('12.34',$pdo->query('SELECT price_usd FROM website_store_products WHERE id=100')->fetchColumn());
    test_assert_same('9',(string)$pdo->query('SELECT stock_quantity FROM website_store_variants WHERE id=203')->fetchColumn());
    $pass('historical replay never reverts later stock or changes prices checkout publication jobs or another site');

    $unicode=$input([200=>'15'],'unicode-saved-receipt');$unicode['note']=str_repeat('📝',500);
    $form=$reviewed($unicode);$before=$state();$saved=$service->apply(1,10,100,1,$form);
    test_assert_same(str_repeat('📝',500),$saved['receipt']['note']);
    test_assert_same($before['website_store_variants'],$state()['website_store_variants']);
    test_assert_same($before['audit_logs'],$state()['audit_logs']);
    $key=$pdo->prepare('SELECT id FROM website_store_stock_count_operations WHERE operation_key_hash=?');
    $key->execute([hash('sha256',$form['operation_key'])]);$receiptId=(int)$key->fetchColumn();test_assert_true($receiptId>0);
    test_assert_same($saved['receipt'],$peer->savedReceipt(1,10,100,1,$receiptId)['receipt']);
    test_assert_throws(fn()=>$peer->savedReceipt(1,11,100,1,$receiptId),DomainException::class);
    $history=$service->workspace(1,10,100,1)['savedCounts'];
    test_assert_true(count($history)<=25);test_assert_same($receiptId,$history[0]['id']);
    test_assert_same(str_repeat('📝',500),$history[0]['note']);
    $unicode['note']=str_repeat('📝',501);
    test_assert_throws(fn()=>StoreStockCounts::intent($unicode),App\Services\StoreStockCountValidation::class);
    $pass('500-character Unicode notes and scoped saved-receipt discovery retain exact historical data');

    $pdo->exec("INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at)
        VALUES(102,20,1,'Captured filter item','CAPTURED-FILTER','Synthetic retained count',5.00,1,NOW(),NOW());
        INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES
        (300,20,102,1,'Captured first','CAPTURED-FIRST',0,1,NOW(),NOW()),
        (301,20,102,1,'Captured second','CAPTURED-SECOND',0,1,NOW(),NOW()),
        (302,20,102,1,'Newly matching','CAPTURED-NEW',4,1,NOW(),NOW())");
    $ids=static function(array $rows):array {$ids=array_map('intval',array_column($rows,'id'));sort($ids);return $ids;};
    test_assert_same([300,301],$ids($service->workspace(1,10,102,1,stock:'out')['variants']));
    $entry=['website_id'=>'20','product_revision'=>'1','operation_key'=>hash('sha256','retained-out-filter'),
        'note'=>'Keep this captured request','rows'=>[
            300=>['revision'=>'1','recorded'=>'0','count'=>'4'],
            301=>['revision'=>'1','recorded'=>'0','count'=>'8'],
        ]];
    $service->review(1,10,102,1,$entry);
    $pdo->exec('UPDATE website_store_variants SET stock_quantity=5,revision=2 WHERE id=300;
        UPDATE website_store_variants SET stock_quantity=0,revision=2 WHERE id=302');
    $before=$state();
    test_assert_same([301,302],$ids($peer->workspace(1,10,102,1,stock:'out')['variants']));
    $retained=$peer->capturedWorkspace(1,10,102,1,$entry);
    test_assert_same(false,$retained['capturedRowsUnavailable']);
    test_assert_same([300,301],$ids($retained['variants']));
    $current=array_column($retained['variants'],null,'id');
    test_assert_same('5',(string)$current[300]['stock_quantity']);
    test_assert_same('2',(string)$current[300]['revision']);
    test_assert_same('0',$entry['rows'][300]['recorded']);
    test_assert_same('1',$entry['rows'][300]['revision']);
    test_assert_same(['4','8'],array_column($entry['rows'],'count'));
    $blank=$entry;$blank['rows'][301]['count']='';
    test_assert_same([300,301],$ids($peer->capturedWorkspace(1,10,102,1,$blank)['variants']), 'Blank captured controls must remain available on Edit.');
    test_assert_throws(fn()=>$peer->review(1,10,102,1,$entry),StoreProductConflict::class);
    foreach ([203,999999] as $unavailableId) {
        $unavailable=$entry;$unavailable['rows'][$unavailableId]=['revision'=>'1','recorded'=>'9','count'=>'10'];
        $limited=$peer->capturedWorkspace(1,10,102,1,$unavailable);
        test_assert_same(true,$limited['capturedRowsUnavailable']);
        test_assert_true(!in_array($unavailableId,$ids($limited['variants']),true));
        test_assert_true(!in_array('Foreign',array_column($limited['variants'],'name'),true));
    }
    test_assert_throws(fn()=>$peer->capturedWorkspace(1,11,102,1,$entry),DomainException::class);
    test_assert_same($before,$state());
    $pass('captured counts survive filter drift without rebase or new rows; unavailable identities are scoped and reads make no writes');
    echo 'Cases: ' . $passed . "\n";
} finally {
    unset($service,$peer,$app,$pdo,$peerPdo);
    $server->exec('DROP DATABASE IF EXISTS `' . $database . '`');
}
