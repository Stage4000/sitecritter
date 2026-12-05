<?php

declare(strict_types=1);
namespace Tests\Support;

use App\Application;
use App\Database\Database;
use App\Services\PaidAccessMemberWorkspace;
use PDO;

require_once __DIR__.'/MemberDownloadFixture.php';

trait PaidMemberFaults
{
    public bool $beginFault=false;
    public ?string $commitFault=null;
    public bool $rollbackFault=false;
    public function beginTransaction():bool{return$this->beginFault?false:parent::beginTransaction();}
    public function commit():bool{$fault=$this->commitFault;$this->commitFault=null;if($fault==='before'){return false;}$result=parent::commit();if($fault==='after'){throw new \RuntimeException('Synthetic unknown member commit.');}return$result;}
    public function rollBack():bool{return$this->rollbackFault?false:parent::rollBack();}
}
if(class_exists(\Pdo\Sqlite::class)){final class PaidMemberFixturePdo extends \Pdo\Sqlite{use PaidMemberFaults;}}
else{final class PaidMemberFixturePdo extends PDO{use PaidMemberFaults;}}

final class PaidAccessMemberWorkspaceFixture
{
    public readonly Application $app;
    public readonly PaidMemberFixturePdo $pdo;
    public readonly string $root;
    public int $now;
    public function __construct()
    {
        $this->now=time();$this->root=sys_get_temp_dir().'/sc-paid-members-'.bin2hex(random_bytes(10));mkdir($this->root,0700);
        $seed=\member_download_fixture_app();$path=$this->root.'/fixture.sqlite';$seed->db()->pdo()->exec('VACUUM INTO '.$seed->db()->pdo()->quote($path));unset($seed);
        $this->pdo=new PaidMemberFixturePdo('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->pdo->exec('PRAGMA foreign_keys=ON');
        if($this->pdo instanceof \Pdo\Sqlite){$this->pdo->createFunction('NOW',static fn():string=>gmdate('Y-m-d H:i:s'));}else{$this->pdo->sqliteCreateFunction('NOW',static fn():string=>gmdate('Y-m-d H:i:s'));}
        $sql=file_get_contents(dirname(__DIR__,2).'/migrations/086_paid_access_member_operations.sql');
        $sql=str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','BIGINT UNSIGNED','CHARACTER SET ascii COLLATE ascii_bin',' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'],['INTEGER PRIMARY KEY AUTOINCREMENT','INTEGER','',''],$sql);
        $sql=preg_replace('/    KEY idx_paid_member_operation_history[^\n]+\n/','',$sql);$sql=str_replace('UNIQUE KEY uq_paid_member_operation','UNIQUE',$sql);$this->pdo->exec($sql);
        $this->app=new class($this->pdo)extends Application{
            private readonly Database $database;
            public function __construct(PDO$pdo){parent::__construct(['url'=>'https://panel.example.invalid','name'=>'Paid member fixture','paths'=>['views'=>dirname(__DIR__,2).'/views']]);$this->database=new class($pdo)extends Database{public function __construct(private readonly PDO$connection){parent::__construct([]);}public function pdo():PDO{return$this->connection;}};}
            public function db():Database{return$this->database;}
        };
        $this->pdo->exec("INSERT INTO audit_logs(id,actor_user_id,action,entity_type,entity_id,context_json,created_at) VALUES(9000,1,'fixture.seed','website',20,'{}','2026-12-04 00:00:00')");
    }
    public function service():PaidAccessMemberWorkspace{return new PaidAccessMemberWorkspace($this->app,fn():int=>$this->now);}
    public function create(string$name='Member'):array{$s=$this->service();$d=$s->directory(1,10,1);return$s->createMember(1,10,1,$name,$d['siteToken'],bin2hex(random_bytes(16)));}
    /** Seed exact immutable private sources; page100 and PDF100 intentionally share numeric IDs. */
    public function resources():void
    {
        $pdf=\member_download_fixture_pdf();
        $q=$this->pdo->prepare('INSERT INTO paid_access_private_assets(id,website_id,label,content) VALUES(?,20,?,?)');$q->execute([100,'Standalone 100% _ PDF',$pdf]);$q->execute([101,'Included PDF',$pdf]);
        $this->pdo->exec("INSERT INTO paid_access_private_pages(id,website_id,create_key,draft_revision,generation,is_published) VALUES(100,20,'".str_repeat('a',32)."',2,1,1);
            INSERT INTO paid_access_private_page_revisions VALUES(20,100,1,'Published lesson','Private published text'),(20,100,2,'Newer private draft','Newer private draft body');
            INSERT INTO paid_access_private_publications VALUES(20,100,1,1,".$this->now.");INSERT INTO paid_access_private_page_attachments VALUES(20,100,1,101)");
    }
    public function changes():array{return[['kind'=>'page','id'=>100,'generation'=>1,'action'=>'grant','days'=>7,'revision'=>null],['kind'=>'pdf','id'=>100,'generation'=>0,'action'=>'grant','days'=>30,'revision'=>null]];}
    public function rows(string$table):array{return$this->pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);}
    public function state():array{return array_map(fn(string$table):array=>$this->rows($table),['paid_access_members','paid_access_member_portals','paid_access_asset_grants','paid_access_page_grants','paid_access_member_operations','audit_logs']);}
    public function close():void{if($this->pdo->inTransaction()){$this->pdo->rollbackFault=false;$this->pdo->rollBack();}foreach(glob($this->root.'/*')?:[]as$file){unlink($file);}rmdir($this->root);}
}
