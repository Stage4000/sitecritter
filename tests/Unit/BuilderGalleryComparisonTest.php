<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Only a gallery may request comparison and its exact preference survives recovery' => static function (): void {
        $legacy = BuilderBlockStack::options([], 'gallery');
        foreach ([false, 1, 'true', 'on', [], null] as $invalid) {
            test_assert_same($legacy, BuilderBlockStack::options(['compare_photos' => $invalid], 'gallery'));
        }
        $style = ['fit_photos' => true, 'expand_photos' => true, 'compare_photos' => true];
        test_assert_same(BuilderBlockStack::options([], 'cards'), BuilderBlockStack::options($style, 'cards'));
        $row = ['type' => 'gallery', 'heading' => 'Work in clay', 'style' => $style,
            'items' => ['/assets/builder-demos/studio-hero.webp', '/assets/builder-demos/studio-detail.webp']];
        $json = json_encode([$row], JSON_THROW_ON_ERROR);
        $parsed = BuilderBlockStack::parse($json, [], 'https://platform.example.test');
        test_assert_same($legacy + ['compare_photos' => true, 'expand_photos' => true, 'fit_photos' => true], $parsed[0]['style']);
        test_assert_same($parsed[0]['style'], BuilderBlockStack::recover($json)[0]['style']);
        $row['items'][0] = '/uploads/service-999/private.png';
        test_assert_throws(static fn () => BuilderBlockStack::parse(
            json_encode([$row], JSON_THROW_ON_ERROR), [], 'https://platform.example.test'
        ), BuilderPageValidationException::class);
    },

    'Checked photo comparisons are scoped, immutable and share the original gallery files' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $builder = $fixture->app->builder();
            $page = $fixture->source->homePageId;
            $publication = $fixture->publication;
            $first = '/assets/builder-demos/studio-hero.webp';
            $second = '/assets/builder-demos/studio-detail.webp';
            $gallery = [
                'type' => 'gallery', 'heading' => 'Studio & desk', 'items' => [$first, $second],
                'photo_settings' => [['caption' => 'Oak </script> & linen', 'focus' => [30, 80]], ['alt' => '']],
            ];
            $save = static function (array $blocks) use ($builder, $page): void {
                $builder->saveDraft(1, 10, $page, [
                    'title' => 'Studio', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                    'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
                ], null);
            };
            $enabled = $gallery + ['style' => ['compare_photos' => true]];
            $single = $enabled;
            $single['items'] = [$first];
            unset($single['photo_settings']);
            $save([$gallery, $single, $enabled + ['draft_only' => true]]);
            $plain = $publication->review(1, 10)['candidate'];
            test_assert_true(!str_contains($plain['files']['index.html'], 'connectPhotoComparisons'));
            $save([$gallery, $enabled, $enabled]);
            $review = $publication->review(1, 10);
            test_assert_same(null, $review['release_error']);
            $candidate = $review['candidate'];
            $files = $candidate['files'];
            $html = $files['index.html'];
            test_assert_same(2, substr_count($html, ' data-compare-photos=""'));
            test_assert_same(1, substr_count($html, 'connectPhotoComparisons(document);'));
            test_assert_true(!str_contains($html, 'connectGalleryViews(document);'));
            test_assert_true(!str_contains($html, 'Oak </script>'));
            test_assert_true(!str_contains($html, '/assets/builder-demos/'));
            test_assert_true(!str_contains($files['contact/index.html'], 'connectPhotoComparisons'));
            $media = array_filter($files, static fn (string $path): bool => str_starts_with($path, 'media/'), ARRAY_FILTER_USE_KEY);
            test_assert_same(2, count($media));
            test_assert_same($candidate['id'], $fixture->publish());
            $save([$gallery]);
            test_assert_true(!str_contains($publication->review(1, 10)['candidate']['files']['index.html'], 'connectPhotoComparisons'));
            test_assert_same($html, $publication->selected(1, 10)['files']['index.html']);
            test_assert_throws(static fn () => $publication->selected(2, 10), RuntimeException::class);
        } finally {
            $fixture->cleanup();
        }
    },
];
