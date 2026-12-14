<?php

declare(strict_types=1);

use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderHeaderRenderer;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderSettingsAccessChanged;
use App\Services\BuilderSiteHeader;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$custom = static function (array $overrides = []): BuilderSiteHeader {
    return BuilderSiteHeader::fromRequest(json_encode($overrides + [
        'layout' => 'studio', 'tone' => 'color', 'color' => '#174C42', 'brand' => 'Birch & Fern',
        'mark' => 'initials', 'logo' => '', 'action' => '2',
        'notice' => 'New dates for winter & spring', 'noticePage' => '2',
        'items' => [['id' => '2', 'label' => 'Book a visit'], ['id' => '1', 'label' => 'Welcome']],
    ], JSON_THROW_ON_ERROR));
};
$authorizeHeader = static function (): void {};

return [
    'Shared headers accept only typed local marks, enumerated layouts, colors and distinct menu references' => static function () use ($custom): void {
        test_assert_same('#174c42', $custom()->color);
        foreach ([
            ['layout' => 'banner'], ['brand' => ['a']], ['tone' => 'black'], ['color' => '#123456;'],
            ['brand' => str_repeat('é', 81)], ['brand' => "Brand\nline"], ['css' => 'color:red'],
            ['notice' => str_repeat('a', 121)], ['notice' => ' '], ['noticePage' => '3'],
            ['logo' => '/uploads/service-10/photo.png'], ['mark' => 'logo', 'logo' => 'https://example.invalid/logo.png'],
            ['mark' => 'logo', 'logo' => '/uploads/service-10/not-a-picture.svg'], ['mark' => 'logo-only', 'logo' => ''],
            ['action' => '3'], ['items' => [['id' => '2', 'label' => '', 'url' => '/another']]],
            ['items' => (object) [], 'action' => '', 'noticePage' => ''],
            ['items' => [['id' => '2', 'label' => ''], ['id' => '2', 'label' => 'Two']]],
            ['items' => [['id' => '2', 'label' => str_repeat('x', 49)]]],
        ] as $invalid) {
            test_assert_throws(static fn () => $custom($invalid), InvalidArgumentException::class);
        }
        foreach ([null, [], '[]', '{', str_repeat('x', BuilderSiteHeader::MAX_BYTES + 1)] as $bad) {
            test_assert_throws(static fn () => BuilderSiteHeader::fromRequest($bad), InvalidArgumentException::class);
        }
    },
    'Menu labels follow IDs, append new pages and disappear along with private, invalid and hidden destinations' => static function () use ($custom): void {
        $pages = [
            ['id' => 1, 'title' => 'Index', 'slug' => '/', 'current_content_json' => '{"hide_from_navigation":true}'],
            ['id' => 2, 'title' => 'Contact', 'slug' => '/locations/east/'],
            ['id' => 3, 'title' => 'Events', 'slug' => '/events'],
            ['id' => 4, 'title' => 'Bad link', 'slug' => '//example.invalid'],
            ['id' => 5, 'title' => 'Restricted', 'slug' => '/hidden', 'current_content_json' => '{"page_access":{}}'],
            ['id' => 6, 'title' => 'Unreadable', 'slug' => '/unreadable', 'current_content_json' => '{'],
        ];
        $render = static fn (array $rows): string => BuilderHeaderRenderer::html($custom(), 'Site', $rows, '/locations/east', 'en', '');
        $html = $render($pages);
        test_assert_true(str_contains($html, 'Birch &amp; Fern'));
        test_assert_true(str_contains($html, 'class="sc-notice" href="/locations/east/">New dates for winter &amp; spring</a>'));
        test_assert_true(str_contains($html, 'href="/locations/east/" aria-current="page">Book a visit</a>'));
        test_assert_true(strpos($html, '>Events<') < strpos($html, '>Book a visit<'));
        foreach (['Bad link', 'Restricted', 'Unreadable'] as $absent) {
            test_assert_true(!str_contains($html, $absent));
        }
        $pages[1]['published_content'] = ['hide_from_navigation' => true];
        $pages[1]['current_content_json'] = '{}';
        test_assert_true(!str_contains($render($pages), 'Book a visit'));
        test_assert_true(!str_contains($render($pages), 'New dates'));
        $pages[1]['published_content'] = ['page_access' => []];
        test_assert_true(!str_contains($render($pages), 'locations/east'));
        $html = BuilderHeaderRenderer::html($custom(['action' => '', 'brand' => 'A <b> & "B"']), 'Site', $pages, '/', 'en', '');
        test_assert_true(str_contains($html, 'A &lt;b&gt; &amp; &quot;B&quot;'));
        test_assert_true(!str_contains($html, '<b>'));
    },
    'Saving a header preserves website settings, page revisions and the selected release until a separate reviewed publish' => static function () use ($custom, $authorizeHeader): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $db = $app->db()->pdo();
            $db->exec("UPDATE websites SET theme_json='{\"footer_text\":\"Open daily\",\"opaque\":{\"keep\":true}}' WHERE id=20");
            $first = $fixture->publish();
            $selected = $fixture->publication->selectedDelivery(1, 10);
            $revisions = $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll();
            $editor = new BuilderSiteDesignEditor($app);
            $read = static fn (): array => $editor->read(1, 1, 10, '1:1:10:20');
            $before = $read();
            test_assert_same('original', $before['design']['layout']);
            test_assert_same(['/', '/contact'], array_column($before['pages'], 'path'));
            test_assert_true(!str_contains(json_encode($before, JSON_THROW_ON_ERROR), 'opaque'));
            $apply = static fn (string $version, BuilderSiteHeader $header): array =>
                $editor->save(1, 1, 10, '1:1:10:20', $version, $header, $authorizeHeader);
            $saved = $apply($before['version'], $custom());
            test_assert_same(false, $saved['conflict']);
            test_assert_same($read(), $saved['snapshot']);
            test_assert_same($saved, $apply($before['version'], $custom()));
            test_assert_same(true, $apply($before['version'], $custom(['layout' => 'journal']))['conflict']);
            $theme = json_decode($db->query('SELECT theme_json FROM websites WHERE id=20')->fetchColumn(), true);
            test_assert_same(['keep' => true], $theme['opaque']);
            test_assert_same('Open daily', $theme['footer_text']);
            test_assert_same($revisions, $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll());
            test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM service_events WHERE message='Website header and menu updated.'")->fetchColumn());
            $app->builder()->updateWebsiteSettings(1, 10, ['website_name' => 'Updated site', 'content_language' => 'es'], 1);
            test_assert_same('studio', $read()['design']['layout']);
            test_assert_true(str_contains($app->builder()->previewHtml(1, 10, 1), 'Book a visit'));
            $fixture->rename('/schedule');
            test_assert_true($apply($saved['snapshot']['version'], $custom(['layout' => 'island']))['conflict']);
            test_assert_true($first !== $fixture->publish());
            $files = $fixture->publication->selectedDelivery(1, 10)['artifact']['files'];
            foreach (['index.html', 'schedule/index.html'] as $file) {
                test_assert_true(str_contains($files[$file], 'class="sc-header sc-studio sc-color"'));
                test_assert_true(str_contains($files[$file], '>Menú</summary>'));
                test_assert_true(str_contains($files[$file], 'href="/schedule/"'));
                test_assert_true(str_contains($files[$file], '>Book a visit</a>'));
                test_assert_true(str_contains($files[$file], 'class="sc-notice" href="/schedule/"'));
                test_assert_same(1, substr_count($files[$file], 'aria-current="page"'));
            }
            $app->builder()->saveDraft(1, 10, 2, ['title' => 'Contact', 'slug' => '/schedule', 'hero_heading' => 'Call',
                'hero_body' => 'Visit the studio', 'hide_from_navigation' => '1'], 1);
            $latest = $read();
            test_assert_same(['1'], array_column($latest['design']['items'], 'id'));
            test_assert_true(!str_contains(json_encode($latest, JSON_THROW_ON_ERROR), 'Book a visit'));
            test_assert_same('', $latest['design']['notice']);
            test_assert_true(!str_contains($app->builder()->previewHtml(1, 10, 1), 'Book a visit'));
            test_assert_same(false, $apply($latest['version'], BuilderSiteHeader::original())['conflict']);
            test_assert_true(!str_contains($app->builder()->previewHtml(1, 10, 1), 'sc-header'));
            test_assert_same($files, $fixture->publication->selectedDelivery(1, 10)['artifact']['files']);
        } finally {
            $fixture->cleanup();
        }
    },
    'Header preview and save reject different sites, invented page IDs and unavailable or mismatched logos' => static function () use ($custom, $authorizeHeader): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $editor = new BuilderSiteDesignEditor($app);
            $version = $editor->read(1, 1, 10, '1:1:10:20')['version'];
            $save = static fn (BuilderSiteHeader $header) => $editor->save(1, 1, 10, '1:1:10:20', $version, $header, $authorizeHeader);
            foreach ([[1, 2, 10, '1:2:10:20'], [1, 1, 11, '1:1:11:20'], [2, 1, 10, '1:1:10:20']] as $scope) {
                test_assert_throws(static fn () => $editor->read(...$scope), BuilderSettingsAccessChanged::class);
            }
            test_assert_throws(static fn () => $save($custom(['items' => [['id' => '2', 'label' => 'Only me']]])), InvalidArgumentException::class);
            $db = $app->db()->pdo();
            $db->exec("INSERT INTO website_assets (website_id,public_path) VALUES (21,'/uploads/service-10/foreign.png'),(20,'/uploads/service-11/wrong.png')");
            foreach (['/uploads/service-10/foreign.png', '/uploads/service-11/wrong.png', '/uploads/service-10/missing.png'] as $path) {
                $logo = $custom(['mark' => 'logo-only', 'logo' => $path]);
                test_assert_throws(static fn () => $save($logo), InvalidArgumentException::class);
                test_assert_throws(static fn () => $app->builder()->canvasPreview(1, 10, 1, '[]', 'Page', '#126780',
                    ['path' => '/', 'visibility' => 'visible'], $logo), BuilderPageValidationException::class);
            }
            $db->exec("UPDATE services SET parent_hold_service_id=97 WHERE id=10");
            test_assert_throws(static fn () => $save($custom()), BuilderSettingsAccessChanged::class);
        } finally {
            $fixture->cleanup();
        }
    },
    'An unavailable saved logo stays private and can be replaced without losing menu edits' => static function () use ($custom, $authorizeHeader): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $editor = new BuilderSiteDesignEditor($app);
            $db = $app->db()->pdo();
            $path = '/uploads/service-10/birch.png';
            $db->exec("INSERT INTO website_assets (website_id,public_path) VALUES (20,'$path')");
            $initial = $editor->read(1, 1, 10, '1:1:10:20');
            $design = $custom(['mark' => 'logo-only', 'logo' => $path]);
            $saved = $editor->save(1, 1, 10, '1:1:10:20', $initial['version'], $design, $authorizeHeader)['snapshot'];
            test_assert_same($path, $saved['design']['logo']);
            $db->exec("DELETE FROM website_assets WHERE website_id=20 AND public_path='$path'");
            $missing = $editor->read(1, 1, 10, '1:1:10:20');
            test_assert_same(true, $missing['logoUnavailable']);
            test_assert_true(!str_contains(json_encode($missing, JSON_THROW_ON_ERROR), $path));
            test_assert_same('text', $missing['design']['mark']);
            test_assert_same($saved['design']['items'], $missing['design']['items']);
            $fix = BuilderSiteHeader::fromRequest(json_encode($missing['design'], JSON_THROW_ON_ERROR));
            $apply = static fn (string $version) => $editor->save(1, 1, 10, '1:1:10:20', $version, $fix, $authorizeHeader);
            test_assert_same(true, $apply($saved['version'])['conflict']);
            $result = $apply($missing['version']);
            test_assert_same(false, $result['conflict']);
            test_assert_same(false, $result['snapshot']['logoUnavailable']);
            test_assert_true(str_contains($app->builder()->previewHtml(1, 10, 1), 'Book a visit'));
        } finally {
            $fixture->cleanup();
        }
    },
    'A fresh access check and a late audit failure both roll the header and event back' => static function () use ($custom, $authorizeHeader): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $editor = new BuilderSiteDesignEditor($fixture->app);
            $before = $editor->read(1, 1, 10, '1:1:10:20');
            $db = $fixture->app->db()->pdo();
            $events = $db->query('SELECT COUNT(*) FROM service_events')->fetchColumn();
            $save = static fn (callable $check) => $editor->save(1, 1, 10, '1:1:10:20', $before['version'], $custom(), $check);
            test_assert_throws(static fn () => $save(static fn () => throw new BuilderSettingsAccessChanged('Changed')), BuilderSettingsAccessChanged::class);
            $db->exec("CREATE TRIGGER fail_header BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END");
            test_assert_throws(static fn () => $save($authorizeHeader), PDOException::class);
            test_assert_same($before, $editor->read(1, 1, 10, '1:1:10:20'));
            test_assert_same($events, $db->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_true(!$db->inTransaction());
        } finally {
            $fixture->cleanup();
        }
    },
];
