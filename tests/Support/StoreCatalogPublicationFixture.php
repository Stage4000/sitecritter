<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\StoreCatalogPublicationService;
use PDO;
use RuntimeException;

/** Real PDO transactions with explicit before/after-commit outcome faults. */
trait StoreCatalogPublicationTransactionFaults
{
    public ?string $commitFault = null;
    public bool $beginFault = false;
    public bool $rollbackFault = false;
    public function beginTransaction(): bool { return $this->beginFault ? false : parent::beginTransaction(); }
    public function commit(): bool
    {
        $fault=$this->commitFault;$this->commitFault=null;
        if ($fault==='before') {return false;}
        $result=parent::commit();
        if ($fault==='after') {throw new RuntimeException('Synthetic unconfirmed commit outcome.');}
        return $result;
    }
    public function rollBack(): bool {return $this->rollbackFault ? false : parent::rollBack();}
}

if (class_exists(\Pdo\Sqlite::class)) {
    final class StoreCatalogPublicationPdo extends \Pdo\Sqlite { use StoreCatalogPublicationTransactionFaults; }
} else {
    final class StoreCatalogPublicationPdo extends PDO { use StoreCatalogPublicationTransactionFaults; }
}
final class StoreCatalogPublicationNativePdo extends PDO { use StoreCatalogPublicationTransactionFaults; }

/** Real application and storage; portable identity SQL adapts SQLite's GROUP_CONCAT syntax only. */
final class StoreCatalogPublicationFixture
{
    public readonly Application $app;
    public readonly PDO $pdo;
    public readonly string $root;
    public ?string $uploadsOverride=null;
    private ?string $photoRoot=null;
    private readonly bool $ownsFiles;
    public ?int $actor=1;
    public int $identityRefreshes=0;
    private readonly bool $hadSession;
    private readonly mixed $priorSession;
    private readonly bool $hadUri;
    private readonly mixed $priorUri;

