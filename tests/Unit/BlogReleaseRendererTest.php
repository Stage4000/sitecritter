<?php
declare(strict_types=1);
/** @return array<mixed> */
function blog_release_snapshot():array{return ['website'=>['id'=>20,'service_id'=>10,'name'=>'Example site'],'publication'=>['theme_revision'=>2,'navigation_revision'=>3,'theme'=>['accent'=>'#124A83','footer_text'=>'Saved footer'],'navigation'=>[['label'=>'Home','path'=>'/']]],'selected'=>['id'=>1,'revision'=>4,'website_id'=>20,'content'=>['title'=>'Selected new title','slug'=>'first','body'=>'Selected new body','summary'=>'Introduction']],'published'=>[['id'=>1,'revision'=>2,'website_id'=>20,'content'=>['title'=>'Old selected title','slug'=>'first','body'=>'Old selected body']],['id'=>2,'revision'=>3,'website_id'=>20,'content'=>['title'=>'Previously published','slug'=>'second','body'=>'Previously published body']]]];}
return [
'Blog address checks preserve existing legacy releases and reserve media only on checked routes' => static function (): void {
    $snapshot = blog_release_snapshot();
    $snapshot['selected']['content']['slug'] = 'media';
    $renderer = new App\Services\BlogReleaseRenderer();
    $legacyFiles = $renderer->render($snapshot)['files'];
    test_assert_same(['index.html', 'media/index.html', 'second/index.html'], array_keys($legacyFiles));
    test_assert_true(str_contains($legacyFiles['media/index.html'], 'Selected new body'));
    $delivery = ['customerId'=>1,'origin'=>'https://site.example.invalid','builderReleaseId'=>str_repeat('a',64)];
    test_assert_throws(fn () => $renderer->render($snapshot, $delivery), DomainException::class);
    foreach (['manifest', 'index'] as $slug) {
        $snapshot['selected']['content']['slug'] = $slug;
        test_assert_throws(fn () => $renderer->render($snapshot), DomainException::class);
        test_assert_throws(fn () => $renderer->render($snapshot, $delivery), DomainException::class);
    }
},
'Blog release is deterministic and binds selected plus prior published snapshots with hashes'=>static function():void{
$r=new App\Services\BlogReleaseRenderer();$input=blog_release_snapshot();$a=$r->render($input);$input['published']=array_reverse($input['published']);test_assert_same($a,$r->render($input));test_assert_same(['first/index.html','index.html','second/index.html'],array_keys($a['files']));test_assert_true(str_contains($a['files']['first/index.html'],'Selected new body')&&!str_contains($a['files']['first/index.html'],'Old selected body'));test_assert_true(str_contains($a['files']['second/index.html'],'Previously published body'));test_assert_same(hash('sha256',$a['manifestJson']),$a['releaseId']);foreach($a['files'] as $path=>$bytes){test_assert_same(hash('sha256',$bytes),$a['manifest'][$path]['sha256']);test_assert_same(strlen($bytes),$a['manifest'][$path]['size']);}$m=json_decode($a['manifestJson'],true);test_assert_same(4,$m['selected_revision']);test_assert_same(2,$m['theme_revision']);test_assert_same(3,$m['navigation_revision']);},
 'Checked Blog related reading links only other articles in the approved exact topic, at most three' => static function():void {
    $snapshot = blog_release_snapshot();
    $snapshot['publication']['layout'] = ['layout'=>'reading','showDetails'=>true,'revision'=>1];
    $snapshot['selected']['content']['category'] = 'Studio & archive';
    $snapshot['published'][1]['content']['category'] = 'Studio & archive';
    $snapshot['published'][1]['content']['title'] = 'Guide <two>';
    foreach ([3,4,5,6] as $id) {
        $snapshot['published'][] = ['id'=>$id,'revision'=>1,'website_id'=>20,'content'=>[
            'title'=>'Guide '.$id,'slug'=>'guide-'.$id,'body'=>'A published body',
            'category'=>$id===6?'Studio + archive':'Studio & archive']];
    }
    $delivery = ['customerId'=>1,'origin'=>'https://site.example.invalid','builderReleaseId'=>str_repeat('a',64)];
    $renderer = new App\Services\BlogReleaseRenderer();
    $release = $renderer->render($snapshot,$delivery);
    $page = $release['files']['blog/first/index.html'];
    test_assert_same(1,preg_match('~<section class="blog-related".*?</section>~s',$page,$match));
    test_assert_true(str_contains($match[0],'More in Studio &amp; archive'));
    test_assert_true(str_contains($match[0],'<a href="/blog/second/">Guide &lt;two&gt;</a>'));
    test_assert_true(str_contains($match[0],'<a href="/blog/guide-3/">Guide 3</a>'));
    test_assert_true(str_contains($match[0],'<a href="/blog/guide-4/">Guide 4</a>'));
    test_assert_same(3,substr_count($match[0],'<li>'));
    foreach (['/blog/first/','/blog/guide-5/','/blog/guide-6/'] as $excluded) {
        test_assert_true(!str_contains($match[0],$excluded));
    }
    test_assert_true(!str_contains($release['files']['blog/guide-6/index.html'],'class="blog-related"'));
    $snapshot['published'] = array_reverse($snapshot['published']);
    test_assert_same($release,$renderer->render($snapshot,$delivery));
    $snapshot['publication']['layout']['showDetails'] = false;
    $hidden = $renderer->render($snapshot,$delivery);
    foreach ($hidden['files'] as $path=>$bytes) {
        test_assert_true(!str_contains($path,'/topics/'));
        test_assert_true(!str_contains($bytes,'blog-related'));
        test_assert_true(!str_contains($bytes,'More in Studio'));
    }
 },
'Blog release refuses tenant media path and filename collisions without external effects'=>static function():void{
$r=new App\Services\BlogReleaseRenderer();foreach(['foreign','collision','path','empty','theme','nav','count'] as $bad){$s=blog_release_snapshot();switch($bad){case 'foreign':$s['selected']['website_id']=99;break;case 'collision':$s['selected']['content']['slug']='second';break;case 'path':$s['selected']['content']['slug']='../escape';break;case 'empty':$s['selected']['content']['body']='';break;case 'theme':$s['publication']['theme']['accent']='red';break;case 'nav':$s['publication']['navigation'][0]['path']='//attacker.test';break;case 'count':$s['published']=array_fill(0,101,$s['published'][0]);break;}test_assert_throws(fn()=>$r->render($s),DomainException::class);}
$s=blog_release_snapshot();$s['selected']['content']['asset_id']=5;$s['selected']['media']=['asset_id'=>5,'website_id'=>20,'service_id'=>10,'path'=>'/uploads/service-10/photo.jpg','sha256'=>str_repeat('a',64)];$a=$r->render($s);test_assert_true(str_contains($a['files']['first/index.html'],'/uploads/service-10/photo.jpg'));$s['selected']['media']['website_id']=21;test_assert_throws(fn()=>$r->render($s),DomainException::class);},
'Blog release escapes content metadata and navigation while preserving readable plain text'=>static function():void{
$s=blog_release_snapshot();$s['selected']['content']['body']='<script>alert(1)</script>';$s['selected']['content']['title']='"><script>Title</script>';$s['publication']['navigation'][0]['label']='<img src=x>';$s['publication']['theme']['footer_text']='<iframe>footer</iframe>';$a=(new App\Services\BlogReleaseRenderer())->render($s);foreach($a['files'] as $html){test_assert_true(!str_contains($html,'<script>')&&!str_contains($html,'<iframe>')&&!str_contains($html,'<img src=x>'));}test_assert_true(str_contains($a['files']['first/index.html'],'&lt;script&gt;alert(1)&lt;/script&gt;'));},
 'Blog topic inventory rejects malformed snapshots without dropping valid uncategorized articles' => static function(): void {
    $renderer = new App\Services\BlogReleaseRenderer();
    test_assert_same([], $renderer->topicInventory([['id' => 1, 'content' => []]]));
    foreach (['article', ['id' => 1, 'content' => 'content']] as $malformed) {
        try {
            $renderer->topicInventory([$malformed]);
        } catch (DomainException $error) {
            test_assert_same('Invalid snapshot structure.', $error->getMessage());
            continue;
        }
        throw new RuntimeException('Malformed article snapshot was accepted.');
    }
 },
 'Checked Blog topic archives use exact selected labels and distinct stable paths'=>static function():void {
    $snapshot = blog_release_snapshot();
    $snapshot['publication']['layout'] = ['layout' => 'feature', 'showDetails' => true, 'revision' => 1];
    $snapshot['selected']['content']['category'] = 'Research & notes';
    $snapshot['published'][0]['content']['category'] = 'Former topic';
    $snapshot['published'][1]['content']['category'] = 'Research & notes';
    $snapshot['published'][] = ['id' => 3, 'revision' => 1, 'website_id' => 20, 'content' =>
        ['title' => 'Separate series', 'slug' => 'third', 'body' => 'Third body', 'category' => 'Research + notes']];
    $snapshot['published'][] = ['id' => 4, 'revision' => 1, 'website_id' => 20, 'content' =>
        ['title' => 'All about topics', 'slug' => 'topics', 'body' => 'Fourth body', 'category' => '日記']];
    $delivery = ['customerId' => 1, 'origin' => 'https://site.example.invalid', 'builderReleaseId' => str_repeat('a', 64)];
    $renderer = new App\Services\BlogReleaseRenderer();
    $release = $renderer->render($snapshot, $delivery);
    $manifest = json_decode($release['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
    test_assert_same(3, $manifest['format']);
    test_assert_same(3, count($manifest['topics']));
    $paths = [];
    foreach ($manifest['topics'] as $path => $topic) {
        $paths[$topic['label']] = $path;
        $file = $release['files'][ltrim($path, '/') . 'index.html'];
        test_assert_true(str_contains($file, 'href="' . $delivery['origin'] . $path . '"'));
        test_assert_true(str_contains($file, 'class="blog-index blog-index-feature"'));
    }
    $shared = $paths['Research & notes'];
    test_assert_true($shared !== $paths['Research + notes']);
    test_assert_same([1, 2], $manifest['topics'][$shared]['article_ids']);
    $sharedHtml = $release['files'][ltrim($shared, '/') . 'index.html'];
    test_assert_true(str_contains($sharedHtml, '<h1>Research &amp; notes</h1>'));
    test_assert_true(str_contains($sharedHtml, 'href="/blog/first/"') && str_contains($sharedHtml, 'href="/blog/second/"'));
    test_assert_true(!str_contains($sharedHtml, 'href="/blog/third/"'));
    test_assert_true(isset($release['files']['blog/topics/index.html']));
    $snapshot['published'] = array_reverse($snapshot['published']);
    test_assert_same($release, $renderer->render($snapshot, $delivery));
 },
 'Blog release limits expanded output bytes rather than trusting input text lengths'=>static function():void{
$s=blog_release_snapshot();$s['published']=[];for($i=1;$i<=100;$i++){$s['published'][]=['id'=>$i,'revision'=>1,'website_id'=>20,'content'=>['title'=>'Article '.$i,'slug'=>'article-'.$i,'body'=>str_repeat('&',50000)]];}$s['selected']=$s['published'][0];test_assert_throws(fn()=>(new App\Services\BlogReleaseRenderer())->render($s),DomainException::class);
},
];
