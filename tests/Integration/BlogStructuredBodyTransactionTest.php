<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Services\BlogArticleBody;
use App\Services\BlogCheckedPublication;
use App\Services\BlogConflict;
use App\Services\BuilderRedirectPublication;
use App\Services\ManagedPathRegistry;

/** Pure admission only: no schema, socket, duplicate option or non-loopback target. */
function structured_body_native_server_dsn(mixed $dsn):bool
{
    if(!is_string($dsn)||!str_starts_with($dsn,'mysql:')||preg_match('/\s/',$dsn))return false;
    $options=[];
    foreach(explode(';',substr($dsn,6)) as $part) {
        if(!preg_match('/\A(host|port|charset)=([^;=]+)\z/D',$part,$match)||isset($options[$match[1]]))return false;
        $options[$match[1]]=$match[2];
    }
    return count($options)===3&&($options['host']??null)==='127.0.0.1'
        &&($options['charset']??null)==='utf8mb4'&&preg_match('/\A[1-9][0-9]{0,4}\z/D',$options['port']??'')===1
        &&(int)$options['port']<=65535;
}
$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!structured_body_native_server_dsn($dsn)) {
    fwrite(STDERR,"Explicit disposable loopback MariaDB server fixture configuration is required. No database action performed.\n");exit(1);
}
require dirname(__DIR__).'/bootstrap.php';

