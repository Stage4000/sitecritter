<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BuilderSectionLibraryFixture.php';

/** Actual private application routes; every mutation stays in this disposable fixture. */
function screenshot_builder_section_screens():array
{
    $fixture=new Tests\Support\BuilderSectionLibraryFixture();
    try {
        $routes=[];$states=[];$base='/services/10/builder/sections';
        $screen=static function(array $response,string $view,int $status=200):array {
            if($response['status']!==$status)throw new RuntimeException('Builder section screenshot route failed: '.$response['status']);
            return ['view'=>'customer/'.$view,'role'=>'customer','html'=>$response['body']];
        };
        $routes['/services/{id}/builder/sections']=$screen($fixture->dispatch('GET',$base),'builder-sections');
        $routes['/services/{id}/builder/sections/capture']=$screen($fixture->dispatch('GET',$base.'/capture'),'builder-section-capture');
        $review=$fixture->dispatch('GET',$base.'/capture',[],['page'=>$fixture->source->source->homePageId,'position'=>0]);
        $states['builder-section-review']=$screen($review,'builder-section-capture');
        $hidden=static function(string $html,string $name):string {
            preg_match('/name="'.preg_quote($name,'/').'" value="([^"]*)"/',$html,$match);
            return html_entity_decode($match[1]??'',ENT_QUOTES,'UTF-8');
        };
        $fields=['_csrf'=>'section-library-token','name'=>'Our reusable service cards','confirm'=>'1'];
        foreach(['source_page','source_revision','position','source_hash','operation_key'] as $field)$fields[$field]=$hidden($review['body'],$field);
        $before=$fixture->snapshot();$invalid=$fields;$invalid['name']=str_repeat('界',101);
        $states['builder-section-name-correction']=$screen($fixture->dispatch('POST',$base.'/capture',$invalid),'builder-section-capture',422);
        if($fixture->snapshot()!==$before)throw new RuntimeException('Synthetic name validation changed library state.');
        $saved=$fixture->dispatch('POST',$base.'/capture',$fields);
        if($saved['status']!==303)throw new RuntimeException('Builder section screenshot capture failed.');
        $routes['/services/{id}/builder/sections/receipts/{operationKey}']=$screen($fixture->dispatch('GET',$saved['headers']['Location']),'builder-section-receipt');
        $states['builder-sections-populated']=$screen($fixture->dispatch('GET',$base),'builder-sections');
        $row=$fixture->pdo->query('SELECT id FROM website_builder_sections ORDER BY id LIMIT 1')->fetchColumn();
        $routes['/services/{id}/builder/sections/{sectionId}']=$screen($fixture->dispatch('GET',$base.'/'.$row),'builder-section-detail');
        $before=$fixture->snapshot();$rename=['_csrf'=>'section-library-token','action'=>'rename','revision'=>'1','operation_key'=>str_repeat('c',64),'name'=>str_repeat('😀',101)];
        $states['builder-section-rename-correction']=$screen($fixture->dispatch('POST',$base.'/'.$row,$rename),'builder-section-detail',422);
        if($fixture->snapshot()!==$before)throw new RuntimeException('Synthetic rename validation changed library state.');
        $preview=$fixture->dispatch('GET',$base.'/'.$row.'/preview',[],['revision'=>'1']);
        if($preview['status']!==200)throw new RuntimeException('Builder section actual preview screenshot failed.');
        $captureQuery=['page'=>$fields['source_page'],'position'=>$fields['position'],'source_revision'=>$fields['source_revision'],'source_hash'=>$fields['source_hash'],'format'=>'preview'];
        $capturePreview=$fixture->dispatch('GET',$base.'/capture',[],$captureQuery);
        if($capturePreview['status']!==200 || $capturePreview['body']!==$preview['body'])throw new RuntimeException('Synthetic capture and saved section preview differ.');
        $routes['/services/{id}/builder/sections/{sectionId}/preview']=['renderer'=>'actualsectionPreviewHtml','role'=>'customer','html'=>$preview['body'],
            'preview_path'=>$base.'/'.$row.'/preview?revision=1','capture_preview_path'=>$base.'/capture?'.http_build_query($captureQuery)];
        $example = $fixture->dispatch('GET', $base . '/examples/hero-campaign-poster');
        if ($example['status'] !== 200 || !str_contains($example['body'], 'data-layout="hero-campaign-poster"')) {
            throw new RuntimeException('Builder starter preview failed to render.');
        }
        $routes['/services/{id}/builder/sections/examples/{layout}'] = [
            'renderer' => 'actualsectionPreviewHtml', 'role' => 'customer', 'html' => $example['body'],
        ];
        $photoBytes=file_get_contents($fixture->photo);
        if(!is_string($photoBytes) || $photoBytes==='')throw new RuntimeException('Synthetic section photo unavailable.');
        $images=[['origin'=>'https://platform.example.test','path'=>$fixture->photoUrl,'bytes'=>$photoBytes,'mime'=>'image/png','extension'=>'png','sha256'=>hash('sha256',$photoBytes)]];
        $stale=$fields;$stale['operation_key']=str_repeat('b',64);$stale['source_revision']=(string)((int)$stale['source_revision']+100);
        $states['builder-section-paused']=$screen($fixture->dispatch('POST',$base.'/capture',$stale),'builder-section-capture',409);
        unlink($fixture->photo);
        $states['builder-section-media-unavailable']=$screen($fixture->dispatch('GET',$base.'/'.$row),'builder-section-detail');
        $fixture->identity->actor=3;
        $states['builder-sections-unavailable']=$screen($fixture->dispatch('GET',$base),'builder-sections-unavailable',403);
        return ['routes'=>$routes,'states'=>$states,'images'=>$images];
    }finally{$fixture->close();}
}
