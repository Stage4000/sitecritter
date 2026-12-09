<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogStructuredBodyFixture.php';

/** Actual routed synthetic content, with bytes from the exact reviewed photo GET.
 * @return array{routes:array<mixed>,states:array<string,array{html:string,view:string,role:string}>,images:list<array{path:string,bytes:string,mime:string,extension:string,sha256:string}>}
 */
function screenshot_blog_body_screens():array
{
    $fixture=new Tests\Support\BlogStructuredBodyFixture();
    try {
        $input=$fixture->input();$created=$fixture->dispatch('POST','/services/10/articles/new',$input);
        if($created['status']!==302)throw new RuntimeException('Synthetic structured article could not be created.');
        $path='/services/10/articles/1';$states=[];$images=[];
        $screen=static function(array $response,string $view,int $expected=200):array {
            if($response['status']!==$expected)throw new RuntimeException('Synthetic structured article screen returned an unexpected status.');
            return ['html'=>$response['body'],'view'=>'customer/'.$view,'role'=>'customer'];
        };
        $states['source-import-recovery']=$screen($fixture->dispatch('POST','/services/10/articles/import-source',
            ['_csrf'=>'structured-blog-token','destination_slug'=>'copied-planning-guide']),'article-source-import-error',422);
        $states['rich-editor']=$screen($fixture->dispatch('GET',$path),'article-editor');
        $states['rich-preview']=$screen($fixture->dispatch('GET',$path.'/preview'),'article-preview');
        $review=$fixture->dispatch('GET',$path.'/release');$states['rich-release-review']=$screen($review,'blog-release-review');
        $map=$fixture->app->blog()->workspace(1,10,1,includeLayout:true)['inlinePhotos'];
        $snapshot=(new App\Services\BlogReleaseMedia($fixture->app))->snapshot(1,20,10,'');
        $images[]=['path'=>$map[1],'bytes'=>$snapshot['bytes'],'mime'=>'image/png','extension'=>'png','sha256'=>hash('sha256',$snapshot['bytes'])];
        $previous=libxml_use_internal_errors(true);$dom=new DOMDocument();$dom->loadHTML($review['body']);libxml_clear_errors();libxml_use_internal_errors($previous);
        $xpath=new DOMXPath($dom);$nodes=$xpath->query('//div[@class="article-body-structured"]//img');
        if($nodes===false||$nodes->length!==1)throw new RuntimeException('Synthetic reviewed article photo was not rendered.');
        $url=$nodes->item(0)->getAttribute('src');$parts=parse_url($url);parse_str($parts['query']??'',$query);
        $photo=$fixture->dispatch('GET',$parts['path'],[],$query);
        if($photo['status']!==200||($photo['headers']['Content-Type']??null)!=='image/png'||$photo['body']!==$snapshot['bytes'])throw new RuntimeException('Reviewed synthetic photo bytes did not match their exact approval.');
        $images[]=['path'=>$url,'bytes'=>$photo['body'],'mime'=>'image/png','extension'=>'png','sha256'=>hash('sha256',$photo['body'])];
        $input['revision']='1';$input['body_action']='add:h3';$states['rich-native-composition']=$screen($fixture->dispatch('POST',$path,$input),'article-editor');
        unset($input['body_action']);$input['body_blocks'][1]['text']='Newer saved words for comparison.';$fixture->dispatch('POST',$path,$input);
        $states['rich-version-source-actions']=$screen($fixture->dispatch('GET',$path.'/versions/1'),'article-version');
        $states['rich-stale-retained']=$screen($fixture->dispatch('POST',$path,$input),'article-editor',409);
        $input['revision']='2';$fixture->pdo->exec("CREATE TRIGGER screenshot_body_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture audit failure'); END");
        try {$states['rich-save-error-retained']=$screen($fixture->dispatch('POST',$path,$input),'article-editor',503);}
        finally {$fixture->pdo->exec('DROP TRIGGER screenshot_body_audit');}
        return ['routes'=>[],'states'=>$states,'images'=>$images];
    } finally {$fixture->close();}
}
