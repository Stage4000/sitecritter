<?php

declare(strict_types=1);

use App\Services\WebsiteMedia;

require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';

return [
    'Filtered Media pages move one page in either direction across gaps and new uploads' => static function (): void {
        $fixture = new WebsiteMediaFixture();
        try {
            $library = new WebsiteMedia($fixture->source);
            $matching = [];
            for ($i = 0; $i < 51; ++$i) {
                $matching[] = $fixture->seed(10, 'Patio 100%_' . $i . '.png', '')['id'];
                $fixture->seed(10, 'Patio 100%_' . $i . '.png', 'A description.');
            }
            $fixture->seed(10, 'Patio 1000.png', '');
            $fixture->seed(11, 'Patio 100%_other.png', '');
            $page = static fn (?int $before = null, ?int $after = null): array => $library->workspace(
                1, 10, 7, 'Patio 100%_', $before, 'blank', $after
            );
            $ids = static fn (array $list): array => array_column($list['assets'], 'id');
            $first = $page();
            $second = $page($first['nextBefore']);
            $third = $page($second['nextBefore']);
            test_assert_same(null, $first['previousAfter']);
            test_assert_same([24, 24, 3], [count($ids($first)), count($ids($second)), count($ids($third))]);
            test_assert_same(array_reverse($matching), [...$ids($first), ...$ids($second), ...$ids($third)]);
            test_assert_same(null, $third['nextBefore']);

            // A new match must not shift the preceding page or duplicate a result.
            $latest = $fixture->seed(10, 'Patio 100%_latest.png', '')['id'];
            $back = $page(after: $third['previousAfter']);
            test_assert_same($ids($second), $ids($back));
            test_assert_same($ids($third), $ids($page($back['nextBefore'])));
            $back = $page(after: $back['previousAfter']);
            test_assert_same($ids($first), $ids($back));
            $new = $page(after: $back['previousAfter']);
            test_assert_same([$latest], $ids($new));
            test_assert_same(null, $new['previousAfter']);
            test_assert_same($ids($first), $ids($page($new['nextBefore'])));
            test_assert_same([], $ids($page(after: $latest)));
        } finally {
            $fixture->cleanup();
        }
    },
    'A reused image opens by owned ID with dimensions from the file even when names collide' => static function (): void {
        $fixture = new WebsiteMediaFixture();
        try {
            $library = new WebsiteMedia($fixture->source);
            $original = $fixture->seed(10, 'Same name.jpg');
            $fixture->seed(10, 'Same name.jpg');
            $otherSite = $fixture->seed(11, 'Other.png');
            $anotherOwner = $fixture->seed(12, 'Private.png');
            $before = $fixture->state();
            $page = $library->workspace(1, 10, 7, imageId: $original['id']);
            test_assert_count(1, $page['assets']);
            $asset = $page['assets'][0];
            test_assert_same($original['public_path'], $asset['public_path']);
            test_assert_same(['PNG', 1, 1], [$asset['format'], $asset['width'], $asset['height']]);
            foreach ([$otherSite, $anotherOwner] as $outside) {
                test_assert_throws(
                    static fn () => $library->workspace(1, 10, 7, imageId: $outside['id']),
                    DomainException::class
                );
            }
            test_assert_throws(static fn () => $library->workspace(1, 10, 7, before: 5, after: 1), DomainException::class);
            test_assert_throws(static fn () => $library->workspace(1, 10, 7, after: 0), DomainException::class);
            test_assert_throws(static fn () => $library->workspace(1, 10, 7, before: 5, imageId: 1), DomainException::class);
            test_assert_throws(static fn () => $library->workspace(1, 10, 7, defaultDescription: 'other'), DomainException::class);
            test_assert_same($before, $fixture->state());
        } finally {
            $fixture->cleanup();
        }
    },
];
