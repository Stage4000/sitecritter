<?php

declare(strict_types=1);

use App\Application;
use App\Services\BuilderService;

require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';

return [
    'uploaded and legacy media descriptions survive preview publish and ordinary builder regeneration' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $outputs = builder_media_outputs($fixture);
            $builder = $fixture->application()->builder();
            $builder->restorePublishedSiteForService(10);
            foreach ([$outputs['preview'], $outputs['published'], $fixture->publishedHtml('media-descriptions/index.html')] as $html) {
                test_assert_same(2, substr_count($html, 'alt="' . htmlspecialchars($outputs['description'], ENT_QUOTES, 'UTF-8') . '"'));
                test_assert_same(1, substr_count($html, 'alt="Existing authored description."'));
                test_assert_same(2, substr_count($html, 'alt=""'), 'Decorative and unknown external images must keep empty alternatives.');
                test_assert_true(!str_contains($html, 'FOREIGN-ALT'));
                test_assert_true(!str_contains($html, 'alt="unrelated-filename.png"'), 'Never invent alt text from filenames.');
                test_assert_true(!str_contains($html, 'alt="Authored hero"'), 'Never invent alt text from headings.');
            }
        });
    },
    'media lookup respects website ownership exact origin and explicit decorative metadata' => static function (): void {
        $builder = new BuilderService(new Application(['url' => 'https://platform.example.test']));
        $method = new ReflectionMethod(BuilderService::class, 'imageAlternative');
        $website = ['id' => 20, 'assets' => [
            ['website_id' => 999, 'public_path' => '/uploads/service-10/test.png', 'alt_text' => 'Private tenant text'],
            ['website_id' => 20, 'public_path' => '/uploads/service-10/test.png', 'alt_text' => ''],
            ['website_id' => 20, 'public_path' => '/uploads/service-10/test.png', 'alt_text' => 'Older description'],
        ]];
        test_assert_same('', $method->invoke($builder, '/uploads/service-10/test.png', $website));
        test_assert_same('', $method->invoke($builder, 'https://other.example.test/uploads/service-10/test.png', $website));
        test_assert_same('', $method->invoke($builder, '/uploads/service-10/test.png', ['id' => 999, 'assets' => []]));
        $website['assets'] = [['website_id' => 20, 'public_path' => '/uploads/service-10/test.png', 'alt_text' => 'Authored description']];
        test_assert_same('Authored description', $method->invoke($builder, 'https://platform.example.test/uploads/service-10/test.png', $website));
    },
    'uploaded zero description remains authored text instead of being treated as decorative' => static function (): void {
        with_builder_media_fixture(static function ($fixture): void {
            $path = upload_builder_media_fixture($fixture, '0');
            $builder = $fixture->application()->builder();
            $pageId = $builder->createPage(1, 10, ['title' => 'Zero description', 'slug' => '/zero', 'hero_heading' => 'Heading', 'hero_body' => 'Body.', 'hero_image_url' => $path], null);
            test_assert_true(str_contains($builder->previewHtml(1, 10, $pageId), 'alt="0"'));
        });
    },
];
