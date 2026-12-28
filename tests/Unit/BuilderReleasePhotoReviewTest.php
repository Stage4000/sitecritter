<?php

declare(strict_types=1);

use App\Services\BuilderReleasePhotoReview;
use App\Services\CustomerSupportGrants;
use App\View\BuilderPublicationView;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'The over-limit report matches rendered sources and binds editor links to this owner and saved revision' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        $session = $_SESSION ?? [];
        try {
            unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
            $review = $fixture->publication->review(1, 10);
            $manifest = json_decode($review['candidate']['manifestJson'], true, 64, JSON_THROW_ON_ERROR);
            $first = $manifest['pages'][0];
            $second = $manifest['pages'][1];
            $id = $first['page_id'];
            $parse = static function (string $html): DOMDocument {
                $doc = new DOMDocument();
                $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                return $doc;
            };
            $logo = '<header><img src="/media/logo.png"></header>';
            $original = '<img src="/media/largest.webp" alt="private label">';
            $section = '<section data-builder-block><img src="https://images.example.invalid/media/largest.webp">'
                . $original . '</section>';
            $files = [
                'index.html' => $logo . '<main><section data-builder-block>Example: /media/largest.webp</section>' . $section . '</main>',
                'contact/index.html' => $logo . '<main><!-- ' . $original . ' -->' . $section . '</main>',
                'media/largest.webp' => str_repeat('a', 1234567),
                'media/logo.png' => str_repeat('b', 960),
                'fonts/large.woff2' => str_repeat('z', 1800000),
            ];
            $positions = [$id => [1, 4], $second['page_id'] => [2]];
            $inspect = static fn (array $map): ?BuilderReleasePhotoReview =>
                BuilderReleasePhotoReview::inspect($manifest, $files, $map, 12, $parse);
            $details = $inspect($positions);
            test_assert_same([
                ['page' => $id, 'block' => 4, 'image' => 2],
                ['page' => $second['page_id'], 'block' => 2, 'image' => 2],
            ], $details->photos[0]['uses']);
            test_assert_same(1, $details->photos[1]['total']);
            test_assert_same(0, $details->photos[1]['uses'][0]['block']);
            test_assert_true(!str_contains(serialize($details), '/media/'));
            foreach ([[], [1], [4, 2], [2, 2], [1, 31]] as $bad) {
                test_assert_same(null, $inspect([$id => $bad])->photos[0]['uses'][0]['block']);
            }

            $review['candidate'] = null;
            $review['release_error'] = 'Reduce the size.';
            $review['photo_review'] = $details;
            $owner = ['roles' => ['customer'], 'customer_id' => 1];
            $render = static fn (array $data, array $actor, ?array $edits = null): string =>
                BuilderPublicationView::body($data, $actor, null, null, $edits);
            $link = '#design-4-review-' . $first['revision_id'] . '-photo-2';
            $body = $render($review, $owner);
            test_assert_true(str_contains($body, $link) && str_contains($body, 'Site logo'));
            test_assert_true(!str_contains($body, 'private label') && !str_contains($body, 'largest.webp'));
            $changed = $review;
            ++$changed['website']['pages'][0]['current_revision_id'];
            $foreign = $review;
            ++$foreign['website']['id'];
            foreach ([
                $render($changed, $owner), $render($foreign, $owner),
                $render($review, ['customer_id' => 2] + $owner),
                $render($review, ['support_mode' => 'admin_switch'] + $owner),
                $render($review, ['roles' => ['customer', 'support']] + $owner),
                $render(['in_customer_support' => true] + $review, $owner),
                $render(['selected_error' => 'Invalid'] + $review, $owner),
                $render($review, $owner, ['rules' => '/old -> /new', 'omitted' => []]),
            ] as $hidden) {
                test_assert_true(!str_contains($hidden, $link) && !str_contains($hidden, 'Review large photos'));
            }
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = [];
            test_assert_true(!str_contains($render($review, $owner), $link));
            $many = $files;
            $many['index.html'] = '<main>' . str_repeat($section, 12) . '</main>';
            $bounded = BuilderReleasePhotoReview::inspect($manifest, $many, [$id => range(1, 12)], 12, $parse);
            test_assert_same(13, $bounded->photos[0]['total']);
            test_assert_same(10, count($bounded->photos[0]['uses']));
        } finally {
            $_SESSION = $session;
            $fixture->cleanup();
        }
    },
];
