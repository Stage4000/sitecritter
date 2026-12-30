<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageSubmission;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderQualityPolicy;
use App\Services\BuilderReleaseAssets;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/PaidAccessFixture.php';

$structured = static fn (string $image = ''): array => [
    ['type' => 'cards', 'heading' => 'Services & projects', 'style' => ['layout' => 'split', 'tone' => 'dark'], 'items' => [
        ['heading' => 'Design <carefully>', 'body' => "Plan with us.\n<script> is authored text.", 'image_url' => $image,
            'image_alt' => 'A "quoted" image', 'button' => ['label' => 'Talk & ask', 'url' => '/contact']],
        ['heading' => 'Unfinished card', 'body' => ''],
    ]],
    ['type' => 'process', 'heading' => 'How it works', 'steps' => [
        ['heading' => 'First, listen', 'body' => 'Tell us about the project.'],
        ['heading' => 'Then, create', 'body' => 'Review the work together.'],
        ['heading' => 'Unfinished step'],
    ]],
    ['type' => 'testimonials', 'heading' => 'Authored experiences', 'quotes' => [
        ['quote' => 'A synthetic <quote>.', 'name' => 'Synthetic reviewer', 'role' => 'Fixture only', 'image_url' => $image, 'image_alt' => ''],
        ['quote' => 'Unattributed unfinished quote'],
    ]],
];

