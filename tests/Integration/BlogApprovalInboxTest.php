<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use App\Application;
use App\Services\BlogApprovalInbox;
use App\Services\BlogApprovalQuery;

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB fixture configuration is required.\n");exit(1);
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$token=bin2hex(random_bytes(8));$database='sitecritter_approval_inbox_'.$token;$root=sys_get_temp_dir().'/sitecritter-approval-inbox-'.$token;
mkdir($root.'/site',0700,true);mkdir($root.'/uploads',0700,true);file_put_contents($root.'/site/public-marker.txt','Unchanged synthetic public bytes');
$server->exec('CREATE DATABASE `'.$database.'`');$prior=$_SESSION??[];
try{
    $app=new Application(['name'=>'Approval inbox fixture','url'=>'https://approval.customer.invalid',
        'db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>(string)getenv('MIGRATION_TEST_USER'),'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),
            'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]],
        'paths'=>['views'=>dirname(__DIR__,2).'/views','uploads'=>$root.'/uploads']]);
    $pdo=$app->db()->pdo();foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[]as$file)$pdo->exec((string)file_get_contents($file));
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic owner','owner@example.invalid',NOW(),NOW()),(2,'Other owner','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,1,'Fixture customer','customer@example.invalid','synthetic',1,NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer');INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Fixture hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Fixture plan',1,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Fixture site','website_hosting','active','paid',NOW(),NOW())");
    $site=$pdo->prepare("INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'Approval fixture',?,'draft','{}',1,NOW(),NOW())");$site->execute([$root.'/site']);
    $record=static function(string $title,string $topic='Garden',string $status='scheduled')use($app,$pdo):int{
        $id=$app->blog()->saveDraft(1,10,null,['title'=>$title,'body'=>'Private approval body','category'=>$topic],0,1);
        $app->blog()->savePublicationPlan(1,10,$id,1,0,['localTime'=>'2030-04-20T09:00','timezone'=>'UTC','checkedUtc'=>'2030-04-20T09:00:00Z'],1,new DateTimeImmutable('2030-04-01Z'));
        $pdo->prepare('INSERT INTO website_blog_scheduled_releases VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id,str_pad((string)$id,32,'a'),20,10,1,1,1,1,0,str_repeat('b',64),'2030-04-20 09:00:00',$status,null]);return$id;
    };
    $pending=$record('Literal %_! Café');$stale=$record('Old title');$cancelled=$record('Cancelled');$selected=$record('Selection record','garden','selected');$foreign=$record('Foreign recorded customer');
    $app->blog()->saveDraft(1,10,$stale,['title'=>'Current title','category'=>'Garden'],1,1);$app->blog()->cancelPublicationPlan(1,10,$cancelled,1,1);
    $pdo->exec("UPDATE website_blog_scheduled_releases SET customer_id=2 WHERE article_id=$foreign");
    $state=static function()use($pdo):array{$out=[];foreach(['website_articles','website_article_revisions','website_blog_publication_plans','website_blog_scheduled_releases','website_blog_checked_releases','website_blog_release_heads','audit_logs','jobs']as$table)$out[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();return$out;};
    $before=$state();$model=new BlogApprovalInbox($app);$now=new DateTimeImmutable('2030-04-21Z');
    $page=$model->overview(1,10,BlogApprovalQuery::fromInput([]),$now);
    test_assert_same(['pending'=>1,'needs_review'=>1,'cancelled'=>1,'selected'=>1],$page['counts']);
    test_assert_same(true,array_column($page['entries'],null,'id')[$pending]['due']);
    $dashboard = App\Services\DashboardWorkQueues::forCustomer(
        $pdo, ['id'=>1,'customer_id'=>1,'roles'=>['customer']], [$app->services()->forCustomer(1, 10)], '', ''
    );
    test_assert_same(false, $dashboard['partial']);
    test_assert_same(['approvals'=>$page['counts']['needs_review']], $dashboard['sites'][0]['counts']);
    $dueQuery = BlogApprovalQuery::fromInput(['state'=>'due']);
    $edge = $model->overview(1,10,$dueQuery,new DateTimeImmutable('2030-04-20T04:00:00-05:00'));
    test_assert_same(1,$edge['total']);test_assert_same(1,$edge['dueCount']);
    test_assert_same([$pending],array_column($edge['entries'],'id'));
    test_assert_same(0,$model->overview(1,10,$dueQuery,new DateTimeImmutable('2030-04-20T08:59:59Z'))['total']);
    test_assert_same([$pending],array_column($model->overview(1,10,BlogApprovalQuery::fromInput(['q'=>'%_!','topic'=>'Garden']),$now)['entries'],'id'));
    test_assert_same([$selected],array_column($model->overview(1,10,BlogApprovalQuery::fromInput(['topic'=>'garden']),$now)['entries'],'id'));
    test_assert_same($before,$state());echo "[PASS] MariaDB native JSON and state filters stay exact scoped and read-only with prepared statements\n";

    for($n=1;$n<=51;$n++)$record('Paged record '.$n);
    $before=$state();$first=$model->overview(1,10,BlogApprovalQuery::fromInput(['state'=>'pending']),$now);
    test_assert_count(50,$first['entries']);$next=$model->overview(1,10,BlogApprovalQuery::fromInput(['state'=>'pending','after'=>$first['nextAfter']]),$now);
    test_assert_count(2,$next['entries']);test_assert_same([],array_intersect(array_column($first['entries'],'id'),array_column($next['entries'],'id')));
    test_assert_same($before,$state());echo "[PASS] MariaDB filters apply before bounded UTC and article cursor paging without overlaps\n";

    $_SESSION=['auth_user_id'=>1,'_csrf_token'=>'synthetic-approval-csrf'];$app->router()->get('/services/{id}/articles',[App\Controllers\BlogController::class,'index']);
    $response=$app->router()->dispatch(new App\Http\Request('GET','/services/10/articles',['view'=>'approvals','state'=>'needs_review'],[],'',[]),$app);
    test_assert_same(200,(new ReflectionProperty(App\Http\Response::class,'status'))->getValue($response));
    $html=(new ReflectionProperty(App\Http\Response::class,'body'))->getValue($response);
    test_assert_true(str_contains($html,'Current title'));test_assert_true(str_contains($html,'not proof of live publication'));
    test_assert_true(!str_contains($html,'Private approval body'));test_assert_true(!isset($_SESSION['blog_checked_release_reviews']));
    test_assert_same($before,$state());echo "[PASS] MariaDB actual existing-route approval mode renders records without reviews jobs or writes\n";

    test_assert_throws(fn()=>$model->overview(2,10,BlogApprovalQuery::fromInput([]),$now),DomainException::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=0');$before=$state();
    $response=$app->router()->dispatch(new App\Http\Request('GET','/services/10/articles',['view'=>'approvals'],[],'',[]),$app);
    test_assert_same(404,(new ReflectionProperty(App\Http\Response::class,'status'))->getValue($response));
    test_assert_true(!str_contains((new ReflectionProperty(App\Http\Response::class,'body'))->getValue($response),'Current title'));
    test_assert_same($before,$state());test_assert_same('Unchanged synthetic public bytes',file_get_contents($root.'/site/public-marker.txt'));
    echo "[PASS] MariaDB current-owner and enrollment guards hide private records with public bytes intact\n";
}finally{
    $_SESSION=$prior;$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as$file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
