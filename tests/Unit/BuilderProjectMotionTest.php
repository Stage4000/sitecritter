<?php
declare(strict_types=1);

use App\Services\BuilderProjectDraftPage;
use App\Services\BuilderProjectDraftProjection;

return [
    'Native motion tokens survive package export and inspection without enabling arbitrary style values' => static function (): void {
        $project = static fn (array $block): array => BuilderProjectDraftProjection::project(
            ['website'=>1,'site'=>[],'pages'=>[['route'=>'/','title'=>'Fixture','seo_title'=>'','seo_description'=>'',
                'schema'=>json_encode(['sections'=>[$block]],JSON_THROW_ON_ERROR)]],
                'report'=>['pages'=>[['route'=>'/','title'=>'Fixture']],'protected_pages'=>0,'unavailable_pages'=>0,'eligible_homepage'=>true]],
            static fn (string $_): never => throw new RuntimeException('Fixture does not load images.')
        );
        foreach (['hero','content','image'] as $type) {
            foreach (['rise','soft-fade'] as $motion) {
                $block = ['type'=>$type,'heading'=>'Private fixture','style'=>['animation'=>$motion]];
                $member = $project($block)['members']['pages/page-1.json'];
                test_assert_same($motion,BuilderProjectDraftPage::inspect($member,[],[])[0]['style']['animation']);
            }
        }
        foreach (['spin','none',true,['rise']] as $invalid) {
            $block = ['type'=>'hero','heading'=>'Private fixture','style'=>['animation'=>$invalid]];
            test_assert_throws(static fn () => $project($block),DomainException::class);
            test_assert_throws(static fn () => BuilderProjectDraftPage::inspect(
                json_encode(['version'=>1,'blocks'=>[$block]],JSON_THROW_ON_ERROR),[],[]),DomainException::class);
        }
    },
];
