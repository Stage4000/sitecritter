<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderReleasePhotoReview;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Gallery fitting and enlargement are independent, strictly opt-in and recoverable' => static function (): void {
        $legacy = BuilderBlockStack::options([], 'gallery');
        $options = ['expand_photos' => true, 'fit_photos' => true];
        test_assert_same(BuilderBlockStack::options([], 'content'), BuilderBlockStack::options($options, 'content'));
        foreach ([false, 1, 'true', 'on', [], null] as $value) {
            test_assert_same($legacy, BuilderBlockStack::options(array_fill_keys(array_keys($options), $value), 'gallery'));
        }
        $photo = '/assets/builder-demos/studio-detail.webp';
        $row = ['type' => 'gallery', 'heading' => 'Spaces', 'items' => [$photo]];
        foreach ([[], ['fit_photos' => true], ['expand_photos' => true], $options] as $enabled) {
            $json = json_encode([$row + ['style' => $enabled]], JSON_THROW_ON_ERROR);
            $stack = BuilderBlockStack::parse($json, [], 'https://platform.example.test');
            test_assert_same($legacy + $enabled, $stack[0]['style']);
            test_assert_same($stack[0]['style'], BuilderBlockStack::recover($json)[0]['style']);
        }
        $row['items'] = ['/uploads/service-999/private.png'];
        $row['style'] = $options;
        test_assert_throws(static fn () => BuilderBlockStack::parse(
            json_encode([$row], JSON_THROW_ON_ERROR), [], 'https://platform.example.test'
        ), BuilderPageValidationException::class);
    },

    'Checked full photos preserve customer isolation, release identity and actual editor positions' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $page = $fixture->source->homePageId;
            $publication = $fixture->publication;
            $plain = $publication->review(1, 10)['candidate']['files']['index.html'];
            test_assert_true(!str_contains($plain, 'connectGalleryViews('));
            $photo = '/assets/builder-demos/studio-hero.webp';
            $other = '/assets/builder-demos/studio-detail.webp';
            $caption = 'Wood & linen </script><b>oak</b>';
            $gallery = [
                'type' => 'gallery', 'heading' => 'Materials', 'items' => [$photo, $other],
                'photo_settings' => [['caption' => $caption, 'alt' => 'Oak grain'], ['alt' => '']],
                'style' => ['expand_photos' => true],
            ];
            $blocks = [
                ['type' => 'gallery', 'heading' => 'Private planning', 'items' => ['/assets/builder-demos/vinyl-hero.webp'],
                    'style' => ['expand_photos' => true], 'draft_only' => true],
                $gallery,
                ['type' => 'gallery', 'heading' => 'On display', 'items' => [$photo]],
            ];
            $builder->saveDraft(1, 10, $page, [
                'title' => 'Workshop', 'slug' => '/', 'is_homepage' => 1,
                'content_mode' => 'blocks', 'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
            ], null);
            $review = $publication->review(1, 10);
            test_assert_same(null, $review['release_error']);
            $candidate = $review['candidate'];
            $files = $candidate['files'];
            $html = $files['index.html'];
            test_assert_same(1, substr_count($html, 'connectGalleryViews(document);'));
            test_assert_true(!str_contains($html, '<b>oak</b>'));
            test_assert_true(!str_contains($html, 'Private planning'));
            test_assert_true(!str_contains($html, '/assets/builder-demos/'));
            test_assert_true(!str_contains($files['contact/index.html'], 'connectGalleryViews('));
            $media = array_filter($files, static fn (string $path): bool => str_starts_with($path, 'media/'), ARRAY_FILTER_USE_KEY);
            test_assert_same(2, count($media));
            foreach ([$photo, $other] as $original) {
                test_assert_true(in_array(file_get_contents(dirname(__DIR__, 2) . '/public' . $original), $media, true));
            }
            $read = static function (string $source): DOMDocument {
                $doc = new DOMDocument();
                $doc->loadHTML($source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                return $doc;
            };
            $xpath = new DOMXPath($read($html));
            test_assert_same(2, $xpath->query('//div[@data-gallery-view]')->length);
            test_assert_same($caption, $xpath->evaluate('string(//div[@data-gallery-view]/p)'));
            $manifest = json_decode($candidate['manifestJson'], true, 64, JSON_THROW_ON_ERROR);
            $details = BuilderReleasePhotoReview::inspect($manifest, $files, $review['report']['positions'], 1, $read);
            $photos = array_column($details->photos, null, 'total');
            test_assert_same([
                ['page' => $page, 'block' => 2, 'image' => 1],
                ['page' => $page, 'block' => 3, 'image' => 1],
            ], $photos[2]['uses']);
            test_assert_same([['page' => $page, 'block' => 2, 'image' => 2]], $photos[1]['uses']);
            test_assert_same($candidate['id'], $fixture->publish());
            test_assert_same($html, $publication->selected(1, 10)['files']['index.html']);
            test_assert_throws(static fn () => $publication->selected(2, 10), RuntimeException::class);
        } finally {
            $fixture->cleanup();
        }
    },
];
