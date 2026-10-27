<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use PDO;
use RuntimeException;

/** Pure grant validator. No privilege creation or mutation. Unknown forms deny. */
final class NativeGrantPolicy
{
    /**
     * @param array<mixed> $grants
     * @param array<mixed> $public
     */
    public static function validate(array $grants,array $public,string $database,string $user,string $role): void
    {
        if (!in_array($role,['db','admission'],true)) { throw new RuntimeException('native_grants'); }
        $tables=['services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance'];$seen=[];
        foreach ($public as $grant) { if (!is_string($grant)||preg_match('/\AGRANT USAGE ON \*\.\* TO PUBLIC\z/D',$grant)!==1) { throw new RuntimeException('native_grants'); } }
        foreach ($grants as $grant) {
            if (!is_string($grant)) { throw new RuntimeException('native_grants'); }
            if (preg_match('/\AGRANT USAGE ON \*\.\* TO [`\x27]'.preg_quote($user,'/').'[`\x27]@[`\x27]localhost[`\x27](?: IDENTIFIED BY PASSWORD \x27[^\x27]*\x27)?\z/D',$grant)===1) { continue; }
            if (preg_match('/\AGRANT ([A-Z, ]+) ON `'.preg_quote($database,'/').'`\.`([a-z_]+)` TO [`\x27]'.preg_quote($user,'/').'[`\x27]@[`\x27]localhost[`\x27]\z/D',$grant,$m)!==1||!in_array($m[2],$tables,true)) { throw new RuntimeException('native_grants'); }
            foreach (explode(', ',$m[1]) as $privilege) {
                if ($privilege!=='SELECT'&& !($role==='db'&&(($m[2]==='hosting_admission_acceptance'&&in_array($privilege,['INSERT','UPDATE'],true))||($m[2]==='hosting_admission_fences'&&$privilege==='UPDATE')))) { throw new RuntimeException('native_grants'); }
                $seen[$m[2]][$privilege]=true;
            }
        }
        foreach ($tables as $table) { if (!isset($seen[$table]['SELECT'])) { throw new RuntimeException('native_grants'); } }
        if ($role==='db') { foreach (['hosting_admission_acceptance'=>['INSERT','UPDATE'],'hosting_admission_fences'=>['UPDATE']] as $table=>$privileges) {
            foreach ($privileges as $privilege) { if (!isset($seen[$table][$privilege])) { throw new RuntimeException('native_grants'); } }
        } }
    }
}

