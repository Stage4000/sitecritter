<?php

declare(strict_types=1);

use App\Services\BuilderProjectDraftPage;
use App\Services\BuilderProjectDraftProjection;

return [
    'Quick Facts round-trip as ordered limited text without package links or images' => static function (): void {
        $facts=[['value'=>'2 km','label'=>'Loop distance'],['value'=>'Dawn','label'=>'Gate opens']];
        $block=['type'=>'facts','heading'=>'Before you go','style'=>['tone'=>'light','animation'=>'rise'],'facts'=>$facts];
        $package=static fn (array $section): array=>BuilderProjectDraftProjection::project(
            ['website'=>1,'site'=>[],'pages'=>[['route'=>'/','title'=>'Trail','seo_title'=>'','seo_description'=>'',
                'schema'=>json_encode(['sections'=>[$section]],JSON_THROW_ON_ERROR)]],
                'report'=>['pages'=>[['route'=>'/','title'=>'Trail']],'protected_pages'=>0,'unavailable_pages'=>0,'eligible_homepage'=>true]],
            static fn (string $_): never=>throw new RuntimeException('Quick Facts do not load images.')
        );
        $exported = BuilderProjectDraftPage::inspect($package($block)['members']['pages/page-1.json'],[],[])[0];
        test_assert_same($facts,$exported['facts']);
        test_assert_same(['tone'=>'light','animation'=>'rise'],$exported['style']);
        foreach ([['style'=>['animation'=>'unsupported']], ['style'=>['tone'=>'neon']], ['heading'=>str_repeat('h',301)]] as $change) {
            $invalidBlock = array_replace($block, $change);
            test_assert_throws(static fn ()=>$package($invalidBlock),DomainException::class);
            test_assert_throws(static fn () => BuilderProjectDraftPage::inspect(
                json_encode(['version'=>1,'blocks'=>[$invalidBlock]],JSON_THROW_ON_ERROR),[],[]),DomainException::class);
        }
        foreach ([
            array_fill(0,7,$facts[0]),
            [['value'=>str_repeat('x',121),'label'=>'Length']],
            [['value'=>'2 km','label'=>' extra spaces ']],
            [['value'=>'2 km','label'=>'<b>Unsafe</b>']],
            [['value'=>'2 km','label'=>'Distance','url'=>'/']],
            [['label'=>'Missing value']],
        ] as $invalid) {
            $invalidBlock=array_replace($block,['facts'=>$invalid]);
            test_assert_throws(static fn ()=>$package($invalidBlock),DomainException::class);
            test_assert_throws(static fn () => BuilderProjectDraftPage::inspect(
                json_encode(['version'=>1,'blocks'=>[$invalidBlock]],JSON_THROW_ON_ERROR),[],[]),DomainException::class);
        }
        test_assert_throws(static fn ()=>$package($block+['image_url'=>'/not-a-fact']),DomainException::class);
    },
];
