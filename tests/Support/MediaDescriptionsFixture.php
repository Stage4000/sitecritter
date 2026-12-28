<?php
declare(strict_types=1);
require_once __DIR__.'/WebsiteMediaFixture.php';

/** SQLite grammar and one-shot acknowledgement faults for this fixture only. */
trait MediaDescriptionsFixturePDOSemantics
{
    public ?string $commitFault=null;
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        $query=str_replace('GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ",")','GROUP_CONCAT(r.name, ",")',$query);
        return parent::prepare($query,$options);
    }
    public function commit():bool
    {
        try {
            $result=parent::commit();
            if($this->commitFault!==null && is_file($this->commitFault))throw new RuntimeException('Synthetic post-commit acknowledgement fault.');
            return $result;
        } finally {if($this->commitFault!==null && is_file($this->commitFault))unlink($this->commitFault);}
    }
}
class MediaDescriptionsFixturePDO extends PDO
{
    use MediaDescriptionsFixturePDOSemantics;
}
if(class_exists(\Pdo\Sqlite::class)) {
    class MediaDescriptionsFixtureSqlite extends \Pdo\Sqlite
    {
        use MediaDescriptionsFixturePDOSemantics;
    }
}
class MediaDescriptionsFixtureApplication extends App\Application
{
    private App\Database\Database $fixtureDatabase;
    public function __construct(array $config,string $root)
    {
        parent::__construct($config);$this->fixtureDatabase=new class($config['db'],$root) extends App\Database\Database{
            private PDO $connection;
            public function __construct(array $config,string $root)
            {
                parent::__construct($config);
                $pdo=class_exists(\Pdo\Sqlite::class)?new MediaDescriptionsFixtureSqlite($config['dsn'],'','',$config['options']):new MediaDescriptionsFixturePDO($config['dsn'],'','',$config['options']);
                if($pdo instanceof \Pdo\Sqlite){$pdo->createFunction('NOW',static fn():string=>gmdate('Y-m-d H:i:s'));}
                else{$pdo->sqliteCreateFunction('NOW',static fn():string=>gmdate('Y-m-d H:i:s'));}
                $pdo->commitFault=$root.'/commit-fault';$this->connection=$pdo;
            }
            public function pdo():PDO{return $this->connection;}
        };
    }
    public function db():App\Database\Database{return $this->fixtureDatabase;}
}
final class MediaDescriptionsFixture
{
    public readonly WebsiteMediaFixture $media;
    public readonly string $root;
    public readonly App\Application $app;
    public readonly PDO $pdo;
    private readonly array $oldSession;
    private readonly array $oldServer;
    public function __construct()
    {
        $this->oldSession=$_SESSION??[];$this->oldServer=$_SERVER;$this->media=new WebsiteMediaFixture(false);$this->root=$this->media->root;$this->app=self::open($this->root,'https://media.example.test');$this->pdo=$this->app->db()->pdo();
        self::installSqliteOperations($this->pdo);
    }

    public static function installSqliteOperations(PDO $pdo): void
    {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/migrations/092_media_description_operations.sql');
        if (!is_string($sql)) { throw new RuntimeException('Description fixture schema missing.'); }
        $pdo->exec(str_replace(
            ['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'BIGINT UNSIGNED', 'CHARACTER SET ascii COLLATE ascii_bin',
                'UNIQUE KEY uq_media_description_operation', ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'],
            ['INTEGER PRIMARY KEY AUTOINCREMENT', 'INTEGER', '', 'UNIQUE', ''],
            $sql
        ));
    }
    public static function open(string $root,string $origin):MediaDescriptionsFixtureApplication
    {
        if(!is_dir($root)||is_link($root)||file_get_contents($root.'/media-fixture-marker')!=='disposable-media-fixture')throw new RuntimeException('Owned Media fixture missing.');
        return new MediaDescriptionsFixtureApplication(['name'=>'SiteCritter image description fixture','url'=>$origin,'db'=>['dsn'=>'sqlite:'.$root.'/fixture.sqlite','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]],'paths'=>['root'=>dirname(__DIR__,2),'views'=>dirname(__DIR__,2).'/views','uploads'=>$root.'/uploads','storage'=>$root.'/state'],'forms_delivery'=>['enabled'=>false]],$root);
    }
    public function seed(string $name='Workshop.png',string $description='Original workshop description.',int $service=10):array
    {
        $asset=$this->media->seed($service,$name,$description);$bytes=(string)file_get_contents(dirname(__DIR__,2).'/public/assets/builder-demos/studio-hero-thumb.webp');$old=$this->root.$asset['public_path'];$new=preg_replace('/\.png$/D','.webp',$old);rename($old,$new);file_put_contents($new,$bytes);$path=preg_replace('/\.png$/D','.webp',$asset['public_path']);$q=$this->pdo->prepare('UPDATE website_assets SET stored_name=?,mime_type=?,size_bytes=?,public_path=? WHERE id=?');$q->execute([basename($new),'image/webp',strlen($bytes),$path,$asset['id']]);return ['id'=>$asset['id'],'public_path'=>$path];
    }
    public function dispatch(string $method,string $path,array $body=[],array $query=[]):array
    {
        $_SESSION['auth_user_id']=7;$_SESSION['_csrf_token']='media-description-token';$_SERVER['REQUEST_URI']=$path;$this->app->auth()->refreshUser();static $router=null;$router??=(require dirname(__DIR__,2).'/bootstrap/app.php')->router();$response=$router->dispatch(new App\Http\Request($method,$path,$query,$body,'',[]),$this->app);return ['status'=>(new ReflectionProperty(App\Http\Response::class,'status'))->getValue($response),'headers'=>(new ReflectionProperty(App\Http\Response::class,'headers'))->getValue($response),'body'=>(new ReflectionProperty(App\Http\Response::class,'body'))->getValue($response)];
    }
    public function state():array{return $this->media->state()+['operations'=>(int)$this->pdo->query('SELECT COUNT(*) FROM website_media_description_operations')->fetchColumn(),'descriptionAudits'=>(int)$this->pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='media.descriptions_recorded'")->fetchColumn()];}
    public function cleanup():void{$_SESSION=$this->oldSession;$_SERVER=$this->oldServer;$this->media->cleanup();}
}