return [
    'Draft recovery only retains supported block shapes and scalar button fields' => static function (): void {
        $raw = '[{"type":[]},{"type":"cards","items":[{"heading":"Card","button":[]},{"heading":"Real","button":{"label":"Keep me","url":8}}]},{"type":"facts","facts":[false,{"label":"Word","value":7}]},{"type":"form","layout":"split"}]';
        $blocks = \App\Services\BuilderBlockStack::recover($raw);
        test_assert_same(['cards','facts','form'], array_column($blocks, 'type'));
        test_assert_same(['label'=>'','url'=>''], $blocks[0]['items'][0]['button']);
        test_assert_same(['label'=>'Keep me','url'=>''], $blocks[0]['items'][1]['button']);
        test_assert_same([['value'=>'','label'=>'Word']], $blocks[1]['facts']);
        test_assert_same('split', $blocks[2]['layout']);
    },
    'Structured Builder blocks retain canonical entry text order defaults and request-local recovery' => static function () use ($structured): void {
        $raw = json_encode($structured(), JSON_THROW_ON_ERROR);
        $parsed = BuilderBlockStack::parse($raw, [], 'https://platform.example.test');
        test_assert_same(['cards', 'process', 'testimonials'], array_column($parsed, 'type'));
        test_assert_same('Design <carefully>', $parsed[0]['items'][0]['heading']);
        test_assert_same(['label' => '', 'url' => ''], $parsed[0]['items'][1]['button']);
        test_assert_same('', $parsed[1]['steps'][2]['body']);
        test_assert_same('', $parsed[2]['quotes'][1]['name']);
        $recovered = (new BuilderPageSubmission())->restore(['page' => [], 'editor' => []], ['content_mode' => 'blocks', 'block_stack_json' => $raw], ['slug' => 'Conflict']);
        test_assert_same('Unfinished card', $recovered['block_stack'][0]['items'][1]['heading']);
        test_assert_same('Unfinished step', $recovered['block_stack'][1]['steps'][2]['heading']);
        test_assert_same('Unattributed unfinished quote', $recovered['block_stack'][2]['quotes'][1]['quote']);
        test_assert_same($raw, $recovered['block_stack_submitted_json']);
        foreach (['cards' => 'items', 'process' => 'steps', 'testimonials' => 'quotes'] as $type => $field) {
            foreach ([[null], ['a string'], array_fill(0, 7, []), ['not' => 'a list']] as $bad) {
                test_assert_throws(fn () => BuilderBlockStack::parse(json_encode([['type' => $type, $field => $bad]], JSON_THROW_ON_ERROR), [], 'https://platform.example.test'), BuilderPageValidationException::class);
            }
        }
        foreach ([['type' => 'cards', 'items' => [['heading' => str_repeat('x', 241)]]], ['type' => 'process', 'steps' => [['body' => []]]], ['type' => 'testimonials', 'quotes' => [['quote' => str_repeat('x', 4001)]]]] as $bad) {
            test_assert_throws(fn () => BuilderBlockStack::parse(json_encode([$bad], JSON_THROW_ON_ERROR), [], 'https://platform.example.test'), BuilderPageValidationException::class);
        }
    },
    'Nested card and quotation media and actions retain image ownership safe links and protected-page restrictions' => static function (): void {
        $owned = [['public_path' => '/uploads/service-10/photo.png']];
        foreach (['/uploads/service-10/photo.png', 'https://images.example.test/photo.png'] as $image) {
            foreach ([['type' => 'cards', 'items' => [['image_url' => $image]]], ['type' => 'testimonials', 'quotes' => [['image_url' => $image]]]] as $block) {
                test_assert_true(BuilderBlockStack::hasPublicOnlyContent(BuilderBlockStack::parse(json_encode([$block]), $owned, 'https://platform.example.test')));
            }
        }
        $button = ['type' => 'cards', 'items' => [['button' => ['url' => '/contact']]]];
        test_assert_true(BuilderBlockStack::hasPublicOnlyContent(BuilderBlockStack::parse(json_encode([$button]), [], 'https://platform.example.test')));
        foreach (['javascript:alert(1)', '//foreign.test/path', "https://example.test/a\nb"] as $url) {
            test_assert_throws(fn () => BuilderBlockStack::parse(json_encode([['type' => 'cards', 'items' => [['button' => ['url' => $url]]]]]), [], 'https://platform.example.test'), BuilderPageValidationException::class);
        }
        foreach (['/uploads/service-11/foreign.png', 'https://platform.example.test/uploads/service-11/foreign.png', 'http://external.test/a.png', 'data:image/png;base64,abc'] as $image) {
            foreach (['cards' => 'items', 'testimonials' => 'quotes'] as $type => $field) {
                test_assert_throws(fn () => BuilderBlockStack::parse(json_encode([['type' => $type, $field => [['image_url' => $image]]]]), [], 'https://platform.example.test'), BuilderPageValidationException::class);
            }
        }
    },
    'Actual protected Builder saves reject nested card actions and portraits without changing the saved draft' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $path = '/services/10/builder/pages/' . $fixture->homePageId;
            $csrf = ['_csrf' => 'paid-access-fixture'];
            test_assert_same(302, $send('POST', '/services/10/paid-access/new', ['name' => 'Synthetic private offer', 'price' => '5.00', 'term' => 'once',
                'pages' => [(string) $fixture->homePageId], 'revision' => '0', 'create_key' => str_repeat('b', 32)] + $csrf)['status']);
            preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $path)['body'], $revision);
            $base = ['title' => 'Private home', 'slug' => '/', 'is_homepage' => '1', 'content_mode' => 'blocks',
                'access_visibility' => 'members', 'access_offer' => '1', 'access_visitor_copy' => 'Ask to join.', 'access_revision' => $revision[1]] + $csrf;
            $before = $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            foreach ([['type'=>'content', 'body'=>'Private text', 'body_marks'=>[['start'=>0, 'text'=>'Private', 'href'=>'/contact']]],
                ['type' => 'cards', 'items' => [['heading' => 'Private service', 'body' => 'Private copy', 'button' => ['label' => 'Go', 'url' => '/contact']]]],
                ['type' => 'cards', 'items' => [['image_url' => 'https://images.example.test/portrait.png']]],
                ['type'=>'pricing','plans'=>[['heading'=>'Private package','price'=>'$49','button'=>['label'=>'Go','url'=>'/contact']]]],
                ['type' => 'testimonials', 'quotes' => [['quote' => 'Private quote', 'name' => 'Private name', 'image_url' => 'https://images.example.test/portrait.png']]]] as $block) {
                $response = $send('POST', $path, ['block_stack_json' => json_encode([$block])] + $base);
                test_assert_same(422, $response['status']);
                test_assert_true(str_contains($response['body'], 'Remove images, linked buttons and forms'));
                test_assert_same($before, $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
            }
            test_assert_same(302, $send('POST', $path, ['block_stack_json' => json_encode([['type' => 'process', 'steps' => [['heading' => 'Private steps', 'body' => 'Text only.']]]])] + $base)['status']);
        });
    },
    'New block quality requires complete entries and scans nested copy actions and image warnings' => static function () use ($structured): void {
        $quality = new BuilderQualityPolicy();
        $parse = static fn (array $blocks): array => BuilderBlockStack::parse(json_encode($blocks), [], 'https://platform.example.test');
        $good = $quality->evaluatePage(['version' => 2, 'sections' => $parse($structured())]);
        test_assert_same(false, $good['publish_blocked']);
        test_assert_true(count($good['warnings']) >= 3);
        foreach ([['type' => 'cards', 'items' => [['heading' => 'Missing body']]], ['type' => 'process', 'steps' => [['body' => 'Missing title']]], ['type' => 'testimonials', 'quotes' => [['quote' => 'Missing attribution']]]] as $block) {
            test_assert_same(true, $quality->evaluatePage(['version' => 2, 'sections' => $parse([$block])])['publish_blocked']);
        }
        $blocks = $structured(); $blocks[1]['steps'][0]['body'] = str_repeat('x', 81);
        test_assert_same(true, $quality->evaluatePage(['version' => 2, 'sections' => $parse($blocks)])['publish_blocked']);
        $blocks = $structured(); $blocks[0]['items'][0]['button'] = ['label' => 'Needs a destination'];
        test_assert_true(str_contains(implode(' ', $quality->evaluatePage(['version' => 2, 'sections' => $parse($blocks)])['warnings']), 'link label and destination'));
        test_assert_same(false, BuilderBlockStack::hasPublicOnlyContent($parse([['type' => 'process', 'steps' => [['heading' => 'One', 'body' => 'Two']]]])));
    },
    'New blocks survive real draft metadata saves preview and checked releases with owned immutable images' => static function () use ($structured): void {
        foreach ([false, true] as $managed) {
            $f = new BuilderPublicationFixture();
            try {
                $uploads = $f->source->root . '/uploads'; mkdir($uploads . '/service-10', 0700, true);
                $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII=', true);
                $leaf = $uploads . '/service-10/photo.png'; file_put_contents($leaf, $bytes);
                $f->app->db()->pdo()->exec("INSERT INTO website_assets(website_id,public_path,stored_name,alt_text) VALUES(20,'/uploads/service-10/photo.png','photo.png','Owned description')");
                if ($managed) { rename($uploads, $uploads . '-shared'); symlink($uploads . '-shared', $uploads); }
                $raw = json_encode($structured('/uploads/service-10/photo.png'), JSON_THROW_ON_ERROR);
                $builder = $f->app->builder(); $id = $f->source->homePageId;
                $builder->saveDraft(1, 10, $id, ['title' => 'Structured home', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks', 'block_stack_json' => $raw], null);
                $saved = $builder->pageForCustomerService(1, 10, $id);
                $builder->saveDraft(1, 10, $id, ['title' => 'Renamed home', 'slug' => '/', 'is_homepage' => 1, 'access_revision' => (string) $saved['page']['current_revision_id']], null);
                test_assert_same($saved['block_stack'], $builder->pageForCustomerService(1, 10, $id)['block_stack']);
                $preview = $builder->previewHtml(1, 10, $id);
                $pdo = $f->app->db()->pdo(); $writes = $pdo->query('SELECT total_changes()')->fetchColumn();
                $review = $f->publication->review(1, 10); test_assert_same(null, $review['release_error']); $release = $review['candidate']; BuilderReleaseAssets::verify($release);
                test_assert_same($writes, $pdo->query('SELECT total_changes()')->fetchColumn());
                foreach ([$preview, $release['files']['index.html']] as $html) {
                    test_assert_true(str_contains($html, 'class="builder-cards"') && str_contains($html, 'class="builder-process"') && str_contains($html, 'class="builder-testimonials"'));
                    test_assert_true(str_contains($html, '<ol class="builder-structured-list" role="list">'));
                    test_assert_true(str_contains($html, '<blockquote><p>A synthetic &lt;quote&gt;.</p></blockquote>'));
                    test_assert_true(str_contains($html, 'href="/contact">Talk &amp; ask'));
                    test_assert_true(str_contains($html, '&lt;script&gt;'));
                    test_assert_true(str_contains($html, 'alt="A &quot;quoted&quot; image"'));
                    test_assert_true(!str_contains($html, 'Unfinished') && !str_contains($html, 'Unattributed') && !str_contains($html, '<script>'));
                }
                $photo = 'media/' . hash('sha256', $bytes) . '.png'; test_assert_same($bytes, $release['files'][$photo]);
                test_assert_true(!str_contains($release['files']['index.html'], '/uploads/'));
                file_put_contents($leaf, $bytes . 'changed');
                test_assert_throws(fn () => $f->publication->publish(1, 10, 1, $f->revision(), $release['id']), RuntimeException::class, 'changed');
                test_assert_same(null, $f->publication->selected(1, 10));
                file_put_contents($leaf, $bytes); $id = $f->publication->publish(1, 10, 1, $f->revision(), $release['id']);
                unlink($leaf); test_assert_same($id, $f->publication->selected(1, 10)['id']);
                test_assert_same($bytes, $f->publication->selected(1, 10)['files'][$photo]);
            } finally { $f->cleanup(); }
        }
    },
];
