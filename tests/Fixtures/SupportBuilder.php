<?php
declare(strict_types=1);

// Disposable loopback fixture only. Authentication is an explicit seam; the real
// Builder controller, CSRF helpers, SQL, UI partial and browser script run intact.
require dirname(__DIR__).'/bootstrap.php';
$directory=PHP_SAPI==='cli'?($argv[1]??''):(string)getenv('SUPPORT_BUILDER_FIXTURE');
if(!is_file($directory.'/.support-builder-fixture')){exit(2);}
if(PHP_SAPI==='cli'){
    $command=$argv[2]??'';
    if($command==='seed'){
        require dirname(__DIR__).'/Unit/SupportBuilderWidgetTest.php';
        [$db]=supportBuilderFixture();
        $db->exec('CREATE TABLE fixture_actor(user_id INTEGER,mode INTEGER);INSERT INTO fixture_actor VALUES(1,0)');
        $db->exec('VACUUM INTO '.$db->quote($directory.'/fixture.sqlite'));exit;
    }
    $db=new PDO('sqlite:'.$directory.'/fixture.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    switch($command){
        case 'counts': echo json_encode(['audits'=>(int)$db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'receipts'=>(int)$db->query('SELECT COUNT(*) FROM support_builder_operations')->fetchColumn(),'binding'=>$db->query('SELECT * FROM support_builder_widgets')->fetchAll(PDO::FETCH_ASSOC)]);break;
        case 'other-change': (new App\SupportDesk\BuilderWidget($db,true,'https://support.example.test'))->change(1,7,1,'Synthetic builder current password','browser-competing-save',0,4);break;
        case 'revoke': $db->exec('UPDATE support_members SET active=0 WHERE user_id=1');break;
        case 'switch': $db->exec('UPDATE fixture_actor SET user_id=2');break;
        case 'delegated': $db->exec('UPDATE fixture_actor SET mode=1');break;
        case 'preview': $db->exec('UPDATE fixture_actor SET mode=2');break;
        default: exit(2);
    }exit;
}
if(PHP_SAPI!=='cli-server'){exit(2);}
final class SupportBuilderFixtureAuth extends App\Services\AuthService
{
    public function __construct(private readonly PDO $fixture){}
    public function refreshUser():?array{
        $mode=(int)$this->fixture->query('SELECT mode FROM fixture_actor')->fetchColumn();
        unset($_SESSION['customer_support_session'],$_SESSION['admin_customer_preview']);
        if($mode===1)$_SESSION['customer_support_session']=['fixture'=>true];
        if($mode===2)$_SESSION['admin_customer_preview']=['fixture'=>true];
        return $this->user();
    }
    public function user():?array{return $this->fixture->query('SELECT u.id,u.customer_id,u.is_active FROM users u JOIN fixture_actor a ON a.user_id=u.id WHERE u.is_active=1')->fetch(PDO::FETCH_ASSOC)?:null;}
    public function hasRole(string $role):bool{return false;}
}
final class SupportBuilderFixtureApp extends App\Application
{
    public function auth():App\Services\AuthService{return new SupportBuilderFixtureAuth($this->db()->pdo());}
}
session_start();
$config=['url'=>(string)getenv('SUPPORT_BUILDER_FIXTURE_ORIGIN'),'support_builder_enabled'=>true,'support_public_origin'=>'https://support.example.test',
    'db'=>['dsn'=>'sqlite:'.$directory.'/fixture.sqlite','user'=>null,'pass'=>null,'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]];
$app=new SupportBuilderFixtureApp($config);$app->auth()->refreshUser();
$request=App\Http\Request::capture();
if($request->path()==='/services/7/builder/support'){
    $request->setRouteParams(['id'=>'7']);(new App\Controllers\BuilderController($app))->supportWidget($request)->send();return;
}
if($request->path()==='/support/builder.js'){header('Content-Type: text/javascript');readfile(dirname(__DIR__,2).'/public/support/builder.js');return;}
if($request->path()!=='/builder'){http_response_code(404);return;}
header('Content-Type: text/html');header('Cache-Control: no-store');
echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Synthetic Builder</title><style>body{font:16px sans-serif;margin:16px}input,select,button{font:inherit;max-width:100%;box-sizing:border-box}input,select{display:block;width:100%}button{white-space:normal;margin:4px 0}section{overflow-wrap:anywhere}</style><h1>Builder fixture</h1>';
$service=['id'=>7];require dirname(__DIR__,2).'/views/customer/builder-support-widget.php';echo '</html>';
