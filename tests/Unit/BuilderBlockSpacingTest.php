<?php
declare(strict_types=1);

use App\Services\BuilderBlockSpacing;
use App\Services\BuilderBlockStack;

require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';

return [
    'Only fixed responsive spacing steps are accepted on each edge' => static function (): void {
        $standard = ['layout'=>'stacked', 'tone'=>'light', 'spacing'=>'normal'];
        test_assert_same($standard, BuilderBlockStack::options([]));
        foreach (BuilderBlockSpacing::scale() as $token => $size) {
            $edges = ['space_top'=>$token, 'space_bottom'=>'s0'];
            test_assert_same($standard + $edges, BuilderBlockStack::options($edges));
            test_assert_true($size >= 0 && $size <= 160);
        }
        foreach ([false, null, 0, ['s8'], 's08', 's165', '-8', '8px', 's0" onmouseover="x', 's8; color:red'] as $invalid) {
            test_assert_same($standard + ['space_bottom'=>'s16'],
                BuilderBlockStack::options(['space_top'=>$invalid, 'space_bottom'=>'s16']));
        }
    },
    'A saved spacing override follows its own edge through preview and publication' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $builder = $fixture->application()->builder();
            $edges = ['spacing'=>'compact', 'space_top'=>'s104', 'space_bottom'=>'s0'];
            $blocks = [
                ['type'=>'hero','heading'=>'Studio hours','style'=>$edges],
                ['type'=>'content','body'=>'Every Saturday','style'=>['space_top'=>'s24']],
                ['type'=>'content','body'=>'Come by','style'=>['space_bottom'=>'s16" hidden="']],
            ];
            $id = $builder->createPage(1, 10, [
                'title'=>'Hours', 'slug'=>'/hours', 'content_mode'=>'blocks',
                'block_stack_json'=>json_encode($blocks, JSON_THROW_ON_ERROR),
            ], null);
            $page = $builder->pageForCustomerService(1, 10, $id);
            test_assert_same($edges, array_intersect_key($page['block_stack'][0]['style'], $edges));
            test_assert_true(!isset($page['block_stack'][2]['style']['space_bottom']));
            $preview = $builder->previewHtml(1, 10, $id);
            $builder->publishWebsite(1, 10, null);
            foreach ([$preview, $fixture->publishedHtml('hours/index.html')] as $html) {
                test_assert_true(str_contains($html, 'data-spacing="compact" data-space-top="s104" data-space-bottom="s0"'));
                test_assert_true(str_contains($html, '[data-space-top="s24"]{padding-top:clamp('));
                test_assert_true(str_contains($html, '[data-space-bottom="s0"]{padding-bottom:clamp('));
                test_assert_true(!str_contains($html, 'data-space-bottom="s16"'));
                test_assert_true(!str_contains($html, 'data-space-top="s160"'));
            }
        });
    },
];
