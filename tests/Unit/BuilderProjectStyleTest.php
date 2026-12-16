<?php
declare(strict_types=1);

use App\Services\BuilderHeroCatalog;
use App\Services\BuilderProjectDraftPage;
use App\Services\BuilderProjectDraftProjection;

return [
    'Editable projects refuse styles that the native editor would silently replace' => static function (): void {
        $project = static fn (array $block): array => BuilderProjectDraftProjection::project(
            ['website'=>1,'site'=>[],'pages'=>[['route'=>'/','title'=>'Fixture','seo_title'=>'','seo_description'=>'',
                'schema'=>json_encode(['sections'=>[$block]],JSON_THROW_ON_ERROR)]],
                'report'=>['pages'=>[['route'=>'/','title'=>'Fixture']],'protected_pages'=>0,'unavailable_pages'=>0,'eligible_homepage'=>true]],
            static fn (string $_): never => throw new RuntimeException('Fixture does not load images.')
        );
        $heroOnly = null;
        foreach (BuilderHeroCatalog::snapshot() as $design) {
            if (strlen($design['id']) <= 41) { $heroOnly = $design['id']; break; }
        }
        test_assert_true(is_string($heroOnly));
        $base = ['type'=>'hero','heading'=>'Private fixture'];
        foreach ([
            ['type'=>'hero','style'=>['tone'=>'dark','spacing'=>'roomy','layout'=>'split']],
            ['type'=>'hero','style'=>['spacing'=>'compact','space_top'=>'s0','space_bottom'=>'s104']],
            ['type'=>'features','items'=>['Nearby parking'],'style'=>['space_bottom'=>'s160']],
            ['type'=>'hero','style'=>['layout'=>$heroOnly]],
            ['type'=>'content','style'=>[]],
        ] as $change) {
            $block = array_replace($base,$change);
            $actual = BuilderProjectDraftPage::inspect($project($block)['members']['pages/page-1.json'],[],[])[0];
            test_assert_same($block['style'],$actual['style'] ?? []);
        }
        foreach ([
            ['style'=>['tone'=>'neon']], ['style'=>['spacing'=>'tight']], ['style'=>['layout'=>'imaginary-layout']],
            ['style'=>['space_top'=>'s161']], ['style'=>['space_bottom'=>'s06']],
            ['type'=>'content','style'=>['layout'=>$heroOnly]],
        ] as $change) {
            $block = array_replace($base,$change);
            test_assert_throws(static fn () => $project($block),DomainException::class,'would change');
            test_assert_throws(static fn () => BuilderProjectDraftPage::inspect(
                json_encode(['version'=>1,'blocks'=>[$block]],JSON_THROW_ON_ERROR),[],[]),DomainException::class,'would change');
        }
    },
];
