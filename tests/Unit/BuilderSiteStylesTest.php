<?php

declare(strict_types=1);

use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteStyles;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Site styles accept only bounded typed options and normalize old accent colors' => static function (): void {
        $defaults = BuilderSiteStyles::forEditor(['accent' => '#B0a']);
        test_assert_same('#bb00aa', $defaults['color']);
        test_assert_same('', BuilderSiteStyles::css([]));
        foreach ([
            ['font' => 'url(example)'], ['buttons' => []], ['width' => '1px'], ['source' => true],
            ['palette' => 'unknown'], ['color' => '#123'], ['color' => '#000000;'], ['css' => 'body{}'],
        ] as $change) {
            $json = json_encode($change + $defaults, JSON_THROW_ON_ERROR);
            test_assert_throws(static fn () => BuilderSiteStyles::fromRequest($json), InvalidArgumentException::class);
        }
        test_assert_same('', BuilderSiteStyles::css(['site_styles' => ['palette' => 'untrusted']]));
    },
    'Style changes survive Website settings and publish together without touching page revisions' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $db = $app->db()->pdo();
            $fixture->publish();
            $selected = $fixture->publication->selectedDelivery(1, 10);
            $revisions = $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll();
            $editor = new BuilderSiteDesignEditor($app);
            $read = static fn () => $editor->read(1, 1, 10, '1:1:10:20', 'styles');
            $save = static fn (string $version, array $draft) => $editor->save(1, 1, 10, '1:1:10:20', $version,
                BuilderSiteStyles::fromRequest(json_encode($draft, JSON_THROW_ON_ERROR)), static function (): void {});
            $first = $read();
            test_assert_same([], $first['pages']);
            $design = ['font' => 'editorial', 'color' => '#21634e', 'buttons' => 'pill', 'palette' => 'grove',
                'source' => 'site', 'width' => 'narrow'];
            $saved = $save($first['version'], $design);
            test_assert_same(false, $saved['conflict']);
            test_assert_same($read(), $saved['snapshot']);
            test_assert_same($saved, $save($first['version'], $design));
            test_assert_true($save($first['version'], ['font' => 'modern'] + $design)['conflict']);
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM service_events WHERE message='Website styles updated.'")->fetchColumn());
            $app->builder()->updateWebsiteSettings(1, 10, ['website_name' => 'New title', 'footer_text' => 'Open daily'], 1);
            test_assert_same($saved['snapshot']['version'], $read()['version']);
            test_assert_same($revisions, $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll());
            test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
            $fixture->publish();
            $files = $fixture->publication->selectedDelivery(1, 10)['artifact']['files'];
            foreach (['index.html', 'contact/index.html'] as $file) {
                foreach (['--accent: #21634e', 'data-builder-typography="editorial"', 'background-color: #e4efdf',
                    'border-radius: 999px', 'max-width: 920px', 'Open daily'] as $value) {
                    test_assert_true(str_contains($files[$file], $value), $value);
                }
            }
            test_assert_same(false, $save($read()['version'], $first['design'])['conflict']);
            test_assert_true(!str_contains($app->builder()->previewHtml(1, 10, 1), 'background-color: #e4efdf'));
            test_assert_same($files, $fixture->publication->selectedDelivery(1, 10)['artifact']['files']);
        } finally {
            $fixture->cleanup();
        }
    },
];
