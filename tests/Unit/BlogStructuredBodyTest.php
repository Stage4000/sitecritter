<?php

declare(strict_types=1);
use App\Services\BlogArticleBody;
use App\Services\BlogBodyComposer;
use App\Services\BlogDraftValidation;
use Tests\Support\BlogStructuredBodyFixture;
require_once dirname(__DIR__).'/Support/BlogStructuredBodyFixture.php';

function structured_blog_case(callable $work):void
{
    $fixture=new BlogStructuredBodyFixture();try{$work($fixture);}finally{$fixture->close();}
}
function structured_blog_dom(string $html):DOMXPath
{
    $prior=libxml_use_internal_errors(true);$dom=new DOMDocument();$dom->loadHTML($html);libxml_clear_errors();libxml_use_internal_errors($prior);return new DOMXPath($dom);
}
return [
    'Structured article body preserves explicit semantic values and applies one aggregate document limit'=>static function():void {
        $literal='{"format":1,"blocks":[]}';test_assert_same($literal,BlogArticleBody::fromInput(['body'=>$literal]));
        foreach([[],['body_mode'=>'plain']] as $mode)test_assert_throws(fn()=>BlogArticleBody::fromInput($mode+['body'=>['format'=>1,'blocks'=>[]]]),BlogDraftValidation::class);
        $doc=BlogStructuredBodyFixture::document();test_assert_same($doc,BlogArticleBody::normalize($doc));
        test_assert_same("  Legacy words\n\n## literal example  ",BlogArticleBody::normalize("  Legacy words\n\n## literal example  "));
        $html=BlogArticleBody::html($doc,[1=>'/uploads/service-10/photo.png']);$x=structured_blog_dom($html);
        foreach(['//h2'=>1,'//h3'=>1,'//ul/li'=>2,'//ol/li'=>2,'//figure/img'=>1,'//figcaption'=>1,'//script'=>0] as $path=>$count)test_assert_same($count,$x->query($path)->length);
        $text=BlogArticleBody::plainText($doc);foreach(['## Planning together','### Next steps','- Understand the scope','1. Review the proposal','Photo description: Authored planning photo','Caption: Our first plan'] as $value)test_assert_true(str_contains($text,$value));
        foreach([['format'=>2,'blocks'=>[]],['format'=>1,'blocks'=>[['type'=>'html','html'=>'<script>']]],['format'=>1,'blocks'=>array_fill(0,31,['type'=>'paragraph','text'=>'x'])],
            ['format'=>1,'blocks'=>array_fill(0,2,['type'=>'paragraph','text'=>str_repeat('a',26000)])],['format'=>1,'blocks'=>[['type'=>'heading','level'=>1,'text'=>'Wrong level']]]] as $invalid) {
            test_assert_throws(fn()=>BlogArticleBody::normalize($invalid),BlogDraftValidation::class);
        }
    },
    'Routed structured save preview versions copy and downloads retain every section without publication effects'=>static function():void {
        structured_blog_case(static function($f):void {
            $invalid=$f->input();$invalid['body_mode']='plain';$invalid['body']=['format'=>1,'blocks'=>[]];$invalid['body_blocks']=[];
            $unchanged=$f->state();test_assert_same(422,$f->dispatch('POST','/services/10/articles/new',$invalid)['status']);test_assert_same($unchanged,$f->state());
            $input=$f->input();test_assert_same(302,$f->dispatch('POST','/services/10/articles/new',$input)['status']);
            $body=$f->app->blog()->workspace(1,10,1)['article']['content']['body'];test_assert_same(BlogStructuredBodyFixture::document(),$body);
            $before=$f->state();$preview=$f->dispatch('GET','/services/10/articles/1/preview');test_assert_same(200,$preview['status']);
            $x=structured_blog_dom($preview['body']);test_assert_same(1,$x->query('//div[@class="article-body-structured"]//h3')->length);test_assert_same(1,$x->query('//div[@class="article-body-structured"]//figure/img')->length);
            $json=$f->dispatch('GET','/services/10/articles/1/download',[],['format'=>'json']);$source=json_decode($json['body'],true,32,JSON_THROW_ON_ERROR);
            test_assert_same(200,$json['status']);test_assert_same('application/json; charset=utf-8',$json['headers']['Content-Type']);test_assert_same($body,$source['content']['body']);test_assert_same(false,$source['image_files_included']);
            $text=$f->dispatch('GET','/services/10/articles/1/download');test_assert_true(str_contains($text['body'],'## Planning together'));test_assert_true(str_contains($text['body'],'Caption: Our first plan'));
            $copy=$f->dispatch('GET','/services/10/articles/new',[],['from_article'=>'1','from_version'=>'1']);test_assert_same(200,$copy['status']);test_assert_true(str_contains($copy['body'],'body_blocks[5][caption]'));
            test_assert_same($before,$f->state());
            $input['revision']='1';$input['body_blocks'][1]['text']='A newer private paragraph.';test_assert_same(302,$f->dispatch('POST','/services/10/articles/1',$input)['status']);
            $version=$f->dispatch('GET','/services/10/articles/1/versions/1');test_assert_same(200,$version['status']);test_assert_true(str_contains($version['body'],'Compare with current saved draft'));
            test_assert_same(302,$f->dispatch('POST','/services/10/articles/1/versions/1/restore',['_csrf'=>'structured-blog-token','current_revision'=>'2','confirm_restore'=>'1'])['status']);
            test_assert_same($body,$f->app->blog()->workspace(1,10,1)['article']['content']['body']);
        });
    },
    'Native composing keeps the original stale revision and undo preserves newer retained words'=>static function():void {
        structured_blog_case(static function($f):void {
            $input=$f->input();$f->dispatch('POST','/services/10/articles/new',$input);$input['revision']='1';
            $peer=$input;$peer['body_blocks'][1]['text']='Peer content must survive';$f->dispatch('POST','/services/10/articles/1',$peer);$before=$f->state();
            $input['body_action']='add:h2';$response=$f->dispatch('POST','/services/10/articles/1',$input);test_assert_same(200,$response['status']);
            $x=structured_blog_dom($response['body']);test_assert_same('1',$x->query('//input[@name="revision"]')->item(0)->getAttribute('value'));test_assert_same($before,$f->state());
            unset($input['body_action']);test_assert_same(409,$f->dispatch('POST','/services/10/articles/1',$input)['status']);test_assert_same($before,$f->state());
            $removed=BlogBodyComposer::compose($input,'remove:1');$removed['body_blocks'][0]['text']='New retained heading';
            $undo=BlogBodyComposer::compose($removed,'undo');test_assert_same('New retained heading',$undo['body_blocks'][0]['text']);test_assert_same($input['body_blocks'][1],$undo['body_blocks'][1]);
        });
    },
    'Checked structured release pins inline media bytes and refuses source drift without touching the previous delivery'=>static function():void {
        structured_blog_case(static function($f):void {
            $f->dispatch('POST','/services/10/articles/new',$f->input());$before=$f->state();$prepared=$f->source->blog->prepare(1,10,1,1,1);
            test_assert_same($before,$f->state());$selected=$f->source->blog->select(1,10,1,1,1,$prepared['generation'],$prepared['id']);$delivery=$f->source->blog->selectedDelivery(1,10);
            $manifest=json_decode($delivery['manifestJson'],true,32,JSON_THROW_ON_ERROR);test_assert_same(4,$manifest['format']);test_assert_same(1,count($manifest['articles'][0]['inline_media']));
            $html=$delivery['files']['blog/planning-guide/index.html'];$x=structured_blog_dom($html);test_assert_same(1,$x->query('//div[@class="article-body-structured"]//figure/img')->length);
            $path=$x->query('//div[@class="article-body-structured"]//figure/img')->item(0)->getAttribute('src');test_assert_true(isset($delivery['files'][substr($path,1)]));
            $original=$delivery['files'][substr($path,1)];unlink($f->image);test_assert_same($delivery,$f->source->blog->selectedDelivery(1,10));
            $photo=$f->source->blog->previewMedia(1,10,1,1,1,$selected,basename($path),$selected);test_assert_same($original,$photo['bytes']);
            $state=$f->state();test_assert_throws(fn()=>$f->source->blog->prepare(1,10,1,1,1),RuntimeException::class);test_assert_same($state,$f->state());
        });
    },

    'Structured document limits count UTF8 serialization lists and every nested photo description'=>static function():void {
        $empty=['format'=>1,'blocks'=>[['type'=>'paragraph','text'=>'']]];
        $empty['blocks'][0]['text']=str_repeat('x',BlogArticleBody::MAX_BYTES-strlen(BlogArticleBody::json($empty)));
        test_assert_same(50000,strlen(BlogArticleBody::json(BlogArticleBody::normalize($empty))));
        $empty['blocks'][0]['text'].='x';test_assert_throws(fn()=>BlogArticleBody::normalize($empty),BlogDraftValidation::class);
        test_assert_same(50000,strlen(BlogArticleBody::normalize(str_repeat('x',50000))));
        foreach([
            ['format'=>1,'blocks'=>[['type'=>'paragraph','text'=>str_repeat('😀',12500)]]],
            ['format'=>1,'blocks'=>array_fill(0,9,['type'=>'image','asset_id'=>1,'alt_text'=>'Photo','caption'=>''])],
            ['format'=>1,'blocks'=>[['type'=>'list','ordered'=>false,'items'=>array_fill(0,21,'Item')]]],
            ['format'=>1,'blocks'=>array_fill(0,6,['type'=>'list','ordered'=>true,'items'=>array_fill(0,17,'Item')])],
            ['format'=>1,'blocks'=>[['type'=>'list','ordered'=>false,'items'=>['Line one'."\n".'Line two']]]],
        ] as $invalid)test_assert_throws(fn()=>BlogArticleBody::normalize($invalid),BlogDraftValidation::class);
        test_assert_throws(fn()=>BlogBodyComposer::rows([['type'=>'paragraph','text'=>str_repeat('a',131073)]]),BlogDraftValidation::class);
    },
    'Explicit conversion retains words and metadata without writes and an old scalar client cannot flatten rich content'=>static function():void {
        structured_blog_case(static function($f):void {
            $input=$f->input();$input['body_mode']='plain';$input['body']='  Original words'."\n\n".'## This is literal text  ';$input['body_blocks']=[];$input['body_action']='convert';
            $before=$f->state();$converted=$f->dispatch('POST','/services/10/articles/new',$input);test_assert_same(200,$converted['status']);test_assert_same($before,$f->state());
            test_assert_true(str_contains($converted['body'],'## This is literal text'));test_assert_true(str_contains($converted['body'],'A complete planning guide'));
            $rich=$f->input();$f->dispatch('POST','/services/10/articles/new',$rich);$before=$f->state();
            test_assert_throws(fn()=>$f->app->blog()->saveDraft(1,10,1,['title'=>'Old client','body'=>'Flattened'],1,1),BlogDraftValidation::class);test_assert_same($before,$f->state());
            $old=['_csrf'=>'structured-blog-token','title'=>'Old native form','body'=>'Flattened','revision'=>'1'];test_assert_same(409,$f->dispatch('POST','/services/10/articles/1',$old)['status']);test_assert_same($before,$f->state());
        });
    },
    'Current tenant roles and body-only admission reject forged structured sources without writes'=>static function():void {
        structured_blog_case(static function($f):void {
            $input=$f->input();$f->dispatch('POST','/services/10/articles/new',$input);$input['revision']='1';
            $bad=$input;$bad['body_blocks'][5]['asset_id']='2';$before=$f->state();test_assert_same(422,$f->dispatch('POST','/services/10/articles/1',$bad)['status']);test_assert_same($before,$f->state());
            $body=$input;unset($body['_csrf']);test_assert_same(422,$f->dispatch('POST','/services/10/articles/1',$body,['_csrf'=>'structured-blog-token'])['status']);test_assert_same($before,$f->state());
            test_assert_same(404,$f->dispatch('GET','/services/11/articles/1/preview')['status']);test_assert_same(404,$f->dispatch('GET','/services/11/articles/1/download',[],['format'=>'json'])['status']);
            $f->pdo->exec('DELETE FROM user_roles WHERE user_id=1');$before=$f->state();test_assert_same(404,$f->dispatch('POST','/services/10/articles/1',$input)['status']);test_assert_same($before,$f->state());
        });
    },
    'Missing managed inline photos retain captions for preview copy source export and failed restoration'=>static function():void {
        structured_blog_case(static function($f):void {
            $input=$f->input();$f->dispatch('POST','/services/10/articles/new',$input);$input['revision']='1';$input['body_blocks'][1]['text']='Second version';$f->dispatch('POST','/services/10/articles/1',$input);
            unlink($f->image);$before=$f->state();
            $preview=$f->dispatch('GET','/services/10/articles/1/preview');test_assert_same(200,$preview['status']);test_assert_true(str_contains($preview['body'],'Photo unavailable on this website. Description: Authored planning photo'));test_assert_true(str_contains($preview['body'],'Caption detail.'));
            $copy=$f->dispatch('GET','/services/10/articles/new',[],['from_article'=>'1','from_version'=>'1']);test_assert_same(200,$copy['status']);test_assert_true(str_contains($copy['body'],'Some inline photos are unavailable.'));test_assert_true(str_contains($copy['body'],'Caption detail.'));
            $source=$f->dispatch('GET','/services/10/articles/1/versions/1/download',[],['format'=>'json']);test_assert_same(200,$source['status']);test_assert_same(BlogStructuredBodyFixture::document(),json_decode($source['body'],true,32,JSON_THROW_ON_ERROR)['content']['body']);
            test_assert_same(422,$f->dispatch('POST','/services/10/articles/1/versions/1/restore',['_csrf'=>'structured-blog-token','current_revision'=>'2','confirm_restore'=>'1'])['status']);
            test_assert_same($before,$f->state());
        });
    },
    'Saved comparison validates distinct current photo bytes without blocking an intact source restoration'=>static function():void {
        structured_blog_case(static function($f):void {
            $input=$f->input();test_assert_same(302,$f->dispatch('POST','/services/10/articles/new',$input)['status']);
            $second=dirname($f->image).'/'.str_repeat('b',40).'.png';file_put_contents($second,BlogStructuredBodyFixture::photoBytes());
            $f->pdo->exec("INSERT INTO website_assets(id,website_id,original_name,public_path)
                SELECT 4,website_id,'Current-only photo','/uploads/service-10/".str_repeat('b',40).".png' FROM website_assets WHERE id=1");
            $input['revision']='1';$input['body_blocks'][5]['asset_id']='4';$input['body_blocks'][5]['alt_text']='Current-only photo description';
            test_assert_same(302,$f->dispatch('POST','/services/10/articles/1',$input)['status']);unlink($second);$before=$f->state();
            $response=$f->dispatch('GET','/services/10/articles/1/versions/1');test_assert_same(200,$response['status']);$x=structured_blog_dom($response['body']);
            test_assert_same(0,$x->query('//img[contains(@src,"'.str_repeat('b',40).'")]')->length);
            test_assert_same(2,$x->query('//img[contains(@src,"'.str_repeat('a',40).'")]')->length);
            test_assert_true(str_contains($response['body'],'Photo unavailable on this website. Description: Current-only photo description'));
            test_assert_same(1,$x->query('//form[contains(@action,"/versions/1/restore")]')->length);test_assert_same($before,$f->state());
        });
    },
    'Pinned release photo GET reads the exact reviewed bytes and refuses changed sources or foreign queries'=>static function():void {
        structured_blog_case(static function($f):void {
            $f->dispatch('POST','/services/10/articles/new',$f->input());$review=$f->source->blog->ownerReview(1,10,1,1,1,null);$candidate=$review['candidate'];
            $filename=basename($candidate['article']['inlinePhotos'][1]);$query=['preview_release'=>$candidate['id'],'photo'=>$filename,'revision'=>'1'];$before=$f->state();
            $response=$f->dispatch('GET','/services/10/articles/1/release',[],$query);test_assert_same(200,$response['status']);test_assert_same('image/png',$response['headers']['Content-Type']);test_assert_same(file_get_contents($f->image),$response['body']);test_assert_same($before,$f->state());
            foreach([['photo'=>'../photo.png'],['preview_release'=>str_repeat('0',64)],['revision'=>'2']] as $change) {test_assert_same(404,$f->dispatch('GET','/services/10/articles/1/release',[],array_replace($query,$change))['status']);}
            test_assert_same(404,$f->dispatch('GET','/services/11/articles/1/release',[],$query)['status']);test_assert_same($before,$f->state());
            file_put_contents($f->image,file_get_contents($f->image).'changed-but-still-png');
            test_assert_same(404,$f->dispatch('GET','/services/10/articles/1/release',[],$query)['status']);test_assert_same($before,$f->state());
            test_assert_throws(fn()=>$f->source->blog->select(1,10,1,1,1,$review['generation'],$candidate['id']),App\Services\BlogConflict::class);test_assert_same($before,$f->state());
        });
    },
    'Mixed old and structured checked releases preserve exact historical bytes during rollback'=>static function():void {
        structured_blog_case(static function($f):void {
            $id=$f->app->blog()->saveDraft(1,10,null,['title'=>'Original plain article','slug'=>'original','body'=>'Original plain words'],0,1);
            $prepared=$f->source->blog->prepare(1,10,1,$id,1);$old=$f->source->blog->select(1,10,1,$id,1,$prepared['generation'],$prepared['id']);$delivery=$f->source->blog->selectedDelivery(1,10);
            $content=$f->app->blog()->workspace(1,10,$id)['article']['content'];$content['body']=BlogStructuredBodyFixture::document();$f->app->blog()->saveDraft(1,10,$id,$content,1,1);
            $new=$f->source->blog->prepare(1,10,1,$id,2);$f->source->blog->select(1,10,1,$id,2,$new['generation'],$new['id']);
            $f->source->blog->rollback(1,10,1,2,$old);test_assert_same($delivery,$f->source->blog->selectedDelivery(1,10));test_assert_same(BlogStructuredBodyFixture::document(),$f->app->blog()->workspace(1,10,$id)['article']['content']['body']);
        });
    },
    'Structured draft saves preserve planner fingerprints and make an earlier schedule require fresh review'=>static function():void {
        structured_blog_case(static function($f):void {
            $input=$f->input();$f->dispatch('POST','/services/10/articles/new',$input);$clock=new DateTimeImmutable('2030-01-01T00:00:00Z');
            $f->app->blog()->savePublicationPlan(1,10,1,1,0,['localTime'=>'2030-01-02T12:00','timezone'=>'UTC','checkedUtc'=>'2030-01-02T12:00:00Z'],1,$clock);
            $release=$f->source->blog->prepare(1,10,1,1,1);$f->source->blog->schedule(1,10,1,1,1,$release['generation'],$release['id'],['version'=>1,'utc'=>'2030-01-02T12:00:00Z'],$clock);
            $before=$f->state();$input['revision']='1';$input['body_action']='add:h3';test_assert_same(200,$f->dispatch('POST','/services/10/articles/1',$input)['status']);test_assert_same($before,$f->state());
            unset($input['body_action']);$input['body_blocks'][1]['text']='Changed words require a new review';$f->dispatch('POST','/services/10/articles/1',$input);
            $review=$f->source->blog->ownerReview(1,10,1,1,2,null,$clock);test_assert_same('needs_review',$review['schedule']['status']);
            test_assert_same(['selected'=>0,'review'=>1],$f->source->blog->publishDueSchedules(new DateTimeImmutable('2030-01-02T12:00:00Z')));test_assert_same(null,$f->source->blog->selectedDelivery(1,10));
        });
    },

    'Oversized unretained native bodies pause saving instead of offering an empty replacement'=>static function():void {
        structured_blog_case(static function($f):void {
            $f->dispatch('POST','/services/10/articles/new',$f->input());$input=$f->input(null,1);$input['body_blocks'][1]['text']=str_repeat('x',131073);$before=$f->state();
            $response=$f->dispatch('POST','/services/10/articles/1',$input);test_assert_same(422,$response['status']);test_assert_same($before,$f->state());
            $x=structured_blog_dom($response['body']);test_assert_same(0,$x->query('//form[contains(@class,"article-form")]')->length);test_assert_true(str_contains($response['body'],'No replacement body was saved.'));
            $input=$f->input(null,1);$input['body_blocks'][1]['text']=str_repeat('x',51000);$response=$f->dispatch('POST','/services/10/articles/1',$input);
            test_assert_same(422,$response['status']);test_assert_true(str_contains($response['body'],str_repeat('x',51000)));test_assert_same(1,structured_blog_dom($response['body'])->query('//form[contains(@class,"article-form")]')->length);test_assert_same($before,$f->state());
        });
    },
    'Refreshing native photo choices keeps unsaved text and original revision without saving'=>static function():void {
        structured_blog_case(static function($f):void {
            $f->dispatch('POST','/services/10/articles/new',$f->input());$input=$f->input(null,1);$input['body_blocks'][1]['text']='Unsaved words while finding a photo';$input['body_blocks'][5]['caption']='Unsaved exact caption';$input['body_action']='photos';$before=$f->state();
            $response=$f->dispatch('POST','/services/10/articles/1',$input);test_assert_same(200,$response['status']);test_assert_same($before,$f->state());
            test_assert_true(str_contains($response['body'],'Unsaved words while finding a photo'));test_assert_true(str_contains($response['body'],'Unsaved exact caption'));test_assert_same('1',structured_blog_dom($response['body'])->query('//input[@name="revision"]')->item(0)->getAttribute('value'));
        });
    },
];
