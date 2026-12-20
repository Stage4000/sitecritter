<?php

declare(strict_types=1);

use App\Services\BuilderLibraryMedia;
use App\View\BuilderPublicationView;
use App\View\BuilderReleaseCover;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Release cover only embeds a bounded local photo used by the checked homepage' => static function (): void {
        $photo = BuilderLibraryMedia::read('/assets/builder-demos/studio-hero.webp');
        $file = 'media/' . hash('sha256', $photo) . '.webp';
        $src = '/' . $file;
        $picture = '<img src="' . $src . '" alt="Studio">';
        $home = '<main>' . $picture . '</main>';
        $files = ['index.html' => $home, $file => $photo];
        test_assert_true(BuilderReleaseCover::picture($files) === 'data:image/webp;base64,' . base64_encode($photo));
        foreach ([
            null, [], ['index.html' => $home], ['other/index.html' => $home, $file => $photo],
            [$file => $photo . 'x'] + $files,
            ['index.html' => '<header>' . $picture . '</header><main></main>'] + $files,
            ['index.html' => '<main></main><footer>' . $picture . '</footer>'] + $files,
        ] as $bad) {
            test_assert_same(null, BuilderReleaseCover::picture($bad));
        }
        foreach (['https://elsewhere.invalid' . $src, $src . '?v=1', '/uploads/service-10/image.webp', '/media/../' . $file] as $bad) {
            test_assert_same(null, BuilderReleaseCover::picture(['index.html' => str_replace($src, $bad, $home)] + $files));
        }
        foreach ([[$photo, 'jpg'], [$photo, 'svg'], [$photo, 'gif'], ['invalid', 'webp'], [str_pad($photo, 196609), 'webp']] as [$bytes, $extension]) {
            $path = 'media/' . hash('sha256', $bytes) . '.' . $extension;
            test_assert_same(null, BuilderReleaseCover::picture([
                'index.html' => str_replace($src, '/' . $path, $home), $path => $bytes,
            ]));
        }
    },
    'Release cover is scoped to the direct customer, service and website and never runs for pending edits' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        $session = $_SESSION ?? [];
        try {
            $key = \App\Services\CustomerSupportGrants::SESSION_KEY;
            unset($_SESSION[$key]);
            $review = $fixture->publication->review(1, 10);
            $owner = ['roles' => ['customer'], 'customer_id' => 1];
            $render = static fn (array $review, array $actor, ?array $edits = null): string =>
                BuilderPublicationView::body($review, $actor, null, null, $edits);
            $hasCover = static fn (string $html): bool => str_contains($html, 'class="release-cover"');
            test_assert_true($hasCover($render($review, $owner)));
            test_assert_true(!$hasCover($render($review, ['customer_id' => 2] + $owner)));
            test_assert_true(!$hasCover($render($review, ['roles' => ['customer', 'support']] + $owner)));
            test_assert_true(!$hasCover($render(['in_customer_support' => true] + $review, $owner)));
            test_assert_true(!$hasCover($render(['selected_error' => 'Unavailable'] + $review, $owner)));
            test_assert_true(!$hasCover($render($review, $owner, ['rules' => '', 'omitted' => [2]])));
            foreach ([['service','status','suspended'], ['service','parent_hold_service_id',99],
                ['service','customer_id',2], ['service','id',11], ['website','id',99]] as [$kind, $field, $value]) {
                $other = $review;
                $other[$kind][$field] = $value;
                test_assert_true(!$hasCover($render($other, $owner)));
            }
            $_SESSION[$key] = [];
            test_assert_true(!$hasCover($render($review, $owner)));
        } finally {
            $_SESSION = $session;
            $fixture->cleanup();
        }
    },
];
