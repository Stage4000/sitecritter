<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/Support/MediaDescriptionsFixture.php';

/** Actual private routes on disposable SQLite. The frozen WebP is repository-owned. */
function screenshot_media_description_screens():array
{
    $f=new MediaDescriptionsFixture();$base='/services/10/media/descriptions';
    $request=static function(string $method,string $path,array $body=[],int $expected=200)use($f):array{
        $response=$f->dispatch($method,$path,$body);if($response['status']!==$expected)throw new RuntimeException('The image-description fixture did not render its expected route.');return $response;
    };
    $screen=static fn(array $response,string $view):array=>['html'=>$response['body'],'view'=>'customer/'.$view,'role'=>'customer'];
    try{
        $a=$f->seed('Workshop.webp','A workshop entrance with a planted window box.');$b=$f->seed('Garden.webp','A garden beside a brick wall.');$model=new App\Services\WebsiteMediaDescriptions($f->app);
        $initial=$request('GET',$base);$images=[];
        foreach([$a,$b] as $asset){$path='/services/10/media/'.$asset['id'].'/image';$photo=$request('GET',$path);if(($photo['headers']['Content-Type']??'')!=='image/webp'||strlen($photo['body'])<100)throw new RuntimeException('The owned fixture photo was not served.');$images[]=['path'=>$path,'bytes'=>$photo['body'],'mime'=>'image/webp','extension'=>'webp','sha256'=>hash('sha256',$photo['body'])];}
        $editor=$request('POST',$base,['_csrf'=>'media-description-token','action'=>'edit','selected'=>[$a['id'],$b['id']]]);
        $captured=$model->capture(1,10,7,[$a['id'],$b['id']]);$rows=[];foreach($captured['rows'] as $row)$rows[$row['id']]=['digest'=>$row['digest'],'before'=>(string)($row['before']??''),'value'=>$row['id']===$a['id']?'An open workshop door and a planted window box.':''];
        $key=str_repeat('a',64);$form=['_csrf'=>'media-description-token','rows'=>$rows,'operation_key'=>$key];$review=$request('POST',$base.'/review',$form);$fingerprint=$model->review(1,10,7,$rows)['fingerprint'];$apply=$form+['fingerprint'=>$fingerprint,'confirm'=>'1'];
        $f->pdo->prepare('UPDATE website_assets SET alt_text=? WHERE id=?')->execute(['A newer saved garden description.',$b['id']]);$stale=$request('POST',$base.'/apply',$apply,409);$retained=$request('POST',$base.'/review',$form+['action'=>'edit']);
        $f->pdo->prepare('UPDATE website_assets SET alt_text=? WHERE id=?')->execute(['A garden beside a brick wall.',$b['id']]);file_put_contents($f->root.'/commit-fault','1');$unknown=$request('POST',$base.'/apply',$apply,503);$receipt=$request('GET',$base.'/receipts/'.$key);
        $f->pdo->prepare('UPDATE website_assets SET alt_text=? WHERE id=?')->execute(['A later independent default.',$a['id']]);$historical=$request('GET',$base.'/receipts/'.$key);
        unlink($f->root.$b['public_path']);$missing=$request('POST',$base,['_csrf'=>'media-description-token','action'=>'edit','selected'=>[$b['id']]]);
        $f->pdo->exec('DELETE FROM user_roles WHERE user_id=7');$unavailable=$request('GET',$base,[],403);
        return ['routes'=>['/services/{id}/media/descriptions'=>$screen($initial,'media-descriptions'),'/services/{id}/media/descriptions/receipts/{operationKey}'=>$screen($receipt,'media-description-receipt')],'states'=>[
            'editor'=>$screen($editor,'media-descriptions'),'review'=>$screen($review,'media-description-review'),'stale'=>$screen($stale,'media-description-review'),'retained'=>$screen($retained,'media-descriptions'),'unknown-commit'=>$screen($unknown,'media-description-review'),'historical'=>$screen($historical,'media-description-receipt'),'missing-photo'=>$screen($missing,'media-descriptions'),'unavailable'=>$screen($unavailable,'media-descriptions-unavailable')],'images'=>$images];
    }finally{$f->cleanup();}
}
