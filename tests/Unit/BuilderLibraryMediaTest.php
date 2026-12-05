<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderLibraryMedia;
use App\Services\BuilderPageValidationException;

return [
    'Library media admits exactly four literal public paths and no aliases' => static function (): void {
        $paths = [
            '/assets/builder-demos/studio-hero.webp',
            '/assets/builder-demos/studio-detail.webp',
            '/assets/builder-demos/advisory-hero.webp',
            '/assets/builder-demos/advisory-detail.webp',
        ];
        foreach ($paths as $path) {
            test_assert_same(true, BuilderLibraryMedia::known($path));
            test_assert_same(true, BuilderLibraryMedia::supports($path));
        }
        $aliases = [
            '', '/assets/builder-demos/missing.webp', '/assets/builder-demos/studio-hero-thumb.webp',
            'assets/builder-demos/studio-hero.webp', '/assets/builder-demos/./studio-hero.webp',
            '/assets/builder-demos/../builder-demos/studio-hero.webp',
            '/assets//builder-demos/studio-hero.webp', '//assets/builder-demos/studio-hero.webp',
            '/assets/builder-demos/STUDIO-hero.webp', '/ASSETS/builder-demos/studio-hero.webp',
            '/assets/builder-demos/%73tudio-hero.webp', '/assets/builder-demos/%2e%2e/studio-hero.webp',
            '/assets/builder-demos/studio-hero.webp?version=1', '/assets/builder-demos/studio-hero.webp#image',
            '/assets/builder-demos/studio-hero.webp/', '/assets/builder-demos/studio-hero.webp ',
            " /assets/builder-demos/studio-hero.webp", "/assets/builder-demos/studio-hero.webp\0",
            '/assets\\builder-demos\\studio-hero.webp', '/uploads/1/studio-hero.webp',
            'https://platform.example.test/assets/builder-demos/studio-hero.webp',
            'https://other.example.test/assets/builder-demos/studio-hero.webp',
            'file:///assets/builder-demos/studio-hero.webp', 'php://filter/resource=studio-hero.webp',
            null, false, 0, [], new stdClass(),
        ];
        foreach ($aliases as $path) {
            test_assert_same(false, BuilderLibraryMedia::known($path));
            test_assert_same(false, BuilderLibraryMedia::supports($path));
            if (is_string($path)) {
                test_assert_throws(static fn () => BuilderLibraryMedia::read($path), RuntimeException::class, 'not permitted');
                test_assert_throws(static fn () => BuilderLibraryMedia::alternative($path), RuntimeException::class, 'not permitted');
            }
        }
    },
    'Library media returns pinned complete WebPs and inspected illustration alternatives' => static function (): void {
        $expected = [
            '/assets/builder-demos/studio-hero.webp' => ['500a08eb2a1ba16568d4d832b7171879088f0420c52548ba8eabd96b4ffaf498', 1280, 853],
            '/assets/builder-demos/studio-detail.webp' => ['681ec621417d35bc628d296ba20369f9b5532e2175b2bb1a21e4e08a67ae39dc', 1040, 693],
            '/assets/builder-demos/advisory-hero.webp' => ['c0870f40ae4dd4950b6ee95c27cbc0a9a09571f778c44a2e301772d4be8fc42d', 1280, 853],
            '/assets/builder-demos/advisory-detail.webp' => ['14dad57abbd08cec90b92e9fba074a8902fc5899edb289660eeeaef44a3301cd', 1040, 693],
        ];
        $alternatives = [];
        foreach ($expected as $path => [$hash, $width, $height]) {
            $bytes = BuilderLibraryMedia::read($path);
            test_assert_same($hash, hash('sha256', $bytes));
            test_assert_true(strlen($bytes) <= 2 * 1024 * 1024);
            test_assert_same($bytes, file_get_contents(dirname(__DIR__, 2) . '/public' . $path));
            BuilderLibraryMedia::assertBytes($path, $bytes);
            $image = getimagesizefromstring($bytes);
            test_assert_true(is_array($image));
            test_assert_same([$width, $height, IMAGETYPE_WEBP, 'image/webp'], [$image[0], $image[1], $image[2], $image['mime']]);
            $alternative = BuilderLibraryMedia::alternative($path);
            test_assert_true(str_starts_with($alternative, 'Illustrated '));
            test_assert_true(strlen($alternative) < 400 && !str_contains($alternative, '/assets/'));
            $alternatives[] = $alternative;
        }
        test_assert_same(4, count(array_unique($alternatives)));
    },
    'Library byte checks reject tampering truncation swapping oversize and path aliases without asset writes' => static function (): void {
        $path = '/assets/builder-demos/studio-hero.webp';
        $bytes = BuilderLibraryMedia::read($path);
        $changed = $bytes;
        $changed[100] = chr(ord($changed[100]) ^ 1);
        foreach ([$changed, substr($bytes, 0, -1), $bytes . "\0", BuilderLibraryMedia::read('/assets/builder-demos/advisory-hero.webp')] as $bad) {
            test_assert_throws(static fn () => BuilderLibraryMedia::assertBytes($path, $bad), RuntimeException::class, 'fingerprint');
        }
        foreach (['', 'not a WebP', str_repeat('x', 2 * 1024 * 1024 + 1)] as $bad) {
            test_assert_throws(static fn () => BuilderLibraryMedia::assertBytes($path, $bad), RuntimeException::class, 'size');
        }
        foreach ([$path . '?version=1', '/assets/builder-demos/./studio-hero.webp', 'https://example.test' . $path] as $alias) {
            test_assert_throws(static fn () => BuilderLibraryMedia::assertBytes($alias, $bytes), RuntimeException::class, 'not permitted');
        }
        test_assert_same($bytes, BuilderLibraryMedia::read($path), 'Pure corruption checks leave the packaged file unchanged.');
    },
    'Library admission follows the real gallery parser and does not require the owner hook to be absent' => static function (): void {
        $path = '/assets/builder-demos/studio-hero.webp';
        $probe = json_encode([['type' => 'gallery', 'heading' => 'Library media admission check', 'items' => [$path],
            'style' => ['layout' => 'stacked', 'tone' => 'light', 'spacing' => 'normal']]], JSON_THROW_ON_ERROR);
        $expected = false;
        try {
            $parsed = BuilderBlockStack::parse($probe, [], 'https://platform.example.test');
            $expected = ($parsed[0]['type'] ?? null) === 'gallery' && ($parsed[0]['items'] ?? null) === [$path]
                && ($parsed[0]['style']['layout'] ?? null) === 'stacked';
        } catch (BuilderPageValidationException) {
            $expected = false;
        }
        test_assert_same($expected, BuilderLibraryMedia::admitted());
        test_assert_same($expected, BuilderLibraryMedia::admitted(), 'The admission result is stable when cached.');
        test_assert_same(true, BuilderLibraryMedia::supports($path), 'Integrity checks do not depend on parser admission.');
    },
];
