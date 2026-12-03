<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use App\Application;
use App\Services\BlogCheckedPublication;
use App\Services\BlogConflict;
use App\Services\BlogTopicDirectory;
use App\Services\BlogTopicQuery;
use App\Services\BuilderRedirectPublication;
use App\Services\ManagedPathRegistry;

/** @param array<mixed> $payload */
function topics_maria_app(array $payload): Application
{
    $dsn=(string)getenv('MIGRATION_TEST_DSN');
    if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)
        ||!preg_match('/\Asitecritter_topics_maria_[a-f0-9]{16}\z/D',(string)$payload['database'])){
        throw new RuntimeException('Explicit disposable MariaDB fixture configuration is required.');
    }
    $registry=new class implements ManagedPathRegistry {
        public function rootsForService(int $serviceId,int $customerId):array{return$serviceId===10&&$customerId===1?['/blog']:[];}
    };
    return new Application(['name'=>'Disposable topic organization','url'=>'https://topics.customer.invalid',
        'db'=>['dsn'=>$dsn.';dbname='.$payload['database'],'user'=>(string)getenv('MIGRATION_TEST_USER'),
            'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]],
        'paths'=>['views'=>dirname(__DIR__,2).'/views','uploads'=>$payload['root'].'/uploads'],
        'builder'=>['release_bindings'=>[10=>['website_id'=>20,'customer_id'=>1,'origin'=>'https://topics.customer.invalid']]]],
        managedPathRegistry:$registry);
}

