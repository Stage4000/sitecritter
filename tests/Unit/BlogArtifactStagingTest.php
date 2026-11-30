<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogArtifactFixtureWriter.php';
function blog_artifact_fixture(array $files):array{$manifest=[];foreach($files as $path=>$bytes){$manifest[$path]=['sha256'=>hash('sha256',$bytes),'size'=>strlen($bytes)];}ksort($manifest,SORT_STRING);$json=json_encode(['format'=>1,'files'=>$manifest],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);return [

'files'=>$files,'manifest'=>$manifest,'manifestJson'=>$json,'releaseId'=>hash('sha256',$json)];}
return [
 'Blog real renderer artifact stages with full binding metadata'=>static function():void{$w=new Tests\Support\BlogArtifactFixtureWriter();try{$snapshot=['website'=>['id'=>20,'service_id'=>10,'name'=>'Fixture'],'publication'=>['theme_revision'=>1,'navigation_revision'=>1,'theme'=>[],'navigation'=>[]],'selected'=>['id'=>1,'revision'=>1,'website_id'=>20,'content'=>['title'=>'Article','slug'=>'article','body'=>'Fixture body']],'published'=>[]];$artifact=(new App\Services\BlogReleaseRenderer())->render($snapshot);$dir=$w->stage($artifact);foreach($artifact['files'] as $path=>$bytes){test_assert_same($bytes,file_get_contents($dir.'/'.$path));}test_assert_same(20,json_decode($artifact['manifestJson'],true)['website_id']);}finally{$w->cleanup();}},
 'Blog fixture stages exact verified bytes and refuses overwrite'=>static function():void{$w=new Tests\Support\BlogArtifactFixtureWriter();try{$a=blog_artifact_fixture(['index.html'=>'Index','article-one/index.html'=>'Article']);$dir=$w->stage($a);test_assert_same('Article',file_get_contents($dir.'/article-one/index.html'));test_assert_throws(fn()=>$w->stage($a),RuntimeException::class);test_assert_same('Index',file_get_contents($dir.'/index.html'));}finally{$w->cleanup();}},
 'Blog fixture rejects traversal remote collision malformed manifests and size limits before output'=>static function():void{$w=new Tests\Support\BlogArtifactFixtureWriter();try{foreach(['../index.html','/index.html','a/../index.html','a//index.html','//remote/index.html','Upper/index.html','a/b/index.html'] as $path){test_assert_throws(fn()=>$w->stage(blog_artifact_fixture(['index.html'=>'I',$path=>'X'])),RuntimeException::class);}$a=blog_artifact_fixture(['index.html'=>'I']);$a['files']['index.html']='tampered';test_assert_throws(fn()=>$w->stage($a),RuntimeException::class);$a=blog_artifact_fixture(['index.html'=>'I']);$a['manifestJson']='{}';test_assert_throws(fn()=>$w->stage($a),RuntimeException::class);test_assert_throws(fn()=>$w->stage(blog_artifact_fixture(['index.html'=>str_repeat('x',6*1024*1024+1)])),RuntimeException::class);test_assert_throws(fn()=>$w->stage(blog_artifact_fixture(['index.html'=>str_repeat('x',524289)])),RuntimeException::class);$large=['index.html'=>str_repeat('x',524288)];for($i=0;$i<12;$i++){$large['large-'.$i.'/index.html']=str_repeat('x',524288);}test_assert_throws(fn()=>$w->stage(blog_artifact_fixture($large)),RuntimeException::class);$files=['index.html'=>'I'];for($i=0;$i<101;$i++){$files['article-'.$i.'/index.html']='X';}test_assert_throws(fn()=>$w->stage(blog_artifact_fixture($files)),RuntimeException::class);test_assert_same(['.','..'],scandir($w->root()));}finally{$w->cleanup();}},
 'Blog fixture partial write false throw and dishonest count clean only new artifact'=>static function():void{$w=new Tests\Support\BlogArtifactFixtureWriter();try{$good=blog_artifact_fixture(['index.html'=>'Existing']);$old=$w->stage($good);foreach([static fn($s,$b)=>fwrite($s,substr($b,0,1)),static fn($s,$b)=>false,static function($s,$b){throw new RuntimeException('fixture fault');},static function($s,$b){fwrite($s,'wrong');return strlen($b);}] as $write){$a=blog_artifact_fixture(['index.html'=>'New artifact bytes']);test_assert_throws(fn()=>$w->stage($a,$write),RuntimeException::class);test_assert_true(!file_exists($w->root().'/'.$a['releaseId']));test_assert_same('Existing',file_get_contents($old.'/index.html'));}}finally{$w->cleanup();}},
 'Blog fixture refuses preexisting symlink without touching its target' => static function(): void {
     $writer = new Tests\Support\BlogArtifactFixtureWriter();
     $target = sys_get_temp_dir() . '/sitecritter-blog-symlink-' . bin2hex(random_bytes(8));
     mkdir($target, 0700);
     file_put_contents($target . '/keep', 'Unchanged');
     $artifact = blog_artifact_fixture(['index.html' => 'I']);
     $link = $writer->root() . '/' . $artifact['releaseId'];
     try {
         test_assert_true(symlink($target, $link));
         test_assert_throws(fn () => $writer->stage($artifact), RuntimeException::class, 'Existing artifact');
     } finally {
         if (is_link($link)) {
             test_assert_true(DIRECTORY_SEPARATOR === '\\' ? rmdir($link) : unlink($link));
         }
         test_assert_same('Unchanged', file_get_contents($target . '/keep'));
         unlink($target . '/keep');
         rmdir($target);
         $writer->cleanup();
     }
 },
];
