<?php

declare(strict_types=1);

use App\Services\BuilderReleaseAssets;
use App\View\BuilderPublicationView;
use App\View\BuilderReleaseSize;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Release size counts each bundled file once including fonts and repeated photo references' => static function (): void {
        $image = 'media/' . str_repeat('a', 64) . '.webp';
        $home = '<img src="/' . $image . '"><img src="/' . $image . '">';
        $files = ['index.html' => $home, 'about/index.html' => $home,
            $image => str_repeat('p', 1234), 'media/other.jpg' => 'xyz', 'fonts/f.woff2' => 'font', 'sitemap.xml' => 'map'];
        $manifest = array_map(static fn (string $bytes): array => ['size' => strlen($bytes)], $files);
        $used = 2 * strlen($home) + 1237 + 7;
        test_assert_same(['used' => $used, 'remaining' => 6291456 - $used,
            'images' => 2, 'imageBytes' => 1237, 'largest' => 1234], BuilderReleaseSize::measure($manifest, $files));
        foreach ([null, [], ['other' => ['size' => 3]] + $manifest, ['index.html' => ['size' => '1']] + $manifest,
            [$image => ['size' => 1235]] + $manifest] as $bad) {
            test_assert_same(null, BuilderReleaseSize::measure($bad, $files));
        }
        unset($files[$image]);
        test_assert_same(null, BuilderReleaseSize::measure($manifest, $files));
    },
    'Release space never rounds up or treats a rejected snapshot as ready' => static function (): void {
        $limit = BuilderReleaseAssets::SNAPSHOT_LIMIT;
        test_assert_same(6291456, $limit);
        $measure = static fn (int $size): ?array => BuilderReleaseSize::measure(
            ['index.html' => ['size' => $size]], ['index.html' => str_repeat('a', $size)]
        );
        test_assert_same(0, $measure($limit)['remaining']);
        test_assert_same(null, $measure($limit + 1));
        test_assert_same(null, $measure(0));
        foreach ([0 => 'at the limit', 1 => '1 byte left', 999 => '999 bytes left',
            1999 => '1 KB left', 1211999 => '1,211 KB left'] as $bytes => $label) {
            test_assert_same($label, BuilderReleaseSize::remaining($bytes));
        }
    },
    'Only the owner sees release space for an assembled review of this website' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        $session = $_SESSION ?? [];
        try {
            unset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY]);
            $review = $fixture->publication->review(1, 10);
            $owner = ['roles' => ['customer'], 'customer_id' => 1];
            $shows = static fn (array $data, array $actor): bool => str_contains(
                BuilderPublicationView::body($data, $actor, null, null, null), 'Space used in this release'
            );
            test_assert_true($shows($review, $owner));
            test_assert_true(!$shows($review, ['customer_id' => 2] + $owner));
            test_assert_true(!$shows($review, ['support_mode' => 'admin_switch'] + $owner));
            test_assert_true(!$shows(['in_customer_support' => true] + $review, $owner));
            test_assert_true(!$shows(['release_error' => 'Check again'] + $review, $owner));
            test_assert_true(!$shows(['candidate' => null] + $review, $owner));
            unset($review['candidate']['files']['index.html']);
            test_assert_true(!$shows($review, $owner));
        } finally {
            $_SESSION = $session;
            $fixture->cleanup();
        }
    },
];
