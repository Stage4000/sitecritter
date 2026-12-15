<?php
declare(strict_types=1);
use App\SupportDesk\{Actor,Desk,Schema,Settings,Recovery,DeviceSessions,SupportError};
function support_setup_db():PDO
{
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id BIGINT NULL,name TEXT,email TEXT,password_hash TEXT,is_active INTEGER);
        CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER,PRIMARY KEY(user_id,role_id));
        INSERT INTO roles VALUES(1,\'admin\'),(2,\'customer\')');
    $s=$db->prepare('INSERT INTO users VALUES(?,?,?,?,?,?)');
    foreach([[1,1,'Client manager',1],[2,2,'Foreign manager',1],[3,null,'In-house manager',1],[4,1,'Teammate',1],[5,1,'Inactive user',0],[6,null,'No admin role',1],[7,1,'Other manager',1]]as[$id,$owner,$name,$active]){
        $s->execute([$id,$owner,$name,'user'.$id.'@example.invalid',password_hash('synthetic-setup-password',PASSWORD_DEFAULT),$active]);
        $db->prepare('INSERT INTO user_roles VALUES(?,?)')->execute([$id,$id===3?1:2]);
    }
    Schema::install($db);
    $db->exec("INSERT INTO support_workspaces VALUES(1,1,'Client A',1,0),(2,2,'Foreign client',1,0),(3,NULL,'In house',1,0);
        INSERT INTO support_members VALUES(1,1,'manager',1),(2,2,'manager',1),(3,3,'manager',1);
        INSERT INTO support_sites VALUES(1,1,'setup-client-a-0001','Client A','https://a.example',1),(2,2,'setup-client-b-0001','Foreign site','https://b.example',1),(3,3,'setup-inhouse-0001','In house','https://panel.example',1)");
    return $db;
}
function support_setup_denied(callable $f,int $status):void
{try{$f();}catch(SupportError $e){test_assert_same($status,$e->status);return;}throw new RuntimeException('Expected setup/recovery denial.');}
function support_setup_recovery(PDO $db):void
{(new Settings($db))->change(1,'synthetic-setup-password','enable-recovery-0001','workspace',1,1,['name'=>'Client A','enabled'=>true,'recovery_days'=>7]);}
return [
    'Setup derives workspace owner from current user and atomically records a single disabled creation on retry' => static function():void{
        $db=support_setup_db();$s=new Settings($db);
        $f=fn()=>$s->change(1,'synthetic-setup-password','create-workspace-001','create-workspace',0,0,['name'=>'New client workspace','customer_id'=>2]);
        $a=$f();test_assert_same($a,$f());$id=$a['workspace_id'];
        $row=$db->query('SELECT customer_id,enabled FROM support_workspaces WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);test_assert_same(['customer_id'=>1,'enabled'=>0],$row);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
        support_setup_denied(fn()=>$s->change(1,'wrong','create-workspace-002','create-workspace',0,0,['name'=>'No']),422);
        support_setup_denied(fn()=>$s->change(6,'synthetic-setup-password','create-workspace-003','create-workspace',0,0,['name'=>'No implicit inhouse']),403);
        $db->exec('UPDATE users SET customer_id=2 WHERE id=1');support_setup_denied($f,403);
    },
    'A malformed saved setup receipt fails without replaying configuration effects' => static function():void{
        $db=support_setup_db();$s=new Settings($db);
        $replay=fn()=>$s->change(1,'synthetic-setup-password','config-replay-000001','workspace',1,1,
            ['name'=>'Saved fixture name','enabled'=>true,'recovery_days'=>0]);
        $first=$replay();
        test_assert_same($first,$replay());
        $write=$db->prepare('UPDATE support_admin_operations SET result_json=?');
        foreach(['{}','{"workspace_id":1,"version":"2"}','{"workspace_id":1,"version":2,"unexpected":true}'] as $incomplete){
            $write->execute([$incomplete]);
            support_setup_denied($replay,409);
            test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
            test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
            test_assert_same('Saved fixture name',$s->detail(1,1)['workspace']['name']);
            test_assert_true(!$db->inTransaction());
        }
    },
    'Managers see only their current organization and explicit workspaces including disabled setup' => static function():void{
        $db=support_setup_db();$s=new Settings($db);
        test_assert_same([1],array_column($s->workspaces(1),'id'));test_assert_same([3],array_column($s->workspaces(3),'id'));
        $d=$s->detail(1,1);test_assert_same(false,str_contains(json_encode($d),'Foreign'));test_assert_same([1,4,7],array_column($d['candidates'],'id'));
        support_setup_denied(fn()=>$s->detail(3,1),403);support_setup_denied(fn()=>$s->detail(2,1),403);
        $db->exec('UPDATE support_workspaces SET enabled=0 WHERE id=1');test_assert_same(false,$s->detail(1,1)['workspace']['enabled']);
        $db->exec('UPDATE support_members SET active=0 WHERE user_id=1');support_setup_denied(fn()=>$s->detail(1,1),403);
    },
    'Membership configuration rejects foreign inactive and final-manager changes and revokes changed-member devices' => static function():void{
        $db=support_setup_db();$s=new Settings($db);$d=new DeviceSessions($db);$token=$d->issue(1,1);
        foreach([2,5]as$id){support_setup_denied(fn()=>$s->change(1,'synthetic-setup-password','foreign-member-000'.$id,'member',1,1,['user'=>$id,'role'=>'manager','active'=>true]),403);}
        support_setup_denied(fn()=>$s->change(1,'synthetic-setup-password','last-manager-00001','member',1,1,['user'=>1,'role'=>'agent','active'=>true]),409);
        test_assert_same(1,$d->authenticate($token,1));
        $s->change(1,'synthetic-setup-password','grant-manager-00001','member',1,1,['user'=>7,'role'=>'manager','active'=>true]);
        $s->change(1,'synthetic-setup-password','revoke-manager-0001','member',1,2,['user'=>1,'role'=>'agent','active'=>false]);
        support_setup_denied(fn()=>$d->authenticate($token,1),401);support_setup_denied(fn()=>$s->detail(1,1),403);
        test_assert_same([7],array_values(array_column(array_filter($s->detail(7,1)['members'],static fn($m)=>(int)$m['active']===1),'id')));
    },
    'Setup versions detect conflicting edits and audit failure rolls back configuration and receipts' => static function():void{
        $db=support_setup_db();$s=new Settings($db);$data=['name'=>'Changed','enabled'=>true,'recovery_days'=>0];
        $db->exec("CREATE TRIGGER audit_fault BEFORE INSERT ON support_admin_events BEGIN SELECT RAISE(ABORT,'synthetic fault');END");
        test_assert_throws(fn()=>$s->change(1,'synthetic-setup-password','atomic-config-00001','workspace',1,1,$data),PDOException::class);
        test_assert_same('Client A',$s->detail(1,1)['workspace']['name']);test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
        $db->exec('DROP TRIGGER audit_fault');$r=$s->change(1,'synthetic-setup-password','atomic-config-00001','workspace',1,1,$data);test_assert_same(2,$r['version']);
        support_setup_denied(fn()=>$s->change(1,'synthetic-setup-password','stale-config-000001','workspace',1,1,$data),409);
    },
    'Site configuration normalizes exact origins keeps private keys out and persists readable branding' => static function():void{
        $db=support_setup_db();$s=new Settings($db);
        foreach(['http://bad.example','https://a.example/path','https://user@a.example','https://*.example','https://-bad.example','https://a.example:99999']as$origin){support_setup_denied(fn()=>Settings::origin($origin),400);}
        test_assert_same('https://a.example',Settings::origin('https://a.example:443/'));
        test_assert_same('#000000',Settings::ink('#ffffff'));test_assert_same('#ffffff',Settings::ink('#000000'));
        $r=$s->change(1,'synthetic-setup-password','new-site-color-0001','site',1,1,['site'=>0,'name'=>'Plain <script>brand</script>','origin'=>'https://example.com/','color'=>'#FFFFFF','enabled'=>false]);
        $sites=$s->detail(1,1)['sites'];$site=array_values(array_filter($sites,static fn($x)=>(int)$x['id']===$r['site_id']))[0];
        test_assert_same('https://example.com',$site['origin']);test_assert_same('#ffffff',$site['color']);test_assert_same(0,$site['enabled']);
        test_assert_same(48,strlen($site['public_key']));test_assert_same(false,str_contains(json_encode($sites),'password_hash'));
    },
    'Current organization checks deny stale memberships from moved users across all conversation and device reads' => static function():void{
        $db=support_setup_db();$desk=new Desk($db);$devices=new DeviceSessions($db);$cap=str_repeat('b',64);
        $c=$desk->start('setup-client-a-0001','scope-start-000001',$cap,'Scope','Hello');$token=$devices->issue(1,1);
        $db->exec('UPDATE users SET customer_id=2 WHERE id=1');
        test_assert_same([],$desk->workspaces(Actor::agent(1)));
        support_setup_denied(fn()=>$desk->history(1,$c['id'],Actor::agent(1)),403);
        support_setup_denied(fn()=>$desk->send(1,$c['id'],Actor::agent(1),'moved-user-send-001','Denied'),403);
        support_setup_denied(fn()=>$devices->authenticate($token,1),403);
    },
    'Offline recovery after browser expiry rotates both keys and retries without extending absolute life or exposing notes' => static function():void{
        $db=support_setup_db();support_setup_recovery($db);$now=time();$clock=static function()use(&$now):int{return $now;};$desk=new Desk($db,$clock);$r=new Recovery($db,$clock);
        $old=str_repeat('a',64);$proof=str_repeat('b',64);$new=str_repeat('c',64);$replacement=str_repeat('d',64);
        $c=$desk->start('setup-client-a-0001','recovery-start-0001',$old,'Recovery','Hello',hash('sha256',$proof));
        $desk->send(1,$c['id'],Actor::agent(1),'recovery-private-01','Private note',true);
        $now+=86401;support_setup_denied(fn()=>$desk->history(1,$c['id'],Actor::visitor($old)),404);
        $ack=$r->recover('setup-client-a-0001','recovery-start-0001',$proof,'recover-operation-01',$new,$replacement);
        $now+=10;test_assert_same($ack,$r->recover('setup-client-a-0001','recovery-start-0001',$proof,'recover-operation-01',$new,$replacement));
        support_setup_denied(fn()=>$r->recover('setup-client-a-0001','recovery-start-0001',$proof,'other-recovery-op01',str_repeat('e',64),str_repeat('f',64)),404);
        support_setup_denied(fn()=>$desk->history(1,$c['id'],Actor::visitor($old)),404);
        $h=$desk->history(1,$c['id'],Actor::visitor($new));test_assert_same(1,count($h['messages']));test_assert_same(false,str_contains(json_encode($h),'Private note'));
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_recovery_operations')->fetchColumn());
        test_assert_same(3,(int)$db->query('SELECT COUNT(*) FROM support_events')->fetchColumn());
        test_assert_same(hash('sha256',$replacement),$db->query('SELECT proof_hash FROM support_requester_keys')->fetchColumn());
        $now+=86401;
        test_assert_same($ack,$r->recover('setup-client-a-0001','recovery-start-0001',$proof,'recover-operation-01',$new,$replacement));
        support_setup_denied(fn()=>$desk->history(1,$c['id'],Actor::visitor($new)),404);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_recovery_operations')->fetchColumn());
        $ack2=$r->recover('setup-client-a-0001','recovery-start-0001',$replacement,'recover-operation-02',str_repeat('e',64),str_repeat('f',64));
        support_setup_denied(fn()=>$r->recover('setup-client-a-0001','recovery-start-0001',$proof,'recover-operation-01',$new,$replacement),404);
        test_assert_same($ack['recovery_expires'],$ack2['recovery_expires']);
        $now=$ack['recovery_expires'];support_setup_denied(fn()=>$r->recover('setup-client-a-0001','recovery-start-0001',str_repeat('f',64),'recover-operation-03',$old,$proof),404);
    },
    'Recovery rejects typed email foreign sites altered retries disabled sites and explicitly revoked visitor factors' => static function():void{
        $db=support_setup_db();support_setup_recovery($db);$desk=new Desk($db);$r=new Recovery($db);$cap=str_repeat('a',64);$proof=str_repeat('b',64);
        $c=$desk->start('setup-client-a-0001','recovery-start-0001',$cap,'Recovery','Hello',hash('sha256',$proof));
        foreach([['setup-client-a-0001','someone@example.invalid'],['setup-client-b-0001',$proof]]as[$site,$bad]){support_setup_denied(fn()=>$r->recover($site,'recovery-start-0001',$bad,'recover-operation-01',str_repeat('c',64),str_repeat('d',64)),404);}
        $db->exec('UPDATE support_sites SET enabled=0 WHERE id=1');support_setup_denied(fn()=>$desk->history(1,$c['id'],Actor::visitor($cap)),404);
        test_assert_same(1,count($desk->history(1,$c['id'],Actor::agent(1))['messages']));
        support_setup_denied(fn()=>$r->recover('setup-client-a-0001','recovery-start-0001',$proof,'recover-operation-01',str_repeat('c',64),str_repeat('d',64)),404);
        $db->exec('UPDATE support_sites SET enabled=1 WHERE id=1');
        (new Settings($db))->change(1,'synthetic-setup-password','revoke-visitors-001','revoke-visitors',1,2,['site'=>1]);
        support_setup_denied(fn()=>$desk->history(1,$c['id'],Actor::visitor($cap)),404);
        support_setup_denied(fn()=>$r->recover('setup-client-a-0001','recovery-start-0001',$proof,'recover-operation-01',str_repeat('c',64),str_repeat('d',64)),404);
    },
    'Recovery audit failure rolls back both keys and exact retry later stores one rotation' => static function():void{
        $db=support_setup_db();support_setup_recovery($db);$desk=new Desk($db);$proof=str_repeat('b',64);$old=str_repeat('a',64);
        $c=$desk->start('setup-client-a-0001','recovery-start-0001',$old,'Recovery','Hello',hash('sha256',$proof));$r=new Recovery($db);
        $db->exec("CREATE TRIGGER recovery_event_fault BEFORE INSERT ON support_events BEGIN SELECT RAISE(ABORT,'synthetic fault');END");
        $call=fn()=>$r->recover('setup-client-a-0001','recovery-start-0001',$proof,'recover-operation-01',str_repeat('c',64),str_repeat('d',64));
        test_assert_throws($call,PDOException::class);test_assert_same(1,count($desk->history(1,$c['id'],Actor::visitor($old))['messages']));
        test_assert_same(hash('sha256',$proof),$db->query('SELECT proof_hash FROM support_requester_keys')->fetchColumn());test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_recovery_operations')->fetchColumn());
        $db->exec('DROP TRIGGER recovery_event_fault');$call();$call();test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_recovery_operations')->fetchColumn());
    },
];