if(($argv[1]??null)==='--worker'){
    $payload=json_decode((string)fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
    $app=topics_maria_app($payload);
    echo "READY\n";flush();$deadline=microtime(true)+20;
    while(!is_file($payload['root'].'/go')){if(microtime(true)>$deadline)exit(3);usleep(1000);}
    try{
        $result=$app->blog()->confirmTopicChanges(1,10,1,20,$payload['ids'],$payload['topic'],$payload['hash']);
        echo json_encode(['status'=>'ok','result'=>$result],JSON_THROW_ON_ERROR)."\n";
    }catch(BlogConflict){echo "{\"status\":\"conflict\"}\n";}
    catch(Throwable $error){echo json_encode(['status'=>'error','class'=>$error::class],JSON_THROW_ON_ERROR)."\n";exit(2);}
    exit;
}

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB fixture configuration is required.\n");exit(1);
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$token=bin2hex(random_bytes(8));$database='sitecritter_topics_maria_'.$token;
$fixtureRoot=sys_get_temp_dir().'/sitecritter-topics-maria-'.$token;
mkdir($fixtureRoot.'/site',0700,true);mkdir($fixtureRoot.'/uploads',0700,true);
file_put_contents($fixtureRoot.'/site/public-marker.txt','Unchanged synthetic public bytes');
$server->exec('CREATE DATABASE `'.$database.'`');
$prior=$_SESSION??[];$_SESSION=['auth_user_id'=>1,'_csrf_token'=>'synthetic-topics-csrf'];$children=[];
try{
    $payload=['database'=>$database,'root'=>$fixtureRoot];$app=topics_maria_app($payload);$pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[]as$migration)$pdo->exec((string)file_get_contents($migration));
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
        (1,'Synthetic owner','owner@example.invalid',NOW(),NOW()),(2,'Other owner','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES
        (1,1,'Synthetic customer','customer@example.invalid','synthetic',1,NOW(),NOW()),
        (2,2,'Other customer','other@example.invalid','synthetic',1,NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Fixture plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,2,1,'Foreign site','website_hosting','active','paid',NOW(),NOW());");
    $site=$pdo->prepare("INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'Editorial fixture',?,'draft','{}',1,NOW(),NOW())");$site->execute([$fixtureRoot.'/site']);
    $pdo->exec("INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at)
        VALUES(21,11,'Foreign fixture','/synthetic-unused-foreign-path','draft','{}',1,NOW(),NOW());
        INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
        VALUES(1,10,'topics.customer.invalid',1,'dns_ready',NOW(),NOW())");
    $app->builder()->createPage(1,10,['title'=>'Home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Fixture home','hero_body'=>'Original public home'],1);
    $builder=new BuilderRedirectPublication($app);$builder->save(1,10,1,0,'',[]);$builderReview=$builder->review(1,10);
    test_assert_true($builderReview['candidate']!==null);
    $builder->publish(1,10,1,(int)$builderReview['redirect_state']['revision'],$builderReview['candidate']['id']);
    $checked=new BlogCheckedPublication($app);$blog=$app->blog();$directory=new BlogTopicDirectory($app);
    $now=new DateTimeImmutable('2030-04-10T10:00:00Z');
    $draft=static fn(string $title):int=>$app->blog()->saveDraft(1,10,null,['title'=>$title,'body'=>'Private saved '.$title,'category'=>'Workshop'],0,1);
    $planned=static function(string $title,string $local,string $zone='UTC')use($app,$draft,$now):int{
        $id=$draft($title);$check=(new App\Services\BlogPublicationTimePreview())->check($local,$zone,$now);
        $app->blog()->savePublicationPlan(1,10,$id,1,0,['localTime'=>$local,'timezone'=>$zone,'checkedUtc'=>$check['instants'][0]['utc']],1,$now);return$id;
    };
    $approve=static function(int $article)use($checked,$app,$now):array{
        $candidate=$checked->prepare(1,10,1,$article,1);$plan=$app->blog()->publicationPlan(20,$article);
        $checked->schedule(1,10,1,$article,1,$candidate['generation'],$candidate['id'],['version'=>$plan['version'],'utc'=>$plan['utc']],$now);
        return $app->db()->pdo()->query('SELECT * FROM website_blog_scheduled_releases WHERE article_id='.$article)->fetch(PDO::FETCH_ASSOC);
    };
    $baseline=$draft('Already selected');$candidate=$checked->prepare(1,10,1,$baseline,1);$checked->select(1,10,1,$baseline,1,$candidate['generation'],$candidate['id']);
    $positive=$planned('Unchanged positive approval','2030-04-10T10:05');$captured=$approve($positive);
    $worker=new ReflectionMethod($checked,'publishScheduled');
    test_assert_same(true,$worker->invoke($checked,$captured,'2030-04-10 10:05:00'));
    echo "[PASS] MariaDB checked-release positive control can select exact approved bytes\n";

    $one=$planned('Moved New York','2030-04-11T09:00','America/New_York');$two=$planned('Moved UTC','2030-04-12T09:00');$captured=$approve($one);
    $selected=$checked->selectedDelivery(1,10);$articles=$pdo->query('SELECT * FROM website_article_revisions ORDER BY id')->fetchAll();
    $review=$blog->reviewTopicChanges(1,10,[$one,$two],'New topic');
    test_assert_same(['changed'=>2,'plansCancelled'=>2,'approvalsHeld'=>1],$blog->confirmTopicChanges(1,10,1,20,[$one,$two],'New topic',$review['hash']));
    test_assert_same('needs_review',$pdo->query('SELECT status FROM website_blog_scheduled_releases WHERE article_id='.$one)->fetchColumn());
    test_assert_same(false,$worker->invoke($checked,$captured,'2030-04-11 13:00:00'));
    $pdo->exec("UPDATE website_blog_scheduled_releases SET status='scheduled' WHERE article_id=$one");
    test_assert_throws(fn()=>$worker->invoke($checked,$captured,'2030-04-11 13:00:00'),BlogConflict::class);
    test_assert_same(['selected'=>0,'review'=>1],$checked->publishDueSchedules(new DateTimeImmutable('2030-04-11T13:00:00Z')));
    test_assert_same($selected,$checked->selectedDelivery(1,10));
    test_assert_same($articles,$pdo->query('SELECT * FROM website_article_revisions WHERE revision=1 ORDER BY id')->fetchAll());
    test_assert_same([2,2],array_map('intval',$pdo->query("SELECT revision FROM website_articles WHERE id IN ($one,$two) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)));
    test_assert_same([1,1],array_map('intval',$pdo->query("SELECT cancelled FROM website_blog_publication_plans WHERE article_id IN ($one,$two) ORDER BY article_id")->fetchAll(PDO::FETCH_COLUMN)));
    test_assert_same('America/New_York',$pdo->query('SELECT timezone FROM website_blog_publication_plans WHERE article_id='.$one)->fetchColumn());
    echo "[PASS] MariaDB topic changes append immutable versions and revoke plans and approvals; captured and revived workers cannot publish\n";

    $state=static function()use($pdo):array{$out=[];foreach(['website_articles','website_article_revisions','website_blog_publication_plans','website_blog_scheduled_releases','audit_logs','website_blog_release_heads']as$table)$out[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();return$out;};
    $review=$blog->reviewTopicChanges(1,10,[$one,$two],'Another topic');$before=$state();
    $pdo->exec("CREATE TRIGGER topics_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action='blog.draft_topics_organized' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic final audit failure'; END IF; END");
    test_assert_throws(fn()=>$blog->confirmTopicChanges(1,10,1,20,[$one,$two],'Another topic',$review['hash']),RuntimeException::class);
    test_assert_same($before,$state());test_assert_same(false,$pdo->inTransaction());$pdo->exec('DROP TRIGGER topics_audit_failure');
    $pdo->exec("CREATE TRIGGER topics_second_failure BEFORE UPDATE ON website_articles FOR EACH ROW BEGIN IF OLD.id=$two THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic second article failure'; END IF; END");
    test_assert_throws(fn()=>$blog->confirmTopicChanges(1,10,1,20,[$one,$two],'Another topic',$review['hash']),RuntimeException::class);
    test_assert_same($before,$state());$pdo->exec('DROP TRIGGER topics_second_failure');
    echo "[PASS] MariaDB late second-article and final-audit failures roll back every plan approval and audit\n";

    test_assert_throws(fn()=>$blog->reviewTopicChanges(2,10,[$one],'Another topic'),DomainException::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
    test_assert_throws(fn()=>$blog->confirmTopicChanges(1,10,1,20,[$one,$two],'Another topic',$review['hash']),DomainException::class);
    $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');
    $pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
    test_assert_throws(fn()=>$blog->confirmTopicChanges(1,10,1,20,[$one,$two],'Another topic',$review['hash']),DomainException::class);
    $pdo->exec('UPDATE users SET is_active=1 WHERE id=1');
    test_assert_same($before,$state());
    echo "[PASS] MariaDB foreign and revoked site or actor authority cannot organize reviewed drafts\n";

    $raceOne=$planned('Race first','2030-05-10T09:00');$raceTwo=$planned('Race second','2030-05-11T09:00');
    $race=$blog->reviewTopicChanges(1,10,[$raceOne,$raceTwo],'Raced topic');$auditBefore=(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.draft_topics_organized'")->fetchColumn();
    $workerInput=$payload+['ids'=>[$raceOne,$raceTwo],'hash'=>$race['hash'],'topic'=>'Raced topic'];
    for($n=0;$n<2;$n++){
        $process=proc_open([PHP_BINARY,__FILE__,'--worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Could not start independent MariaDB worker');
        fwrite($pipes[0],json_encode($workerInput,JSON_THROW_ON_ERROR)."\n");fclose($pipes[0]);
        test_assert_same('READY',trim((string)fgets($pipes[1])));$children[]=[$process,$pipes];
    }
    file_put_contents($fixtureRoot.'/go','start');$results=[];
    foreach($children as[$process,$pipes]){
        $results[]=json_decode((string)fgets($pipes[1]),true,32,JSON_THROW_ON_ERROR);$stderr=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);test_assert_same(0,proc_close($process));test_assert_same('',$stderr);
    }
    $children=[];$statuses=array_column($results,'status');sort($statuses);test_assert_same(['conflict','ok'],$statuses);
    $raceRows=$pdo->query("SELECT plan_version,cancelled FROM website_blog_publication_plans WHERE article_id IN ($raceOne,$raceTwo) ORDER BY article_id")->fetchAll();
    test_assert_same([2,2],array_map('intval',array_column($raceRows,'plan_version')));
    test_assert_same([1,1],array_map('intval',array_column($raceRows,'cancelled')));
    test_assert_same([2,2],array_map('intval',$pdo->query("SELECT revision FROM website_articles WHERE id IN ($raceOne,$raceTwo) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)));
    test_assert_same($auditBefore+1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.draft_topics_organized'")->fetchColumn());
    test_assert_same($selected,$checked->selectedDelivery(1,10));
    echo "[PASS] Two independent MariaDB processes produce one whole winning topic change and one stale refusal\n";

    $before=$state();$query=BlogTopicQuery::fromInput(['topic'=>'Raced topic']);
    $page=$directory->overview(1,10,$query);test_assert_same(2,$page['matchingCount']);test_assert_same($before,$state());
    $app->router()->get('/services/{id}/articles/topics',[App\Controllers\BlogTopicsController::class,'index']);
    $response=$app->router()->dispatch(new App\Http\Request('GET','/services/10/articles/topics',['topic'=>'Raced topic'],[],'',[]),$app);
    test_assert_same(200,(new ReflectionProperty(App\Http\Response::class,'status'))->getValue($response));
    test_assert_true(str_contains((new ReflectionProperty(App\Http\Response::class,'body'))->getValue($response),'Race first'));
    test_assert_same('Unchanged synthetic public bytes',file_get_contents($fixtureRoot.'/site/public-marker.txt'));
    echo "[PASS] MariaDB native exact-topic query/projection and HTTP render remain scoped read-only with public bytes intact\n";
    $legacyTopic="Garden\tTips";
    $legacy=$blog->saveDraft(1,10,null,['title'=>'Legacy tab topic','body'=>'Private saved legacy topic','category'=>$legacyTopic],0,1);
    $readBefore=$state();
    $legacyPage=$directory->overview(1,10,BlogTopicQuery::fromInput([]));
    $entry=array_values(array_filter($legacyPage['topics'],static fn(array $row):bool=>$row['label']===$legacyTopic));
    test_assert_same(1,count($entry));
    test_assert_same(strtoupper(bin2hex($legacyTopic)),$entry[0]['cursor']);
    $filtered=$directory->overview(1,10,BlogTopicQuery::fromInput(['topic'=>$legacyTopic]));
    test_assert_same([$legacy],array_column($filtered['articles'],'id'));
    $next=$directory->overview(1,10,BlogTopicQuery::fromInput(['topic_after'=>$entry[0]['cursor']]));
    test_assert_true(is_array($next['topics']));
    $legacyResponse=$app->router()->dispatch(new App\Http\Request('GET','/services/10/articles/topics',[],[],'',[]),$app);
    test_assert_same(200,(new ReflectionProperty(App\Http\Response::class,'status'))->getValue($legacyResponse));
    test_assert_true(str_contains((new ReflectionProperty(App\Http\Response::class,'body'))->getValue($legacyResponse),'Legacy tab topic'));
    test_assert_same($readBefore,$state());
    test_assert_throws(fn()=>BlogTopicQuery::destination('assign',$legacyTopic),DomainException::class);
    echo "[PASS] Previously valid tabbed topic renders, filters and pages while new assignments remain strict\n";

}finally{
    foreach($children as[$process,$pipes]){if(is_resource($process))proc_terminate($process);foreach($pipes as$pipe)if(is_resource($pipe))fclose($pipe);}
    $_SESSION=$prior;$server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixtureRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as$file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($fixtureRoot);
}
