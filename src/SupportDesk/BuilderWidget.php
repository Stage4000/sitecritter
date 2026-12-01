<?php
declare(strict_types=1);
namespace App\SupportDesk;

use App\Hosting\ApacheSiteConfig;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Optional Builder metadata only. Never publishes files or activates a runtime. */
final class BuilderWidget
{
    public const TABLES=['users','roles','user_roles','websites','services','plans','domains',
        'support_workspaces','support_members','support_sites','support_builder_widgets','support_builder_operations','audit_logs'];
    private const READ_TABLES=['websites','services','plans','domains','support_workspaces','support_sites','support_builder_widgets'];
    public function __construct(private readonly PDO $db,private readonly bool $enabled,private readonly string $supportOrigin){}

    /** @return array<string,mixed> */
    public function state(int $customer,int $service,int $user):array
    {
        $this->available();$this->actor($user,$customer);$website=$this->website($customer,$service);
        $current=$this->binding((int)$website['id']);$origin=$this->origin($website);$choices=[];
        if($origin!==null){
            $s=$this->db->prepare("SELECT s.id,s.name,w.name AS workspace,s.enabled,w.enabled AS workspace_enabled
                FROM support_sites s JOIN support_workspaces w ON w.id=s.workspace_id
                JOIN support_members m ON m.workspace_id=w.id
                WHERE w.customer_id=? AND m.user_id=? AND m.active=1 AND m.role='manager' AND s.origin=?
                ORDER BY w.id,s.id LIMIT 101");$s->execute([$customer,$user,$origin]);
            $choices=$s->fetchAll(PDO::FETCH_ASSOC);
        }
        $more=count($choices)>100;$choices=array_slice($choices,0,100);
        $selected=(int)($current['site_id']??0);
        $known=$selected===0||in_array($selected,array_map(static fn(array $s):int=>(int)$s['id'],$choices),true);
        return ['user_id'=>$user,'website_id'=>(int)$website['id'],'service_id'=>$service,'version'=>(int)($current['version']??0),
            'selected'=>$known?$selected:-1,'configured'=>$selected>0,'origin'=>$origin,'choices'=>array_map(static fn(array $s):array=>[
                'id'=>(int)$s['id'],'name'=>$s['name'],'workspace'=>$s['workspace'],'enabled'=>(bool)$s['enabled']&&(bool)$s['workspace_enabled']],$choices),
            'has_more'=>$more];
    }

    /** @return array<string,int> */
    public function change(int $customer,int $service,int $user,string $password,string $operation,int $version,int $site):array
    {
        $this->available();
        if($password===''||strlen($password)>1024||$version<0||$site<0||!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$operation)){
            throw new SupportError('Review the widget choice and confirm your current password.',400);
        }
        (new Limiter($this->db))->take('support-builder-settings:'.$user,30,900);
        $hash=hash('sha256',json_encode([$customer,$service,$version,$site],JSON_THROW_ON_ERROR));
        return Transaction::run($this->db,function()use($customer,$service,$user,$password,$operation,$version,$site,$hash):array{
            $actor=$this->actor($user,$customer);
            if(!password_verify($password,(string)$actor['password_hash'])){throw new SupportError('Current password was not accepted.',422);}
            // All widget writers and checked release publication serialize on the owned website.
            $website=$this->website($customer,$service);$id=(int)$website['id'];$origin=$this->origin($website);
            if($site>0){
                if($origin===null){throw new SupportError('Connect a primary HTTPS domain before choosing a support widget.',409);}
                $s=$this->db->prepare("SELECT s.id FROM support_sites s JOIN support_workspaces w ON w.id=s.workspace_id
                    JOIN support_members m ON m.workspace_id=w.id WHERE s.id=? AND w.customer_id=?
                    AND m.user_id=? AND m.active=1 AND m.role='manager' AND s.origin=?".$this->lock());
                $s->execute([$site,$customer,$user,$origin]);
                if($s->fetchColumn()===false){throw new SupportError('Choose a matching site from a support workspace you manage.',403);}
            }
            $s=$this->db->prepare('SELECT request_hash,website_id,result_json FROM support_builder_operations WHERE user_id=? AND operation_id=?'.$this->lock());$s->execute([$user,$operation]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){
                if((int)$prior['website_id']!==$id||!hash_equals((string)$prior['request_hash'],$hash)){throw new SupportError('This retry identity belongs to different settings.',409);}
                return json_decode((string)$prior['result_json'],true,16,JSON_THROW_ON_ERROR);
            }
            $current=$this->binding($id);
            if((int)($current['version']??0)!==$version){throw new SupportError('Widget settings changed. Reload current settings before saving again.',409);}
            $next=$version+1;
            if($current){$s=$this->db->prepare('UPDATE support_builder_widgets SET site_id=?,version=?,updated_at=? WHERE website_id=? AND version=?');$s->execute([$site?:null,$next,time(),$id,$version]);}
            else{$s=$this->db->prepare('INSERT INTO support_builder_widgets(site_id,version,updated_at,website_id) VALUES(?,?,?,?)');$s->execute([$site?:null,$next,time(),$id]);}
            if($s->rowCount()!==1){throw new SupportError('Widget settings changed. Reload current settings before saving again.',409);}
            $s=$this->db->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,context_json,created_at) VALUES(?,?,?,?,?,CURRENT_TIMESTAMP)');
            $s->execute([$user,'support.builder_widget_changed','website',$id,json_encode(['service_id'=>$service,'site_id'=>$site?:null,'version'=>$next],JSON_THROW_ON_ERROR)]);
            $result=['user_id'=>$user,'website_id'=>$id,'service_id'=>$service,'site_id'=>$site,'version'=>$next];
            $s=$this->db->prepare('INSERT INTO support_builder_operations(user_id,operation_id,request_hash,website_id,result_json,created_at) VALUES(?,?,?,?,?,?)');
            $s->execute([$user,$operation,$hash,$id,json_encode($result,JSON_THROW_ON_ERROR),time()]);return $result;
        },self::TABLES);
    }

