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
    'Unsupported editable block reports only its eligible route and one-based original position' => static function (): void {
        $home = ['sections'=>[['type'=>'content','heading'=>'Home']]];
        $contact = ['sections'=>[
            ['type'=>'features','heading'=>'First','items'=>['One']],
            ['type'=>'content','heading'=>'Second'],
            ['type'=>'form','heading'=>'PRIVATE FORM BODY','enabled'=>true],
        ]];
        $pages = [
            ['route'=>'/','title'=>'Home','seo_title'=>'','seo_description'=>'','schema'=>json_encode($home, JSON_THROW_ON_ERROR)],
            ['route'=>'/contact','title'=>'Contact','seo_title'=>'','seo_description'=>'','schema'=>json_encode($contact, JSON_THROW_ON_ERROR)],
        ];
        try {
            App\Services\BuilderProjectDraftProjection::project([
                'website'=>20,'site'=>['name'=>'Synthetic archive','accent'=>'#345678','footer_text'=>'','seo_title'=>'','seo_description'=>''],
                'pages'=>$pages,'report'=>['pages'=>[],'protected_pages'=>1,'unavailable_pages'=>0,'eligible_homepage'=>true],
            ], static fn (string $path): array => throw new RuntimeException('No picture should be read.'));
        } catch (App\Services\BuilderProjectUnsupportedBlock $block) {
            test_assert_same('/contact', $block->route);
            test_assert_same(3, $block->blockPosition);
            test_assert_true(!str_contains($block->getMessage(),'PRIVATE FORM BODY'));
            return;
        }
        throw new RuntimeException('Expected unsupported block refusal.');
    },
    'Native Features archive keeps list positions and refuses altered or unsupported fields' => static function (): void {
        $style=['layout'=>'split','tone'=>'tint','spacing'=>'roomy','animation'=>'rise'];
        $features=['type'=>'features','heading'=>'Trail highlights','style'=>$style,'items'=>['River crossing','Marked trail','River crossing']];
        $schema=['sections'=>[
            ['type'=>'content','heading'=>'Before'],
            $features,
            ['type'=>'content','heading'=>'After'],
            array_replace($features,['heading'=>'Another list','items'=>[]]),
        ]];
        $project=static function (array $saved): array {
            return App\Services\BuilderProjectDraftProjection::project([
                'website'=>20,'site'=>['name'=>'Synthetic archive','accent'=>'#345678','footer_text'=>'','seo_title'=>'','seo_description'=>''],
                'pages'=>[['route'=>'/','title'=>'Welcome','seo_title'=>'','seo_description'=>'','schema'=>json_encode($saved,JSON_THROW_ON_ERROR)]],
                'report'=>['pages'=>[],'protected_pages'=>0,'unavailable_pages'=>0,'eligible_homepage'=>true],
            ],static fn (string $path): array => throw new RuntimeException('The text block cannot load any image.'));
        };
        $member=$project($schema)['members']['pages/page-1.json'];
        $blocks=App\Services\BuilderProjectDraftPage::inspect($member,[],[]);
        test_assert_same(['content','features','content','features'],array_column($blocks,'type'));
        test_assert_same($features['items'],$blocks[1]['items']);
        test_assert_same($style,$blocks[1]['style']);
        test_assert_same([],$blocks[3]['items']);
        foreach ([
            ['items'=>array_fill(0,13,'Point')],
            ['items'=>["Two\nitems"]],
            ['items'=>[str_repeat('a',501)]],
            ['items'=>['<em>Do not interpret as HTML</em>']],
            ['items'=>[['name'=>'Unsupported nested object']]],
            ['style'=>['layout'=>'unrecognized-layout']],
            ['draft_only'=>true],
        ] as $change) {
            $bad=array_replace($features,$change);
            $copy=$schema;$copy['sections'][1]=$bad;
            test_assert_throws(static fn()=>$project($copy),DomainException::class);
            $edited=json_encode(['version'=>1,'blocks'=>[$bad]],JSON_THROW_ON_ERROR);
            test_assert_throws(static fn()=>App\Services\BuilderProjectDraftPage::inspect($edited,[],[]),DomainException::class);
        }
    },
];
