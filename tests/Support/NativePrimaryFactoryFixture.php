<?php
declare(strict_types=1);
require_once __DIR__.'/FrontendPrimaryFixture.php';
require_once dirname(__DIR__,2).'/native/current-authority.php';
require_once dirname(__DIR__,2).'/native/current-fpm.php';
require_once dirname(__DIR__,2).'/native/current-admission.php';
require_once dirname(__DIR__,2).'/native/conditional-acceptance.php';
require_once dirname(__DIR__,2).'/native/sql-bridge.php';
require_once dirname(__DIR__,2).'/native/frontend-bridge.php';

// Virtual metadata only. No files under /etc or /usr, accounts, credentials,
// connections, grants or settings are created. SQLite adapts metadata SELECTs.
class NativeFactoryFixturePDO extends FrontendInventoryFixturePDO
{
    public array $grants=[];
    public ?string $activeRole=null;
    public ?Closure $afterMetadata=null;
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false
    {
        $metadata=true;
        if ($query==='SELECT CURRENT_ROLE()') { $query='SELECT '.($this->activeRole===null?'NULL':$this->quote($this->activeRole)); }
        elseif ($query==='SHOW GRANTS FOR CURRENT_USER') { $query=implode(' UNION ALL ',array_map(fn($grant)=>'SELECT '.$this->quote($grant),$this->grants)); }
        elseif ($query==='SHOW GRANTS FOR PUBLIC') { $query="SELECT 'GRANT USAGE ON *.* TO PUBLIC'"; }
        else { $metadata=false; }
        $result=parent::query($query,$fetchMode,...$args);
        if ($metadata && $this->afterMetadata!==null) { ($this->afterMetadata)(); }
        return $result;
    }
}
function native_factory_fixture_pdo(): NativeFactoryFixturePDO
{
    $pdo=new NativeFactoryFixturePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STATEMENT_CLASS=>[FrontendInventoryFixtureStatement::class]]);
    return $pdo;
}
final class NativeFactoryFixtureIO implements SiteCritter\Native\NativePrimaryIO
{
    public array $data=[];
    public array $paths=[];
    public array $accounts=[];
    public array $process=['uid'=>1002,'gid'=>1002,'groups'=>[1002,2001,2002]];
    public ?Closure $onRead=null;
    public function __construct(string $identity='primary',string $role='db')
    {
        $root=dirname(__DIR__,2);$files=[];
        foreach (SiteCritter\Native\NativePrimaryFactory::FILES as $name) { $path='/usr/lib/sitecritter/native/'.$name;$this->paths[$path]=$root.'/native/'.$name;$this->data[$path]=file_get_contents($this->paths[$path]);$files[$name]=hash('sha256',$this->data[$path]); }
        $config=['version'=>1,'enabled'=>true,'mode'=>'accepted-native-source','db_uid'=>1002,'admission_uid'=>1003,'control_gid'=>2001,'readiness_gid'=>2002,'control_plane_host'=>'panel.control.invalid','max_services'=>4];
        $this->data['/etc/sitecritter/native.json']=SiteCritter\Native\FrontendSourceBridge::canonical($config);
        $db=['database'=>'synthetic_fixture','user'=>$role==='db'?'sitecritter_native':'sitecritter_admission','password'=>'opaque-synthetic-test-token-'.$identity];
        $this->data['/etc/sitecritter/native-'.$role.'-db.json']=SiteCritter\Native\FrontendSourceBridge::canonical($db);
        $this->data['/etc/sitecritter/native.accepted.json']=SiteCritter\Native\FrontendSourceBridge::canonical(['version'=>1,'purpose'=>'native-runtime-acceptance','config_sha256'=>hash('sha256',$this->data['/etc/sitecritter/native.json']),'files'=>$files,'db_configs'=>[$role=>hash('sha256',$this->data['/etc/sitecritter/native-'.$role.'-db.json'])]]);
        if ($role==='admission') { $this->process=['uid'=>1003,'gid'=>1003,'groups'=>[1003,2002]]; }
        $bodies=[];
        foreach (SiteCritter\Native\NativeFrontendSourceFactory::FILES as $name) {
            $path=SiteCritter\Native\NativeFrontendSourceFactory::BUNDLE.'/'.$name;
            $this->paths[$path]=$root.(str_starts_with($name,'Apache')||$name==='RuntimeTarget.php'?'/src/Hosting/':'/native/').$name;
            $this->data[$path]=file_get_contents($this->paths[$path]);$bodies[$name]=hash('sha256',$this->data[$path]);
        }
        $profile=['version'=>1,'panel_host'=>'panel.control.invalid','panel_public'=>'/panel/app/public','panel_socket'=>'/run/sitecritter-panel/control.sock'];
        $this->data['/etc/sitecritter/frontend-source-profile.json']=SiteCritter\Native\FrontendSourceBridge::canonical($profile);
        $this->data['/etc/sitecritter/frontend-source.accepted.json']=SiteCritter\Native\FrontendSourceBridge::canonical(['version'=>1,'purpose'=>'disabled-apache-source-staging','revision'=>1,'files'=>$bodies,'profile_sha256'=>hash('sha256',$this->data['/etc/sitecritter/frontend-source-profile.json'])]);
    }
    public function file(string $path,int $mode=0644,?int $gid=null): string
    {
        if ($this->onRead!==null) { ($this->onRead)($path); }
        if (!isset($this->data[$path])||$mode!==(str_ends_with($path,'-db.json')?0640:0644)||($gid!==null && $gid!==$this->process['gid'])) { throw new RuntimeException('synthetic_metadata'); }
        return $this->data[$path];
    }
    public function identity(): array { return $this->process; }
    public function account(string $name): array { return $this->accounts[$name]??($name==='sitecritter-native-db'?['uid'=>1002,'gid'=>1002]:['uid'=>1003,'gid'=>1003]); }
    public function codePath(string $fixedPath): string { return $this->paths[$fixedPath]??throw new RuntimeException('synthetic_path'); }
}
final class NativeFactoryFixtureConnector implements SiteCritter\Native\NativePrimaryConnector
{
    public int $calls=0;
    public function __construct(private readonly PDO $pdo) {}
    public function connect(array $db): PDO { $this->calls++;return $this->pdo; }
}
function native_factory_fixture_context(NativeFactoryFixturePDO $pdo,?NativeFactoryFixtureIO $io=null): array
{
    $io??=new NativeFactoryFixtureIO();$db=json_decode($io->data['/etc/sitecritter/native-'.($io->process['uid']===1002?'db':'admission').'-db.json'],true,16,JSON_THROW_ON_ERROR);$pdo->grants=[];
    foreach (['services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance'] as $table) {
        $privilege=$io->process['uid']===1002?($table==='hosting_admission_acceptance'?'SELECT, INSERT, UPDATE':($table==='hosting_admission_fences'?'SELECT, UPDATE':'SELECT')):'SELECT';
        $pdo->grants[]='GRANT '.$privilege.' ON `synthetic_fixture`.`'.$table.'` TO `'.$db['user'].'`@`localhost`';
    }
    $connector=new NativeFactoryFixtureConnector($pdo);$factory=new SiteCritter\Native\NativePrimaryFactory($io,$connector);
    return [$factory->open(),$io,$connector];
}
