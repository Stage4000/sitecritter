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
    public static function validate(array $grants,array $public,string $database,string $user,string $role,string $policy='legacy-v1'): void
    {
        $trialPolicies=['legacy-trial-v1'=>'legacy-v1','activation-read-trial-v1'=>'activation-read-v1',
            'activation-admission-trial-v1'=>'activation-admission-v2'];
        $trial=isset($trialPolicies[$policy]);
        if ($trial) { $policy=$trialPolicies[$policy]; }
        $policyRoles=[
            'legacy-v1'=>['db','admission'],
            'activation-read-v1'=>['db','frontend'],
            'activation-admission-v2'=>['admission'],
        ];
        if (!isset($policyRoles[$policy])||!in_array($role,$policyRoles[$policy],true)) {
            throw new RuntimeException('native_grants');
        }
        $tables=['services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance'];
        if ($policy==='activation-read-v1') { $tables=[...$tables,'hosting_frontend_activations','hosting_frontend_activation_notices']; }
        if ($policy==='activation-admission-v2') { $tables[]='hosting_frontend_activations'; }
        if ($trial) { $tables=[...$tables,'signup_trial_enrollments','subscriptions','service_events']; }
        $seen=[];
        foreach ($public as $grant) { if (!is_string($grant)||preg_match('/\AGRANT USAGE ON \*\.\* TO PUBLIC\z/D',$grant)!==1) { throw new RuntimeException('native_grants'); } }
        foreach ($grants as $grant) {
            if (!is_string($grant)) { throw new RuntimeException('native_grants'); }
            if (preg_match('/\AGRANT USAGE ON \*\.\* TO [`\x27]'.preg_quote($user,'/').'[`\x27]@[`\x27]localhost[`\x27](?: IDENTIFIED BY PASSWORD \x27[^\x27]*\x27)?\z/D',$grant)===1) { continue; }
            if (preg_match('/\AGRANT ([A-Z, ]+) ON `'.preg_quote($database,'/').'`\.`([a-z_]+)` TO [`\x27]'.preg_quote($user,'/').'[`\x27]@[`\x27]localhost[`\x27]\z/D',$grant,$m)!==1||!in_array($m[2],$tables,true)) { throw new RuntimeException('native_grants'); }
            foreach (explode(', ',$m[1]) as $privilege) {
                if ($privilege!=='SELECT'&& !($policy==='legacy-v1'&&$role==='db'&&(($m[2]==='hosting_admission_acceptance'&&in_array($privilege,['INSERT','UPDATE'],true))||($m[2]==='hosting_admission_fences'&&$privilege==='UPDATE')))) { throw new RuntimeException('native_grants'); }
                $seen[$m[2]][$privilege]=true;
            }
        }
        foreach ($tables as $table) { if (!isset($seen[$table]['SELECT'])) { throw new RuntimeException('native_grants'); } }
        if ($policy==='legacy-v1'&&$role==='db') { foreach (['hosting_admission_acceptance'=>['INSERT','UPDATE'],'hosting_admission_fences'=>['UPDATE']] as $table=>$privileges) {
            foreach ($privileges as $privilege) { if (!isset($seen[$table][$privilege])) { throw new RuntimeException('native_grants'); } }
        } }
    }
}

/** Fixed protected Python client; verifies actual kernel peer and root lease. */
function native_root_readiness(PDO $pdo): RootReadiness
{
    // Declare the interface implementation only after the caller loaded the
    // independently pinned conditional-acceptance source.
    return new class($pdo) implements RootReadiness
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
    };
}

