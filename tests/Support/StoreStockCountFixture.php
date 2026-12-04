<?php

declare(strict_types=1);
require_once __DIR__ . '/StoreProductsFixture.php';

trait StoreStockCountFaults
{
    public string $commitFault = '';
    public bool $beginFault = false;
    public bool $rollbackFault = false;
    public function beginTransaction(): bool
    {
        if($this->beginFault) { throw new RuntimeException('Synthetic count begin failure'); }
        return parent::beginTransaction();
    }
    public function commit(): bool
    {
        $fault=$this->commitFault;$this->commitFault='';
        if($fault==='before') { throw new RuntimeException('Synthetic count commit failure'); }
        $result=parent::commit();
        if($fault==='after') { throw new RuntimeException('Synthetic count acknowledgement loss'); }
        return $result;
    }
    public function rollBack(): bool
    {
        if($this->rollbackFault) { return false; }
        return parent::rollBack();
    }
}
if(class_exists(\Pdo\Sqlite::class)) {
    class StoreStockCountFixturePdo extends \Pdo\Sqlite { use StoreStockCountFaults; }
} else {
    class StoreStockCountFixturePdo extends PDO { use StoreStockCountFaults; }
}

/** Root-approved wrapper: actual SQLite file/SQL, real services/controllers/router and no external config.
 * Callback(send(method,url,body=[],customer=1,roles=['customer'],server=[]),pdo,fixture,app,auth).
 */
function with_store_stock_count_fixture(callable $test):void
{
    with_store_products_fixture(static function(callable $unused,PDO $original,object $fixture,App\Application $source,object $auth)use($test):void {
        $root=dirname(__DIR__,2);
        $sql=file_get_contents($root.'/migrations/089_store_stock_count_operations.sql');
        if(!is_string($sql)) { throw new RuntimeException('Count fixture migration missing.'); }
        $sql=str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','BIGINT UNSIGNED','MEDIUMTEXT',
            ' CHARACTER SET ascii COLLATE ascii_bin','UNIQUE KEY uq_stock_count_operation',' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'],
            ['INTEGER PRIMARY KEY','INTEGER','TEXT','','UNIQUE',''],$sql);
        $original->exec($sql);
        $db=new StoreStockCountFixturePdo($source->config('db.dsn'),'','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $now=static fn():string=>'2026-12-04 12:00:00';
        if($db instanceof \Pdo\Sqlite) { $db->createFunction('NOW',$now); } else { $db->sqliteCreateFunction('NOW',$now); }
        $db->exec('PRAGMA foreign_keys=ON');
        $database=new class($db) extends App\Database\Database {
            public function __construct(private readonly PDO $connection) { parent::__construct([]); }
            public function pdo():PDO { return $this->connection; }
        };
        $app=new class($source,$database) extends App\Application {
            public function __construct(private readonly App\Application $source,private readonly App\Database\Database $connection) { parent::__construct($source->config()); }
            public function auth():App\Services\AuthService { return $this->source->auth(); }
            public function db():App\Database\Database { return $this->connection; }
        };
        $production=(static fn(string $dir):App\Application=>require $dir.'/bootstrap/app.php')($root);$router=$production->router();
        $send=static function(string $method,string $url,array $body=[],?int $customer=1,array $roles=['customer'],array $server=[])use($app,$auth,$router):array {
            $auth->customerId=$customer;$auth->roles=$roles;$_SESSION=['_csrf_token'=>'store-fixture-token'];
            $path=(string)parse_url($url,PHP_URL_PATH);parse_str((string)parse_url($url,PHP_URL_QUERY),$query);
            $response=$router->dispatch(new App\Http\Request($method,$path,$query,$body,'',$server),$app);
            return ['status'=>(new ReflectionProperty(App\Http\Response::class,'status'))->getValue($response),
                'body'=>(new ReflectionProperty(App\Http\Response::class,'body'))->getValue($response),
                'headers'=>(new ReflectionProperty(App\Http\Response::class,'headers'))->getValue($response)];
        };
        $test($send,$db,$fixture,$app,$auth);
    });
}

function stock_count_seed(PDO $db,int $count=3):void
{
    $db->exec("INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,created_at,updated_at)
        VALUES(1,20,1,'Workshop mugs','MUG','Synthetic stock only','12.00',1,NOW(),NOW())");
    $insert=$db->prepare('INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at)
        VALUES(?,20,1,1,?,?,?, ?,NOW(),NOW())');
    for($n=1;$n<=$count;$n++) { $insert->execute([$n,'Option '.$n,'MUG-'.$n,$n===1?7:($n===2?3:0),$n===3?0:1]); }
}

/** @return array<mixed> */
function stock_count_input(array $rows=[1=>'0',2=>'5'],string $key=''):array
{
    $values=[];
    foreach($rows as $id=>$count) { $values[$id]=['revision'=>'1','recorded'=>$id===1?'7':($id===2?'3':'0'),'count'=>$count]; }
    return ['website_id'=>'20','product_revision'=>'1','rows'=>$values,'note'=>'Physical count','operation_key'=>$key===''?str_repeat('a',64):$key];
}
