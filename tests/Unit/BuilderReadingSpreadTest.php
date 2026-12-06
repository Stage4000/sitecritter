<?php

declare(strict_types=1);

use App\Services\BuilderAuthoredCatalog;
use App\Services\BuilderBlockStack;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

$readingSpreadSource = static function (): array {
    $source = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/config/builder-section-contributions/material-reading.json'), true, 32, JSON_THROW_ON_ERROR);
    return $source['designs'][0];
};

return [
    'Reading spreads preserve escaped Unicode paragraphs and single line breaks in source order' => static function () use ($readingSpreadSource): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $block = $readingSpreadSource()['content'];
            $paragraphs = [
                'Café notes keep <script>literal markup</script>, "quoted choices" and an ampersand & in the record.',
                "The first line stays with its paragraph.\nThe second line explains the same record.",
                'The final résumé preserves the agreed direction without losing an earlier paragraph.',
            ];
            $block['body'] = implode("\n\n", $paragraphs);
            $parsed = BuilderBlockStack::parse(json_encode([$block], JSON_THROW_ON_ERROR), [], 'https://platform.example.test')[0];
            test_assert_same(count($block), count($parsed));
            foreach ($block as $field => $value) test_assert_same($value, $parsed[$field]);
            $html = $fixture->app->builder()->sectionPreviewHtml(1, 10, $parsed);
            test_assert_same(3, preg_match_all('/<p>(.*?)<\/p>/s', $html, $matches));
            test_assert_same(array_map(static fn (string $part): string => nl2br(htmlspecialchars($part, ENT_QUOTES, 'UTF-8')), $paragraphs), $matches[1]);
            test_assert_same(false, str_contains($html, '<script>'));
            test_assert_same(1, substr_count($html, '<div class="builder-reading-before">'));
            test_assert_same(1, substr_count($html, '<div class="builder-reading-after">'));
            test_assert_same(1, substr_count($html, 'class="hero-image"'));
        } finally {
            $fixture->close();
        }
    },
    'Single-paragraph and no-image reading edits keep complete ordinary text without empty columns' => static function () use ($readingSpreadSource): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $block = $readingSpreadSource()['content'];
            $block['body'] = 'One complete short brief remains readable without an illustration or a second paragraph.';
            $block['image_url'] = '';
            $block['image_alt'] = '';
            $parsed = BuilderBlockStack::parse(json_encode([$block], JSON_THROW_ON_ERROR), [], 'https://platform.example.test')[0];
            $html = $fixture->app->builder()->sectionPreviewHtml(1, 10, $parsed);
            test_assert_same(true, str_contains($html, '<div class="content-copy">' . $block['body'] . '</div>'));
            test_assert_same(false, str_contains($html, '<div class="builder-reading-before">'));
            test_assert_same(false, str_contains($html, '<div class="builder-reading-after">'));
            test_assert_same(false, str_contains($html, '<div class="hero-image">'));
        } finally {
            $fixture->close();
        }
    },
    'Selecting body typography preserves both reading columns and the exact styled wrapper' => static function () use ($readingSpreadSource): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $block = $readingSpreadSource()['content'];
            $block['body'] = "Keep the selected reading rhythm.\n\nPreserve café notes and literal <em>markup</em>.";
            $block['text_styles'] = ['body' => 'heading'];
            $parsed = BuilderBlockStack::parse(json_encode([$block], JSON_THROW_ON_ERROR), [], 'https://platform.example.test')[0];
            $html = $fixture->app->builder()->sectionPreviewHtml(1, 10, $parsed);
            $expected = '<div class="content-copy"' . \App\Services\BuilderTextTypography::attribute($parsed, 'body') . '>';
            test_assert_same(true, str_contains($expected, 'data-text-style="heading"'));
            test_assert_same(true, str_contains($html, $expected . '<div class="builder-reading-before"><p>Keep the selected reading rhythm.</p>'));
            test_assert_same(true, str_contains($html, '<div class="builder-reading-after"><p>Preserve café notes and literal &lt;em&gt;markup&lt;/em&gt;.</p>'));
            test_assert_same(1, substr_count($html, '<div class="builder-reading-before">'));
            test_assert_same(1, substr_count($html, '<div class="builder-reading-after">'));
            test_assert_same(true, strpos($html, 'class="hero-image"') < strpos($html, $expected));
            $builder = $fixture->app->builder();
            $page = $builder->createPage(1, 10, ['title' => 'Styled reading', 'slug' => '/styled-reading',
                'content_mode' => 'blocks', 'block_stack_json' => json_encode([$block], JSON_THROW_ON_ERROR)], 1);
            test_assert_same(true, str_contains($builder->previewHtml(1, 10, $page), $expected . '<div class="builder-reading-before">'));
            $release = $builder->buildWebsiteRelease(1, 10, 'https://site.customer-1.invalid', '');
            \App\Services\BuilderReleaseAssets::verify($release);
            $published = $release['files']['styled-reading/index.html'];
            test_assert_same(true, str_contains($published, $expected . '<div class="builder-reading-before">'));
            test_assert_same(true, str_contains($published, '<div class="builder-reading-after"><p>Preserve café notes and literal &lt;em&gt;markup&lt;/em&gt;.</p>'));

            $block['body'] = 'A shorter edit keeps its style without creating empty columns.';
            $parsed = BuilderBlockStack::parse(json_encode([$block], JSON_THROW_ON_ERROR), [], 'https://platform.example.test')[0];
            $html = $fixture->app->builder()->sectionPreviewHtml(1, 10, $parsed);
            test_assert_same(true, str_contains($html, $expected . $block['body'] . '</div>'));
            test_assert_same(false, str_contains($html, '<div class="builder-reading-before">'));
            test_assert_same(false, str_contains($html, '<div class="builder-reading-after">'));
        } finally {
            $fixture->close();
        }
    },
    'Reading spread metadata rejects invalid flags missing media order and cross-type use' => static function () use ($readingSpreadSource): void {
        $source = $readingSpreadSource();
        $validate = new ReflectionMethod(BuilderAuthoredCatalog::class, 'definition');
        $wrongFlag = $source;
        $wrongFlag['body_reading_spread'] = 'true';
        $wrongOrder = $source;
        $wrongOrder['media_before_body'] = false;
        $wrongType = $source;
        $wrongType['content']['type'] = 'features';
        foreach ([[$wrongFlag, 'Reading spreads require'], [$wrongOrder, 'Reading spreads require'], [$wrongType, 'Media reading order']] as [$candidate, $reason]) {
            try {
                $validate->invoke(null, $candidate, false);
                throw new RuntimeException('Invalid reading metadata was accepted.');
            } catch (LogicException $expected) {
                test_assert_same(true, str_contains($expected->getMessage(), $reason));
            }
        }
    },
];
