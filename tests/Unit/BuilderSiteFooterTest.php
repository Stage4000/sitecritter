<?php

declare(strict_types=1);

use App\Services\BuilderFooterEdit;
use App\Services\BuilderFooterRenderer;
use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteFooter;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$footer = static function (array $design = [], array $details = []): BuilderFooterEdit {
    return BuilderFooterEdit::fromRequest(json_encode($design + [
        'layout' => 'spotlight', 'headline' => 'Come & visit', 'action' => '2', 'actionLabel' => 'Find us',
        'items' => [['id' => '1', 'label' => 'Welcome'], ['id' => '2', 'label' => 'Contact']],
        'details' => $details + ['business_name' => 'Grove House', 'business_phone' => '+1 (555) 010-2026']
            + BuilderFooterEdit::details([]),
    ] + BuilderSiteFooter::original()->values(), JSON_THROW_ON_ERROR));
};

return [
    'A shared footer accepts typed links, presentation and public details only' => static function () use ($footer): void {
        foreach ([
            ['layout' => 'freeform'], ['tone' => 'navy'], ['showContact' => 0], ['color' => '#f00;'],
            ['hours' => str_repeat('a', 201)], ['headline' => "a\nb"], ['action' => '/contact'],
            ['action' => ''], ['items' => (object) []], ['items' => [['id' => '1', 'label' => '', 'url' => '/']]],
            ['items' => [['id' => '1', 'label' => ''], ['id' => '1', 'label' => 'Two']]],
            ['items' => array_map(static fn ($i) => ['id' => (string) $i, 'label' => ''], range(1, 9))],
        ] as $invalid) {
            test_assert_throws(static fn () => $footer($invalid), InvalidArgumentException::class);
        }
        foreach (['javascript:void(0)', '//example.test', 'https://user:pass@example.test/',
            'https://example.test/?access_token=sample', 'https://example.test/#api%5Fkey=sample'] as $url) {
            test_assert_throws(static fn () => $footer([], ['social_links' => [['label' => 'Profile', 'url' => $url]]]),
                InvalidArgumentException::class);
        }
        test_assert_throws(static fn () => $footer([], ['business_email' => 'invalid']), InvalidArgumentException::class);
        test_assert_throws(static fn () => $footer([], ['site_header' => []]), InvalidArgumentException::class);
    },
    'Footer links resolve once and drop hidden destinations, labels and disabled contact data' => static function () use ($footer): void {
        $rows = [['id' => 1, 'slug' => '/', 'title' => 'Home'], ['id' => 2, 'slug' => '/new', 'title' => 'Contact']];
        $edit = $footer(['headline' => '<b>Visit</b>', 'hours' => 'Open daily', 'showContact' => false, 'showSocial' => false],
            ['social_links' => [['label' => 'Profile', 'url' => 'https://example.test/profile']]]);
        $html = BuilderFooterRenderer::html($edit->design, 'Site', $edit->details, $rows);
        test_assert_same(1, substr_count($html, 'href="/new"'));
        test_assert_true(str_contains($html, '&lt;b&gt;Visit&lt;/b&gt;'));
        foreach (['<b>', 'Open daily', 'tel:', 'example.test', 'Contact'] as $hidden) {
            test_assert_true(!str_contains($html, $hidden));
        }
        $rows[1]['published_content'] = ['page_access' => []];
        $html = BuilderFooterRenderer::html($edit->design, 'Site', $edit->details, $rows);
        test_assert_true(!str_contains($html, 'Find us') && !str_contains($html, '/new'));
        test_assert_true(str_contains($html, 'Welcome'));
    },
    'Saving a shared footer preserves drafts and live files until checked publication and follows page renames' => static function () use ($footer): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $db = $app->db()->pdo();
            $fixture->publish();
            $selected = $fixture->publication->selectedDelivery(1, 10);
            $revisions = $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll();
            $editor = new BuilderSiteDesignEditor($app);
            $read = static fn () => $editor->read(1, 1, 10, '1:1:10:20', 'footer');
            $save = static fn (string $version, BuilderFooterEdit $edit) =>
                $editor->save(1, 1, 10, '1:1:10:20', $version, $edit, static function (): void {});
            $first = $read();
            test_assert_throws(static fn () => $save($first['version'], $footer(['action' => '999'])), InvalidArgumentException::class);
            $saved = $save($first['version'], $footer());
            test_assert_same(false, $saved['conflict']);
            test_assert_same($read(), $saved['snapshot']);
            test_assert_same($saved, $save($first['version'], $footer()));
            test_assert_true($save($first['version'], $footer(['layout' => 'card']))['conflict']);
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM service_events WHERE message='Website footer updated.'")->fetchColumn());
            test_assert_same($revisions, $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll());
            test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
            $app->builder()->updateWebsiteSettings(1, 10, ['website_name' => 'New title', 'footer_text' => 'Open daily'], 1);
            test_assert_same('Grove House', $read()['design']['details']['business_name']);
            test_assert_true($save($saved['snapshot']['version'], $footer())['conflict']);
            $fixture->rename('/schedule');
            $fixture->publish();
            $files = $fixture->publication->selectedDelivery(1, 10)['artifact']['files'];
            foreach (['index.html', 'schedule/index.html'] as $file) {
                foreach (['sf-spotlight', 'Grove House', 'Open daily', 'Come &amp; visit', 'href="/schedule/"', 'tel:+15550102026'] as $text) {
                    test_assert_true(str_contains($files[$file], $text), $text);
                }
            }
            $reset = $save($read()['version'], $footer(['layout' => 'original']));
            test_assert_same('Open daily', $reset['snapshot']['design']['details']['footer_text']);
            test_assert_true(!str_contains($app->builder()->previewHtml(1, 10, 1), 'sf-spotlight'));
            test_assert_same($files, $fixture->publication->selectedDelivery(1, 10)['artifact']['files']);
        } finally {
            $fixture->cleanup();
        }
    },
    'A footer design change preserves uneditable profiles without returning their contents' => static function () use ($footer): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $theme = ['social_links' => [['label' => 'Account', 'url' => 'https://example.test/?token=private']],
                'opaque' => (object) ['keep' => (object) []]];
            $db->prepare('UPDATE websites SET theme_json=? WHERE id=20')->execute([json_encode($theme, JSON_THROW_ON_ERROR)]);
            $editor = new BuilderSiteDesignEditor($fixture->app);
            $before = $editor->read(1, 1, 10, '1:1:10:20', 'footer');
            test_assert_same(null, $before['design']['details']['social_links']);
            $apply = static fn ($links) => $editor->save(1, 1, 10, '1:1:10:20', $before['version'],
                $footer([], ['social_links' => $links]), static function (): void {});
            test_assert_throws(static fn () => $apply([]), InvalidArgumentException::class);
            $result = $apply(null);
            test_assert_same(false, $result['conflict']);
            test_assert_true(!str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'private'));
            $stored = json_decode($db->query('SELECT theme_json FROM websites WHERE id=20')->fetchColumn());
            test_assert_same('{"keep":{}}', json_encode($stored->opaque));
            test_assert_same(json_encode($theme['social_links']), json_encode($stored->social_links));
            test_assert_true(!str_contains($fixture->app->builder()->previewHtml(1, 10, 1), 'token=private'));
        } finally {
            $fixture->cleanup();
        }
    },
];
