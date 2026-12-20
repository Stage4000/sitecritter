<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderMenuSections;
use App\Services\BuilderPageDesigns;
use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteHeader;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$rate = ['type' => 'content', 'anchor' => 'section-rates', 'heading' => 'Room rates', 'body' => 'Breakfast is included.'];
$form = ['type' => 'form', 'enabled' => true, 'heading' => 'Plan your visit'];
$savePage = static function (BuilderPublicationFixture $fixture, array $blocks, string $slug = '/visit', bool $hide = false): void {
    $fixture->app->builder()->saveDraft(1, 10, 2, [
        'title' => 'Visit', 'slug' => $slug, 'content_mode' => 'blocks',
        'accent_color' => '#26364a', 'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
    ] + ($hide ? ['hide_from_navigation' => '1'] : []), 1);
};
$header = static function (array $state, array $links, string $action = '', array $extra = []): BuilderSiteHeader {
    $design = $extra + ['layout' => 'studio', 'action' => $action] + $state['design'];
    $design['items'] = array_map(static fn (string $id, string $label): array => compact('id', 'label'),
        array_map('strval', array_keys($links)), array_values($links));
    return BuilderSiteHeader::fromRequest(json_encode($design, JSON_THROW_ON_ERROR));
};

return [
    'New one-page starters and mixed designs have unique stable addresses with short menu names' => static function (): void {
        $seen = [];
        foreach (array_keys(BuilderPageDesigns::directory()) as $key) {
            $page = BuilderPageDesigns::page($key);
            $blocks = $page['content']['sections'];
            $anchors = BuilderBlockStack::sectionAnchors($blocks);
            test_assert_same(count($blocks) - 2, count($anchors));
            foreach ($anchors as $anchor) {
                test_assert_true(!isset($seen[$anchor]));
                $seen[$anchor] = true;
                $label = BuilderPageDesigns::menuLabel($anchor);
                test_assert_true($label !== null && $label !== '' && mb_strlen($label) <= 24);
            }
        }
        $mix = BuilderPageDesigns::page('rooms', 'rooms.hero,flowers.content,rooms.content,stay.process,rooms.form');
        test_assert_same(['section-flowers-content', 'section-rooms-content', 'section-stay-process'],
            array_values(BuilderBlockStack::sectionAnchors($mix['content']['sections'])));
    },
    'Only unambiguous, renderable sections from the listed revision can enter the menu' => static function () use ($rate, $form): void {
        $row = ['id' => 7, 'title' => 'Guest rooms', 'slug' => '/stay'];
        $public = ['version' => BuilderBlockStack::VERSION, 'theme' => [], 'sections' => [$rate, $form]];
        $links = static fn (array $schema, ?array $selected = null): array => BuilderMenuSections::links(
            [['current_content_json' => json_encode($schema, JSON_THROW_ON_ERROR)] + $row], $selected,
            static fn (array $block): bool => !empty($block['body']));
        test_assert_same(['7#section-rates', '7#contact'], array_column($links($public), 'id'));
        test_assert_same(['/stay/#contact'], array_column($links($public, ['7#contact']), 'path'));
        foreach ([['hide_from_navigation' => true], ['page_access' => []], ['version' => -1],
            ['sections' => [$rate, 'damaged block']], ['theme' => false],
            ['sections' => [$rate, $rate, $form, $form]],
            ['sections' => [['draft_only' => true] + $rate, ['enabled' => false] + $form]],
            ['sections' => [['body' => ''] + $rate, ['anchor' => 'section-a?bad'] + $rate]]] as $invalid) {
            test_assert_same([], $links($invalid + $public));
        }
        $row['current_content_json'] = $public;
        $row['published_content'] = ['hide_from_navigation' => true] + $public;
        test_assert_same([], BuilderMenuSections::links([$row], null, static fn (): bool => true));
        unset($row['published_content']);
        test_assert_same([], BuilderMenuSections::links([$row], ['7', '6#section-rates'], static fn (): bool => throw new LogicException()));
    },
    'Menu choices are bounded typed references and must still exist under the save lock' => static function () use ($rate, $savePage, $header): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $savePage($fixture, [$rate]);
            $editor = new BuilderSiteDesignEditor($fixture->app);
            $state = $editor->read(1, 1, 10, '1:1:10:20');
            $links = [1 => '', 2 => ''];
            foreach (['02#contact', '2#', '2#section-', '2#section-Rate', '2#section-a--b', '2#section-a#b',
                '2#section-' . str_repeat('a', 49), '2#section-%3c', '/stay/#contact', '2#contact?x', "2#contact\n"] as $bad) {
                test_assert_throws(static fn () => $header($state, $links + [$bad => '']), InvalidArgumentException::class);
            }
            $choices = [];
            for ($i = 1; $i <= BuilderSiteHeader::MAX_SECTIONS; $i++) $choices["2#section-r-$i"] = '';
            test_assert_same(count($choices) + 2, count($header($state, $links + $choices)->items));
            test_assert_throws(static fn () => $header($state, $links + $choices + ['2#contact' => '']), InvalidArgumentException::class);
            test_assert_throws(static fn () => $header($state, $links + ['2#section-rates' => ''], '',
                ['notice' => 'Specials', 'noticePage' => '2#section-rates']), InvalidArgumentException::class);
            foreach ([$links + ['1#section-rates' => ''], $links + ['2#contact' => ''], $links + ['3#section-rates' => ''],
                [1 => '', '2#section-rates' => '']] as $wrong) {
                test_assert_throws(static fn () => $editor->save(1, 1, 10, '1:1:10:20', $state['version'],
                    $header($state, $wrong), static function (): void {}), InvalidArgumentException::class);
            }
            test_assert_same($state, $editor->read(1, 1, 10, '1:1:10:20'));
        } finally {
            $fixture->cleanup();
        }
    },
    'Section links survive a page move, follow the reviewed revision and never publish a hidden target' => static function () use ($rate, $form, $savePage, $header): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $savePage($fixture, [$rate, $form]);
            $app = $fixture->app;
            $db = $app->db()->pdo();
            $editor = new BuilderSiteDesignEditor($app);
            $read = static fn (): array => $editor->read(1, 1, 10, '1:1:10:20');
            $save = static fn (string $version, BuilderSiteHeader $edit): array =>
                $editor->save(1, 1, 10, '1:1:10:20', $version, $edit, static function (): void {});
            $before = $read();
            test_assert_same(['1', '2'], array_column($before['design']['items'], 'id'));
            test_assert_same(['Room rates', 'Contact'], array_column($before['sections'], 'title'));
            $revisions = $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll();
            $links = [1 => 'Home', '2#section-rates' => 'Rates & <offers>', 2 => '', '2#contact' => 'Ask about dates'];
            $edit = $header($before, $links, '2#contact');
            $saved = $save($before['version'], $edit);
            test_assert_same(false, $saved['conflict']);
            test_assert_same($saved, $save($before['version'], $edit));
            test_assert_same($revisions, $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll());
            test_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM service_events WHERE message='Website header and menu updated.'")->fetchColumn());
            $preview = $app->builder()->previewHtml(1, 10, 1);
            test_assert_true(str_contains($preview, 'href="/visit/#section-rates">Rates &amp; &lt;offers&gt;</a>'));
            test_assert_true(str_contains($preview, 'class="sc-action" href="/visit/#contact"'));
            $savePage($fixture, [$form, ['heading' => 'Winter rates'] + $rate], '/rooms');
            $moved = $read();
            test_assert_same(['2#contact', '2#section-rates'], array_column($moved['sections'], 'id'));
            test_assert_same($saved['snapshot']['design'], $moved['design']);
            test_assert_true($save($saved['snapshot']['version'], $header($before, $links))['conflict']);
            $fixture->publish();
            $files = $fixture->publication->selectedDelivery(1, 10)['artifact']['files'];
            foreach (['index.html' => '/rooms/', 'rooms/index.html' => ''] as $file => $prefix) {
                test_assert_true(str_contains($files[$file], 'href="' . $prefix . '#section-rates">Rates &amp; &lt;offers&gt;</a>'));
                test_assert_true(str_contains($files[$file], 'class="sc-action" href="' . $prefix . '#contact"'));
                test_assert_same(1, substr_count($files[$file], 'aria-current="page"'));
                test_assert_true(!str_contains($files[$file], '2#section-rates'));
            }
            test_assert_same(1, substr_count($files['rooms/index.html'], 'id="section-rates"'));
            $savePage($fixture, [['draft_only' => true] + $rate, ['enabled' => false] + $form,
                ['type' => 'content', 'body' => 'Closed for winter']], '/rooms');
            $removed = $read();
            test_assert_same([], $removed['sections']);
            test_assert_same('', $removed['design']['action']);
            test_assert_same(['1', '2'], array_column($removed['design']['items'], 'id'));
            test_assert_true(!str_contains(json_encode($removed, JSON_THROW_ON_ERROR), 'Ask about dates'));
            test_assert_true(!str_contains($app->builder()->previewHtml(1, 10, 1), '#section-rates'));
            test_assert_true($save($moved['version'], $header($moved, $links))['conflict']);
            $savePage($fixture, [$rate, $form], '/rooms', true);
            test_assert_same([], $read()['sections']);
            test_assert_true(!str_contains($app->builder()->previewHtml(1, 10, 1), 'Ask about dates'));
            test_assert_same($files, $fixture->publication->selectedDelivery(1, 10)['artifact']['files']);
        } finally {
            $fixture->cleanup();
        }
    },
];
