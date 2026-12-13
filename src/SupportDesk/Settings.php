<?php
declare(strict_types=1);
namespace App\SupportDesk;

use PDO;

/** Manager-only setup. Owner is always derived from the current database user. */
final class Settings
{
    public const TABLES = ['users','roles','user_roles','support_workspaces','support_members','support_sites',
        'support_workspace_settings','support_site_settings','support_admin_operations','support_admin_events',
        'support_devices','support_conversations','support_requester_keys'];
    public function __construct(private readonly PDO $db) {}
    private function lock(): string {return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';}
    /** @param list<mixed> $args
     * @return array<string,mixed>|null */
    private function one(string $sql,array $args=[]): ?array
    {$s=$this->db->prepare($sql);$s->execute($args);return $s->fetch(PDO::FETCH_ASSOC)?:null;}
    /** @param list<mixed> $args */
    private function execute(string $sql,array $args=[]): void {$s=$this->db->prepare($sql);$s->execute($args);}
    /**
     * @return array<string,mixed> */
    private function user(int $user): array
    {
        $row=$this->one('SELECT id,customer_id,is_active,password_hash FROM users WHERE id=?'.$this->lock(),[$user]);
        if(!$row||!(int)$row['is_active']){throw new SupportError('Sign in required.',401);}
        $s=$this->db->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=?'.$this->lock());
        $s->execute([$user]);$row['roles']=$s->fetchAll(PDO::FETCH_COLUMN);
        if($row['customer_id']===null&&!in_array('admin',$row['roles'],true)) {throw new SupportError('Support setup is unavailable for this account.',403);}
        if($row['customer_id']!==null&&!in_array('customer',$row['roles'],true)&&!in_array('admin',$row['roles'],true)) {throw new SupportError('Support setup is unavailable for this account.',403);}
        return $row;
    }
    /** @param array<string,mixed> $user
     * @return array<string,mixed> */
    private function managed(int $workspace,array $user): array
    {
        $w=$this->one('SELECT w.*,COALESCE(c.version,1) AS config_version,COALESCE(c.recovery_days,0) AS recovery_days
            FROM support_workspaces w LEFT JOIN support_workspace_settings c ON c.workspace_id=w.id
            WHERE w.id=?'.$this->lock(),[$workspace]);
        if(!$w||$w['customer_id']!==$user['customer_id']) {throw new SupportError('Workspace settings unavailable.',403);}
        $m=$this->one("SELECT role,active FROM support_members WHERE workspace_id=? AND user_id=?".$this->lock(),[$workspace,$user['id']]);
        if(!$m||!(int)$m['active']||$m['role']!=='manager') {throw new SupportError('Workspace settings unavailable.',403);}
        return $w;
    }
    /**
     * Resolve configuration authority without trusting a selected workspace.
     * Disabled workspaces remain included so their managers can repair them.
     * @param array<string,mixed> $user
     */
    private function assignedWorkspace(array $user, int $requested = 0): int
    {
        $query = $this->db->prepare("SELECT w.id,m.role FROM support_workspaces w
            JOIN support_members m ON m.workspace_id=w.id
            WHERE m.user_id=? AND m.active=1 AND m.role IN ('agent','manager')
            AND (w.customer_id=? OR (w.customer_id IS NULL AND ? IS NULL))
            ORDER BY w.id LIMIT 2".$this->lock());
        $query->execute([$user['id'],$user['customer_id'],$user['customer_id']]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            throw new SupportError('No assigned support workspace is available. Contact your support administrator.',404);
        }
        if (count($rows) !== 1) {
            throw new SupportError('More than one support workspace is assigned. Ask your administrator to resolve the assignment.',409);
        }
        if ($rows[0]['role'] !== 'manager') {
            throw new SupportError('Manager access is required to configure assigned support.',403);
        }
        $workspace = (int)$rows[0]['id'];
        if ($requested !== 0 && $requested !== $workspace) {
            throw new SupportError('Assigned support configuration is unavailable.',403);
        }
        return $workspace;
    }

    /** Navigation hint only. Configuration reads and writes independently reauthorize. */
    public function configurationAvailable(int $user): bool
    {
        try {
            return Transaction::run($this->db,function() use ($user): bool {
                $this->assignedWorkspace($this->user($user));
                return true;
            },['users','roles','user_roles','support_workspaces','support_members']);
        } catch (\Throwable) {
            // Optional navigation must never make an otherwise usable inbox fail.
            return false;
        }
    }

    /** @return array<string,mixed> */
    public function assignedDetail(int $user, int $workspace = 0): array
    {
        return $this->detail($user,$workspace,true);
    }

    /**
     * Same business operation and durable retry record as legacy setup, with
     * current assigned scope checked inside the mutation transaction.
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function changeAssigned(int $user, string $password, string $operation,
        string $action, int $workspace, int $version, array $data): array
    {
        if (!in_array($action,['workspace','member','site','revoke-visitors'],true) || $workspace < 1) {
            throw new SupportError('Unknown assigned configuration action.',404);
        }
        return $this->change($user,$password,$operation,$action,$workspace,$version,$data,true);
    }

    /** Hash canonical inputs only; passwords and plaintext inputs are never retained.
     * @param array<string,mixed> $data
     */
    public function requestFingerprint(string $action, int $workspace, int $version, array $data): string
    {
        return hash('sha256',json_encode([$action,$workspace,$version,$this->normalize($action,$data)],JSON_THROW_ON_ERROR));
    }

    /**
     * @return list<array<string,mixed>> */
    public function workspaces(int $user): array
    {
        return Transaction::run($this->db,function()use($user):array{
            $u=$this->user($user);
            $s=$this->db->prepare("SELECT w.id,w.name,w.enabled FROM support_workspaces w JOIN support_members m ON m.workspace_id=w.id
                WHERE m.user_id=? AND m.active=1 AND m.role='manager' AND (w.customer_id=? OR (w.customer_id IS NULL AND ? IS NULL)) ORDER BY w.id LIMIT 100");
            $s->execute([$user,$u['customer_id'],$u['customer_id']]);return array_values($s->fetchAll(PDO::FETCH_ASSOC));
        },self::TABLES);
    }
    /**
     * @return array<string,mixed> */
    public function detail(int $user,int $workspace,bool $assignedOnly=false): array
    {
        return Transaction::run($this->db,function()use($user,$workspace,$assignedOnly):array{
            $u=$this->user($user);
            if($assignedOnly){$workspace=$this->assignedWorkspace($u,$workspace);}
            $w=$this->managed($workspace,$u);
            $s=$this->db->prepare('SELECT s.id,s.name,s.origin,s.enabled,s.public_key,COALESCE(b.color,\'#17654b\') AS color
                FROM support_sites s LEFT JOIN support_site_settings b ON b.site_id=s.id WHERE s.workspace_id=? ORDER BY s.id LIMIT 101');
            $s->execute([$workspace]);$sites=$s->fetchAll(PDO::FETCH_ASSOC);
            $s=$this->db->prepare('SELECT u.id,u.name,u.email,m.role,m.active FROM support_members m JOIN users u ON u.id=m.user_id
                WHERE m.workspace_id=? AND (u.customer_id=? OR (u.customer_id IS NULL AND ? IS NULL)) ORDER BY u.id LIMIT 101');
            $s->execute([$workspace,$u['customer_id'],$u['customer_id']]);$members=$s->fetchAll(PDO::FETCH_ASSOC);
            $s=$this->db->prepare('SELECT u.id,u.name,u.email FROM users u WHERE u.is_active=1 AND (u.customer_id=? OR (u.customer_id IS NULL AND ? IS NULL)) AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND (r.name=\'admin\' OR (u.customer_id IS NOT NULL AND r.name=\'customer\'))) ORDER BY u.id LIMIT 101');
            $s->execute([$u['customer_id'],$u['customer_id']]);$candidates=$s->fetchAll(PDO::FETCH_ASSOC);
            if(count($sites)>100||count($members)>100||count($candidates)>100) {throw new SupportError('This workspace needs operator-assisted setup because it exceeds the supported setup size.',409);}
            return ['workspace'=>['id'=>(int)$w['id'],'name'=>$w['name'],'enabled'=>(bool)$w['enabled'],
                'version'=>(int)$w['config_version'],'recovery_days'=>(int)$w['recovery_days']],
                'sites'=>$sites,'members'=>$members,'candidates'=>$candidates];
        },self::TABLES);
    }
    /** @param array<string,mixed> $data
     * @return array<string,mixed> */
    public function change(int $user,string $password,string $operation,string $action,int $workspace,int $version,array $data,bool $assignedOnly=false): array
    {
        if(!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$operation)){throw new SupportError('Invalid operation ID.');}
        $data=$this->normalize($action,$data);
        $digest=hash('sha256',json_encode([$action,$workspace,$version,$data],JSON_THROW_ON_ERROR));
        return Transaction::run($this->db,function()use($user,$password,$operation,$action,$workspace,$version,$data,$digest,$assignedOnly):array{
            $u=$this->user($user);
            if($assignedOnly){$workspace=$this->assignedWorkspace($u,$workspace);}
            if($password===''||strlen($password)>1024||!password_verify($password,(string)$u['password_hash'])){throw new SupportError('Current password was not accepted.',422);}
            $w=$action==='create-workspace'?null:$this->managed($workspace,$u);
            $prior=$this->one('SELECT request_hash,result_json,workspace_id FROM support_admin_operations WHERE user_id=? AND operation_id=?'.$this->lock(),[$user,$operation]);
            if($prior!==null){
                $savedWorkspace=(int)$prior['workspace_id'];
                $this->managed($savedWorkspace,$u);
                if(!hash_equals((string)$prior['request_hash'],$digest)){throw new SupportError('Operation ID conflict.',409);}
                $stored=$prior['result_json']??null;
                if(!is_string($stored)||strlen($stored)>4096){throw new SupportError('The saved setup receipt is unavailable.',409);}
                try{$receipt=json_decode($stored,true,16,JSON_THROW_ON_ERROR);}
                catch(\JsonException){throw new SupportError('The saved setup receipt is unavailable.',409);}
                if(!is_array($receipt)||($receipt['workspace_id']??null)!==$savedWorkspace
                    ||!is_int($receipt['version']??null)||$receipt['version']<1
                    ||array_diff(array_keys($receipt),['workspace_id','version','site_id'])!==[]){
                    throw new SupportError('The saved setup receipt is unavailable.',409);
                }
                $verified=['workspace_id'=>$savedWorkspace,'version'=>$receipt['version']];
                if(array_key_exists('site_id',$receipt)){
                    if(!is_int($receipt['site_id'])||$receipt['site_id']<1){throw new SupportError('The saved setup receipt is unavailable.',409);}
                    $verified['site_id']=$receipt['site_id'];
                }
                return $verified;
            }
            $recoveryDays = 0;
            if ($w !== null) {
                $savedVersion = filter_var($w['config_version'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                $savedDays = filter_var($w['recovery_days'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>30]]);
                if ($savedVersion === false || $savedDays === false) {
                    throw new SupportError('The saved workspace settings could not be verified.',409);
                }
                if ($savedVersion !== $version) {
                    throw new SupportError('Settings changed. Reload settings before trying again. Your inputs are kept.',409);
                }
                $recoveryDays = $savedDays;
            }
            if($action==='create-workspace'){
                $s=$this->db->prepare('SELECT COUNT(*) FROM support_workspaces WHERE customer_id=? OR (customer_id IS NULL AND ? IS NULL)');$s->execute([$u['customer_id'],$u['customer_id']]);
                if((int)$s->fetchColumn()>=100){throw new SupportError('Workspace setup limit reached.',409);}
                $this->execute('INSERT INTO support_workspaces(customer_id,name,enabled,created_at) VALUES(?,?,0,?)',[$u['customer_id'],$data['name'],time()]);
                $workspace=(int)$this->db->lastInsertId();$version=0;
                $this->execute("INSERT INTO support_members(workspace_id,user_id,role,active) VALUES(?,?,'manager',1)",[$workspace,$user]);
            }elseif($action==='workspace'){
                $newDays = $this->days($data['recovery_days'] ?? null);
                $this->execute('UPDATE support_workspaces SET name=?,enabled=? WHERE id=?',[$data['name'],(int)$data['enabled'],$workspace]);
                if ($newDays === 0 && $recoveryDays > 0) {
                    $this->execute('UPDATE support_requester_keys SET revoked=1 WHERE conversation_id IN(SELECT id FROM support_conversations WHERE workspace_id=?)',[$workspace]);
                }
                $recoveryDays = $newDays;
            }elseif($action==='member'){
                $targetId = $data['user'] ?? null;
                if (!is_int($targetId) || $targetId < 1) { throw new SupportError('Member unavailable for this workspace.',403); }
                if($data['active']){try{$target=$this->user($targetId);}catch(SupportError){throw new SupportError('Member unavailable for this workspace.',403);}}
                else{$target=$this->one('SELECT id,customer_id,is_active FROM users WHERE id=?'.$this->lock(),[$targetId]);}
                if($target===null || $target['customer_id']!==$u['customer_id']
                    || filter_var($target['id'] ?? null,FILTER_VALIDATE_INT)!==$targetId){throw new SupportError('Member unavailable for this workspace.',403);}
                $priorMember=$this->one('SELECT role FROM support_members WHERE workspace_id=? AND user_id=?'.$this->lock(),[$workspace,$targetId]);
                if($priorMember!==null){$this->execute('UPDATE support_members SET role=?,active=? WHERE workspace_id=? AND user_id=?',[$data['role'],(int)$data['active'],$workspace,$targetId]);}
                else{$this->execute('INSERT INTO support_members(workspace_id,user_id,role,active) VALUES(?,?,?,?)',[$workspace,$targetId,$data['role'],(int)$data['active']]);}
                $this->execute('UPDATE support_devices SET revoked=1 WHERE user_id=? AND workspace_id=?',[$targetId,$workspace]);
                $s=$this->db->prepare("SELECT COUNT(*) FROM support_members m JOIN users u ON u.id=m.user_id WHERE m.workspace_id=? AND m.role='manager' AND m.active=1 AND u.is_active=1 AND (u.customer_id=? OR(u.customer_id IS NULL AND ? IS NULL)) AND EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND (r.name='admin' OR (u.customer_id IS NOT NULL AND r.name='customer')))");
                $s->execute([$workspace,$u['customer_id'],$u['customer_id']]);if((int)$s->fetchColumn()===0){throw new SupportError('Keep at least one active manager.',409);}
            }elseif($action==='site'){
                $siteChoice = $data['site'] ?? null;
                if (!is_int($siteChoice) || $siteChoice < 0) { throw new SupportError('Invalid setup selection.'); }
                if($siteChoice===0){
                    $s=$this->db->prepare('SELECT COUNT(*) FROM support_sites WHERE workspace_id=?');$s->execute([$workspace]);
                    if((int)$s->fetchColumn()>=100){throw new SupportError('Site setup limit reached.',409);}
                    $this->execute('INSERT INTO support_sites(workspace_id,public_key,name,origin,enabled) VALUES(?,?,?,?,?)',[$workspace,bin2hex(random_bytes(24)),$data['name'],$data['origin'],(int)$data['enabled']]);$site=(int)$this->db->lastInsertId();
                    $this->execute('INSERT INTO support_site_settings(site_id,color) VALUES(?,?)',[$site,$data['color']]);
                }else{
                    $old=$this->site($workspace,$siteChoice);$site=$siteChoice;
                    if($old['origin']!==$data['origin']){$this->revokeVisitors($site);}
                    $this->execute('UPDATE support_sites SET name=?,origin=?,enabled=? WHERE id=? AND workspace_id=?',[$data['name'],$data['origin'],(int)$data['enabled'],$site,$workspace]);
                    $this->execute('DELETE FROM support_site_settings WHERE site_id=?',[$site]);$this->execute('INSERT INTO support_site_settings(site_id,color) VALUES(?,?)',[$site,$data['color']]);
                }
            }elseif($action==='revoke-visitors'){
                $siteChoice = $data['site'] ?? null;
                if (!is_int($siteChoice) || $siteChoice < 1) { throw new SupportError('Site unavailable.',404); }
                $this->site($workspace,$siteChoice);
                $this->revokeVisitors($siteChoice);
            }
            $next=$version+1;
            $this->execute('DELETE FROM support_workspace_settings WHERE workspace_id=?',[$workspace]);
            $this->execute('INSERT INTO support_workspace_settings(workspace_id,version,recovery_days) VALUES(?,?,?)',[$workspace,$next,$recoveryDays]);
            $result=['workspace_id'=>$workspace,'version'=>$next];if(isset($site)){$result['site_id']=$site;}
            $this->execute('INSERT INTO support_admin_events(workspace_id,user_id,kind,version,details_json,created_at) VALUES(?,?,?,?,?,?)',[$workspace,$user,$action,$next,json_encode(['target_id'=>$site??($data['user']??$workspace)]+$data,JSON_THROW_ON_ERROR),time()]);
            $this->execute('INSERT INTO support_admin_operations(user_id,operation_id,request_hash,workspace_id,result_json,created_at) VALUES(?,?,?,?,?,?)',[$user,$operation,$digest,$workspace,json_encode($result,JSON_THROW_ON_ERROR),time()]);
            return $result;
        },self::TABLES);
    }
    /**
     * @return array<string,mixed> */
    private function site(int $workspace,int $site):array
    {$row=$this->one('SELECT * FROM support_sites WHERE id=? AND workspace_id=?'.$this->lock(),[$site,$workspace]);if(!$row){throw new SupportError('Site unavailable.',404);}return $row;}
    private function revokeVisitors(int $site): void
    {
        $this->execute('UPDATE support_conversations SET requester_expires=0 WHERE site_id=?',[$site]);
        $this->execute('UPDATE support_requester_keys SET revoked=1 WHERE conversation_id IN (SELECT id FROM support_conversations WHERE site_id=?)',[$site]);
    }
    /** @param array<string,mixed> $data
     * @return array<string,mixed> */
    private function normalize(string $action,array $data):array
    {
        $text=static function(mixed $s):string{if(!is_string($s)||trim($s)===''||strlen(trim($s))>160||!preg_match('//u',$s)||preg_match('/[\x00-\x1f\x7f]/',$s)){throw new SupportError('Use a name of 1 to 160 readable characters.');}return trim($s);};
        $bool=static function(mixed $v):bool{if(!is_bool($v)){throw new SupportError('Choose enabled or disabled.');}return $v;};
        $id=static function(mixed $v):int{if(!is_int($v)||$v<0){throw new SupportError('Invalid setup selection.');}return $v;};
        return match($action){
            'create-workspace'=>['name'=>$text($data['name']??null)],
            'workspace'=>['name'=>$text($data['name']??null),'enabled'=>$bool($data['enabled']??null),'recovery_days'=>$this->days($data['recovery_days']??null)],
            'member'=>['user'=>$id($data['user']??null),'role'=>$this->role($data['role']??null),'active'=>$bool($data['active']??null)],
            'site'=>['site'=>$id($data['site']??null),'name'=>$text($data['name']??null),'origin'=>self::origin($data['origin']??null),'color'=>self::color($data['color']??null),'enabled'=>$bool($data['enabled']??null)],
            'revoke-visitors'=>['site'=>$id($data['site']??null)],
            default=>throw new SupportError('Unknown setup action.',404),
        };
    }
    private function days(mixed $v):int {if(!is_int($v)||$v<0||$v>30){throw new SupportError('Recovery lifetime must be 0 to 30 days. Zero disables recovery.');}return $v;}
    private function role(mixed $v):string {if(!is_string($v)||!in_array($v,['agent','manager'],true)){throw new SupportError('Choose agent or manager.');}return $v;}
    public static function origin(mixed $value):string
    {
        if(!is_string($value)||strlen($value)>255||!preg_match('#\Ahttps://([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)(?::([0-9]{1,5}))?/?\z#D',$value,$m)
            ||filter_var($m[1],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)===false||str_contains($m[1],'..')||(isset($m[2])&&((int)$m[2]<1||(int)$m[2]>65535))){throw new SupportError('Use one exact HTTPS origin, with no path, wildcard or credentials.');}
        return 'https://'.$m[1].(isset($m[2])&&(int)$m[2]!==443?':'.(int)$m[2]:'');
    }
    public static function color(mixed $v):string {if(!is_string($v)||!preg_match('/\A#[a-fA-F0-9]{6}\z/D',$v)){throw new SupportError('Choose a six-digit color.');}return strtolower($v);}
    public static function ink(string $color):string
    {
        $rgb=[];foreach([1,3,5] as $i){$v=hexdec(substr($color,$i,2))/255;$rgb[]=$v<=0.04045?$v/12.92:(($v+0.055)/1.055)**2.4;}
        $l=.2126*$rgb[0]+.7152*$rgb[1]+.0722*$rgb[2];return ($l+.05)/.05>=1.05/($l+.05)?'#000000':'#ffffff';
    }
}
