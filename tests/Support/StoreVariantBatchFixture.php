<?php
declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
require_once __DIR__.'/StoreProductsFixture.php';

trait StoreVariantBatchFixtureFaults
{
    public string $commitFault='';public bool $beginFault=false;public bool $rollbackFault=false;
    public function beginTransaction():bool{return $this->beginFault?false:parent::beginTransaction();}
    public function commit():bool{$fault=$this->commitFault;$this->commitFault='';if($fault==='before')return false;$result=parent::commit();if($fault==='after')throw new RuntimeException('Synthetic batch commit acknowledgement loss.');return $result;}
    public function rollBack():bool{return $this->rollbackFault?false:parent::rollBack();}
}
if(class_exists('Pdo\\Sqlite')){class StoreVariantBatchFixturePdo extends Pdo\Sqlite{use StoreVariantBatchFixtureFaults;}}
else{class StoreVariantBatchFixturePdo extends PDO{use StoreVariantBatchFixtureFaults;}}

/** Own disposable SQLite files; actual App, production router and catalog mutations. */
function with_store_variant_batch_fixture(callable $test):void
{
    with_store_products_fixture(static function($oldSend,$original,$fixture,$source,$auth)use($test):void{
        $file=$original->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC)['file'];
        $pdo=new StoreVariantBatchFixturePdo('sqlite:'.$file);$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);$pdo->exec('PRAGMA foreign_keys=ON');
        if($pdo instanceof Pdo\Sqlite)$pdo->createFunction('NOW',static fn():string=>'2026-12-05 00:00:00');else $pdo->sqliteCreateFunction('NOW',static fn():string=>'2026-12-05 00:00:00');
        $sql=file_get_contents(dirname(__DIR__,2).'/migrations/093_store_variant_batch_operations.sql');if(!is_string($sql))throw new RuntimeException('Batch migration missing.');
        $sql=preg_replace('/    KEY ix_store_variant_batch_product[^\n]+\n/','',$sql);
        $sql=str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','BIGINT UNSIGNED','CHAR(64) CHARACTER SET ascii COLLATE ascii_bin','UNIQUE KEY uq_store_variant_batch_operation',' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'],['INTEGER PRIMARY KEY','INTEGER','TEXT','UNIQUE',''],$sql);$pdo->exec($sql);
        $app=new class($source->config(),$pdo,$auth) extends Application{
            public function __construct(array $config,private readonly PDO $pdo,private readonly App\Services\AuthService $identity){parent::__construct($config);}
            public function auth():App\Services\AuthService{return $this->identity;}
            public function db():Database{return new class($this->pdo)extends Database{public function __construct(private readonly PDO $pdo){parent::__construct([]);}public function pdo():PDO{return $this->pdo;}};}
        };
        $product=$app->storeProducts()->saveDraft(1,10,null,0,store_product_draft(['name'=>'Workshop shirt','sku'=>'SHIRT','price'=>'12.50']),1);
        $variant=$app->storeProducts()->saveVariant(1,10,$product,null,0,store_variant_draft(['name'=>'Existing option','sku'=>'EXISTING']),1);
        $foreign=$app->storeProducts()->saveDraft(1,11,null,0,store_product_draft(['name'=>'Other website product','sku'=>'SHIRT']),1);
        $registry=(static fn():Application=>require dirname(__DIR__,2).'/bootstrap/app.php')();
        $router=$registry->router();$oldServer=$_SERVER;
        if($app->db()->pdo()!==$pdo||$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite')throw new RuntimeException('The batch fixture requires its explicit disposable SQLite connection.');
        $send=static function(string $method,string $url,array $body=[],?int $customer=1,array $roles=['customer'],array $server=[])use($router,$app,$auth):array{
            $auth->customerId=$customer;$auth->roles=$roles;$_SESSION['_csrf_token']='store-fixture-token';$path=(string)parse_url($url,PHP_URL_PATH);$_SERVER['REQUEST_URI']=$url;parse_str((string)parse_url($url,PHP_URL_QUERY),$query);
            $response=$router->dispatch(new Request($method,$path,$query,$body,'',$server),$app);
            return ['status'=>(new ReflectionProperty(Response::class,'status'))->getValue($response),'headers'=>(new ReflectionProperty(Response::class,'headers'))->getValue($response),'body'=>(new ReflectionProperty(Response::class,'body'))->getValue($response)];
        };
        try{$test($send,$pdo,$fixture,$app,$auth,['product'=>$product,'variant'=>$variant,'foreignProduct'=>$foreign]);}
        finally{$_SERVER=$oldServer;if($pdo->inTransaction()){$pdo->rollbackFault=false;$pdo->rollBack();}}
    });
}
function store_variant_batch_state(PDO $pdo):array
{
    $state=[];foreach(['website_store_products','website_store_variants','website_store_variant_batch_operations','audit_logs','website_pages','website_page_revisions','website_builder_releases','jobs'] as $table)$state[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);return $state;
}