final class StructuredBodyNativePdo extends PDO
{
    public string $fault='';
    public function commit():bool {
        $fault=$this->fault;$this->fault='';if($fault==='before')return false;
        $ok=parent::commit();if($fault==='after')throw new RuntimeException('Synthetic commit acknowledgement loss.');return $ok;
    }
}
function structured_body_native_app(PDO $pdo,string $root):Application
{
    $registry=new class implements ManagedPathRegistry {
        public function rootsForService(int $serviceId,int $customerId):array {return $serviceId===10&&$customerId===1?['/blog']:[];}
    };
    return new class($pdo,$root,$registry) extends Application {
        private readonly Database $connection;
        public function __construct(PDO $pdo,string $root,ManagedPathRegistry $registry) {
            parent::__construct(['name'=>'Synthetic structured Blog','url'=>'https://platform.example.test',
                'paths'=>['views'=>dirname(__DIR__,2).'/views','uploads'=>$root.'/releases/test/public/uploads'],
                'builder'=>['release_bindings'=>[10=>['website_id'=>20,'customer_id'=>1,'origin'=>'https://blog.customer.invalid']]]],managedPathRegistry:$registry);
            $this->connection=new class($pdo) extends Database {public function __construct(private readonly PDO $connection){parent::__construct([]);}public function pdo():PDO{return $this->connection;}};
        }
        public function db():Database{return $this->connection;}
    };
}
function structured_body_native_document(string $text='Native authored words'):array
{
    return ['format'=>1,'blocks'=>[['type'=>'heading','level'=>2,'text'=>'A structured heading'],['type'=>'paragraph','text'=>$text],
        ['type'=>'list','ordered'=>true,'items'=>['First native item','第二个项目']],
        ['type'=>'image','asset_id'=>100,'alt_text'=>'Native photo description','caption'=>'Preserved native caption']]];
}
function structured_body_native_pdo(string $database):StructuredBodyNativePdo
{
    return new StructuredBodyNativePdo((string)getenv('MIGRATION_TEST_DSN').';dbname='.$database,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
}
if(($argv[1]??'')==='--worker') {
    $payload=json_decode((string)fgets(STDIN),true,16,JSON_THROW_ON_ERROR);$database=$payload['database']??'';$root=$payload['root']??'';
    if(!is_string($database)||!preg_match('/\Asitecritter_blog_body_[a-f0-9]{16}\z/D',$database)||!is_string($root)
        ||!preg_match('~\A'.preg_quote(sys_get_temp_dir(), '~').'/sitecritter-blog-body-[a-f0-9]{16}\z~D',$root)||is_link($root)||!is_dir($root))exit(2);
    $app=structured_body_native_app(structured_body_native_pdo($database),$root);
    echo "READY\n";fflush(STDOUT);if(trim((string)fgets(STDIN))!=='GO')exit(2);
    try {$app->blog()->saveDraft(1,10,(int)$payload['article'],['title'=>'Native structured article','slug'=>'native-article','body'=>structured_body_native_document($payload['text'])],(int)$payload['revision'],1);echo "SAVED\n";}
    catch(BlogConflict){echo "CONFLICT\n";}
    exit(0);
}

$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$token=bin2hex(random_bytes(8));$database='sitecritter_blog_body_'.$token;$root=sys_get_temp_dir().'/sitecritter-blog-body-'.$token;
$server->exec('CREATE DATABASE `'.$database.'`');$children=[];$pipes=[];$passed=0;$prior=$_SESSION??[];
try {
    mkdir($root.'/site',0700,true);mkdir($root.'/shared/uploads/service-10',0700,true);mkdir($root.'/releases/test/public',0700,true);
    symlink($root.'/shared/uploads',$root.'/releases/test/public/uploads');
    $photo=$root.'/shared/uploads/service-10/'.str_repeat('a',40).'.png';
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII=',true);test_assert_true(is_string($png));file_put_contents($photo,$png);
    file_put_contents($root.'/site/unchanged.txt','Synthetic native source marker');
    $pdo=structured_body_native_pdo($database);$app=structured_body_native_app($pdo,$root);
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration)$pdo->exec((string)file_get_contents($migration));
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic owner','owner@example.invalid',NOW(),NOW()),(2,'Foreign owner','foreign@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES(1,1,'Synthetic author','author@example.invalid','unused',1,NOW(),NOW()),(2,2,'Foreign author','foreign@example.invalid','unused',1,NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin');INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at) VALUES(1,1,'Synthetic Builder plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES(10,1,1,'Synthetic site','website_hosting','active','paid',NOW(),NOW()),(11,2,1,'Foreign site','website_hosting','active','paid',NOW(),NOW())");
    $site=$pdo->prepare("INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES(20,10,'Synthetic Blog',?,'draft','{}',1,NOW(),NOW()),(21,11,'Foreign Blog','/synthetic-unused','draft','{}',1,NOW(),NOW())");$site->execute([$root.'/site']);
    $pdo->exec("INSERT INTO domains(customer_id,service_id,domain_name,is_primary,status,created_at,updated_at) VALUES(1,10,'blog.customer.invalid',1,'dns_ready',NOW(),NOW())");
    $asset=$pdo->prepare('INSERT INTO website_assets(id,website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at) VALUES(100,20,?,?,?,?,?,?,NOW(),NOW()),(101,21,?,?,?,?,?,?,NOW(),NOW())');
    $asset->execute(['Owned photo',basename($photo),'image/png',strlen($png),'/uploads/service-10/'.basename($photo),'Owned description',
        'Foreign photo','foreign.png','image/png',strlen($png),'/uploads/service-11/foreign.png','Foreign description']);
    $_SESSION=['auth_user_id'=>1,'_csrf_token'=>'native-structured'];
    $app->builder()->createPage(1,10,['title'=>'Home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Synthetic home','hero_body'=>'Existing home words'],1);
    $builder=new BuilderRedirectPublication($app);$builder->save(1,10,1,0,'',[]);$builderReview=$builder->review(1,10);test_assert_true($builderReview['candidate']!==null);
    $builder->publish(1,10,1,(int)$builderReview['redirect_state']['revision'],$builderReview['candidate']['id']);
    $blog=$app->blog();$checked=new BlogCheckedPublication($app);$peerPdo=structured_body_native_pdo($database);$peer=structured_body_native_app($peerPdo,$root);$peerPdo->exec('SET SESSION innodb_lock_wait_timeout=1');
    $state=static function()use($pdo):array {$r=[];foreach(['website_articles','website_article_revisions','website_blog_publication_plans','website_blog_checked_releases','website_blog_release_heads','website_blog_scheduled_releases','audit_logs'] as $table)$r[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll();return $r;};
    $pass=static function(string $message)use(&$passed):void {++$passed;echo '[PASS] MariaDB '.$message."\n";};
    $document=structured_body_native_document();$input=['title'=>'Native structured article','slug'=>'native-article','body'=>$document];
    $id=$blog->saveDraft(1,10,null,$input,0,1);test_assert_same($document,$blog->workspace(1,10,$id)['article']['content']['body']);
    $original=$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' AND revision=1')->fetchColumn();
    $pass('full migrated SQL stores exact nested Unicode document with managed-root owned media');

    $before=$state();$prepared=$checked->prepare(1,10,1,$id,1);test_assert_same($before,$state());$selected=$checked->select(1,10,1,$id,1,$prepared['generation'],$prepared['id']);
    $delivery=$checked->selectedDelivery(1,10);$manifest=json_decode($delivery['manifestJson'],true,32,JSON_THROW_ON_ERROR);test_assert_same(4,$manifest['format']);
    test_assert_true(str_contains($delivery['files']['blog/native-article/index.html'],'<ol><li>First native item</li>'));
    $media=$manifest['articles'][0]['inline_media'][0];$filename=$media['sha256'].'.png';test_assert_same($png,$delivery['files']['blog/media/'.$filename]);
    $pass('format4 checked selection binds actual inline bytes semantic markup and exact digest inventory');

    $before=$state();test_assert_same($png,$checked->previewMedia(1,10,1,$id,1,$selected,$filename,$selected)['bytes']);test_assert_same($before,$state());
    unlink($photo);test_assert_same($delivery,$checked->selectedDelivery(1,10));test_assert_same($png,$checked->previewMedia(1,10,1,$id,1,$selected,$filename,$selected)['bytes']);file_put_contents($photo,$png);
    $pass('private approved photo read and source deletion retain immutable selected bytes without writes');

    $second=$input;$second['body']=structured_body_native_document('Peer saved words');$blog->saveDraft(1,10,$id,$second,1,1);$before=$state();
    test_assert_throws(fn()=>$peer->blog()->saveDraft(1,10,$id,$input,1,1),BlogConflict::class);test_assert_same($before,$state());
    test_assert_same($original,$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' AND revision=1')->fetchColumn());
    $pass('stale SQL writers cannot overwrite newer structured content or immutable source revision');

    $router=(static fn()=>(require dirname(__DIR__,2).'/bootstrap/app.php'))()->router();
    $form=['_csrf'=>'native-structured','revision'=>'1','title'=>'Retained title','slug'=>'native-article','body_mode'=>'structured','body_blocks'=>BlogArticleBody::editorRows($document),'body_action'=>'add:h3']
        +array_fill_keys(['summary','seo_title','seo_description','author_name','category','asset_id','alt_text'],'');
    $response=$router->dispatch(new App\Http\Request('POST','/services/10/articles/'.$id,[],$form,'',[]),$app);$html=(new ReflectionProperty($response,'body'))->getValue($response);
    test_assert_same(200,(new ReflectionProperty($response,'status'))->getValue($response));test_assert_true(str_contains($html,'name="revision" value="1"'));test_assert_same($before,$state());
    unset($form['body_action']);$response=$router->dispatch(new App\Http\Request('POST','/services/10/articles/'.$id,[],$form,'',[]),$app);test_assert_same(409,(new ReflectionProperty($response,'status'))->getValue($response));test_assert_same($before,$state());
    $pass('actual native compose response retains original stale revision rather than rebasing onto peer content');

    $raceInput=$second;$raceInput['body']=structured_body_native_document('Race baseline');$blog->saveDraft(1,10,$id,$raceInput,2,1);
    try {
        foreach(['Left reviewed text','Right reviewed text'] as $text) {
            $childPipes=[];$child=proc_open([PHP_BINARY,__FILE__,'--worker'],[['pipe','r'],['pipe','w'],['pipe','w']],$childPipes);
            if(!is_resource($child))throw new RuntimeException('Cannot start isolated SQL worker.');$children[]=$child;$pipes[]=$childPipes;
            fwrite($childPipes[0],json_encode(['database'=>$database,'root'=>$root,'article'=>$id,'revision'=>3,'text'=>$text],JSON_THROW_ON_ERROR)."\n");fflush($childPipes[0]);stream_set_timeout($childPipes[1],20);test_assert_same("READY\n",fgets($childPipes[1]));
        }
        $pdo->beginTransaction();$pdo->query('SELECT id FROM website_articles WHERE id='.$id.' FOR UPDATE')->fetchAll();foreach($pipes as $p){fwrite($p[0],"GO\n");fflush($p[0]);}$pdo->commit();
        $results=[];foreach($pipes as $p){$results[]=trim((string)fgets($p[1]));fclose($p[0]);fclose($p[1]);test_assert_same('',stream_get_contents($p[2]));fclose($p[2]);}
        foreach($children as $child)test_assert_same(0,proc_close($child));$children=[];$pipes=[];sort($results);test_assert_same(['CONFLICT','SAVED'],$results);
    } finally {if($pdo->inTransaction())$pdo->rollBack();}
    test_assert_same(4,$blog->workspace(1,10,$id)['article']['revision']);test_assert_same(4,(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions WHERE article_id='.$id)->fetchColumn());
    $pass('two actual SQL PHP processes append exactly one new document for the same expected revision');

    $before=$state();$pdo->exec("CREATE TRIGGER body_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic body audit failure'");
    try {test_assert_throws(fn()=>$blog->saveDraft(1,10,$id,$input,4,1),RuntimeException::class);}finally{$pdo->exec('DROP TRIGGER body_audit_failure');}test_assert_same($before,$state());
    $pass('late metadata audit failure rolls back both nested body and revision pointer');

    foreach(['before','after'] as $fault) {
        $revision=$blog->workspace(1,10,$id)['article']['revision'];$before=$state();$pdo->fault=$fault;
        test_assert_throws(fn()=>$blog->saveDraft(1,10,$id,$input,$revision,1),RuntimeException::class);
        if($fault==='before')test_assert_same($before,$state());
        else {$saved=$state();test_assert_same($revision+1,$blog->workspace(1,10,$id)['article']['revision']);test_assert_throws(fn()=>$blog->saveDraft(1,10,$id,$input,$revision,1),BlogConflict::class);test_assert_same($saved,$state());}
    }
    $pass('commit-before and acknowledgement-loss outcomes never silently repeat or flatten a saved document');

    $revision=$blog->workspace(1,10,$id)['article']['revision'];$before=$state();
    foreach(['SELECT id FROM users WHERE id=1 FOR UPDATE','SELECT user_id FROM user_roles WHERE user_id=1 FOR UPDATE','SELECT id FROM services WHERE id=10 FOR UPDATE',
        'SELECT id FROM plans WHERE id=1 FOR UPDATE','SELECT id FROM websites WHERE id=20 FOR UPDATE','SELECT id FROM website_articles WHERE id='.$id.' FOR UPDATE','SELECT id FROM website_assets WHERE id=100 FOR UPDATE'] as $lock) {
        $pdo->beginTransaction();try{$pdo->query($lock)->fetchAll();test_assert_throws(fn()=>$peer->blog()->saveDraft(1,10,$id,$input,$revision,1),RuntimeException::class);}finally{$pdo->rollBack();}test_assert_same($before,$state());
    }
    $pass('current actor tenant enrollment article and actual owned media locks fence a structured save');

    $bad=$input;$bad['body']['blocks'][3]['asset_id']=101;test_assert_throws(fn()=>$blog->saveDraft(1,10,$id,$bad,$revision,1),DomainException::class);
    test_assert_throws(fn()=>$blog->saveDraft(2,10,$id,$input,$revision,2),DomainException::class);test_assert_throws(fn()=>$blog->saveDraft(1,10,$id,['title'=>'Old scalar client','body'=>'Flattened'],$revision,1),DomainException::class);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');try{test_assert_throws(fn()=>$blog->saveDraft(1,10,$id,$input,$revision,1),DomainException::class);}finally{$pdo->exec('INSERT INTO user_roles VALUES(1,1,NOW())');}
    test_assert_same($before,$state());$pass('foreign photo owner revoked role and an old scalar client cannot replace structured content');

    $body=$blog->version(1,10,$id,1)['article']['content']['body'];test_assert_same($document,$body);$next=$blog->restoreDraft(1,10,$id,1,$revision,1);test_assert_same($original,$pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id='.$id.' AND revision='.$next)->fetchColumn());
    test_assert_same($document,json_decode(App\Services\BlogDraftSource::render($blog->version(1,10,$id,1)['article']['content'],1),true,32,JSON_THROW_ON_ERROR)['content']['body']);
    test_assert_true(str_contains(App\Services\BlogDraftText::render($blog->version(1,10,$id,1)['article']['content'],1),'Caption: Preserved native caption'));
    $pass('restore and explicit JSON or human-readable exports preserve exact old structured source and descriptions');

    $before=$state();
    $constraints=static fn():array=>$pdo->query("SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME
        FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('website_article_revisions','website_blog_publication_plans','website_blog_scheduled_releases')
        AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION")->fetchAll();
    $originalConstraints=$constraints();$swapped=false;
    try {
        // LIKE copies columns/indexes, not foreign keys. Inbound plan/schedule
        // constraints follow the original InnoDB table during this owned swap.
        $pdo->exec('CREATE TABLE body_revision_shadow LIKE website_article_revisions');
        $pdo->exec('ALTER TABLE body_revision_shadow ENGINE=MyISAM');
        $pdo->exec('INSERT INTO body_revision_shadow SELECT * FROM website_article_revisions');
        $pdo->exec('RENAME TABLE website_article_revisions TO body_revision_original,body_revision_shadow TO website_article_revisions');$swapped=true;
        test_assert_same('MyISAM',$pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='website_article_revisions'")->fetchColumn());
        $guardFailure=null;
        try {$blog->saveDraft(1,10,$id,$input,$next,1);} catch (RuntimeException $error) {$guardFailure=$error;}
        test_assert_true($guardFailure instanceof RuntimeException,'Nontransactional article storage must refuse the save.');
        test_assert_same('Article draft could not be confirmed; do not retry automatically.',$guardFailure->getMessage());
        $guardCause=$guardFailure->getPrevious();
        test_assert_true($guardCause instanceof RuntimeException,'The safe refusal must retain its storage-guard cause.');
        test_assert_same(RuntimeException::class,$guardCause::class);
        test_assert_same('Article draft requires all article tables to use InnoDB.',$guardCause->getMessage());
        test_assert_same($before,$state());
    } finally {
        if($swapped) {$pdo->exec('DROP TABLE website_article_revisions');$pdo->exec('RENAME TABLE body_revision_original TO website_article_revisions');}
        else {$pdo->exec('DROP TABLE IF EXISTS body_revision_shadow');}
    }
    test_assert_same($originalConstraints,$constraints());test_assert_same($before,$state());test_assert_same('Synthetic native source marker',file_get_contents($root.'/site/unchanged.txt'));
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());$pass('nontransactional history fails closed and no public file job or native operation is produced');
    echo "Passed: $passed; Failed: 0\n";
} finally {
    foreach($children as $child)if(is_resource($child)){proc_terminate($child);proc_close($child);}
    foreach($pipes as $p)foreach($p as $pipe)if(is_resource($pipe))fclose($pipe);
    if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();$_SESSION=$prior;$server->exec('DROP DATABASE `'.$database.'`');
    $remove=static function(string $path)use(&$remove):void{if(is_link($path)||!is_dir($path)){if(file_exists($path)||is_link($path))unlink($path);return;}foreach(scandir($path)?:[] as $name)if($name!=='.'&&$name!=='..')$remove($path.'/'.$name);rmdir($path);};
    if(is_dir($root))$remove($root);
}