final class NativeSqlBridge
{
    public function __construct(private readonly PDO $pdo,private readonly string $role,private readonly string $host,private readonly int $maximum,private readonly RootReadiness $root,private readonly string $admissionPolicy='legacy-v1') {}
    /**
     * @param array<mixed> $request
     * @return array<mixed>
     */
    public function dispatch(array $request): array
    {
        $trialPolicies=['legacy-trial-v1'=>'legacy-v1','activation-read-trial-v1'=>'activation-read-v1',
            'activation-admission-trial-v1'=>'activation-admission-v2'];
        $trial=isset($trialPolicies[$this->admissionPolicy]);
        $policy=$trialPolicies[$this->admissionPolicy]??$this->admissionPolicy;
        $operation=$request['operation']??null;$keys=array_keys($request);sort($keys);
        if (($request['version']??null)!==1||!is_string($operation)||$this->pdo->inTransaction()) { throw new RuntimeException('native_sql'); }
        if ($this->role==='admission') {
            $authority=new CurrentAdmissionAuthority($this->pdo,$this->host,$trial);
            if ($policy==='activation-admission-v2'&&$operation==='admit-activated') {
                $request['operation']='admit';
                return $authority->currentActivated($request);
            }
            if ($policy!=='legacy-v1'||$operation!=='admit') { throw new RuntimeException('native_sql'); }
            return $authority->current($request);
        }
        if ($this->role!=='db') { throw new RuntimeException('native_sql'); }
        if ($operation==='candidates') {
            if ($keys!==['operation','version']||$this->maximum<1||$this->maximum>64) { throw new RuntimeException('native_sql'); }
            $limit=$this->maximum+1;
            $trialProjection=$trial?",s.id AS service_id,s.customer_id,s.billing_status,j.payload_json".TrialEntitlement::projectionSql():'';
            $billing=$trial?"('paid','current','trialing')":"('paid','current')";
            $q=$this->pdo->query("SELECT j.id AS job_id,a.id AS attempt_id".$trialProjection." FROM services s JOIN customers c ON c.id=s.customer_id
                JOIN jobs j ON CAST(JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) AS UNSIGNED)=s.id
                JOIN job_attempts a ON a.job_id=j.id
                WHERE s.service_type='website_hosting' AND (s.status='active' OR (s.status='runtime_ready' AND j.type='service.provision')) AND c.status='active' AND s.billing_status IN $billing
                AND s.parent_hold_service_id IS NULL AND (s.suspension_reason IS NULL OR s.suspension_reason='')
                AND j.type IN ('service.provision','service.reactivate') AND j.status='completed' AND a.status='completed'
                AND a.id=(SELECT MAX(a2.id) FROM job_attempts a2 WHERE a2.job_id=j.id)
                AND j.id=(SELECT MAX(j2.id) FROM jobs j2 WHERE j2.type IN ('service.provision','service.suspend','service.reactivate') AND CAST(JSON_UNQUOTE(JSON_EXTRACT(j2.payload_json,'$.service_id')) AS UNSIGNED)=s.id)
                ORDER BY s.id LIMIT $limit");
            if (!$q) { throw new RuntimeException('native_sql'); }$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            $result=[];
            foreach ($rows as $row) {
                foreach (['job_id','attempt_id'] as $key) { $id=filter_var($row[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if ($id===false) { throw new RuntimeException('native_sql'); }$row[$key]=$id; }
                if ($trial&&$row['billing_status']==='trialing') {
                    if (!is_string($row['payload_json'])||strlen($row['payload_json'])>4096) { throw new RuntimeException('native_sql'); }
                    $payload=json_decode($row['payload_json'],true,16,JSON_THROW_ON_ERROR);
                    if (!is_array($payload)||!TrialEntitlement::allows($row['trial_entitlement_json'],(int)$row['service_id'],
                        (int)$row['customer_id'],$row['job_id'],$payload['trial_terms_sha256']??null)) { continue; }
                }
                $result[]=['job_id'=>$row['job_id'],'attempt_id'=>$row['attempt_id']];
            }
            // Never silently truncate a bounded inventory because rejected trials
            // occupied the lookahead. A fresh operator check is safer than omission.
            if ($trial&&count($rows)>$this->maximum) { throw new RuntimeException('native_sql_inventory_limit'); }
            return $result;
        }
        if ($keys!==['attempt_id','job_id','operation','version']||!is_int($request['job_id'])||!is_int($request['attempt_id'])||$request['job_id']<1||$request['attempt_id']<1) { throw new RuntimeException('native_sql'); }
        if ($operation==='prepare') { return (new CurrentPreparationAuthority($this->pdo,$trial))->current($request); }
        if (in_array($operation,['start','stop','refresh'],true)) { return (new CurrentFpmAuthority($this->pdo,$trial))->current($request['job_id'],$request['attempt_id'],$operation); }
        if ($operation==='publish') { return (new ConditionalAdmissionAcceptance($this->pdo,$this->root,true,'/var/lib/sitecritter/tenants',$trial))->publish($request['job_id'],$request['attempt_id']); }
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

/** Trusted constructor seams for owned synthetic fixtures; never request fields. */
interface NativePrimaryIO
{
    public function file(string $path,int $mode=0644,?int $gid=null): string;
    /** @return array{uid:int,gid:int,groups:list<int>} */
    public function identity(): array;
    /** @return array{uid:int,gid:int} */
    public function account(string $name): array;
    public function codePath(string $fixedPath): string;
}
final class LocalNativePrimaryIO implements NativePrimaryIO
{
    public function file(string $path,int $mode=0644,?int $gid=null): string { return native_bridge_file($path,$mode,$gid); }
    public function identity(): array
    {
        if (!function_exists('posix_geteuid')||!function_exists('proc_open')) { throw new RuntimeException('native_disabled'); }
        $groups=posix_getgroups();if ($groups===false) { throw new RuntimeException('native_disabled'); }
        return ['uid'=>posix_geteuid(),'gid'=>posix_getegid(),'groups'=>$groups];
    }
    public function account(string $name): array
    {
        $account=posix_getpwnam($name);if (!$account) { throw new RuntimeException('native_disabled'); }
        return ['uid'=>$account['uid'],'gid'=>$account['gid']];
    }
    public function codePath(string $fixedPath): string { return $fixedPath; }
}
interface NativePrimaryConnector
{
    /** @param array{database:string,user:string,password:string} $db */
    public function connect(array $db): PDO;
}
final class LocalNativePrimaryConnector implements NativePrimaryConnector
{
    public function connect(array $db): PDO
    {
        return new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname='.$db['database'].';charset=utf8mb4',$db['user'],$db['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>1]);
    }
}
final class NativePrimaryContext
{
    /** Source identity is the verified DB-config byte hash, not live-host proof.
     * @param array<mixed> $config
     * @param array<mixed> $accepted
     * @param list<array{path:string,mode:int,gid:?int,sha256:string}> $anchors
     */
    public function __construct(public readonly PDO $pdo,public readonly string $role,public readonly array $config,
        public readonly array $accepted,public readonly string $sourceSha256,private readonly NativePrimaryIO $io,private readonly array $anchors,private readonly string $database,private readonly string $user) {}
    public function grantPolicy(): string
    {
        if ($this->role==='admission'&&($this->config['admission_policy']??null)==='activation-v2') { return $this->trialEntitlements()?'activation-admission-trial-v1':'activation-admission-v2'; }
        $policy=$this->role==='frontend'?'activation-read-v1':($this->config['grant_policy']??'legacy-v1');
        if (!is_string($policy)||!in_array($policy,['legacy-v1','activation-read-v1'],true)) { throw new RuntimeException('native_grants'); }
        return $this->trialEntitlements()?($policy==='legacy-v1'?'legacy-trial-v1':'activation-read-trial-v1'):$policy;
    }
    /** Only protected, hashed installation configuration may opt native readers in. */
    public function trialEntitlements(): bool
    {
        if (!array_key_exists('trial_entitlements_version',$this->config)) { return false; }
        if ($this->config['trial_entitlements_version']!==1) { throw new RuntimeException('native_trial_policy'); }
        return true;
    }
    public function assertCurrent(): void
    {
        foreach ($this->anchors as $anchor) {
            if (hash('sha256',$this->io->file($anchor['path'],$anchor['mode'],$anchor['gid']))!==$anchor['sha256']) { throw new RuntimeException('native_primary_changed'); }
        }
        $identity=$this->io->identity();$account=$this->io->account($this->role==='db'?'sitecritter-native-db':($this->role==='frontend'?'sitecritter-frontend-read':'sitecritter-admission'));
        $allowed=[$account['gid'],$this->config['readiness_gid']];if ($this->role==='db') { $allowed[]=$this->config['control_gid']; }
        if ($identity['uid']!==$this->config[$this->role.'_uid']||$account['uid']!==$identity['uid']||$account['gid']!==$identity['gid']) { throw new RuntimeException('native_primary_identity'); }
        foreach ([$this->config['readiness_gid'],...($this->role==='db'?[$this->config['control_gid']]:[])] as $group) { if (!in_array($group,$identity['groups'],true)) { throw new RuntimeException('native_primary_groups'); } }
        foreach ($identity['groups'] as $group) { if (!in_array($group,$allowed,true)) { throw new RuntimeException('native_primary_groups'); } }
        if ($this->inTransaction()) { throw new RuntimeException('native_primary_snapshot'); }
        $roles=$this->pdo->query('SELECT CURRENT_ROLE()');$grants=$this->pdo->query('SHOW GRANTS FOR CURRENT_USER');$public=$this->pdo->query('SHOW GRANTS FOR PUBLIC');
        if (!$roles||$roles->fetchColumn()!==null||!$grants||!$public) { throw new RuntimeException('native_grants'); }
        NativeGrantPolicy::validate($grants->fetchAll(PDO::FETCH_COLUMN),$public->fetchAll(PDO::FETCH_COLUMN),$this->database,$this->user,$this->role,$this->grantPolicy());
        if ($this->inTransaction()||$this->io->identity()!==$identity) { throw new RuntimeException('native_primary_changed'); }
        foreach ($this->anchors as $anchor) { if (hash('sha256',$this->io->file($anchor['path'],$anchor['mode'],$anchor['gid']))!==$anchor['sha256']) { throw new RuntimeException('native_primary_changed'); } }
    }
    /** @phpstan-impure Reads mutable connection state; metadata queries may change it. */
    private function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }
}
final class NativePrimaryFactory
{
    public const FILES=['trial-entitlement.php','current-authority.php','current-admission.php','current-fpm.php','conditional-acceptance.php','sql-bridge.php','frontend-activation.php'];
    private readonly NativePrimaryIO $io;
    private readonly NativePrimaryConnector $connector;
    public function __construct(?NativePrimaryIO $io=null,?NativePrimaryConnector $connector=null)
    { $this->io=$io??new LocalNativePrimaryIO();$this->connector=$connector??new LocalNativePrimaryConnector(); }
    public function open(): NativePrimaryContext
    {
        $anchors=[];
        $read=function(string $path,int $mode=0644,?int $gid=null) use(&$anchors): string {
            $raw=$this->io->file($path,$mode,$gid);$anchors[]=['path'=>$path,'mode'=>$mode,'gid'=>$gid,'sha256'=>hash('sha256',$raw)];return $raw;
        };
        $raw=$read('/etc/sitecritter/native.json');$config=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        $accepted=json_decode($read('/etc/sitecritter/native.accepted.json'),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($config)||!is_array($accepted)||($config['enabled']??null)!==true||($config['version']??null)!==1||($config['mode']??null)!=='accepted-native-source'
            ||($accepted['version']??null)!==1||($accepted['purpose']??null)!=='native-runtime-acceptance'||($accepted['config_sha256']??null)!==hash('sha256',$raw)
            ||!is_array($accepted['files']??null)||!is_array($accepted['db_configs']??null)) { throw new RuntimeException('native_disabled'); }
        foreach (['db_uid','admission_uid','control_gid','readiness_gid'] as $key) { if (!is_int($config[$key]??null)||$config[$key]<1) { throw new RuntimeException('native_disabled'); } }
        if ($config['db_uid']===$config['admission_uid']) { throw new RuntimeException('native_disabled'); }
        if (array_key_exists('grant_policy',$config)&&$config['grant_policy']!=='activation-read-v1') { throw new RuntimeException('native_grants'); }
        if (array_key_exists('admission_policy',$config)&&$config['admission_policy']!=='activation-v2') { throw new RuntimeException('native_admission_policy'); }
        if (array_key_exists('trial_entitlements_version',$config)&&$config['trial_entitlements_version']!==1) { throw new RuntimeException('native_trial_policy'); }
        $coexist=array_key_exists('frontend_read_version',$config)||array_key_exists('frontend_uid',$config);
        if ($coexist) {
            if (($config['frontend_read_version']??null)!==1||!is_int($config['frontend_uid']??null)||$config['frontend_uid']<1||$config['frontend_uid']>2147483646
                ||in_array($config['frontend_uid'],[$config['db_uid'],$config['admission_uid'],$config['worker_uid']??null],true)||array_key_exists('grant_policy',$config)) { throw new RuntimeException('native_frontend_identity'); }
            $dbKeys=array_keys($accepted['db_configs']);sort($dbKeys);
            $frontend=$this->io->account('sitecritter-frontend-read');$worker=$this->io->account('sitecritter-worker');$www=$this->io->account('www-data');
            if (!is_int($config['worker_uid']??null)||$config['worker_uid']!==$worker['uid']) { throw new RuntimeException('native_frontend_identity'); }
            $dbAccount=$this->io->account('sitecritter-native-db');$admissionAccount=$this->io->account('sitecritter-admission');
            if ($frontend['uid']!==$config['frontend_uid']||$frontend['gid']<1||in_array($frontend['uid'],[0,$worker['uid'],$www['uid']],true)
                ||in_array($frontend['gid'],[0,$dbAccount['gid'],$admissionAccount['gid'],$worker['gid'],$www['gid'],$config['control_gid'],$config['readiness_gid']],true)
                ||$dbKeys!==['admission','db','frontend']) { throw new RuntimeException('native_frontend_identity'); }
            if (!is_string($accepted['db_configs']['frontend'])||preg_match('/\A[a-f0-9]{64}\z/D',$accepted['db_configs']['frontend'])!==1) { throw new RuntimeException('native_frontend_source'); }
        } elseif (isset($accepted['db_configs']['frontend'])) { throw new RuntimeException('native_frontend_identity'); }
        $identity=$this->io->identity();$role=$coexist&&$identity['uid']===$config['frontend_uid']?'frontend':($identity['uid']===$config['db_uid']?'db':($identity['uid']===$config['admission_uid']?'admission':''));
        if ($role==='') { throw new RuntimeException('native_disabled'); }$account=$this->io->account($role==='db'?'sitecritter-native-db':($role==='frontend'?'sitecritter-frontend-read':'sitecritter-admission'));
        if ($account['uid']!==$identity['uid']||$account['gid']!==$identity['gid']) { throw new RuntimeException('native_disabled'); }
        $allowed=[$account['gid'],$config['readiness_gid']];if ($role==='db') { $allowed[]=$config['control_gid']; }
        foreach ([$config['readiness_gid'],...($role==='db'?[$config['control_gid']]:[])] as $group) { if (!in_array($group,$identity['groups'],true)) { throw new RuntimeException('native_disabled'); } }
        foreach ($identity['groups'] as $group) { if (!in_array($group,$allowed,true)) { throw new RuntimeException('native_disabled'); } }
        foreach (self::FILES as $name) {
            if (($accepted['files'][$name]??null)!==hash('sha256',$read('/usr/lib/sitecritter/native/'.$name))) { throw new RuntimeException('native_disabled'); }
        }
        $dbRaw=$read('/etc/sitecritter/native-'.$role.'-db.json',0640,$account['gid']);
        if (($accepted['db_configs'][$role]??null)!==hash('sha256',$dbRaw)) { throw new RuntimeException('native_disabled'); }
        $db=json_decode($dbRaw,true,16,JSON_THROW_ON_ERROR);$keys=is_array($db)?array_keys($db):[];sort($keys);
        if ($keys!==['database','password','user']||!is_string($db['database'])||preg_match('/\A[a-zA-Z0-9_]{1,64}\z/D',$db['database'])!==1
            ||$db['user']!==($role==='db'?'sitecritter_native':($role==='frontend'?'sitecritter_frontend':'sitecritter_admission'))||!is_string($db['password'])||$db['password']==='') { throw new RuntimeException('native_disabled'); }
        $pdo=$this->connector->connect($db);
        $context=new NativePrimaryContext($pdo,$role,$config,$accepted,hash('sha256',$dbRaw),$this->io,$anchors,$db['database'],$db['user']);$context->assertCurrent();return $context;
    }
}

/** Framework-free verified read/render composition. No application bootstrap. */
final class NativeFrontendSourceFactory
{
    public const BUNDLE='/usr/lib/sitecritter/frontend-source';
    public const FILES=['trial-entitlement.php','ApacheAdmissionConfig.php','ApacheFrontendCandidate.php','ApacheRenderTarget.php','ApacheSiteConfig.php','RuntimeTarget.php','current-frontend-inventory.php','current-fpm.php','frontend-activation.php','frontend-bridge.php'];
    public function __construct(private readonly NativePrimaryContext $primary,private readonly NativePrimaryIO $io) {}
    /**
     * @param array<mixed> $request
     * @return array<mixed>
     */
    public function dispatch(array $request,?string $canonicalRequest=null): array
    {
        if (!in_array($this->primary->role,['db','frontend'],true)) { throw new RuntimeException('frontend_primary_role'); }$this->primary->assertCurrent();
        $approvalRaw=$this->io->file('/etc/sitecritter/frontend-source.accepted.json');$profileRaw=$this->io->file('/etc/sitecritter/frontend-source-profile.json');
        $approval=json_decode($approvalRaw,true,16,JSON_THROW_ON_ERROR);$profile=json_decode($profileRaw,true,16,JSON_THROW_ON_ERROR);
        $keys=is_array($approval)?array_keys($approval):[];sort($keys);
        if ($keys!==['files','profile_sha256','purpose','revision','version']||($approval['version']??null)!==1||($approval['purpose']??null)!=='disabled-apache-source-staging'
            ||!is_int($approval['revision']??null)||$approval['revision']<1||!is_array($approval['files'])||!is_array($profile)
            ||$approval['profile_sha256']!==hash('sha256',$profileRaw)) { throw new RuntimeException('frontend_source_staging'); }
        $names=array_keys($approval['files']);sort($names);$expected=self::FILES;sort($expected);if ($names!==$expected) { throw new RuntimeException('frontend_source_staging'); }
        $classes=['trial-entitlement.php'=>__NAMESPACE__.'\\TrialEntitlement','RuntimeTarget.php'=>'App\\Hosting\\RuntimeTarget','ApacheSiteConfig.php'=>'App\\Hosting\\ApacheSiteConfig','ApacheRenderTarget.php'=>'App\\Hosting\\ApacheRenderTarget',
            'ApacheAdmissionConfig.php'=>'App\\Hosting\\ApacheAdmissionConfig','ApacheFrontendCandidate.php'=>'App\\Hosting\\ApacheFrontendCandidate',
            'current-fpm.php'=>__NAMESPACE__.'\\CurrentFpmAuthority','frontend-activation.php'=>__NAMESPACE__.'\\FrontendActivationLedger','current-frontend-inventory.php'=>__NAMESPACE__.'\\CurrentFrontendInventory','frontend-bridge.php'=>__NAMESPACE__.'\\FrontendSourceBridge'];
        foreach ($classes as $name=>$class) {
            $path=self::BUNDLE.'/'.$name;$bytes=$this->io->file($path);
            if (!is_string($approval['files'][$name])||$approval['files'][$name]!==hash('sha256',$bytes)
                ||(in_array($name,['current-fpm.php','trial-entitlement.php'],true) && ($this->primary->accepted['files'][$name]??null)!==$approval['files'][$name])) { throw new RuntimeException('frontend_source_bundle'); }
            $code=$this->io->codePath($path);
            if (!class_exists($class,false)) { require $code; }
            $loaded=(new \ReflectionClass($class))->getFileName();
            // CurrentFpmAuthority may already be loaded from the independently
            // native-pinned copy; all other classes must be this exact bundle.
            $allowed=[$code];if (in_array($name,['current-fpm.php','trial-entitlement.php'],true)) { $allowed[]=$this->io->codePath('/usr/lib/sitecritter/native/'.$name); }
            if (!in_array($loaded,$allowed,true)||hash('sha256',$this->io->file($path))!==$approval['files'][$name]) { throw new RuntimeException('frontend_source_loaded'); }
        }
        if (FrontendSourceBridge::canonical($approval)!==$approvalRaw||FrontendSourceBridge::canonical($profile)!==$profileRaw) { throw new RuntimeException('frontend_source_encoding'); }
        if ($canonicalRequest!==null && FrontendSourceBridge::canonical($request)!==$canonicalRequest) { throw new RuntimeException('frontend_source_request_encoding'); }
        $pins=['source_sha256'=>$this->primary->sourceSha256,'profile_sha256'=>hash('sha256',$profileRaw),'bundle_sha256'=>hash('sha256',FrontendSourceBridge::canonical($approval['files']))];
        if (in_array($request['operation']??null,['renewal','renewal-check'],true)) {
            if (!in_array($this->primary->grantPolicy(),['activation-read-v1','activation-read-trial-v1'],true)) { throw new RuntimeException('frontend_renewal_grants'); }
            $result=['version'=>1,'operation'=>$request['operation'],...$pins,'result'=>(new FrontendActivationLedger($this->primary->pdo,$this->primary->trialEntitlements()))->renewalState($request)];
            if (strlen(FrontendSourceBridge::canonical($result))>65536) { throw new RuntimeException('frontend_renewal_limit'); }
        } else {
            $result=(new FrontendSourceBridge(new CurrentFrontendInventory($this->primary->pdo,$this->primary->trialEntitlements()),$profile,$pins))->dispatch($request);
        }
        if ($this->io->file('/etc/sitecritter/frontend-source.accepted.json')!==$approvalRaw||$this->io->file('/etc/sitecritter/frontend-source-profile.json')!==$profileRaw) { throw new RuntimeException('frontend_source_changed'); }
        foreach (self::FILES as $name) { if (hash('sha256',$this->io->file(self::BUNDLE.'/'.$name))!==$approval['files'][$name]) { throw new RuntimeException('frontend_source_changed'); } }
        $this->primary->assertCurrent();return $result;
    }
}

if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) {
    try {
        if (__FILE__!=='/usr/lib/sitecritter/native/sql-bridge.php') { throw new RuntimeException('native_disabled'); }
        $io=new LocalNativePrimaryIO();$primary=(new NativePrimaryFactory($io))->open();
        $mode=$_SERVER['argv'][1]??'sql';
        if ($mode==='frontend-source') {
            $operation=$_SERVER['argv'][2]??'';
            if (!in_array($operation,['current','inventory','render','renewal','renewal-check'],true)||count($_SERVER['argv'])!==3) { throw new RuntimeException('frontend_source_request'); }
            $limit=$operation==='render'?8388608:4096;$input=stream_get_contents(STDIN,$limit+1);
            if (!is_string($input)||strlen($input)>$limit) { throw new RuntimeException('frontend_source_request'); }
            $request=json_decode($input,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($request)||($request['operation']??null)!==$operation) { throw new RuntimeException('frontend_source_request'); }
            // Canonical framing rejects duplicate fields and ambiguous encoding.
            // Class loading and canonical validation happen inside the pinned factory.
            $result=(new NativeFrontendSourceFactory($primary,$io))->dispatch($request,$input);
            echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        } elseif ($mode==='sql'&&count($_SERVER['argv'])===1&&in_array($primary->grantPolicy(),['legacy-v1','activation-admission-v2','legacy-trial-v1','activation-admission-trial-v1'],true)) {
            foreach (['trial-entitlement.php','current-authority.php','current-admission.php','current-fpm.php','conditional-acceptance.php'] as $name) { require __DIR__.'/'.$name; }
            if (in_array($primary->grantPolicy(),['activation-admission-v2','activation-admission-trial-v1'],true)) { require __DIR__.'/frontend-activation.php'; }
            $input=stream_get_contents(STDIN,4097);if (!is_string($input)||strlen($input)>4096) { throw new RuntimeException('native_sql'); }
            $request=json_decode($input,true,16,JSON_THROW_ON_ERROR);if (!is_array($request)) { throw new RuntimeException('native_sql'); }
            $result=(new NativeSqlBridge($primary->pdo,$primary->role,(string)$primary->config['control_plane_host'],(int)$primary->config['max_services'],native_root_readiness($primary->pdo),$primary->grantPolicy()))->dispatch($request);
            if (in_array($primary->grantPolicy(),['activation-admission-v2','activation-admission-trial-v1'],true)) { $primary->assertCurrent(); }
            echo json_encode($result,JSON_THROW_ON_ERROR);
        } else { throw new RuntimeException('native_sql'); }
    } catch (\Throwable) { fwrite(STDERR,"Native SQL unavailable.\n");exit(78); }
}
