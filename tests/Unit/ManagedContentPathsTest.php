<?php
declare(strict_types=1);
use App\Application;
use App\Services\ManagedPathRegistry;
require_once dirname(__DIR__).'/Support/BuilderSocialLinksFixture.php';
function managed_fixture(callable $test):void {
 $f=new Tests\Support\BuilderSocialLinksFixture();
 try {
  $base=$f->application();
  $registry=new class implements ManagedPathRegistry {
   public function rootsForService(int $serviceId,int $customerId):array { return $serviceId===10&&$customerId===1?['/blog']:[]; }
  };
  $app=new Application($base->config(),null,$registry);
  $app->db()->pdo()->sqliteCreateFunction('NOW',static fn():string=>'2026-01-01 00:00:00');
  $test($f,$base,$app,$app->db()->pdo());
 } finally {$f->cleanup();}
}
function managed_snapshot(PDO $db):array {
 $out=[];foreach(['websites','website_pages','website_page_revisions','audit_logs','service_events'] as $table){$out[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);}return $out;
}
return [
 'Malformed restore page records are refused before changing files or saved pages'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   $base->builder()->createPage(1,10,['title'=>'Existing page','slug'=>'/existing'],null);
   $before=managed_snapshot($db);
   $path=$f->root.'/must-not-create';
   $restore=new ReflectionMethod(App\Services\BackupService::class,'restoreWebsiteSnapshot');
   foreach (['not a list', [null], [['slug'=>'/valid','current_content'=>7]], [['slug'=>'/valid','published_content'=>'old text']]] as $pages) {
    test_assert_throws(fn()=>$restore->invoke($app->backups(),10,['site_path'=>$path,'pages'=>$pages]),RuntimeException::class,'Backup');
    test_assert_same($before,managed_snapshot($db));
    test_assert_true(!file_exists($path));
    test_assert_true(!$db->inTransaction());
   }
  });
 },
 'Malformed saved template records preserve existing pages and logs'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   $db->exec("ALTER TABLE template_pages ADD COLUMN content_json TEXT NOT NULL DEFAULT '{}'; INSERT INTO templates(id,name,is_active,theme_json) VALUES(7,'Draft starter',1,'{}'); INSERT INTO template_pages(id,template_id,title,slug,is_homepage,sort_order,content_json) VALUES(7,7,'Saved','/new',0,0,'42')");
   $before=managed_snapshot($db);
   test_assert_throws(fn()=>$app->builder()->applyTemplate(1,10,7,null),RuntimeException::class,'A saved template page cannot be used for replacement');
   test_assert_same($before,managed_snapshot($db));
   test_assert_true(!$db->inTransaction());
   $db->exec("UPDATE template_pages SET content_json='{}'; UPDATE templates SET theme_json='42'");
   test_assert_throws(fn()=>$app->builder()->applyTemplate(1,10,7,null),RuntimeException::class,'Saved template records cannot be used for replacement');
   test_assert_same($before,managed_snapshot($db));
  });
 },
 'Managed replacement refuses removal and rename of existing reserved metadata before mutations'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   $id=$base->builder()->createPage(1,10,['title'=>'Existing blog','slug'=>'/blog'],null);
   $db->exec("ALTER TABLE template_pages ADD COLUMN content_json TEXT NOT NULL DEFAULT '{}'; INSERT INTO templates(id,name,is_active,theme_json) VALUES(7,'Safe incoming',1,'{}'); INSERT INTO template_pages(id,template_id,title,slug,is_homepage,sort_order) VALUES(7,7,'Safe','/safe',0,0)");
   $before=managed_snapshot($db);
   $calls=[
    fn()=>$app->builder()->applyTemplate(1,10,7,null),
    fn()=>(new ReflectionMethod(App\Services\ImportService::class,'applyImport'))->invoke($app->imports(),20,['pages'=>[['title'=>'Safe','slug'=>'/safe']]]),
    fn()=>(new ReflectionMethod(App\Services\BackupService::class,'restoreWebsiteSnapshot'))->invoke($app->backups(),10,['site_path'=>$f->root.'/must-not-create','pages'=>[['slug'=>'/safe']]]),
    fn()=>(new ReflectionMethod(App\Services\BackupService::class,'restoreWebsiteSnapshot'))->invoke($app->backups(),10,['site_path'=>$f->root.'/must-not-create','pages'=>[]]),
    fn()=>$app->builder()->saveDraft(1,10,$id,['title'=>'Renamed away','slug'=>'/safe'],null),
   ];
   foreach($calls as $call){test_assert_throws($call,RuntimeException::class,'managed content');test_assert_same($before,managed_snapshot($db));test_assert_true(!file_exists($f->root.'/must-not-create'));test_assert_same(['.','..'],scandir($f->root.'/published'));}
  });
 },
 'Default off composition preserves legacy replacement and rename behavior'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   $id=$base->builder()->createPage(1,10,['title'=>'Existing blog','slug'=>'/blog'],null);
   $base->managedContentPaths()->assertServiceReplacement(10,[['slug'=>'/safe']]);
   $base->managedContentPaths()->assertWebsiteReplacement(20,[]);
   $base->builder()->saveDraft(1,10,$id,['title'=>'Renamed','slug'=>'/safe'],null);
   test_assert_same('/safe',$db->query('SELECT slug FROM website_pages WHERE id='.$id)->fetchColumn());
   $base->builder()->saveDraft(1,10,$id,['title'=>'Existing blog','slug'=>'/blog'],null);
   (new ReflectionMethod(App\Services\ImportService::class,'applyImport'))->invoke($base->imports(),20,['pages'=>[['title'=>'Safe','slug'=>'/safe']]]);
   test_assert_same(['/safe'],$db->query('SELECT slug FROM website_pages')->fetchAll(PDO::FETCH_COLUMN));
  });
 },
 'Enrolled noncolliding replacements remain usable across template import and metadata restore'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   $db->exec("ALTER TABLE template_pages ADD COLUMN content_json TEXT NOT NULL DEFAULT '{}'; INSERT INTO templates(id,name,is_active,theme_json) VALUES(7,'Safe incoming',1,'{}'); INSERT INTO template_pages(id,template_id,title,slug,is_homepage,sort_order) VALUES(7,7,'Safe','/safe',0,0)");
   $app->builder()->applyTemplate(1,10,7,null);
   test_assert_same(['/safe'],$db->query('SELECT slug FROM website_pages')->fetchAll(PDO::FETCH_COLUMN));
   (new ReflectionMethod(App\Services\ImportService::class,'applyImport'))->invoke($app->imports(),20,['pages'=>[['title'=>'Imported','slug'=>'/imported']]]);
   test_assert_same(['/imported'],$db->query('SELECT slug FROM website_pages')->fetchAll(PDO::FETCH_COLUMN));
   (new ReflectionMethod(App\Services\BackupService::class,'restoreWebsiteSnapshot'))->invoke($app->backups(),10,['site_path'=>$f->root.'/published','published_at'=>null,'pages'=>[['title'=>'Restored','slug'=>'/restored']]]);
   test_assert_same(['/restored'],$db->query('SELECT slug FROM website_pages')->fetchAll(PDO::FETCH_COLUMN));
   test_assert_same(['.','..'],scandir($f->root.'/published'));
  });
 },
 'Managed reservation rejects canonical descendants and malformed aliases but preserves neighbors'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   foreach(['/blog','/blog/post','/blog/','/BLOG','/%62log','/a/../blog','//blog','/blog\\x','/blog?x',null] as $slug){test_assert_throws(fn()=>$app->managedContentPaths()->assertServicePages(10,[['slug'=>$slug]]),RuntimeException::class);}
   $app->managedContentPaths()->assertServicePages(10,[['slug'=>'/'],['slug'=>'/blogger'],['slug'=>'/about/team']]);
   $db->exec('INSERT INTO services(id,customer_id) VALUES(11,2)');
   $app->managedContentPaths()->assertServicePages(11,[['slug'=>'/blog']]);
   $base->managedContentPaths()->assertServicePages(10,[['slug'=>'/blog']]);
   test_assert_throws(fn()=>$app->managedContentPaths()->assertServicePages(999,[['slug'=>'/safe']]),RuntimeException::class);
   test_assert_throws(fn()=>$app->managedContentPaths()->assertWebsitePages(999,[]),RuntimeException::class);
  });
 },
 'Managed registry failures and malformed declarations cannot become no enrollment'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   foreach(['throws','malformed'] as $mode){$registry=new class($mode) implements ManagedPathRegistry {public function __construct(private string $mode){} public function rootsForService(int $serviceId,int $customerId):array{if($this->mode==='throws'){throw new RuntimeException('Unavailable registry');}return ['/blog/../private'];}};
    $other=new Application($base->config(),null,$registry);test_assert_throws(fn()=>$other->managedContentPaths()->assertServicePages(10,[['slug'=>'/safe']]),RuntimeException::class);
   }
  });
 },
 'Managed guards stop create save template import and restore before metadata mutation'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   $db->exec("ALTER TABLE template_pages ADD COLUMN content_json TEXT NOT NULL DEFAULT '{}'; INSERT INTO templates(id,name,is_active,theme_json) VALUES(7,'Reserved',1,'{}'); INSERT INTO template_pages(id,template_id,title,slug,is_homepage,sort_order) VALUES(7,7,'Reserved','/blog',0,0)");
   $before=managed_snapshot($db);
   $calls=[
    fn()=>$app->builder()->createPage(1,10,['title'=>'Collision','slug'=>'/blog'],null),
    fn()=>$app->builder()->saveDraft(1,10,$f->contactPageId,['title'=>'Collision','slug'=>'/blog/post'],null),
    fn()=>$app->builder()->applyTemplate(1,10,7,null),
    fn()=>(new ReflectionMethod(App\Services\ImportService::class,'applyImport'))->invoke($app->imports(),20,['pages'=>[['slug'=>'/safe'],['slug'=>'/blog']]]),
    fn()=>(new ReflectionMethod(App\Services\BackupService::class,'restoreWebsiteSnapshot'))->invoke($app->backups(),10,['site_path'=>$f->root.'/must-not-create','pages'=>[['slug'=>'/blog']]])
   ];
   foreach($calls as $call){test_assert_throws($call,RuntimeException::class,'managed content');test_assert_same($before,managed_snapshot($db));test_assert_true(!file_exists($f->root.'/must-not-create'));test_assert_same(['.','..'],scandir($f->root.'/published'));}
  });
 },
 'Managed publish and lifecycle guards preserve previous files and publication pointers'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   $id=$base->builder()->createPage(1,10,['title'=>'Legacy blog','slug'=>'/blog'],null);
   $db->exec('UPDATE website_pages SET is_published=1,published_revision_id=current_revision_id');
   $db->exec("UPDATE websites SET publish_status='published'");
   file_put_contents($f->root.'/published/index.html','unchanged root');mkdir($f->root.'/published/blog');file_put_contents($f->root.'/published/blog/index.html','owned generation');
   $before=managed_snapshot($db);
   foreach([fn()=>$app->builder()->publishWebsite(1,10,null),fn()=>$app->builder()->suspendPublishedSiteForService(10,'hold'),fn()=>$app->builder()->restorePublishedSiteForService(10),fn()=>$app->builder()->syncPublishedOutputForService(10)] as $call){test_assert_throws($call,RuntimeException::class,'managed content');test_assert_same($before,managed_snapshot($db));test_assert_same('unchanged root',$f->publishedHtml());test_assert_same('owned generation',$f->publishedHtml('blog/index.html'));}
  });
 },
 'Legacy publication refuses incomplete saved drafts before changing metadata or files'=>static function():void {
  managed_fixture(static function($f,$base,$app,$db):void {
   $db->exec("UPDATE website_pages SET current_revision_id=99999 WHERE id=".(int)$f->contactPageId);
   file_put_contents($f->root.'/published/index.html','prior accepted fixture output');
   $before=managed_snapshot($db);
   test_assert_throws(fn()=>$base->builder()->publishWebsite(1,10,null),RuntimeException::class,'A saved Builder page or revision could not be verified.');
   test_assert_same($before,managed_snapshot($db));
   test_assert_true(!$db->inTransaction());
   test_assert_same('prior accepted fixture output',$f->publishedHtml());
  });
 },
];
