<?php

declare(strict_types=1);

use App\Services\BuilderPageValidationException;
use App\Services\BuilderSavedPhotos;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Saved photo addresses count images before filtering and never disclose captions, paths or descriptions' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $file = '/uploads/service-10/private.png';
            $photo = ['image_url' => $file, 'image_alt' => 'Secret description'];
            $schema = ['version' => 2, 'theme' => [], 'sections' => [
                ['type' => 'hero', 'draft_only' => true, 'heading' => 'Private'] + $photo,
                ['type' => 'gallery', 'items' => [$file, '', $file, $file],
                    'photo_settings' => [null, null, ['alt' => 'Secret'], ['alt' => '', 'caption' => 'Secret caption']]],
                ['type' => 'cards', 'heading' => 'Stay', 'items' => [
                    ['heading' => 'Hidden', 'body' => "\u{00a0}"] + $photo,
                    ['heading' => 'No photo', 'body' => 'Here'],
                    ['heading' => 'One', 'body' => 'About'] + $photo,
                    ['heading' => 'Two', 'body' => 'About', 'image_alt' => ''] + $photo,
                ]],
                ['type' => 'testimonials', 'quotes' => [
                    ['quote' => 'Empty name'] + $photo,
                    ['name' => 'Visitor', 'quote' => 'Thank you'] + $photo,
                ]],
                ['type' => 'hero', 'image_url' => $file],
                ['type' => 'content', 'image_alt' => ''] + $photo,
            ]];
            $db->exec("INSERT INTO website_pages(id,website_id,title,slug,current_revision_id) VALUES(3,20,'Lodge','/lodge',103)");
            $db->prepare('INSERT INTO website_page_revisions(id,page_id,content_json) VALUES(103,3,?)')
                ->execute([json_encode($schema, JSON_THROW_ON_ERROR)]);
            $service = new BuilderSavedPhotos($fixture->app);
            $run = static fn (string $filter): array => $service->review(1, 1, 10, '1:1:10:20', $filter);
            $all = $run('all');
            test_assert_same([3], array_column($all['pages'], 'id'));
            $hits = $all['pages'][0]['hits'];
            test_assert_same(['Gallery · Photo 1', 'Gallery · Photo 3', 'Gallery · Photo 4',
                'Card 3', 'Card 4', 'Testimonial 2', 'Hero', 'Text & image'], array_column($hits, 'label'));
            test_assert_same(['default','custom','blank','custom','blank','custom','default','blank'], array_column($hits, 'description'));
            test_assert_same(['#design-2-review-103-photo-3', '#design-3-review-103-photo-2', '#design-6-review-103-photo-1'],
                array_column($run('blank')['pages'][0]['hits'], 'target'));
            test_assert_same(0, preg_match('/private|secret|uploads|hidden/i', json_encode($all, JSON_THROW_ON_ERROR)));
            test_assert_same([], $all['settings']);
        } finally {
            $fixture->cleanup();
        }
    },
    'Grouping compares two pages without loading remote URLs or exposing mixed, ambiguous or foreign Media' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $path = '/uploads/service-10/mine.png';
            $other = '/uploads/service-10/foreign.png';
            $origin = rtrim((string) $fixture->app->config('url'), '/');
            $asset = $db->prepare('INSERT INTO website_assets(id,website_id,public_path,stored_name,alt_text) VALUES(?,?,?,?,?)');
            $asset->execute([48, 20, $path, 'mine.png', 'Secret library description']);
            $asset->execute([49, 21, $other, 'foreign.png', 'Different customer']);
            $page = $db->prepare('INSERT INTO website_pages(id,website_id,title,slug,current_revision_id) VALUES(?,?,?,?,?)');
            $revision = $db->prepare('INSERT INTO website_page_revisions(id,page_id,content_json) VALUES(?,?,?)');
            foreach ([3 => [$path, $other], 4 => [$origin . $path, 'https://elsewhere.invalid/secret.jpg']] as $id => $items) {
                $page->execute([$id,20,'Page ' . $id,'/p' . $id,$id + 100]);
                $revision->execute([$id + 100, $id, json_encode(['version' => 2, 'theme' => [], 'sections' => [
                    ['type' => 'gallery', 'items' => $items, 'photo_settings' => [['alt' => $id === 3 ? 'Private' : ''], null]],
                ]], JSON_THROW_ON_ERROR)]);
            }
            $service = new BuilderSavedPhotos($fixture->app);
            $run = static fn (): array => $service->review(1, 1, 10, '1:1:10:20', 'all', byPhoto: true);
            $result = $run();
            $groups = $result['groups'];
            test_assert_same(['/services/10/media/48/image', null, null], array_column($groups, 'preview'));
            test_assert_same([3, 4], array_column(array_column($groups[0]['uses'], 'page'), 'id'));
            test_assert_same(['custom', 'blank'], array_column(array_column($groups[0]['uses'], 'use'), 'description'));
            test_assert_same(0, preg_match('/elsewhere|secret|private|uploads|foreign/i', json_encode($result, JSON_THROW_ON_ERROR)));
            $asset->execute([50, 20, $path, 'mine.png', 'Duplicate']);
            test_assert_same([null, null, null], array_column($run()['groups'], 'preview'));
            $db->exec('UPDATE services SET parent_hold_service_id=100');
            test_assert_throws($run, DomainException::class);
        } finally {
            $fixture->cleanup();
        }
    },
    'Photo review validates trailing blocks, skips inaccessible pages and scopes each sparse continuation' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $put = $db->prepare('INSERT INTO website_pages(id,website_id,title,slug,current_revision_id) VALUES(?,?,?,?,?)');
            $write = $db->prepare('INSERT INTO website_page_revisions(id,page_id,content_json) VALUES(?,?,?)');
            $file = '/assets/builder-demos/stay-hero.webp';
            $photo = ['type' => 'hero', 'heading' => 'Lodge', 'image_url' => $file];
            foreach (range(3, 24) as $i) {
                $put->execute([$i, $i === 8 ? 21 : 20, 'Page ' . $i, '/page-' . $i, 100 + $i]);
                $schema = ['version' => 2, 'theme' => [], 'sections' => [$photo]];
                if ($i === 3) $schema['page_access'] = ['mode' => 'members'];
                if ($i === 4) $schema['version'] = 1;
                if ($i === 5) {
                    $schema['sections'] = array_fill(0, 26, $photo);
                    $schema['sections'][] = ['type' => 'gallery', 'items' => [$file], 'photo_settings' => []];
                }
                if ($i === 6) $schema['sections'][] = ['type' => 'unknown'];
                if ($i >= 9 && $i <= 20) $schema['sections'] = [['type' => 'content']];
                if ($i === 22) $schema['sections'] = array_fill(0, 26, $photo);
                $write->execute([100 + $i, $i === 7 ? 8 : $i, json_encode($schema, JSON_THROW_ON_ERROR)]);
            }
            $service = new BuilderSavedPhotos($fixture->app);
            $run = static fn (string $cursor): array => $service->review(1, 1, 10, '1:1:10:20', 'default', $cursor);
            $before = $db->query('SELECT * FROM website_pages ORDER BY id')->fetchAll();
            $first = $run('');
            test_assert_same([21], array_column($first['pages'], 'id'));
            test_assert_same('default:22:0:0', $first['next']);
            $second = $run($first['next']);
            test_assert_same(range(1, 24), array_column($second['pages'][0]['hits'], 'block'));
            test_assert_same('default:22:122:24', $second['next']);
            $last = $run($second['next']);
            test_assert_same([22,23,24], array_column($last['pages'], 'id'));
            test_assert_same([25,26], array_column($last['pages'][0]['hits'], 'block'));
            test_assert_same('', $last['next']);
            test_assert_same($before, $db->query('SELECT * FROM website_pages ORDER BY id')->fetchAll());
            foreach (['default:', 'all:22:122:24', 'default:22:0:3', '22:122:24'] as $wrong) {
                test_assert_throws(static fn () => $run($wrong), BuilderPageValidationException::class);
            }
            foreach ([
                "customers SET status='closed'", "services SET status='suspended'", 'services SET parent_hold_service_id=100',
                'plans SET builder_enabled=0', 'users SET is_active=0', 'users SET customer_id=2', 'websites SET builder_enrolled=0',
            ] as $update) {
                $db->beginTransaction();
                $db->exec('UPDATE ' . $update);
                test_assert_throws(static fn () => $run($second['next']), DomainException::class);
                $db->rollBack();
            }
            $db->exec('UPDATE website_pages SET current_revision_id=124 WHERE id=22');
            test_assert_throws(static fn () => $run($second['next']), BuilderPageValidationException::class, 'changed');
        } finally {
            $fixture->cleanup();
        }
    },
];
