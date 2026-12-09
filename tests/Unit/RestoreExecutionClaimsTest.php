<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/ManualBackupFixture.php';
require_once dirname(__DIR__).'/Support/BackupSnapshotFakes.php';

final class RestoreExecutionInterleaveStatement extends PDOStatement
{
    public static ?Closure $afterRead=null;
    protected function __construct() {}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    {
        $row=parent::fetch($mode,$cursorOrientation,$cursorOffset);
        if($row!==false && $this->queryString==='SELECT * FROM backup_restores WHERE id = :id LIMIT 1' && self::$afterRead!==null){$hook=self::$afterRead;self::$afterRead=null;$hook();}
        return $row;
    }
}

function restore_execution_fixture():App\Application
{
    $app = manual_backup_fixture();
    $db = $app->db()->pdo();
    $db->exec("ALTER TABLE backups ADD COLUMN storage_path TEXT;
        CREATE TABLE backup_restores (
            id INTEGER PRIMARY KEY, service_id INTEGER, backup_id INTEGER, status TEXT, notes TEXT,
            requested_by_user_id INTEGER, created_at TEXT, started_at TEXT, completed_at TEXT,
            last_error TEXT, execution_claim TEXT
        );
        INSERT INTO backups (id, service_id, status, storage_path) VALUES
            (1, 10, 'completed', '/fixture/unused'),
            (2, 10, 'completed', '/fixture/unused'),
            (3, 20, 'completed', '/fixture/unused');
        INSERT INTO backup_restores (id, service_id, backup_id, status, requested_by_user_id)
            VALUES (1, 10, 1, 'queued', 1)");
    return $app;
}

/** @return array<string, int> */
function restore_execution_counts(PDO $db): array
{
    return manual_backup_counts($db) + ['backup_restores' => (int) $db->query('SELECT COUNT(*) FROM backup_restores')->fetchColumn()];
}

/** Rebuild synthetic SQLite records on an injected commit-outcome connection. */
function restore_execution_injected_app(PDO $pdo):App\Application
{
    $source=restore_execution_fixture()->db()->pdo();$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
    $pdo->sqliteCreateFunction('NOW',static fn():string=>'2026-10-31 00:00:00');
    foreach($source->query("SELECT name,sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_ASSOC) as $table){
        $pdo->exec($table['sql']);foreach($source->query('SELECT * FROM '.$table['name'])->fetchAll(PDO::FETCH_ASSOC) as $row){$q=$pdo->prepare('INSERT INTO '.$table['name'].' VALUES('.implode(',',array_fill(0,count($row),'?')).')');$q->execute(array_values($row));}
    }
    $database=new class($pdo) extends App\Database\Database{public function __construct(private PDO $injected){parent::__construct([]);}public function pdo():PDO{return $this->injected;}};
    return new class($database) extends App\Application{public function __construct(private App\Database\Database $injected){parent::__construct([]);}public function db():App\Database\Database{return $this->injected;}};
}

return [
 'Admin restore history warns about running or uncertain work without providing a takeover action'=>static function():void{
  $render=static function(string $status):string{$restore=['status'=>$status];ob_start();try{require dirname(__DIR__,2).'/views/admin/partials/restore-execution-status.php';return (string)ob_get_contents();}finally{ob_end_clean();}};
  $html=$render('running');test_assert_true(str_contains($html,'role="status"')&&str_contains($html,'outcome is unconfirmed')&&str_contains($html,'Automatic takeover is disabled'));test_assert_true(!str_contains($html,'<form')&&!str_contains($html,'<button'));
  foreach(['queued','failed','completed','<script>bad</script>'] as $status){test_assert_same('',trim($render($status)));}
 },
 'Uncertain real claim and finalization commits never replay effects or regress completion'=>static function():void{
  foreach([1,2] as $failAt){foreach([false,true] as $actuallyCommits){
   $pdo=new class('sqlite::memory:',$failAt,$actuallyCommits) extends PDO{public int $commits=0;public function __construct(string $dsn,private int $failAt,private bool $actuallyCommits){parent::__construct($dsn);}public function commit():bool{$this->commits++;if($this->commits===$this->failAt){if($this->actuallyCommits){parent::commit();}return false;}return parent::commit();}};
   $app=restore_execution_injected_app($pdo);$claims=new App\Services\RestoreExecutionClaims($app);$effects=0;
   try{$a=$claims->claim(1,1);$effects++;$claims->finish($a,null);throw new LogicException('Expected unknown commit outcome.');}catch(RuntimeException $error){test_assert_true(str_contains($error->getMessage(),'could not be confirmed'));}
   test_assert_same($failAt===1?0:1,$effects);test_assert_same($failAt,$pdo->commits);
   $status=$pdo->query('SELECT status FROM backup_restores WHERE id=1')->fetchColumn();
   test_assert_same($failAt===1?($actuallyCommits?'running':'queued'):($actuallyCommits?'completed':'running'),$status);
   if($status==='running'){test_assert_throws(fn()=>$claims->claim(1,1),App\Services\RestoreExecutionRejected::class);}
   if($status==='completed'){test_assert_same(null,$claims->claim(1,1));}
  }}
 },
 'Stale preflight cannot replay completed output or overtake a newer failed-request replacement'=>static function():void{
  foreach(['queued','failed'] as $state){
   $root=sys_get_temp_dir().'/sitecritter-restore-interleave-'.bin2hex(random_bytes(8));mkdir($root.'/service-1/public',0700,true);
   try{$app=new Tests\Support\BackupSnapshotApplication($root);$db=$app->db()->pdo();
    mkdir($root.'/backups/service-1',0700,true);
    foreach([1=>'Original snapshot',2=>'Newer snapshot'] as $id=>$name){$bytes=json_encode(['service'=>['id'=>1],'website'=>['name'=>$name,'site_path'=>$root.'/service-1/public','publish_status'=>'draft','published_at'=>null,'theme'=>[],'pages'=>[]]],JSON_THROW_ON_ERROR);$path=$root.'/backups/service-1/backup-'.$id.'.json';file_put_contents($path,$bytes);$q=$db->prepare("INSERT INTO backups(id,service_id,status,storage_path,content_summary_json) VALUES(:id,1,'completed',:path,:summary)");$q->execute(['id'=>$id,'path'=>$path,'summary'=>json_encode(['has_website'=>true,'integrity'=>['sha256'=>hash('sha256',$bytes),'size_bytes'=>strlen($bytes)]],JSON_THROW_ON_ERROR)]);}
    $app->backups()->queueRestore(1,1,null);$db->exec("UPDATE backup_restores SET status='$state'");$db->setAttribute(PDO::ATTR_STATEMENT_CLASS,[RestoreExecutionInterleaveStatement::class,[]]);
    RestoreExecutionInterleaveStatement::$afterRead=static function()use($app,$db,$state):void{
     $id=1;if($state==='failed'){$app->backups()->queueRestore(1,2,null);$id=2;}
     $app->backups()->handleRestore(['payload'=>['backup_restore_id'=>$id,'backup_id'=>$id]]);
     $db->exec("UPDATE websites SET name='Edit after winning restore'");
    };
    $app->backups()->handleRestore(['payload'=>['backup_restore_id'=>1,'backup_id'=>1]]);
    test_assert_same('Edit after winning restore',$db->query('SELECT name FROM websites')->fetchColumn());test_assert_same([1],$app->output->synced);
    test_assert_same(1,(int)$db->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_restore_completed'")->fetchColumn());
   }finally{RestoreExecutionInterleaveStatement::$afterRead=null;$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $item){$item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname());}rmdir($root);}
  }
 },
 'Restore execution admits one nonexpiring claim and refuses duplicate or other same-service work'=>static function():void{
  $app=restore_execution_fixture();$db=$app->db()->pdo();$claims=new App\Services\RestoreExecutionClaims($app);$a=$claims->claim(1,1);test_assert_true(is_array($a));
  test_assert_same(64,strlen($a['claim']));test_assert_same('running',$db->query('SELECT status FROM backup_restores WHERE id=1')->fetchColumn());
  $db->exec("UPDATE backup_restores SET started_at='2000-01-01 00:00:00'; INSERT INTO backup_restores(id,service_id,backup_id,status) VALUES(2,10,2,'queued')");
  foreach([[1,1],[2,2]] as [$restore,$backup]){test_assert_throws(fn()=>$claims->claim($restore,$backup),App\Services\RestoreExecutionRejected::class,'running');}
  $db->exec("INSERT INTO backup_restores(id,service_id,backup_id,status) VALUES(3,20,3,'queued')");test_assert_true(is_array($claims->claim(3,3)));
 },
 'Restore claim finalization is exact and cannot regress or duplicate completion'=>static function():void{
  $app=restore_execution_fixture();$db=$app->db()->pdo();$claims=new App\Services\RestoreExecutionClaims($app);$a=$claims->claim(1,1);$before=restore_execution_counts($db);
  $wrong=$a;$wrong['claim']=str_repeat('0',64);test_assert_throws(fn()=>$claims->finish($wrong,null),App\Services\RestoreExecutionRejected::class);test_assert_same($before,restore_execution_counts($db));
  $claims->finish($a,null);test_assert_same('completed',$db->query('SELECT status FROM backup_restores WHERE id=1')->fetchColumn());$done=restore_execution_counts($db);
  test_assert_same(null,$claims->claim(1,1));test_assert_throws(fn()=>$claims->finish($a,new RuntimeException('late error')),App\Services\RestoreExecutionRejected::class);test_assert_same($done,restore_execution_counts($db));
  test_assert_same('completed',$db->query('SELECT status FROM backup_restores WHERE id=1')->fetchColumn());
 },
 'Restore final publication faults retain running claim and rollback every accompanying write'=>static function():void{
  foreach(['service_events','notifications','jobs','audit_logs'] as $table){$app=restore_execution_fixture();$db=$app->db()->pdo();$claims=new App\Services\RestoreExecutionClaims($app);$a=$claims->claim(1,1);$before=restore_execution_counts($db);
   $db->exec("CREATE TRIGGER fail_final BEFORE INSERT ON $table BEGIN SELECT RAISE(ABORT,'final publication fault'); END;");
   test_assert_throws(fn()=>$claims->finish($a,null),RuntimeException::class);test_assert_same($before,restore_execution_counts($db));test_assert_same('running',$db->query('SELECT status FROM backup_restores WHERE id=1')->fetchColumn());test_assert_same($a['claim'],$db->query('SELECT execution_claim FROM backup_restores WHERE id=1')->fetchColumn());test_assert_throws(fn()=>$claims->claim(1,1),App\Services\RestoreExecutionRejected::class);
  }
 },
 'Finalized failed restore retries only without a newer request and obsolete claims cannot finalize'=>static function():void{
  $app=restore_execution_fixture();$db=$app->db()->pdo();$claims=new App\Services\RestoreExecutionClaims($app);$a=$claims->claim(1,1);$claims->finish($a,new RuntimeException('known stopped effects'));
  $b=$claims->claim(1,1);test_assert_true($a['claim']!==$b['claim']);test_assert_throws(fn()=>$claims->finish($a,null),App\Services\RestoreExecutionRejected::class);
  $claims->finish($b,new RuntimeException('known stopped effects'));$db->exec("INSERT INTO backup_restores(id,service_id,backup_id,status) VALUES(2,10,2,'queued')");test_assert_same(null,$claims->claim(1,1));test_assert_true(is_array($claims->claim(2,2)));
 },
 'Legacy running restore is never adopted and foreign completed identity is still rejected'=>static function():void{
  $app=restore_execution_fixture();$db=$app->db()->pdo();$claims=new App\Services\RestoreExecutionClaims($app);
  $db->exec("UPDATE backup_restores SET status='running',execution_claim=NULL");test_assert_throws(fn()=>$claims->claim(1,1),App\Services\RestoreExecutionRejected::class,'automatic takeover');
  $db->exec("UPDATE backup_restores SET status='completed',service_id=20");test_assert_throws(fn()=>$claims->claim(1,1),App\Services\RestoreExecutionRejected::class,'different services');
 },
 'Restore execution unconfirmed admission commit never returns permission to execute'=>static function():void{
  $pdo=new class('sqlite::memory:') extends PDO{public int $commits=0;public function commit():bool{$this->commits++;parent::commit();return false;}};
  $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
  foreach(['services','backups','backup_restores','service_events','notifications','audit_logs','jobs'] as $table){$pdo->exec('CREATE TABLE '.$table.'(id INTEGER PRIMARY KEY)');}
  $effects=0;try{App\Services\RestoreExecutionTransaction::run($pdo,fn()=>$pdo->exec('INSERT INTO backup_restores VALUES(1)'));$effects++;}catch(RuntimeException){}
  test_assert_same(0,$effects);test_assert_same(1,$pdo->commits);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM backup_restores')->fetchColumn());
 },
 'Failed preflight finalization publishes only fixed diagnostics'=>static function():void {
    $app = restore_execution_fixture();
    $pdo = $app->db()->pdo();
    $claims = new App\Services\RestoreExecutionClaims($app);
    $execution = $claims->claim(1, 1);
    test_assert_true(is_array($execution));
    $message = App\Services\RestoreExecutionClaims::EFFECT_FAILED;
    $claims->finish($execution, new RuntimeException('/private/customer-path needs top-secret credentials'));
    test_assert_same($message, $pdo->query('SELECT last_error FROM backup_restores WHERE id = 1')->fetchColumn());
    test_assert_same($message, $pdo->query("SELECT message FROM service_events WHERE event_type = 'backup_restore_failed'")->fetchColumn());
    test_assert_same($message, $pdo->query("SELECT message FROM notifications WHERE event_type = 'backup.restore_failed'")->fetchColumn());
 },
 'Output failure after metadata commit retains the claim and prevents replay'=>static function():void {
    require_once __DIR__ . '/BackupRestoreReplayTest.php';
    backup_restore_replay_fixture(static function ($app, $root): void {
        $pdo = $app->db()->pdo();
        $pdo->exec("INSERT INTO backups (id, service_id, status) VALUES (1, 1, 'queued')");
        seed_restore_replay_backup($app, $root);
        $pdo->exec("UPDATE websites SET name = 'Before restore'");
        $app->output = new class extends Tests\Support\BackupSnapshotBuilder {
            public function syncPublishedOutputForService(int $serviceId): void
            {
                parent::syncPublishedOutputForService($serviceId);
                throw new RuntimeException('/private/customer-path is unavailable');
            }
        };
        $app->backups()->queueRestore(1, 1, null);
        $job = ['payload' => ['backup_restore_id' => 1, 'backup_id' => 1]];
        test_assert_throws(fn () => $app->backups()->handleRestore($job), RuntimeException::class, 'outcome is unconfirmed');
        test_assert_same('Fixture', $pdo->query('SELECT name FROM websites')->fetchColumn());
        $running = $pdo->query('SELECT * FROM backup_restores WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        test_assert_same('running', $running['status']);
        test_assert_same(null, $running['last_error']);
        test_assert_same(64, strlen($running['execution_claim']));
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type IN ('backup_restore_completed','backup_restore_failed')")->fetchColumn());

        $checkedReplay = $job;
        $checkedReplay['payload']['service_id'] = 1;
        $checkedReplay['payload']['recovery_scope'] = App\Services\CheckedBuilderReleaseBackup::SCOPE;
        test_assert_throws(fn () => $app->backups()->handleRestore($checkedReplay), RuntimeException::class, 'Builder content recovery option');
        $pdo->exec("UPDATE websites SET name = 'After partial restore'");
        test_assert_throws(fn () => $app->backups()->handleRestore($job), App\Services\RestoreExecutionRejected::class, 'running or unresolved');
        test_assert_same('After partial restore', $pdo->query('SELECT name FROM websites')->fetchColumn());
        test_assert_same($running, $pdo->query('SELECT * FROM backup_restores WHERE id = 1')->fetch(PDO::FETCH_ASSOC));
        test_assert_same([1], $app->output->synced);
    });
 },
 'A real Builder output write failure cannot report successful restore'=>static function():void {
    require_once __DIR__ . '/BackupRestoreReplayTest.php';
    backup_restore_replay_fixture(static function ($app, $root): void {
        $pdo = $app->db()->pdo();
        $pdo->exec("INSERT INTO backups (id, service_id, status) VALUES (1, 1, 'queued')");
        seed_restore_replay_backup($app, $root);
        $pdo->exec("UPDATE websites SET name = 'Before restore'");
        $context = $app->services()->forAdmin(1);
        $context['builder_enabled'] = 1;
        $context['website']['builder_enrolled'] = 1;
        $app->services()->servicesById[1] = $context;
        $app->output = new class ($app) extends Tests\Support\BackupSnapshotBuilder {
            public function __construct(private readonly App\Application $app) {}
            public function syncPublishedOutputForService(int $serviceId): void
            {
                parent::syncPublishedOutputForService($serviceId);
                (new App\Services\BuilderService($this->app))->syncPublishedOutputForService($serviceId);
            }
        };

        $index = $root . '/service-1/public/index.html';
        $pdo->sqliteCreateFunction('obstruct_restore_index', static function () use ($index): int {
            test_assert_true(unlink($index));
            test_assert_true(mkdir($index));
            return 1;
        });
        $pdo->exec("CREATE TRIGGER obstruct_output AFTER UPDATE OF name ON websites
            WHEN NEW.name = 'Fixture' BEGIN SELECT obstruct_restore_index(); END");
        $app->backups()->queueRestore(1, 1, null);
        $job = ['payload' => ['backup_restore_id' => 1, 'backup_id' => 1]];

        // Keep PHP warnings as warnings so the application must detect a false write result.
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            test_assert_throws(fn () => $app->backups()->handleRestore($job), RuntimeException::class, 'outcome is unconfirmed');
        } finally {
            restore_error_handler();
        }

        test_assert_same('Fixture', $pdo->query('SELECT name FROM websites')->fetchColumn());
        test_assert_true(is_dir($index));
        test_assert_same('running', $pdo->query('SELECT status FROM backup_restores WHERE id = 1')->fetchColumn());
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type = 'backup_restore_completed'")->fetchColumn());
        test_assert_throws(fn () => $app->backups()->handleRestore($job), App\Services\RestoreExecutionRejected::class, 'running or unresolved');
        test_assert_same([1], $app->output->synced);
    });
 },
 'Worker finalization failure cannot enter effect-failure path or rerun completed output'=>static function():void{
  $root=sys_get_temp_dir().'/sitecritter-finalize-fault-'.bin2hex(random_bytes(8));mkdir($root.'/service-1/public',0700,true);
  try{$app=new Tests\Support\BackupSnapshotApplication($root);$db=$app->db()->pdo();$snapshot=['service'=>['id'=>1],'website'=>['name'=>'Applied','site_path'=>$root.'/service-1/public','publish_status'=>'draft','published_at'=>null,'theme'=>[],'pages'=>[]]];$bytes=json_encode($snapshot,JSON_THROW_ON_ERROR);$path=$root.'/backups/service-1/backup-1.json';mkdir(dirname($path),0700,true);file_put_contents($path,$bytes);
   $q=$db->prepare("INSERT INTO backups(id,service_id,status,storage_path,content_summary_json) VALUES(1,1,'completed',:path,:summary)");$q->execute(['path'=>$path,'summary'=>json_encode(['has_website'=>true,'integrity'=>['sha256'=>hash('sha256',$bytes),'size_bytes'=>strlen($bytes)]],JSON_THROW_ON_ERROR)]);
   $app->backups()->queueRestore(1,1,null);$db->exec("CREATE TRIGGER reject_completion BEFORE INSERT ON service_events WHEN NEW.event_type='backup_restore_completed' BEGIN SELECT RAISE(ABORT,'completion failure'); END;");
   $job=['payload'=>['backup_restore_id'=>1,'backup_id'=>1]];test_assert_throws(fn()=>$app->backups()->handleRestore($job),RuntimeException::class);
   test_assert_same([1],$app->output->synced);test_assert_same('running',$db->query('SELECT status FROM backup_restores')->fetchColumn());test_assert_same(0,(int)$db->query("SELECT COUNT(*) FROM service_events WHERE event_type='backup_restore_failed'")->fetchColumn());
   test_assert_throws(fn()=>$app->backups()->handleRestore($job),App\Services\RestoreExecutionRejected::class);test_assert_same([1],$app->output->synced);
  }finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $item){$item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname());}rmdir($root);}
 },
];
