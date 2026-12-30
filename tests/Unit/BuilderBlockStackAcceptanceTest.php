<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageSubmission;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderQualityPolicy;

require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';

return [
    'oversized writing identifies the exact block, repeated entry and field without echoing private words' => static function (): void {
        $long = str_repeat('私', 81);
        foreach ([
            [['type'=>'faq', 'entries'=>[['question'=>'First'], ['question'=>$long]]], 'Question 2'],
            [['type'=>'facts', 'facts'=>[['value'=>'1','label'=>'One'], ['value'=>'2', 'label'=>$long]]], 'Label 2'],
            [['type'=>'cards', 'items'=>[['heading'=>'First'], ['heading'=>$long]]], 'Card 2 heading'],
            [['type'=>'process', 'steps'=>[['heading'=>$long]]], 'Step 1 heading'],
            [['type'=>'testimonials', 'quotes'=>[['role'=>$long]]], 'Quote 1 role'],
            [['type'=>'pricing', 'plans'=>[['heading'=>'First'], ['heading'=>$long]]], 'Package 2 heading'],
        ] as [$block, $field]) {
            $json = json_encode([['type'=>'content'], $block], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            try {
                BuilderBlockStack::parse($json, [], 'https://platform.example.test');
                throw new RuntimeException('Expected a length rejection for ' . $field);
            } catch (BuilderPageValidationException $error) {
                test_assert_same(['block_stack_json' =>
                    "Shorten {$field} in block 2. It uses 243 of 240 bytes. Some characters use more than one byte."], $error->errors);
            }
            $corrected = str_replace($long, str_repeat('私', 80), $json);
            test_assert_same(2, count(BuilderBlockStack::parse($corrected, [], 'https://platform.example.test')));
        }
    },
    'package feature errors locate the line and preserve all words on recovery' => static function (): void {
        $long = str_repeat('🪴', 101);
        $raw = json_encode([['type'=>'pricing', 'plans'=>[['heading'=>'Basic'],
            ['heading'=>'Seasonal', 'features'=>['Monthly visits', $long]]]]], JSON_THROW_ON_ERROR);
        try {
            BuilderBlockStack::parse($raw, [], 'https://platform.example.test');
            throw new RuntimeException('Expected a package feature rejection');
        } catch (BuilderPageValidationException $error) {
            test_assert_same(['block_stack_json' =>
                'Shorten Package 2 feature 2 in block 1. It uses 404 of 400 bytes. Some characters use more than one byte.'], $error->errors);
        }
        test_assert_same($long, BuilderBlockStack::recover($raw)[0]['plans'][1]['features'][1]);
    },
    'block draft persists repeated types and ordered layout through real preview and publish' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $image = upload_builder_media_fixture($fixture, 'Library alternative');
            $builder = $fixture->application()->builder();
            $raw = [
                ['type' => 'hero', 'heading' => 'First headline', 'body' => 'Start with text.',
                    'style' => ['layout' => 'split', 'tone' => 'dark', 'spacing' => 'roomy', 'animation' => 'rise'], 'image_url' => $image, 'image_alt' => 'Author "alternative"'],
                ['type' => 'content', 'heading' => 'Second block', 'body' => 'A <script> tag is text, not markup.'],
                ['type' => 'hero', 'heading' => 'Third headline', 'body' => 'Another hero below the first.'],
                ['type' => 'content', 'heading' => 'Fourth block', 'body' => 'Another text block.', 'style' => ['animation' => 'url(example.invalid)']],
                ['type' => 'gallery', 'heading' => 'Gallery', 'items' => ['https://images.example.test/second.jpg', $image],
                    'style' => ['layout' => 'split', 'animation' => 'soft-fade']],
                ['type' => 'form', 'heading' => 'Contact us', 'enabled' => true, 'collect_phone' => false, 'layout' => 'stacked'],
            ];
            $input = [
                'title' => 'Block stack',
                'slug' => '/blocks',
                'content_mode' => 'blocks',
                'block_stack_json' => json_encode($raw, JSON_THROW_ON_ERROR),
            ];
            $id = $builder->createPage(1, 10, $input, null);
            $page = $builder->pageForCustomerService(1, 10, $id);
            test_assert_same(2, $page['page']['current_content']['version']);
            test_assert_same(['hero', 'content', 'hero', 'content', 'gallery', 'form'], array_column($page['block_stack'], 'type'));

            $builder->saveDraft(1, 10, $id, [
                'title' => 'Renamed block stack',
                'slug' => '/blocks',
                'access_revision' => (string) $page['page']['current_revision_id'],
            ], null);
            $saved = $builder->pageForCustomerService(1, 10, $id);
            test_assert_same($page['block_stack'], $saved['block_stack'], 'A no-marker save must not flatten existing blocks.');
            test_assert_throws(
                static fn () => $builder->saveDraft(1, 10, $id, $input + ['access_revision' => (string) $page['page']['current_revision_id']], null),
                BuilderPageValidationException::class
            );
            $preview = $builder->previewHtml(1, 10, $id);
            $builder->publishWebsite(1, 10, null);
            $published = $fixture->publishedHtml('blocks/index.html');

            foreach ([$preview, $published] as $html) {
                test_assert_same(1, substr_count($html, '<h1>'));
                test_assert_true(str_contains($html, '<h1>First headline</h1>'));
                test_assert_true(str_contains($html, '<h2>Third headline</h2>'));
                test_assert_true(strpos($html, 'Second block') < strpos($html, 'Third headline'));
                test_assert_true(strpos($html, 'Third headline') < strpos($html, 'Fourth block'));
                test_assert_true(str_contains($html, 'data-layout="split" data-tone="dark" data-spacing="roomy"'));
                test_assert_same(1, substr_count($html, '<section data-builder-block data-layout="split" data-tone="dark" data-spacing="roomy" data-animation="rise"'));
                test_assert_same(1, substr_count($html, '<section data-builder-block data-layout="split" data-tone="light" data-spacing="normal" data-animation="soft-fade"'));
                test_assert_true(str_contains($html, '@media (prefers-reduced-motion: no-preference)'));
                test_assert_true(!str_contains($html, 'url(example.invalid)'));
                test_assert_true(str_contains($html, 'alt="Author &quot;alternative&quot;"'));
                test_assert_true(str_contains($html, '.gallery-card:first-child { grid-column: 1 / -1; }'));
                $gallery = strstr($html, '<h2>Gallery</h2>');
                test_assert_true(is_string($gallery) && strpos($gallery, 'https://images.example.test/second.jpg') < strpos($gallery, $image));
                test_assert_true(str_contains($gallery, 'alt="Library alternative"'));
                test_assert_true(str_contains($html, '&lt;script&gt;'));
                test_assert_true(!str_contains($html, '<script>'));
                test_assert_same(1, substr_count($html, 'id="contact"'));
                test_assert_true(!str_contains($html, 'name="phone"'));
            }
            test_assert_true(!str_contains($preview, '<form'));
            test_assert_true(str_contains($published, '/forms/submit/20/' . $id));
        });
    },
    'draft-only block content is kept privately and absent from preview then actual publication until explicitly included' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $builder = $fixture->application()->builder();
            $rows = [
                ['type'=>'hero','heading'=>'Main visible heading','body'=>'Main visible body.'],
                ['type'=>'cta','draft_only'=>true,'heading'=>'Synthetic tucked away heading','body'=>'Never publish this pending copy.',
                    'button'=>['label'=>'Pending button','url'=>'https://fixture.invalid/draft-only-button']],
                ['type'=>'features','heading'=>'Second visible heading','items'=>['A visible feature']],
            ];
            $input = ['title'=>'Hide one saved block','slug'=>'/held-block','content_mode'=>'blocks'];
            $input['block_stack_json'] = json_encode($rows, JSON_THROW_ON_ERROR);
            $id = $builder->createPage(1,10,$input,null);
            $page = $builder->pageForCustomerService(1,10,$id);
            test_assert_same(true, $page['block_stack'][1]['draft_only']);
            test_assert_same('Synthetic tucked away heading', $page['block_stack'][1]['heading']);
            test_assert_same(true, BuilderBlockStack::recover($input['block_stack_json'])[1]['draft_only']);
            $builder->publishWebsite(1,10,null);
            $preview = $builder->previewHtml(1,10,$id);
            $published = $fixture->publishedHtml('held-block/index.html');
            foreach ([$preview,$published] as $html) {
                test_assert_true(str_contains($html,'Main visible heading') && str_contains($html,'Second visible heading'));
                foreach (['Synthetic tucked away heading','pending copy','Pending button','draft-only-button'] as $notPublic) {
                    test_assert_true(!str_contains($html,$notPublic),$notPublic);
                }
            }
            $page = $builder->pageForCustomerService(1,10,$id);
            test_assert_same(true, $page['block_stack'][1]['draft_only']);
            $rows[1]['draft_only'] = false;
            $input['block_stack_json'] = json_encode($rows,JSON_THROW_ON_ERROR);
            $input['access_revision'] = (string) $page['page']['current_revision_id'];
            $builder->saveDraft(1,10,$id,$input,null);
            test_assert_true(str_contains($builder->previewHtml(1,10,$id),'Synthetic tucked away heading'));
            test_assert_same($published,$fixture->publishedHtml('held-block/index.html'));
            $builder->publishWebsite(1,10,null);
            test_assert_true(str_contains($fixture->publishedHtml('held-block/index.html'),'Synthetic tucked away heading'));
        });
    },
    'block input is bounded allowlisted and request-local recovery preserves the submitted order' => static function (): void {
        $input = ['title' => 'Text', 'slug' => '/text', 'content_mode' => 'blocks'];
        foreach (['{}', '[null]', '[{"type":"html"}]', '[{"type":"form"},{"type":"form"}]',
            '[{"type":"hero","button":{"url":"javascript:alert(1)"}}]',
            '[{"type":"content","image_url":"//example.test/a.png"}]',
            '[{"type":"content","image_url":"https://platform.example.test/uploads/service-99/private.png"}]',
            '[{"type":"content","image_url":"/uploads/service-99/private.png"}]',
            '[{"type":"form","enabled":"yes"}]', '[{"type":"form","draft_only":true}]', '[{"type":"content","draft_only":"true"}]'] as $json) {
            test_assert_throws(static fn () => BuilderBlockStack::parse($json, [], 'https://platform.example.test'), BuilderPageValidationException::class);
        }
        test_assert_same(false, BuilderBlockStack::parse('[{"type":"form"}]', [], 'https://platform.example.test')[0]['enabled']);
        $submission = new BuilderPageSubmission();
        test_assert_true($submission->read($input + ['block_stack_json' => str_repeat(' ', BuilderPageSubmission::MAX_BYTES)])['too_large']);
        $raw = '[{"type":"content","heading":"Second","image_url":"https://images.example.test/a.png","style":{"tone":"unsafe-css"}},{"type":"content","heading":"First"}]';
        $read = $submission->read($input + ['block_stack_json' => $raw]);
        $recovery = $submission->restore(['page' => [], 'editor' => [], 'block_stack' => null], $read['values'], ['slug' => 'Conflict']);
        test_assert_same(['Second', 'First'], array_column($recovery['block_stack'], 'heading'));
        test_assert_same($raw, $recovery['block_stack_submitted_json']);
        test_assert_same('light', $recovery['block_stack'][0]['style']['tone']);
    },
    'protected draft checks all v2 block positions and quality no longer needs a hero' => static function (): void {
        $quality = new BuilderQualityPolicy();
        $blocks = BuilderBlockStack::parse('[{"type":"content","body":"An independent intro, without a hero."},{"type":"gallery","items":["https://images.example.test/a.png"]}]', [], 'https://platform.example.test');
        test_assert_true(BuilderBlockStack::hasPublicOnlyContent($blocks));
        test_assert_true(!BuilderBlockStack::hasPublicOnlyContent([$blocks[0]]));
        test_assert_true(!$quality->evaluatePage(['version' => 2, 'sections' => [$blocks[0]]])['publish_blocked']);
        test_assert_true($quality->evaluatePage(['version' => 2, 'sections' => []])['publish_blocked']);
        $blocks[0]['draft_only'] = true;
        test_assert_true($quality->evaluatePage(['version' => 2, 'sections' => [$blocks[0]]])['publish_blocked']);
        test_assert_true($quality->evaluatePage(['version' => 1, 'sections' => [$blocks[0]]])['publish_blocked']);
    },
];
