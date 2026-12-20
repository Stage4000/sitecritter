<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderLibraryMedia;
use App\Services\BuilderPageSubmission;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderReleaseAssets;
use App\Services\BuilderShareCard;
use Tests\Support\BlogReleaseMediaFixture;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderReleaseAssetsFixture.php';

return [
    'Builder sharing is opt-in and follows public page photos, never hidden blocks or a replacement' => static function (): void {
        $photo = '/assets/builder-demos/studio-hero.webp';
        $upload = '/uploads/service-10/room.png';
        $schema = ['version' => BuilderBlockStack::VERSION, 'sections' => [
            ['type' => 'gallery', 'items' => [$upload]],
            ['type' => 'cards', 'items' => [['image_url' => $photo]]],
        ]];
        test_assert_same($schema, BuilderShareCard::apply($schema, [], 10));
        foreach ([$upload, $photo, 'text'] as $choice) {
            $saved = BuilderShareCard::apply($schema, ['share_card' => $choice], 10);
            test_assert_same($choice, BuilderShareCard::setting($saved));
            test_assert_same($saved, BuilderShareCard::apply($schema, [], 10, json_encode($saved)));
            test_assert_same($schema, BuilderShareCard::apply($saved, ['share_card' => ''], 10));
            $private = $schema + ['page_access' => ['offer' => 4]];
            test_assert_same($private, BuilderShareCard::apply($private, ['share_card' => $choice], 10, $saved));
            test_assert_same('', BuilderShareCard::setting($saved + ['page_access' => null]));
        }
        $schema['sections'][1]['draft_only'] = true;
        $picked = ['share_card' => $photo];
        test_assert_same('text', BuilderShareCard::apply($schema, $picked, 10)['share_card']);
        $schema['sections'][] = ['type' => 'testimonials', 'quotes' => [['image_url' => $photo]]];
        test_assert_same($photo, BuilderShareCard::apply($schema, $picked, 10)['share_card']);
        foreach (['/uploads/service-11/room.png', '/uploads/service-10/../room.png', $upload . '?v=2',
            '/assets/builder-demos/no-such-file.webp', 'https://other.example/room.png', '//other.example', 'data:image/png,abc',
            '/services/10/builder/project-media/1', ['text'], false] as $invalid) {
            test_assert_throws(fn () => BuilderShareCard::apply($schema, ['share_card' => $invalid], 10), BuilderPageValidationException::class);
        }
        $request = new BuilderPageSubmission();
        test_assert_true(isset($request->read(['share_card' => ['bad']])['errors']['share_card']));
        test_assert_same($photo, $request->read($picked)['values']['share_card']);
    },
    'Builder link cards use checked canonical pages, escaped search copy and release-owned bytes' => static function (): void {
        $f = new BuilderSocialLinksFixture();
        try {
            $app = $f->application();
            $builder = $app->builder();
            $origin = 'https://site.customer-1.invalid';
            $photo = '/assets/builder-demos/studio-hero.webp';
            $blocks = [['type' => 'hero', 'heading' => 'Inside the studio', 'body' => 'Make something new.',
                'image_url' => $photo, 'image_alt' => 'Window & "view"']];
            $home = ['title' => 'Gallery', 'seo_title' => 'The "Bright" & Light Studios', 'seo_description' => 'Café & <script>art</script>.',
                'slug' => '/', 'is_homepage' => '1', 'content_mode' => 'blocks', 'exclude_from_search' => '1',
                'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR)];
            $context = fn () => $builder->websiteForCustomerService(1, 10);
            $build = fn () => $builder->buildWebsiteRelease(1, 10, $origin, '');
            $assets = new BuilderReleaseAssets($app);
            $builder->saveDraft(1, 10, $f->homePageId, $home, null);
            $disabled = $assets->snapshot($build(), $context());
            test_assert_true(!str_contains($disabled['files']['index.html'], 'property="og:'));
            test_assert_true(!str_contains($disabled['files']['index.html'], 'twitter:card'));
            $builder->saveDraft(1, 10, $f->homePageId, $home + ['share_card' => $photo], null);
            $builder->saveDraft(1, 10, $f->contactPageId, [
                'title' => 'Schedule a visit', 'slug' => '/visit', 'share_card' => 'text',
                'hero_heading' => 'Meet us', 'hero_body' => 'Make an appointment with us.',
            ], null);
            $raw = $build();
            $visible = $context();
            $release = $assets->snapshot($raw, $visible);
            BuilderReleaseAssets::verify($release);
            test_assert_same($release, $assets->snapshot($build(), $context()));
            $html = $release['files']['index.html'];
            $media = 'media/' . hash('sha256', BuilderLibraryMedia::read($photo)) . '.webp';
            test_assert_same(BuilderLibraryMedia::read($photo), $release['files'][$media]);
            test_assert_same(1, substr_count($html, 'property="og:image" content="' . $origin . '/' . $media . '"'));
            test_assert_true(str_contains($html, 'property="og:image:alt" content="Window &amp; &quot;view&quot;"'));
            test_assert_true(str_contains($html, 'property="og:title" content="The &quot;Bright&quot; &amp; Light Studios"'));
            test_assert_true(str_contains($html, 'property="og:description" content="Café &amp; &lt;script&gt;art&lt;/script&gt;."'));
            test_assert_true(str_contains($html, 'noindex') && !str_contains($html, $photo));
            test_assert_true(str_contains($html, 'name="twitter:card" content="summary_large_image"'));
            $visit = $release['files']['visit/index.html'];
            test_assert_true(str_contains($visit, 'property="og:url" content="' . $origin . '/visit/"'));
            test_assert_true(str_contains($visit, 'property="og:title" content="Schedule a visit"'));
            test_assert_true(str_contains($visit, 'name="twitter:card" content="summary"'));
            test_assert_true(!str_contains($visit, 'og:image') && !str_contains($visit, 'og:description'));
            foreach (['website_id' => 21, 'current_revision_id' => 999, 'id' => '1tail'] as $field => $value) {
                $changed = $visible;
                $changed['website']['pages'][0][$field] = $value;
                test_assert_throws(fn () => $assets->snapshot($raw, $changed), RuntimeException::class, 'link preview');
            }
            $changed = $visible;
            $changed['service']['id'] = 11;
            test_assert_throws(fn () => $assets->snapshot($raw, $changed), RuntimeException::class, 'link preview');
            $tampered = $release;
            $tampered['files']['index.html'] = str_replace('property="og:image"', 'property="og:other"', $html);
            test_assert_throws(fn () => BuilderReleaseAssets::verify($tampered), RuntimeException::class);
        } finally {
            $f->cleanup();
        }
    },
    'Builder restore carries only the current preference and drops a removed photo permanently' => static function (): void {
        $f = new BuilderSocialLinksFixture();
        try {
            $builder = $f->application()->builder();
            $page = $f->homePageId;
            $save = static fn (array $values) => $builder->saveDraft(1, 10, $page, $values + [
                'slug' => '/', 'title' => 'Home', 'is_homepage' => '1', 'content_mode' => 'blocks',
                'block_stack_json' => '[{"type":"hero","heading":"No picture"}]',
            ], null);
            $choice = static function () use ($builder, $page): string {
                $context = $builder->websiteForCustomerService(1, 10);
                $pages = array_column($context['website']['pages'], null, 'id');
                return BuilderShareCard::setting($pages[$page]['current_content_json']);
            };
            $photo = '/assets/builder-demos/stay-hero.webp';
            $picture = ['block_stack_json' => json_encode([
                ['type' => 'hero', 'heading' => 'Lake house', 'image_url' => $photo, 'image_alt' => 'Lake'],
            ], JSON_THROW_ON_ERROR)];
            $first = $save(['share_card' => '']);
            $save($picture + ['share_card' => $photo]);
            $current = $save($picture);
            test_assert_same($photo, $choice());
            $builder->restoreDraftDesign(1, 10, $page, (int) $first['revision'], (int) $current['revision'], 1);
            test_assert_same('text', $choice());
            $save($picture);
            test_assert_same('text', $choice());
            $save(['share_card' => '']);
            test_assert_same('', $choice());
            test_assert_throws(fn () => $save(['share_card' => '/uploads/service-11/other.png']), BuilderPageValidationException::class);
            test_assert_same('', $choice());
            $save($picture + ['share_card' => $photo]);
            $removed = $save(['share_card' => $photo]);
            test_assert_same('text', $removed['metadata']['share_card']);
            test_assert_same('text', $choice());
        } finally {
            $f->cleanup();
        }
    },
    'Builder sharing points to the chosen uploaded image in main, never header artwork or a live upload URL' => static function (): void {
        $f = new BlogReleaseMediaFixture(true);
        try {
            $source = '/uploads/service-10/photo.png';
            $origin = 'https://site.customer-1.invalid';
            $release = builder_release_asset_snapshot($f);
            $manifest = json_decode($release['manifestJson'], true, 32, JSON_THROW_ON_ERROR);
            $manifest['site']['origin'] = $origin;
            $manifest['pages'][0]['canonical'] = $origin . '/';
            $release['manifestJson'] = json_encode($manifest, JSON_THROW_ON_ERROR);
            $page = ['id' => 1, 'website_id' => 20, 'current_revision_id' => 1,
                'current_content_json' => json_encode(['share_card' => $source])];
            $context = ['service' => ['id' => 10], 'website' => ['id' => 20, 'service_id' => 10, 'pages' => [$page],
                'assets' => [['website_id' => 20, 'public_path' => $source]]]];
            $owner = '<img src="' . $source . '" alt="Cabin">';
            $other = '<img src="/assets/builder-demos/studio-hero.webp" alt="Studio">';
            $head = '<!doctype html><html><head><title>Weekend</title></head><body>';
            $assets = new BuilderReleaseAssets($f->app);
            foreach ([true, false] as $onPage) {
                $release['files'] = ['index.html' => $head . '<header>' . ($onPage ? $other : $owner)
                    . '</header><main>' . ($onPage ? $owner : $other) . '</main></body></html>'];
                $result = $assets->snapshot($release, $context);
                BuilderReleaseAssets::verify($result);
                $html = $result['files']['index.html'];
                test_assert_true(!str_contains($html, $source));
                test_assert_same($onPage, str_contains($html, 'property="og:image"'));
                $url = $origin . '/media/' . hash('sha256', BlogReleaseMediaFixture::bytes()) . '.png';
                test_assert_same($onPage, str_contains($html, 'property="og:image" content="' . $url . '"'));
                test_assert_same($onPage, str_contains($html, 'property="og:image:alt" content="Cabin"'));
            }
        } finally {
            $f->close();
        }
    },
];
