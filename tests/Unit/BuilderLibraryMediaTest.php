<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderLibraryMedia;
use App\Services\BuilderPageValidationException;

return [
    'Library media admits exactly the listed literal public paths and no aliases' => static function (): void {
        $paths = [
            '/assets/builder-demos/studio-hero.webp',
            '/assets/builder-demos/studio-detail.webp',
            '/assets/builder-demos/advisory-hero.webp',
            '/assets/builder-demos/advisory-detail.webp',
            '/assets/builder-demos/table-hero.webp',
            '/assets/builder-demos/table-detail.webp',
            '/assets/builder-demos/stay-hero.webp',
            '/assets/builder-demos/stay-detail.webp',
            '/assets/builder-demos/auto-hero.webp',
            '/assets/builder-demos/auto-detail.webp',
            '/assets/builder-demos/supper-hero.webp',
            '/assets/builder-demos/supper-detail.webp',
            '/assets/builder-demos/flowers-hero.webp',
            '/assets/builder-demos/flowers-detail.webp',
            '/assets/builder-demos/surf-hero.webp',
            '/assets/builder-demos/surf-detail.webp',
            '/assets/builder-demos/vinyl-hero.webp',
            '/assets/builder-demos/vinyl-detail.webp',
            '/assets/builder-demos/bakery-hero.webp',
            '/assets/builder-demos/bakery-detail.webp',
            '/assets/builder-demos/pilates-hero.webp',
            '/assets/builder-demos/pilates-detail.webp',
            '/assets/builder-demos/gardens-hero.webp',
            '/assets/builder-demos/gardens-detail.webp',
            '/assets/builder-demos/portraits-hero.webp',
            '/assets/builder-demos/portraits-detail.webp',
            '/assets/builder-demos/stoneware-hero.webp',
            '/assets/builder-demos/courtyard-hero.webp',
            '/assets/builder-demos/stoneware-detail.webp',
            '/assets/builder-demos/courtyard-detail.webp',
            '/assets/builder-demos/cloth-stripe.webp',
            '/assets/builder-demos/cloth-check.webp',
            '/assets/builder-demos/cloth-mist.webp',
            '/assets/builder-demos/walk-river.webp',
            '/assets/builder-demos/walk-ridge.webp',
            '/assets/builder-demos/office-hero.webp',
            '/assets/builder-demos/office-detail.webp',
            '/assets/builder-demos/residency-hero.webp',
            '/assets/builder-demos/residency-detail.webp',
        ];
        test_assert_same($paths, BuilderLibraryMedia::paths());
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
    'Library media returns pinned complete WebPs and inspected image alternatives' => static function (): void {
        $expected = [
            '/assets/builder-demos/studio-hero.webp' => ['500a08eb2a1ba16568d4d832b7171879088f0420c52548ba8eabd96b4ffaf498', 1280, 853],
            '/assets/builder-demos/studio-detail.webp' => ['681ec621417d35bc628d296ba20369f9b5532e2175b2bb1a21e4e08a67ae39dc', 1040, 693],
            '/assets/builder-demos/advisory-hero.webp' => ['c0870f40ae4dd4950b6ee95c27cbc0a9a09571f778c44a2e301772d4be8fc42d', 1280, 853],
            '/assets/builder-demos/advisory-detail.webp' => ['14dad57abbd08cec90b92e9fba074a8902fc5899edb289660eeeaef44a3301cd', 1040, 693],
            '/assets/builder-demos/table-hero.webp' => ['e4504d69848e671f1de5b0e803f96fd0c03c2fbe4e801e95d7e76c6ee9f3b318', 1280, 853],
            '/assets/builder-demos/table-detail.webp' => ['da5e368aca1def8c06cdbe9139f4c0ac24fb3ab9f97c72fbfba747003c1a117b', 1040, 693],
            '/assets/builder-demos/stay-hero.webp' => ['24286f805470b053c0134bb5f29a3939404212f1c919ca22b5779cfd3a53016c', 1140, 760],
            '/assets/builder-demos/stay-detail.webp' => ['5d4d951f20b69eb4705d4d44f7c6344adfdb9617cadc2023e9a2f149874ca61e', 1040, 693],
            '/assets/builder-demos/auto-hero.webp' => ['1d4d0192da4a2d2e3d527b53102be97b443161fe7ba65735e9fa87aa4ee0e92e', 1280, 853],
            '/assets/builder-demos/auto-detail.webp' => ['c256ab822898cb717cc089070bd522f57b1bf3c9c2511236fd244c4c2902256f', 1040, 693],
            '/assets/builder-demos/supper-hero.webp' => ['61410fb371315398531f0479103459c413fedcfd4dead0f7a4cd48b17ad6a0c0', 1536, 1024],
            '/assets/builder-demos/supper-detail.webp' => ['6bee15b6bfdbd890ec706fd73e1efa110c70ff1aedcef64c847b434666ff7b91', 1536, 1024],
            '/assets/builder-demos/flowers-hero.webp' => ['9f2795c122bd10c0c4397e9f9e8c9b92cce7bed0980ed94fa5cb515a6a2b7af0', 1536, 1024],
            '/assets/builder-demos/flowers-detail.webp' => ['803a0e6eb21cddd58f687a5877a0992cae9f654a6ab901ebd911222496641f6e', 1536, 1024],
            '/assets/builder-demos/surf-hero.webp' => ['34921d8e20bb3a38d86ff7f2cd8ab17a6d8b7521b28b08ebd17478e9b50f0d0c', 1536, 1024],
            '/assets/builder-demos/surf-detail.webp' => ['56db98a9229a18f7b8c67e16c16dbf59a97d4e58a8b297f035b58ce159c149ca', 1536, 1024],
            '/assets/builder-demos/vinyl-hero.webp' => ['82095e725a0cde896662c5d2b2ba4f7a1286c0c5c887752293b5702c548246c5', 1536, 1024],
            '/assets/builder-demos/vinyl-detail.webp' => ['3a9d001b35748fb434dee7de6ddc73a4133e8d95c789d483ff1aea08d9868e84', 1536, 1024],
            '/assets/builder-demos/bakery-hero.webp' => ['b218d10777582016780f1f83203809c95e31ac91ae6a853fb19f380aa33b369c', 1536, 1024],
            '/assets/builder-demos/bakery-detail.webp' => ['5365e1e44989bca2a2b53dee7babb7a0848546bc5a5a2f4f9524bb05c0494747', 1536, 1024],
            '/assets/builder-demos/pilates-hero.webp' => ['58f1801e61db6baf13841a8a54fec2587cf5e117efb35e148aea20dc0a801bd0', 1536, 1024],
            '/assets/builder-demos/pilates-detail.webp' => ['2cebf139187ed116f374bc5f7d2229e468fcca3200575037745985b8894bd363', 1536, 1024],
            '/assets/builder-demos/gardens-hero.webp' => ['a0f57ffd706ea4a7074a539895a2c815baa84c0294fc525caa057dca3a2fab47', 1536, 1024],
            '/assets/builder-demos/gardens-detail.webp' => ['e68d034cc7041410d2c770e71c6f68899232d449dfc5bdd51881ff43875a9bae', 1536, 1024],
            '/assets/builder-demos/portraits-hero.webp' => ['0bf83816d2c50f3fdda9c41daaf1bef683dd536d2fb10eb856fd452e78e5f52f', 1536, 1024],
            '/assets/builder-demos/portraits-detail.webp' => ['c28eb523be74255640e7ed1690cfcb836a9abdfe6b93aebc9b4db7cbd0c4f398', 1536, 1024],
            '/assets/builder-demos/stoneware-hero.webp' => ['08630f722df17fb949140f876498ba21f140d158d2b3b839cfb634d257cd01b2', 1536, 1024],
            '/assets/builder-demos/courtyard-hero.webp' => ['d3f9b923ff993d427d2dffaee3c36000c3205e05d68a1aa66362911b53cb0e61', 1536, 1024],
            '/assets/builder-demos/stoneware-detail.webp' => ['2945053353b7cba10205fe505b62bd11589ee450338d6e4a74c74a148f83a521', 1536, 1024],
            '/assets/builder-demos/courtyard-detail.webp' => ['e26626f7b7e480da37df6cdc3c5e789a27678e5ed6ae40152b31d9a0d6144eb2', 1536, 1024],
            '/assets/builder-demos/cloth-stripe.webp' => ['7695afbdb1883bb48e4aabd8eaad7e10660cb00edec26d1b557d68479e144d62', 1536, 1024],
            '/assets/builder-demos/cloth-check.webp' => ['4cca780bdd2c083fe6afe302196f959867befe2813ed8eb7b6e416f1b8501ce2', 1536, 1024],
            '/assets/builder-demos/cloth-mist.webp' => ['9f879e7153a12be3793db072f6337fb0221dcda52a6553fe88c4971b0451dbc8', 1536, 1024],
            '/assets/builder-demos/walk-river.webp' => ['a3e42edf8ce7aa931315625a6ed59321028f12b0d9b95aee1e3af79e1c11198a', 1536, 1024],
            '/assets/builder-demos/walk-ridge.webp' => ['4aa4d30e8d5f892f6d46a912c9f0d3dca7ad898da165471ea60b41afb73dc69a', 1536, 1024],
            '/assets/builder-demos/office-hero.webp' => ['067d035669b66d0b5fccf8f5ce12f1354f5c35171a6ea021fe118028842ef956', 1536, 1024],
            '/assets/builder-demos/office-detail.webp' => ['c49d06c27d011d7e8b7309a4e4998d2bc8094074ca23ca6b29e3f955228a5d7a', 1536, 1024],
            '/assets/builder-demos/residency-hero.webp' => ['87c5f0b127c96326766e49e1aeaa0527ec13857efe61f98cb19ccd2cdbb2582c', 1536, 1024],
            '/assets/builder-demos/residency-detail.webp' => ['1ca927c8825a41bd0f68e47b627c83a321989cd6767c9949f2cf1e97a14f5ce5', 1536, 1024],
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
            if (preg_match('~/(?:(supper|flowers|surf|vinyl|bakery|pilates|gardens|portraits|stoneware|courtyard|office|residency)-(hero|detail)|cloth-(stripe|check|mist)|walk-(river|ridge))\.webp$~', $path)) {
                test_assert_true(strlen($alternative) > 20 && !str_starts_with($alternative, 'Illustrated '));
            } else {
                test_assert_true(str_starts_with($alternative, 'Illustrated '));
            }
            test_assert_true(strlen($alternative) < 400 && !str_contains($alternative, '/assets/'));
            $alternatives[] = $alternative;
        }
        test_assert_same(count($expected), count(array_unique($alternatives)));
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