/** Fixed protected Python client; verifies actual kernel peer and root lease. */
final class ProtectedRootReadiness implements RootReadiness
{
    public function __construct(private readonly PDO $pdo) {}
    public function refresh(int $jobId,int $attemptId): array
    {
        $q=$this->pdo->prepare('SELECT h.service_id FROM hosting_admission_acceptance h JOIN hosting_admission_fences f ON f.service_id=h.service_id AND f.intent_epoch=h.intent_epoch AND f.generation_floor=h.generation WHERE h.job_id=:job AND h.attempt_id=:attempt');
        $q->execute(['job'=>$jobId,'attempt'=>$attemptId]);$operation=$q->fetchColumn()===false?'refresh':'renew';
        $child=proc_open(['/usr/bin/python3.12','-I','-S','-B','/usr/lib/sitecritter/native/control_plane.py','client',$operation,(string)$jobId,(string)$attemptId],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/sbin:/usr/bin','LANG'=>'C']);
        if (!is_resource($child)) { throw new RuntimeException('native_root_unconfirmed'); }
        try {
            fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$raw='';$errors='';$deadline=hrtime(true)+4_500_000_000;
            do {
                $raw.=(string)stream_get_contents($pipes[1],4097-strlen($raw));$errors.=(string)stream_get_contents($pipes[2],4097-strlen($errors));
                if (strlen($raw)>4096||strlen($errors)>4096||hrtime(true)>$deadline) { throw new RuntimeException('native_root_unconfirmed'); }
                $status=proc_get_status($child);if (!$status['running']) { break; }usleep(1000);
            } while (true);
            if ($status['exitcode']!==0) { throw new RuntimeException('native_root_unconfirmed'); }
            $binding=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            if (!is_array($binding)) { throw new RuntimeException('native_root_unconfirmed'); }return $binding;
        } finally {
            if (proc_get_status($child)['running']) { proc_terminate($child,9); }
            fclose($pipes[1]);fclose($pipes[2]);proc_close($child);
        }
    }
}

final class NativeSqlBridge
{
    public function __construct(private readonly PDO $pdo,private readonly string $role,private readonly string $host,private readonly int $maximum,private readonly RootReadiness $root) {}
    /**
     * @param array<mixed> $request
     * @return array<mixed>
     */
    public function dispatch(array $request): array
    {
        $operation=$request['operation']??null;$keys=array_keys($request);sort($keys);
        if (($request['version']??null)!==1||!is_string($operation)||$this->pdo->inTransaction()) { throw new RuntimeException('native_sql'); }
        if ($this->role==='admission') {
            if ($operation!=='admit') { throw new RuntimeException('native_sql'); }return (new CurrentAdmissionAuthority($this->pdo,$this->host))->current($request);
        }
        if ($this->role!=='db') { throw new RuntimeException('native_sql'); }
        if ($operation==='candidates') {
            if ($keys!==['operation','version']||$this->maximum<1||$this->maximum>64) { throw new RuntimeException('native_sql'); }
            $limit=$this->maximum+1;
            $q=$this->pdo->query("SELECT j.id AS job_id,a.id AS attempt_id FROM services s JOIN customers c ON c.id=s.customer_id
                JOIN jobs j ON CAST(JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) AS UNSIGNED)=s.id
                JOIN job_attempts a ON a.job_id=j.id
                WHERE s.service_type='website_hosting' AND (s.status='active' OR (s.status='runtime_ready' AND j.type='service.provision')) AND c.status='active' AND s.billing_status IN ('paid','current')
                AND s.parent_hold_service_id IS NULL AND (s.suspension_reason IS NULL OR s.suspension_reason='')
                AND j.type IN ('service.provision','service.reactivate') AND j.status='completed' AND a.status='completed'
                AND a.id=(SELECT MAX(a2.id) FROM job_attempts a2 WHERE a2.job_id=j.id)
                AND j.id=(SELECT MAX(j2.id) FROM jobs j2 WHERE j2.type IN ('service.provision','service.suspend','service.reactivate') AND CAST(JSON_UNQUOTE(JSON_EXTRACT(j2.payload_json,'$.service_id')) AS UNSIGNED)=s.id)
                ORDER BY s.id LIMIT $limit");
            if (!$q) { throw new RuntimeException('native_sql'); }$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$row) { foreach (['job_id','attempt_id'] as $key) { $id=filter_var($row[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if ($id===false) { throw new RuntimeException('native_sql'); }$row[$key]=$id; } }unset($row);return $rows;
        }
        if ($keys!==['attempt_id','job_id','operation','version']||!is_int($request['job_id'])||!is_int($request['attempt_id'])||$request['job_id']<1||$request['attempt_id']<1) { throw new RuntimeException('native_sql'); }
        if ($operation==='prepare') { return (new CurrentPreparationAuthority($this->pdo))->current($request); }
        if (in_array($operation,['start','stop','refresh'],true)) { return (new CurrentFpmAuthority($this->pdo))->current($request['job_id'],$request['attempt_id'],$operation); }
        if ($operation==='publish') { return (new ConditionalAdmissionAcceptance($this->pdo,$this->root,true))->publish($request['job_id'],$request['attempt_id']); }
        throw new RuntimeException('native_sql');
    }
}

/** No app bootstrap, environment credentials, caller paths or executable inputs. */
function native_bridge_file(string $path,int $mode,?int $gid=null): string
{
    $current='';$parts=explode('/',ltrim($path,'/'));
    foreach ($parts as $index=>$part) {
        $current.='/'.$part;$info=lstat($current);
        if (!$info||is_link($current)||$info['uid']!==0||($info['mode']&0022)!==0) { throw new RuntimeException('native_disabled'); }
        if ($index===count($parts)-1&&(($info['mode']&0170000)!==0100000||($info['mode']&0777)!==$mode||$info['nlink']!==1||$info['size']>262144||($gid!==null&&$info['gid']!==$gid))) { throw new RuntimeException('native_disabled'); }
    }
    $raw=file_get_contents($path);if (!is_string($raw)) { throw new RuntimeException('native_disabled'); }return $raw;
}

if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) {
    try {
        if (__FILE__!=='/usr/lib/sitecritter/native/sql-bridge.php'||!function_exists('posix_geteuid')||!function_exists('proc_open')) { throw new RuntimeException('native_disabled'); }
        $raw=native_bridge_file('/etc/sitecritter/native.json',0644);$config=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        $accepted=json_decode(native_bridge_file('/etc/sitecritter/native.accepted.json',0644),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($config)||!is_array($accepted)||($config['enabled']??null)!==true||($config['version']??null)!==1||($config['mode']??null)!=='accepted-native-source'
            ||($accepted['purpose']??null)!=='native-runtime-acceptance'||($accepted['config_sha256']??null)!==hash('sha256',$raw)) { throw new RuntimeException('native_disabled'); }
        $role=posix_geteuid()===($config['db_uid']??null)?'db':(posix_geteuid()===($config['admission_uid']??null)?'admission':'');
        if ($role==='') { throw new RuntimeException('native_disabled'); }$account=posix_getpwnam($role==='db'?'sitecritter-native-db':'sitecritter-admission');
        if (!$account||$account['uid']!==posix_geteuid()||$account['gid']!==posix_getegid()) { throw new RuntimeException('native_disabled'); }
        $allowedGroups=[$account['gid'],$config['readiness_gid']];if ($role==='db') { $allowedGroups[]=$config['control_gid']; }
        $groups=posix_getgroups();if ($groups===false) { throw new RuntimeException('native_disabled'); }
        foreach ($groups as $group) { if (!in_array($group,$allowedGroups,true)) { throw new RuntimeException('native_disabled'); } }
        foreach (['current-authority.php','current-admission.php','current-fpm.php','conditional-acceptance.php','sql-bridge.php'] as $name) {
            if (($accepted['files'][$name]??null)!==hash('sha256',native_bridge_file('/usr/lib/sitecritter/native/'.$name,0644))) { throw new RuntimeException('native_disabled'); }
        }
        $dbRaw=native_bridge_file('/etc/sitecritter/native-'.$role.'-db.json',0640,$account['gid']);
        if (($accepted['db_configs'][$role]??null)!==hash('sha256',$dbRaw)) { throw new RuntimeException('native_disabled'); }
        $db=json_decode($dbRaw,true,16,JSON_THROW_ON_ERROR);$keys=is_array($db)?array_keys($db):[];sort($keys);
        if ($keys!==['database','password','user']||!is_string($db['database'])||preg_match('/\A[a-zA-Z0-9_]{1,64}\z/D',$db['database'])!==1
            ||$db['user']!==($role==='db'?'sitecritter_native':'sitecritter_admission')||!is_string($db['password'])||$db['password']==='') { throw new RuntimeException('native_disabled'); }
        foreach (['current-authority.php','current-admission.php','current-fpm.php','conditional-acceptance.php'] as $name) { require __DIR__.'/'.$name; }
        $pdo=new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname='.$db['database'].';charset=utf8mb4',$db['user'],$db['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>1]);
        $roles=$pdo->query('SELECT CURRENT_ROLE()');if (!$roles||$roles->fetchColumn()!==null) { throw new RuntimeException('native_grants'); }
        $q=$pdo->query('SHOW GRANTS FOR CURRENT_USER');$public=$pdo->query('SHOW GRANTS FOR PUBLIC');
        if (!$q||!$public) { throw new RuntimeException('native_grants'); }
        NativeGrantPolicy::validate($q->fetchAll(PDO::FETCH_COLUMN),$public->fetchAll(PDO::FETCH_COLUMN),$db['database'],$db['user'],$role);
        $input=stream_get_contents(STDIN,4097);if (!is_string($input)||strlen($input)>4096) { throw new RuntimeException('native_sql'); }
        $request=json_decode($input,true,16,JSON_THROW_ON_ERROR);if (!is_array($request)) { throw new RuntimeException('native_sql'); }
        echo json_encode((new NativeSqlBridge($pdo,$role,(string)$config['control_plane_host'],(int)$config['max_services'],new ProtectedRootReadiness($pdo)))->dispatch($request),JSON_THROW_ON_ERROR);
    } catch (\Throwable) { fwrite(STDERR,"Native SQL unavailable.\n");exit(78); }
}
