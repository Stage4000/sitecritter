<?php

declare(strict_types=1);

use App\Services\BuilderHeaderRenderer;
use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteHeader;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$grouped = static function (array $items, string $action = ''): BuilderSiteHeader {
    $fields = ['layout' => 'island', 'items' => $items, 'action' => $action] + BuilderSiteHeader::original()->values();
    return BuilderSiteHeader::fromRequest(json_encode($fields, JSON_THROW_ON_ERROR));
};
$visit = ['id' => '1', 'label' => 'Visit'];
$tours = ['id' => '2', 'label' => 'Book & visit', 'parent' => '1'];
$hours = ['id' => '3', 'label' => '', 'parent' => '1'];
$shop = ['id' => '4', 'label' => 'Shop'];

return [
    'Submenus accept exactly one level and contiguous children of a real main link' => static function () use ($grouped, $visit, $tours, $hours, $shop): void {
        $valid = [$visit, $tours, $hours, $shop];
        $header = $grouped($valid, '4');
        test_assert_same($valid, $header->items);
        test_assert_same($valid, BuilderSiteHeader::stored($header->values())?->items);
        foreach ([
            [$tours], [$tours, $visit], [$visit, $tours, $shop, $hours], [$visit, $tours, $tours],
            [$visit, $tours, ['parent' => '2'] + $hours], [['parent' => '2'] + $visit, $tours],
            [$visit, $tours + ['href' => '/other']], [$visit, ['target' => '1', 'label' => '', 'id' => '2']],
        ] as $invalid) {
            test_assert_throws(static fn () => $grouped($invalid), InvalidArgumentException::class);
        }
        foreach (['', '2', '01', '9', 1, false, null, ['1']] as $other) {
            test_assert_throws(static fn () => $grouped([$visit, ['parent' => $other] + $tours]), InvalidArgumentException::class);
        }
        foreach (['1', '2', '3'] as $button) {
            test_assert_throws(static fn () => $grouped($valid, $button), InvalidArgumentException::class);
        }
    },
    'Submenu labels, addresses, current page and order use only eligible destinations in this release' => static function () use ($grouped, $visit, $tours, $hours, $shop): void {
        $header = $grouped([['label' => 'Art & "design"'] + $visit, $hours, $tours, $shop], '4');
        $parent = ['id' => 1, 'title' => 'Studio', 'slug' => '/studio'];
        $child = ['id' => 2, 'title' => 'Private tours', 'slug' => '/new-address'];
        $others = [['id' => 3, 'title' => '<Hours>', 'slug' => '/hours'], ['id' => 4, 'title' => 'Store', 'slug' => '/store']];
        $render = static fn (array $rows): string => BuilderHeaderRenderer::html($header, 'Brand', array_merge($others, $rows), '/hours/', 'es', '');
        $html = $render([$child, $parent]);
        test_assert_true(str_contains($html, 'aria-label="Menú · Art &amp; &quot;design&quot;" aria-controls="sc-submenu-1"'));
        test_assert_true(str_contains($html, 'id="sc-submenu-1" role="group" aria-label="Art &amp; &quot;design&quot;"'));
        test_assert_same(1, substr_count($html, 'href="/hours" aria-current="page">&lt;Hours&gt;'));
        test_assert_same(1, substr_count($html, 'href="/new-address">Book &amp; visit'));
        test_assert_true(strpos($html, '/hours') < strpos($html, '/new-address'));
        test_assert_true(strpos($html, '/new-address') < strpos($html, 'class="sc-action"'));
        test_assert_true(!str_contains($render([$child]), 'sc-branch'));
        test_assert_true(str_contains(BuilderHeaderRenderer::styles($header, '#ffffff'), '.sc-branch'));
        test_assert_true(!str_contains(BuilderHeaderRenderer::styles($grouped([$visit, $shop]), '#ffffff'), '.sc-branch'));
        foreach ([
            ['published_content' => ['hide_from_navigation' => true], 'current_content_json' => '{}'],
            ['published_content' => ['page_access' => []]], ['current_content_json' => '{'],
            ['slug' => '//invalid.test'], ['current_content_json' => '{"page_access":{}}'],
        ] as $restricted) {
            $promoted = $render([$restricted + $parent, $child]);
            test_assert_same($render([$child]), $promoted);
            foreach (['/studio', 'design', 'sc-parent', 'sc-submenu', 'sc-branch'] as $marker) {
                test_assert_true(!str_contains($promoted, $marker));
            }
            test_assert_true(str_contains($promoted, 'href="/new-address"'));
            $remaining = $render([$parent, $restricted + $child]);
            test_assert_true(!str_contains($remaining, 'Book &amp; visit'));
            test_assert_true(!str_contains($remaining, 'new-address'));
            test_assert_true(str_contains($remaining, 'sc-branch'));
        }
    },
    'Shared submenu changes survive renames and never rewrite a page or a previous checked release' => static function () use ($grouped): void {
        $parent = ['id' => '2', 'label' => 'Visit'];
        $home = ['id' => '1', 'label' => 'The studio'];
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $editor = new BuilderSiteDesignEditor($app);
            $read = static fn (): array => $editor->read(1, 1, 10, '1:1:10:20');
            $save = static fn (string $version, BuilderSiteHeader $menu): array =>
                $editor->save(1, 1, 10, '1:1:10:20', $version, $menu, static function (): void {});
            $files = static fn (): array => $fixture->publication->selectedDelivery(1, 10)['artifact']['files'];
            $revisions = static fn (): array => $app->db()->pdo()->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll();
            $fixture->publish();
            $old = $files();
            $before = $read();
            $unchanged = $revisions();
            $foreign = $grouped([['id' => '999'] + $parent, ['parent' => '999'] + $home]);
            test_assert_throws(static fn () => $save($before['version'], $foreign), InvalidArgumentException::class);
            test_assert_same($before, $read());
            $menu = $grouped([$parent, $home + ['parent' => '2']]);
            $saved = $save($before['version'], $menu);
            test_assert_same(false, $saved['conflict']);
            test_assert_same($saved, $save($before['version'], $menu));
            test_assert_same($menu->items, $read()['design']['items']);
            test_assert_same($unchanged, $revisions());
            test_assert_same($old, $files());
            $fixture->rename('/schedule');
            test_assert_same(true, $save($saved['snapshot']['version'], $grouped([$parent, $home]))['conflict']);
            $fixture->publish();
            $selected = $files();
            foreach (['index.html', 'schedule/index.html'] as $file) {
                test_assert_true(str_contains($selected[$file], 'class="sc-submenu"'));
                test_assert_true(str_contains($selected[$file], 'href="/schedule/"'));
            }
            $app->builder()->saveDraft(1, 10, 2, ['title' => 'Contact', 'slug' => '/schedule',
                'hero_heading' => 'Welcome', 'hero_body' => 'Visit the studio', 'hide_from_navigation' => '1'], 1);
            test_assert_same([$home], $read()['design']['items']);
            test_assert_same($selected, $files());
            $fixture->publish();
            $promoted = $files()['index.html'];
            test_assert_true(!str_contains($promoted, 'class="sc-submenu"'));
            test_assert_true(str_contains($promoted, 'aria-current="page">The studio'));
        } finally {
            $fixture->cleanup();
        }
    },
];
