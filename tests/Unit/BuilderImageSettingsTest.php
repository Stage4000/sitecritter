<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderImageSettings;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderProjectDraftPage;

require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';

return [
    'Gallery inherits descriptions unless a particular use is described or decorative' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $path = upload_builder_media_fixture($fixture, 'Library alternative');
            $builder = $fixture->application()->builder();
            $raw = [
                ['type'=>'hero', 'heading'=>'Open studio', 'image_url'=>$path, 'image_focus'=>[75, 10]],
                ['type'=>'content', 'heading'=>'Materials', 'image_url'=>$path, 'image_focus'=>[0, 100]],
                ['type'=>'gallery', 'heading'=>'Our spaces', 'items'=>[$path, $path, $path],
                    'photo_settings'=>[
                        null,
                        ['alt'=>'The "blue" room', 'caption'=>'Left <window> & table', 'focus'=>[22, 91]],
                        ['alt'=>'', 'caption'=>'Another angle'],
                    ]],
                ['type'=>'cards', 'items'=>[['heading'=>'Parties', 'body'=>'Meet here.', 'image_url'=>$path, 'image_focus'=>[31, 48]]]],
                ['type'=>'testimonials', 'quotes'=>[['name'=>'Sam', 'quote'=>'Loved our visit.', 'image_url'=>$path, 'image_focus'=>[52, 33]]]],
            ];
            $id = $builder->createPage(1, 10, [
                'title'=>'Studio photos', 'slug'=>'/studio', 'content_mode'=>'blocks',
                'block_stack_json'=>json_encode($raw, JSON_THROW_ON_ERROR),
            ], null);
            $page = $builder->pageForCustomerService(1, 10, $id);
            test_assert_same($raw[2]['photo_settings'], $page['block_stack'][2]['photo_settings']);
            $builder->saveDraft(1, 10, $id, [
                'title'=>'Inside the studio', 'slug'=>'/studio',
                'access_revision'=>(string) $page['page']['current_revision_id'],
            ], null);
            $after = $builder->pageForCustomerService(1, 10, $id);
            test_assert_same($page['block_stack'], $after['block_stack']);
            $preview = $builder->previewHtml(1, 10, $id);
            $builder->publishWebsite(1, 10, null);
            foreach ([$preview, $fixture->publishedHtml('studio/index.html')] as $html) {
                foreach (['75% 10%', '0% 100%', '22% 91%', '31% 48%', '52% 33%'] as $focus) {
                    test_assert_same(1, substr_count($html, 'style="object-position:' . $focus . '"'));
                }
                test_assert_true(!str_contains($html, '<window>'));
                $doc = new DOMDocument();
                $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
                $xpath = new DOMXPath($doc);
                $images = $xpath->query('//div[@class="gallery-card"]/img');
                test_assert_same(3, $images->length);
                foreach (['Library alternative', 'The "blue" room', ''] as $index => $expected) {
                    test_assert_same($expected, $images->item($index)->getAttribute('alt'));
                }
                $captions = $xpath->query('//p[@class="gallery-caption"]');
                test_assert_same(2, $captions->length);
                test_assert_same('Left <window> & table', $captions->item(0)->textContent);
                test_assert_same('Another angle', $captions->item(1)->textContent);
            }
        });
    },
    'Photo settings keep positions with duplicate URLs and ignore empty image slots' => static function (): void {
        $src = 'https://images.example.test/plate.jpg';
        $rows = [
            ['type'=>'gallery', 'items'=>[$src, '', $src], 'photo_settings'=>[
                ['caption'=>' First '], ['caption'=>'Discarded'], ['alt'=>'', 'focus'=>[100, 0]],
            ]],
            ['type'=>'gallery', 'items'=>[$src], 'photo_settings'=>[null]],
            ['type'=>'gallery', 'items'=>[$src]],
        ];
        $blocks = BuilderBlockStack::parse(json_encode($rows, JSON_THROW_ON_ERROR), [], 'https://platform.example.test');
        test_assert_same([$src, $src], $blocks[0]['items']);
        test_assert_same([['caption'=>'First'], ['alt'=>'', 'focus'=>[100, 0]]], $blocks[0]['photo_settings']);
        test_assert_same($blocks[1], $blocks[2]);
        test_assert_true(!array_key_exists('photo_settings', $blocks[2]));
        test_assert_same($blocks, BuilderBlockStack::parse(json_encode($blocks, JSON_THROW_ON_ERROR), [], 'https://platform.example.test'));
    },
    'Malformed settings and unowned pictures cannot be smuggled into an otherwise valid gallery' => static function (): void {
        $path = 'https://images.example.test/open.jpg';
        $parse = static fn (array $block) => BuilderBlockStack::parse(
            json_encode([$block], JSON_THROW_ON_ERROR), [], 'https://platform.example.test'
        );
        foreach ([[0, 101], [-1, 60], [2.5, 4], [true, 8], [50], ['10', 90], [0, 0, 1], ['x'=>12, 'y'=>45],
            [50, '0%;background:url(https://example.test)'], null] as $bad) {
            test_assert_same('', BuilderImageSettings::attribute($bad));
            foreach ([
                ['type'=>'hero', 'image_url'=>$path, 'image_focus'=>$bad],
                ['type'=>'gallery', 'items'=>[$path], 'photo_settings'=>[['focus'=>$bad]]],
                ['type'=>'cards', 'items'=>[['image_url'=>$path, 'image_focus'=>$bad]]],
            ] as $block) {
                test_assert_throws(static fn () => $parse($block), BuilderPageValidationException::class);
            }
        }
        foreach ([[], [null, null], 'caption', [[]], [['caption'=>false]], [['alt'=>null]], [['alt'=>"one\ntwo"]],
            [['caption'=>str_repeat('á', 201)]], [['image_url'=>$path]], [['caption'=>'View', 'event'=>'click']]] as $bad) {
            test_assert_throws(static fn () => $parse(['type'=>'gallery', 'items'=>[$path], 'photo_settings'=>$bad]), BuilderPageValidationException::class);
        }
        test_assert_throws(static fn () => $parse(['type'=>'hero', 'image_focus'=>[1,1]]), BuilderPageValidationException::class);
        test_assert_throws(static fn () => $parse(['type'=>'gallery', 'items'=>['/uploads/service-11/photo.jpg'],
            'photo_settings'=>[['caption'=>'Not owned']]]), BuilderPageValidationException::class);
    },
    'A failed save recovers typed gallery text and only valid focus points' => static function (): void {
        $src = 'https://images.example.test/view.jpg';
        $long = str_repeat('b', 401);
        $recovered = BuilderBlockStack::recover(json_encode([
            ['type'=>'hero', 'image_url'=>$src, 'image_focus'=>[25, 80]],
            ['type'=>'cards', 'items'=>[['image_url'=>$src, 'image_focus'=>[70, 30]]]],
            ['type'=>'gallery', 'items'=>[$src, $src], 'photo_settings'=>[
                ['caption'=>$long, 'alt'=>'', 'focus'=>[30, 8]], ['caption'=>'Keep this', 'focus'=>[9, -3], 'ignored'=>true],
            ]],
        ], JSON_THROW_ON_ERROR));
        test_assert_same([25, 80], $recovered[0]['image_focus']);
        test_assert_same([70, 30], $recovered[1]['items'][0]['image_focus']);
        test_assert_same([['alt'=>'', 'caption'=>$long, 'focus'=>[30, 8]], ['caption'=>'Keep this']], $recovered[2]['photo_settings']);
    },
    'Editable projects accept per-use settings without allowing markup or extra image references' => static function (): void {
        $gallery = ['type'=>'gallery', 'items'=>['view', 'view'], 'photo_settings'=>[null, ['alt'=>'', 'focus'=>[40,0]]]];
        $read = static fn (array $block) => BuilderProjectDraftPage::inspect(
            json_encode(['version'=>1, 'blocks'=>[$block]], JSON_THROW_ON_ERROR), ['view'], []
        );
        test_assert_same([$gallery], $read($gallery));
        foreach ([
            ['type'=>'hero', 'image_asset'=>'view', 'image_alt'=>'Peak', 'image_focus'=>[60, 30]],
            ['type'=>'cards', 'items'=>[['heading'=>'Visit', 'body'=>'Join us', 'image_asset'=>'view', 'image_alt'=>'Peak', 'image_focus'=>[0,100]]]],
        ] as $block) {
            test_assert_true($read($block)[0] == $block);
        }
        foreach ([[null], [['caption'=>'<script>'], null], [['alt'=>' trailing '], null],
            [null, ['focus'=>[0,125]]], [null, ['image_asset'=>'view']]] as $bad) {
            $gallery['photo_settings'] = $bad;
            test_assert_throws(static fn () => $read($gallery), DomainException::class);
        }
        test_assert_throws(static fn () => $read(['type'=>'content', 'image_focus'=>[0,0]]), DomainException::class);
    },
];