    public function __construct(?PDO $pdo=null,bool $createSchema=true,?string $sharedRoot=null)
    {
        $this->hadSession=array_key_exists('_SESSION',$GLOBALS);$this->priorSession=$GLOBALS['_SESSION']??null;
        $this->hadUri=array_key_exists('REQUEST_URI',$_SERVER);$this->priorUri=$_SERVER['REQUEST_URI']??null;
        $_SESSION=['_csrf_token'=>'store-catalog-publication-fixture'];
        $this->ownsFiles=$sharedRoot===null;
        $this->root=$sharedRoot??realpath(sys_get_temp_dir()).'/sitecritter-public-store-'.bin2hex(random_bytes(8));
        if ($this->ownsFiles) {mkdir($this->root,0700);mkdir($this->root.'/uploads',0700);mkdir($this->root.'/uploads/service-10',0700);}
        $this->pdo=$pdo??new StoreCatalogPublicationPdo('sqlite::memory:','','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys=ON');
            $functions=['NOW'=>static fn():string=>gmdate('Y-m-d H:i:s'),
                'SHA2'=>static fn(?string $value,int $bits):string=>$bits===256?hash('sha256',$value??''):throw new RuntimeException('Unexpected fixture digest.')];
            foreach ($functions as $name=>$function) {
                if ($this->pdo instanceof \Pdo\Sqlite) {$this->pdo->createFunction($name,$function);}
                else {$this->pdo->sqliteCreateFunction($name,$function);}
            }
        }
        $this->app=new class($this) extends Application {
            private readonly Database $fixtureDatabase;
            private readonly AuthService $fixtureAuth;
            public function __construct(private readonly StoreCatalogPublicationFixture $fixture)
            {
                parent::__construct(['name'=>'SiteCritter','url'=>'https://panel.example.invalid','paths'=>['views'=>dirname(__DIR__,2).'/views','uploads'=>$fixture->root.'/uploads']]);
                $this->fixtureDatabase=new class($fixture->pdo) extends Database {
                    public function __construct(private readonly PDO $connection) {parent::__construct([]);}
                    public function pdo():PDO {return $this->connection;}
                };
                $this->fixtureAuth=new class($this,$fixture) extends AuthService {
                    public function __construct(private readonly Application $fixtureApp,private readonly StoreCatalogPublicationFixture $fixture) {parent::__construct($fixtureApp);}
                    public function user():?array {
                        if ($this->fixture->actor===null) {return null;}
                        $q=$this->fixtureApp->db()->pdo()->prepare('SELECT id,customer_id,name,email,is_active FROM users WHERE id=? AND is_active=1');$q->execute([$this->fixture->actor]);$user=$q->fetch(PDO::FETCH_ASSOC);
                        if ($user===false) {return null;}
                        $q=$this->fixtureApp->db()->pdo()->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=? ORDER BY r.name');$q->execute([$this->fixture->actor]);
                        return $user+['roles'=>$q->fetchAll(PDO::FETCH_COLUMN)];
                    }
                    public function refreshUser():?array {++$this->fixture->identityRefreshes;return $this->user();}
                    public function refreshRealUser():?array {return $this->refreshUser();}
                };
            }
            public function config(?string $key=null,mixed $default=null):mixed
            {
                $value=parent::config($key,$default);$uploads=$this->fixture->uploadsOverride;
                if ($uploads===null) {return $value;}
                if ($key==='paths.uploads') {return $uploads;}
                if ($key==='paths'&&is_array($value)) {return ['uploads'=>$uploads]+$value;}
                if ($key===null&&is_array($value)) {$value['paths']['uploads']=$uploads;}
                return $value;
            }
            public function db():Database {return $this->fixtureDatabase;}
            public function auth():AuthService {return $this->fixtureAuth;}
        };
        if ($createSchema) {$this->schema();$this->seed();}
    }
    public function service():StoreCatalogPublicationService {return new StoreCatalogPublicationService($this->app);}
    public function dispatch(string $method,string $path,array $body=[],array $query=[],array $server=[]):array
    {
        static $router=null;$router??=(require dirname(__DIR__,2).'/bootstrap/app.php')->router();
        $_SERVER['REQUEST_URI']=$path.($query===[]?'':'?'.http_build_query($query));
        $response=$router->dispatch(new Request($method,$path,$query,$body,'',$server),$this->app);
        $field=static fn(string $name):mixed=>(new \ReflectionProperty(Response::class,$name))->getValue($response);
        return [$field('status'),$field('headers'),$field('body')];
    }
    public function rows(string $table):array
    {
        if (!in_array($table,['store_catalog_publications','store_catalog_publication_media','audit_logs'],true)) {throw new RuntimeException('Unexpected catalog fixture table.');}
        return $this->pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    public function review(array $ids=[100],int $revision=0):array {return $this->service()->review(1,10,1,$ids,$revision);}
    public function publish(array $ids=[100],int $revision=0):array
    {
        $review=$this->review($ids,$revision);
        return $this->service()->publish(1,10,1,$ids,$revision,$review['fingerprint'],true);
    }
    /** Actual release/public/uploads symlink topology, with all targets inside this private fixture. */
    public function managedUploads():string
    {
        if ($this->uploadsOverride!==null) {throw new RuntimeException('Managed fixture uploads are already configured.');}
        mkdir($this->root.'/shared',0700);rename($this->root.'/uploads',$this->root.'/shared/uploads');
        mkdir($this->root.'/release/public',0700,true);
        $link=$this->root.'/release/public/uploads';symlink($this->root.'/shared/uploads',$link);
        $this->photoRoot=$this->root.'/shared/uploads';$this->uploadsOverride=$link;
        return $link;
    }
    public function photoPath(int $asset=500):string {return ($this->photoRoot??$this->root.'/uploads').'/service-10/photo-'.$asset.'.png';}
    public function photo(int $asset=500,string $alt='PRIVATE_LIBRARY_ALT'):array
    {
        $bytes=base64_decode(self::PNG,true);if (!is_string($bytes)) {throw new RuntimeException('Synthetic image could not be read.');}
        file_put_contents($this->photoPath($asset),$bytes);
        $q=$this->pdo->prepare('INSERT INTO website_assets(id,website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at) VALUES(?,20,?,?,?,?,?,?,NOW(),NOW())');
        $q->execute([$asset,'PRIVATE_LIBRARY_FILENAME.png','photo-'.$asset.'.png','image/png',strlen($bytes),'/uploads/service-10/photo-'.$asset.'.png',$alt]);
        return ['id'=>$asset,'path'=>$this->photoPath($asset),'bytes'=>$bytes];
    }
    public function insertProduct(int $id,string $price='12.34',int $site=20,bool $available=true):void
    {
        $q=$this->pdo->prepare('INSERT INTO website_store_products(id,website_id,revision,name,sku,description,price_usd,available,image_asset_id,image_alt_text,created_at,updated_at) VALUES(?,?,1,?,?,?,?,?,NULL,\'\',NOW(),NOW())');
        $q->execute([$id,$site,'Catalog item '.$id,'PRIVATE_SKU_'.$id,'Product description '.$id,$price,(int)$available]);
    }
    public function close():void
    {
        if ($this->pdo->inTransaction()) {$this->pdo->rollBack();}
        if ($this->hadSession) {$GLOBALS['_SESSION']=$this->priorSession;}else{unset($GLOBALS['_SESSION']);}
        if ($this->hadUri) {$_SERVER['REQUEST_URI']=$this->priorUri;}else{unset($_SERVER['REQUEST_URI']);}
        if ($this->ownsFiles&&is_dir($this->root)) {$this->removeTree($this->root);}
    }
    private function removeTree(string $path):void
    {
        foreach (scandir($path)?:[] as $name) {
            if ($name==='.'||$name==='..') {continue;}
            $item=$path.'/'.$name;
            if (is_dir($item)&&!is_link($item)) {$this->removeTree($item);}else{unlink($item);}
        }
        rmdir($path);
    }
    public const PNG='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII=';
    private function schema():void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT NOT NULL);
            CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT NOT NULL,email TEXT NOT NULL,is_active INTEGER NOT NULL);
            CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT NOT NULL);
            CREATE TABLE user_roles(user_id INTEGER NOT NULL REFERENCES users(id),role_id INTEGER NOT NULL REFERENCES roles(id),PRIMARY KEY(user_id,role_id));
            CREATE TABLE plans(id INTEGER PRIMARY KEY,builder_enabled INTEGER NOT NULL);
            CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER NOT NULL,service_type TEXT NOT NULL,plan_id INTEGER NOT NULL,status TEXT NOT NULL,parent_hold_service_id INTEGER);
            CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER NOT NULL UNIQUE,name TEXT NOT NULL,builder_enrolled INTEGER NOT NULL,theme_json TEXT);
            CREATE TABLE website_assets(id INTEGER PRIMARY KEY,website_id INTEGER NOT NULL REFERENCES websites(id) ON DELETE CASCADE,original_name TEXT,stored_name TEXT,mime_type TEXT,size_bytes INTEGER,public_path TEXT,alt_text TEXT,created_at TEXT,updated_at TEXT,UNIQUE(website_id,id));
            CREATE TABLE website_store_products(id INTEGER PRIMARY KEY,website_id INTEGER NOT NULL REFERENCES websites(id) ON DELETE CASCADE,revision INTEGER NOT NULL,name TEXT NOT NULL,sku TEXT NOT NULL,description TEXT NOT NULL,price_usd TEXT NOT NULL,available INTEGER NOT NULL,image_asset_id INTEGER,image_alt_text TEXT NOT NULL,created_at TEXT NOT NULL,updated_at TEXT NOT NULL,UNIQUE(website_id,id),UNIQUE(website_id,sku),FOREIGN KEY(website_id,image_asset_id) REFERENCES website_assets(website_id,id) ON DELETE RESTRICT);
            CREATE TABLE website_store_variants(id INTEGER PRIMARY KEY,website_id INTEGER NOT NULL,product_id INTEGER NOT NULL,revision INTEGER NOT NULL,name TEXT NOT NULL,sku TEXT NOT NULL,stock_quantity INTEGER NOT NULL,available INTEGER NOT NULL,created_at TEXT NOT NULL,updated_at TEXT NOT NULL,UNIQUE(website_id,sku),FOREIGN KEY(website_id,product_id) REFERENCES website_store_products(website_id,id) ON DELETE CASCADE);
            CREATE TABLE website_store_settings(website_id INTEGER PRIMARY KEY,revision INTEGER NOT NULL,low_stock_threshold INTEGER NOT NULL,updated_at TEXT NOT NULL);
            CREATE TABLE website_store_checkout_drafts(id INTEGER PRIMARY KEY,website_id INTEGER,customer_id INTEGER,private_quote TEXT);
            CREATE TABLE audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,action TEXT NOT NULL,entity_type TEXT NOT NULL,entity_id INTEGER,context_json TEXT NOT NULL,created_at TEXT NOT NULL);
            SQL);
        $files=glob(dirname(__DIR__,2).'/migrations/084_*.sql')?:[];
        if (count($files)!==1) {throw new RuntimeException('Exactly one084 migration source is required.');}
        $sql=file_get_contents($files[0]);if (!is_string($sql)) {throw new RuntimeException('Store publication migration could not be read.');}
        $sql=preg_replace('/UNIQUE KEY \w+ \(([^)]+)\)/','UNIQUE ($1)',$sql);
        $sql=preg_replace('/^\s*(?:KEY|INDEX)\s+[^\n]+,?\s*$/m','',$sql??'');
        $sql=preg_replace('/\s+CHARACTER SET\s+\w+\s+COLLATE\s+\w+/i','',$sql??'');
        $sql=preg_replace('/BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY/i','INTEGER PRIMARY KEY',$sql??'');
        $sql=preg_replace('/\) ENGINE=InnoDB[^;]*;/i',');',$sql??'');
        $sql=preg_replace('/,\s*\)/',')',$sql??'');
        $this->pdo->exec($sql??'');
    }
    private function seed():void
    {
        $this->pdo->exec(<<<'SQL'
            INSERT INTO customers VALUES(1,'Synthetic owner'),(2,'Other account');
            INSERT INTO users VALUES(1,1,'Synthetic customer','owner@example.invalid',1),(2,2,'Other customer','other@example.invalid',1),(3,1,'Inactive customer','inactive@example.invalid',0),(4,1,'Dual admin','admin@example.invalid',1),(5,1,'Support role','support@example.invalid',1);
            INSERT INTO roles VALUES(1,'customer'),(2,'admin'),(3,'support');
            INSERT INTO user_roles VALUES(1,1),(2,1),(3,1),(4,1),(4,2),(5,1),(5,3);
            INSERT INTO plans VALUES(1,1),(2,0);
            INSERT INTO services VALUES(10,1,'website_hosting',1,'active',NULL),(11,1,'website_hosting',1,'active',NULL),(12,2,'website_hosting',1,'active',NULL),(13,1,'website_hosting',2,'active',NULL),(14,1,'website_hosting',1,'active',NULL);
            INSERT INTO websites VALUES(20,10,'Catalog <studio>',1,'{"accent":"#123456","private":"PRIVATE_SITE_SETTING"}'),(21,11,'Other site',1,'{}'),(22,12,'Other customer',1,'{}'),(23,13,'No Builder',1,'{}'),(24,14,'Not enrolled',0,'{}');
            INSERT INTO website_store_settings VALUES(20,1,777,'2026-12-03 00:00:00');
            INSERT INTO website_store_checkout_drafts VALUES(1,20,1,'PRIVATE_QUOTE_CUSTOMER_PROVIDER_DATA');
            SQL);
        $this->photo();
        $this->insertProduct(100);$this->insertProduct(101,'0.00');$this->insertProduct(102,'99999999.99');$this->insertProduct(103,'5.00',20,false);$this->insertProduct(104,'5.00',21);$this->insertProduct(105,'5.00',22);
        $this->pdo->exec("UPDATE website_store_products SET name='Handmade <bowl>',description='Product <description>',image_asset_id=500,image_alt_text='Authored <bowl> photo' WHERE id=100;UPDATE website_store_products SET image_asset_id=500,image_alt_text='' WHERE id=101");
        $q=$this->pdo->prepare('INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(?,20,100,1,?,?,?,1,NOW(),NOW())');
        for ($id=200;$id<=230;++$id) {$q->execute([$id,'Option <'.$id.'>','PRIVATE_OPTION_SKU_'.$id,$id-200]);}
        $this->pdo->exec("INSERT INTO website_store_variants VALUES(231,20,100,1,'PRIVATE_UNAVAILABLE_OPTION','PRIVATE_UNAVAILABLE_SKU',999,0,NOW(),NOW())");
    }
}