    /** Capture once before rendering pages. HTML bytes then belong to the ordinary immutable release.
     * @return array{site:string,support_origin:string,origin:string,enabled:bool}|null
     */
    public function snapshot(int $customer,int $service,int $website,?string $canonical=null):?array
    {
        if(!$this->enabled){return null;}
        $support=Settings::origin($this->supportOrigin);$own=!$this->db->inTransaction();
        if($own&&!$this->db->beginTransaction()){throw new RuntimeException('Cannot capture support widget settings.');}
        try{
            $this->checkReadTables();
            // Opted-out websites need no domain or support workspace resolution.
            $binding=$this->binding($website);
            if(!$binding||empty($binding['site_id'])){
                if($own&&!$this->db->commit()){throw new RuntimeException('Widget capture could not be confirmed.');}
                return null;
            }
            $row=$this->website($customer,$service);
            if((int)$row['id']!==$website){throw new SupportError('Website unavailable.',404);}
            $origin=$this->origin($row);
            if($origin===null||($canonical!==null&&Settings::origin($canonical)!==$origin)){
                $result=null;
            }else{
                $s=$this->db->prepare('SELECT s.public_key,s.origin,s.enabled,w.enabled AS workspace_enabled
                    FROM support_builder_widgets b JOIN support_sites s ON s.id=b.site_id
                    JOIN support_workspaces w ON w.id=s.workspace_id
                    WHERE b.website_id=? AND w.customer_id=? AND s.origin=?'.$this->lock());$s->execute([$website,$customer,$origin]);$site=$s->fetch(PDO::FETCH_ASSOC);
                $result=$site&&is_string($site['public_key'])&&preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$site['public_key'])?
                    ['site'=>$site['public_key'],'support_origin'=>$support,'origin'=>$origin,'enabled'=>(bool)$site['enabled']&&(bool)$site['workspace_enabled']]:null;
            }
            if($own&&!$this->db->commit()){throw new RuntimeException('Widget capture could not be confirmed.');}
            return $result;
        }catch(Throwable $error){if($own&&$this->db->inTransaction()){$this->db->rollBack();}throw $error;}
    }

