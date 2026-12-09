<?php

declare(strict_types=1);

return [
    'Unresolved project actions omit both the destination and its associated label' => static function (): void {
        $schema=json_encode(['sections'=>[
            ['type'=>'hero','heading'=>'Welcome','cta_url'=>'/private-schedule','cta_label'=>'Private group name'],
            ['type'=>'content','heading'=>'Further information','button_url'=>'/not-included','button_label'=>'Unresolved destination label'],
            ['type'=>'content','heading'=>'Public information','button_url'=>'/','button_text'=>'Return home'],
        ]],JSON_THROW_ON_ERROR);
        $result=App\Services\BuilderProjectDraftProjection::project([
            'website'=>20,'site'=>['name'=>'Synthetic archive','accent'=>'#345678','footer_text'=>'','seo_title'=>'','seo_description'=>''],
            'pages'=>[['route'=>'/','title'=>'Welcome','seo_title'=>'','seo_description'=>'','schema'=>$schema]],
            'report'=>['pages'=>[],'protected_pages'=>1,'unavailable_pages'=>0,'eligible_homepage'=>true],
        ],static fn (string $path): array => ['status'=>'unavailable']);
        $member=$result['members']['pages/page-1.json'];
        foreach (['private-schedule','Private group name','not-included','Unresolved destination label'] as $omitted) {
            test_assert_true(!str_contains($result['manifest'].$member,$omitted));
        }
        $inventory=App\Services\BuilderProjectManifest::inspect($result['manifest']);
        test_assert_same(2,$inventory['omitted']['unresolved_links']);
        test_assert_same(['/'],$inventory['pages'][0]['route_refs']);
        $content=json_decode($member,true,16,JSON_THROW_ON_ERROR);
        test_assert_same('Return home',$content['blocks'][2]['button_text']);
        test_assert_same('/',$content['blocks'][2]['button_url_route']);
    },
    'Native project archive captures one owned editable snapshot without leaking protected content or trimming images' => static function (): void {
        ob_start();
        try {
            require dirname(__DIR__) . '/LocalAcceptance/builder-project-media-placement.php';
        } finally {
            ob_end_clean();
        }
    },
];
