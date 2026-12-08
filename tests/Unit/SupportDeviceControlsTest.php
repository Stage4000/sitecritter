<?php
declare(strict_types=1);

use App\Application;
use App\Controllers\AuthController;
use App\Http\Request;
use App\SupportDesk\{DeviceSessions, Schema, SupportError, Transaction};

function support_device_seed(PDO $db): void
{
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,is_active INTEGER,password_hash TEXT)');
    $s=$db->prepare('INSERT INTO users VALUES (?,1,?)');
    foreach ([1,2] as $id) { $s->execute([$id,password_hash('synthetic-device-password', PASSWORD_DEFAULT)]); }
    $db->exec('ALTER TABLE users ADD COLUMN customer_id BIGINT NULL;UPDATE users SET customer_id=id');
    Schema::install($db);
    $db->exec("INSERT INTO support_workspaces VALUES (1,1,'Client A',1,0),(2,2,'Foreign workspace',1,0),(3,1,'Client A second workspace',1,0);
        INSERT INTO support_members VALUES (1,1,'manager',1),(2,2,'agent',1),(3,1,'agent',1)");
}
function support_device_db(): PDO
{ $db=new PDO('sqlite::memory:');support_device_seed($db);return $db; }
function support_device_denial(callable $action,int $status): void
{
    try { $action(); } catch(SupportError $error) {test_assert_same($status,$error->status);return;}
    throw new RuntimeException('Expected device denial.');
}
final class SupportDeviceCommitFailure extends PDO
{
    public bool $fail=false;
    public bool $committed=false;
    public function commit(): bool
    {
        if (!$this->fail) {return parent::commit();}
        if ($this->committed) {parent::commit();}
        return false;
    }
}
function support_device_app(): Application
{
    return new Application(['db'=>['dsn'=>'sqlite::memory:','user'=>null,'pass'=>null,
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
}
return [
    'Device discovery authenticates its one workspace and refuses changed secrets and revocation' => static function(): void {
        $db=support_device_db();$devices=new DeviceSessions($db);$token=$devices->issue(1,3);
        test_assert_same(['user_id'=>1,'workspace_id'=>3],$devices->discover($token));
        support_device_denial(fn()=>$devices->authenticate($token,1),401);
        [$selector]=explode('.',$token);
        support_device_denial(fn()=>$devices->discover($selector.'.'.str_repeat('0',64)),401);
        $db->exec('UPDATE support_members SET active=0 WHERE workspace_id=3 AND user_id=1');
        support_device_denial(fn()=>$devices->discover($token),403);
        $db->exec('UPDATE support_members SET active=1 WHERE workspace_id=3 AND user_id=1');
        support_device_denial(fn()=>$devices->discover($token),401);
    },
    'Device enrollment requires current password and membership without storing plaintext credentials' => static function(): void {
        $db=support_device_db();$devices=new DeviceSessions($db);
        support_device_denial(fn()=>$devices->enroll(1,1,''),422);
        support_device_denial(fn()=>$devices->enroll(1,1,'wrong'),422);
        support_device_denial(fn()=>$devices->enroll(1,2,'synthetic-device-password'),403);
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_devices')->fetchColumn());
        $token=$devices->enroll(1,1,'synthetic-device-password');
        test_assert_same(1,$devices->authenticate($token,1));
        $serialized=json_encode($db->query('SELECT * FROM support_devices')->fetchAll(PDO::FETCH_ASSOC));
        test_assert_same(false,str_contains($serialized,'synthetic-device-password'));
        test_assert_same(false,str_contains($serialized,explode('.',$token)[1]));
    },
    'Remembered device expiration filters run before paging and use one exact cutoff' => static function (): void {
        $db=support_device_db();$devices=new DeviceSessions($db, static fn():int=>1800000000);
        $current=$devices->issue(1,1);$other=$devices->issue(2,2);
        $selector=explode('.',$current)[0];
        $copy=$db->prepare('INSERT INTO support_devices SELECT ?,secret_hash,user_id,workspace_id,password_fingerprint,?,?,revoked,created_at FROM support_devices WHERE selector=?');
        for($id=1;$id<=105;$id++){$copy->execute([sprintf('%032x',$id),1800000600,1800000000,$selector]);}
        $copy->execute([str_repeat('f',32),1800000000,1800000600,$selector]);
        $fresh=$devices->listing(1,$current,'','unexpired');test_assert_same([$selector],array_column($fresh['devices'],'id'));
        test_assert_same(true,$fresh['devices'][0]['current']);test_assert_same(false,$fresh['has_more']);
        $expired=$devices->listing(1,$current,'','expired');test_assert_same(100,count($expired['devices']));test_assert_same(true,$expired['has_more']);
        test_assert_same(str_repeat('f',32),$expired['devices'][0]['id']);
        $later=$devices->listing(1,$current,$expired['cursor'],'expired');test_assert_same(6,count($later['devices']));
        test_assert_same(false,$later['has_more']);test_assert_true(!str_contains(json_encode($later),explode('.',$other)[0]));
        support_device_denial(fn()=>$devices->listing(1,$current,'','unknown'),400);
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_devices WHERE revoked=1')->fetchColumn());
    },
    'Own device list paginates without hashes secrets or foreign workspace metadata' => static function(): void {
        $db=support_device_db();$devices=new DeviceSessions($db);
        $current=$devices->issue(1,1);$foreign=$devices->issue(2,2);
        $page=$devices->listing(1,$current);
        test_assert_same(1,count($page['devices']));test_assert_same(true,$page['devices'][0]['current']);
        test_assert_same('Client A',$page['devices'][0]['workspace']);
        foreach (['secret_hash','password_fingerprint','user_id',explode('.',$current)[1],'Foreign workspace'] as $private) {
            test_assert_same(false,str_contains(json_encode($page),$private));
        }
        $s=$db->prepare('INSERT INTO support_devices SELECT ?,secret_hash,user_id,workspace_id,password_fingerprint,expires_at,idle_until,revoked,created_at FROM support_devices WHERE selector=?');
        for($i=1;$i<=105;$i++) {$s->execute([sprintf('%032x',$i),explode('.',$current)[0]]);}
        $first=$devices->listing(1,$current);test_assert_same(100,count($first['devices']));test_assert_same(true,$first['has_more']);
        $next=$devices->listing(1,$current,$first['cursor']);test_assert_same(6,count($next['devices']));test_assert_same(false,$next['has_more']);
        test_assert_same(106,count(array_unique(array_column([...$first['devices'],...$next['devices']],'id'))));
        support_device_denial(fn()=>$devices->listing(1,'','bad cursor'),400);
        test_assert_same(2,$devices->authenticate($foreign,2));
    },
    'Owned revocation and sign out others cannot affect another account and preserve only the full valid current cookie' => static function(): void {
        $db=support_device_db();$d=new DeviceSessions($db);$current=$d->issue(1,1);$other=$d->issue(1,3);$foreign=$d->issue(2,2);
        support_device_denial(fn()=>$d->revokeOwned(1,explode('.',$foreign)[0],'synthetic-device-password'),404);
        support_device_denial(fn()=>$d->revokeOthers(1,$current,'wrong'),422);
        test_assert_same(1,$d->revokeOthers(1,$current,'synthetic-device-password'));
        test_assert_same(1,$d->authenticate($current,1));support_device_denial(fn()=>$d->authenticate($other,3),401);
        test_assert_same(2,$d->authenticate($foreign,2));
        $forged=explode('.',$current)[0].'.'.str_repeat('f',64);
        test_assert_same(1,$d->revokeOthers(1,$forged,'synthetic-device-password'));
        support_device_denial(fn()=>$d->authenticate($current,1),401);
        $next=$d->issue(1,1);$d->revokeOwned(1,explode('.',$next)[0],'synthetic-device-password');
        $d->revokeOwned(1,explode('.',$next)[0],'synthetic-device-password');
        support_device_denial(fn()=>$d->authenticate($next,1),401);
    },
    'Password role and workspace ownership changes invalidate remembered access and observed removal stays revoked' => static function(): void {
        $db=support_device_db();$d=new DeviceSessions($db);
        foreach (["UPDATE users SET password_hash='changed' WHERE id=1", "UPDATE support_members SET role='agent' WHERE workspace_id=1 AND user_id=1", "UPDATE support_workspaces SET customer_id=9 WHERE id=1"] as $change) {
            $token=$d->issue(1,1);$db->exec($change);support_device_denial(fn()=>$d->authenticate($token,1),str_contains($change,'customer_id')?403:401);
            test_assert_same(1,(int)$db->query("SELECT revoked FROM support_devices WHERE selector='".explode('.',$token)[0]."'")->fetchColumn());
        }
        $db->exec('UPDATE support_workspaces SET customer_id=1 WHERE id=1');
        $token=$d->issue(1,1);$db->exec('UPDATE support_members SET active=0 WHERE user_id=1');
        support_device_denial(fn()=>$d->authenticate($token,1),403);
        $db->exec('UPDATE support_members SET active=1 WHERE user_id=1');support_device_denial(fn()=>$d->authenticate($token,1),401);
    },
    'Platform logout revokes all own support workspaces and retains unrelated platform session data' => static function(): void {
        $previous=$_SESSION??[];
        try {
            $app=support_device_app();$db=$app->db()->pdo();support_device_seed($db);$d=new DeviceSessions($db);
            $a=$d->issue(1,1);$b=$d->issue(1,3);$foreign=$d->issue(2,2);
            $_SESSION=['auth_user_id'=>1,'admin_customer_preview'=>2,'admin_customer_create_nonce'=>'fixture','cart'=>'keep'];
            $app->auth()->logout();
            test_assert_same(['cart'=>'keep'],$_SESSION);
            support_device_denial(fn()=>$d->authenticate($a,1),401);support_device_denial(fn()=>$d->authenticate($b,3),401);
            test_assert_same(2,$d->authenticate($foreign,2));
        } finally {$_SESSION=$previous;}
    },
    'Optional support tables do not become a platform logout prerequisite' => static function(): void {
        $previous=$_SESSION??[];
        try {$_SESSION=['auth_user_id'=>1];$app=support_device_app();$app->auth()->logout();test_assert_same([], $_SESSION);}
        finally {$_SESSION=$previous;}
    },
    'Failed support revocation ends platform session clears its device cookie and reports uncertainty without false success' => static function(): void {
        $previous=$_SESSION??[];
        try {
            $app=support_device_app();$db=$app->db()->pdo();support_device_seed($db);
            $d=new DeviceSessions($db);$token=$d->issue(1,1);
            $db->exec("CREATE TRIGGER fail_revoke BEFORE UPDATE ON support_devices BEGIN SELECT RAISE(ABORT,'synthetic failure');END");
            $_SESSION=['auth_user_id'=>1,'_csrf_token'=>'device-csrf'];
            $response=(new AuthController($app))->logout(new Request('POST','/logout',[],['_csrf'=>'device-csrf'],'',['REMOTE_ADDR'=>'192.0.2.54']));
            test_assert_same(false,isset($_SESSION['auth_user_id']));
            test_assert_true(str_contains(serialize($_SESSION),'could not be confirmed as revoked'));
            test_assert_same(false,str_contains(serialize($_SESSION),'You have been signed out.'));
            $headers=(new ReflectionProperty($response,'headers'))->getValue($response);
            test_assert_same(DeviceSessions::CLEAR_COOKIE,$headers['Set-Cookie']);
            $db->exec('DROP TRIGGER fail_revoke');test_assert_same(1,$d->authenticate($token,1));
        } finally {$_SESSION=$previous;}
    },
    'Device changes require an owned transaction and a confirmed commit even when the server has committed' => static function(): void {
        foreach ([false,true] as $committed) {
            $db=new SupportDeviceCommitFailure('sqlite::memory:');support_device_seed($db);$d=new DeviceSessions($db);
            $token=$d->issue(1,1);$db->committed=$committed;$db->fail=true;
            test_assert_throws(fn()=>$d->revokeOwned(1,explode('.',$token)[0],'synthetic-device-password'),RuntimeException::class,'commit could not be confirmed');
            test_assert_same($committed?1:0,(int)$db->query('SELECT revoked FROM support_devices')->fetchColumn());
            $db->fail=false;$db->beginTransaction();
            test_assert_throws(fn()=>$d->issue(1,1),RuntimeException::class,'owned transaction');$db->rollBack();
            test_assert_throws(fn()=>Transaction::run($db,static fn()=>null,['support_devices; DROP TABLE users']),RuntimeException::class,'Unsupported');
        }
    },
];