    /** @param array<mixed>|null $snapshot */
    public static function html(?array $snapshot,bool $preview):string
    {
        if($snapshot===null){return '';}
        $site=$snapshot['site']??null;$origin=$snapshot['support_origin']??null;
        if(!is_string($site)||!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$site)||!is_string($origin)){return '';}
        try{$origin=Settings::origin($origin);}catch(SupportError){return '';}
        $key=htmlspecialchars($site,ENT_QUOTES,'UTF-8');$base=htmlspecialchars($origin,ENT_QUOTES,'UTF-8');
        if($preview){
            return '<aside aria-label="Support widget preview"><h2>Support widget</h2><p>Publish your website to show this widget. Preview does not open a visitor conversation automatically.</p>'.
                (!empty($snapshot['enabled'])?'<a href="'.$base.'/support-widget.php?site='.$key.'" target="_blank" rel="noopener noreferrer">Preview widget in a new tab</a>':'<p>Enable the support workspace and widget site before publishing.</p>').'</aside>';
        }
        if(($snapshot['enabled']??false)!==true){return '';}
        return '<a data-sitecritter-support="'.$key.'" href="'.$base.'/support-widget.php?site='.$key.'" target="_blank" rel="noopener noreferrer">Contact support</a>' . "\n".
            '<script async src="'.$base.'/support/embed.js" data-site="'.$key.'"></script>';
    }

    private function available():void
    {
        if(!$this->enabled){throw new SupportError('Builder support setup is not available.',503);}
        Settings::origin($this->supportOrigin);
        if(isset($_SESSION['customer_support_session'])||isset($_SESSION['admin_customer_preview'])){throw new SupportError('Use your own account to configure support.',403);}
    }
    /** @return array<mixed> */
    private function actor(int $user,int $customer):array
    {
        $s=$this->db->prepare('SELECT id,customer_id,password_hash,is_active FROM users WHERE id=?'.$this->lock());$s->execute([$user]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row||!(int)$row['is_active']||(int)$row['customer_id']!==$customer||$row['customer_id']===null){throw new SupportError('Support setup unavailable for this account.',403);}
        $s=$this->db->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name IN ('customer','admin')".$this->lock());$s->execute([$user]);
        if(!$s->fetchColumn()){throw new SupportError('Support setup unavailable for this account.',403);}return $row;
    }
    /** @return array<mixed> */
    private function website(int $customer,int $service):array
    {
        $s=$this->db->prepare('SELECT w.id,w.builder_enrolled,p.builder_enabled,s.service_type,d.customer_id AS domain_customer,d.domain_name
            FROM websites w JOIN services s ON s.id=w.service_id JOIN plans p ON p.id=s.plan_id
            LEFT JOIN domains d ON d.service_id=s.id AND d.is_primary=1 WHERE s.id=? AND s.customer_id=? LIMIT 2'.$this->lock());$s->execute([$service,$customer]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1||$rows[0]['service_type']!=='website_hosting'||!(int)$rows[0]['builder_enrolled']||!(int)$rows[0]['builder_enabled']){throw new SupportError('Enrolled Builder website unavailable.',404);}
        if($rows[0]['domain_name']!==null&&(int)$rows[0]['domain_customer']!==$customer){throw new SupportError('Website domain unavailable.',409);}return $rows[0];
    }
    /** @param array<mixed> $website */
    private function origin(array $website):?string
    {
        $name=$website['domain_name']??null;if(!is_string($name)){return null;}
        try{return 'https://'.(new ApacheSiteConfig())->hostname($name);}catch(RuntimeException){return null;}
    }
    /** @return array<mixed>|null */
    private function binding(int $website):?array
    {$s=$this->db->prepare('SELECT site_id,version FROM support_builder_widgets WHERE website_id=?'.$this->lock());$s->execute([$website]);return $s->fetch(PDO::FETCH_ASSOC)?:null;}
    private function lock():string{return $this->db->inTransaction()&&$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';}
    private function checkReadTables():void
    {
        if($this->db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'){return;}
        foreach(self::READ_TABLES as $table){$s=$this->db->query('SELECT 1 FROM '.$table.' LIMIT 0 FOR UPDATE');if(!$s instanceof PDOStatement){throw new RuntimeException('Widget storage unavailable.');}$s->closeCursor();}
        $names="'".implode("','",self::READ_TABLES)."'";
        $s=$this->db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_TYPE='BASE TABLE' AND TABLE_NAME IN ($names)");
        if(!$s instanceof PDOStatement||(int)$s->fetchColumn()!==count(self::READ_TABLES)){throw new RuntimeException('Widget capture requires transactional storage.');}
    }
}
