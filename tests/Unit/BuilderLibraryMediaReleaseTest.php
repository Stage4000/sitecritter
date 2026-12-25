<?php

declare(strict_types=1);

use App\Application;
use App\Services\BuilderAuthoredCatalog;
use App\Services\BuilderBlockStack;
use App\Services\BuilderLibraryMedia;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderReleaseAssets;
use Tests\Support\BlogReleaseMediaFixture;

require_once dirname(__DIR__) . '/Support/BuilderReleaseAssetsFixture.php';

$libraryMediaReleaseAdmitted = BuilderLibraryMedia::admitted();
$libraryMediaReleaseGateLabel = $libraryMediaReleaseAdmitted
    ? 'Library media OPEN admission proves gallery registration and real token-safe immutable capture'
    : 'Library media CLOSED admission excludes galleries and provides no positive immutable-capture evidence';

return [
    $libraryMediaReleaseGateLabel => static function () use ($libraryMediaReleaseAdmitted): void {
        $root = dirname(__DIR__, 2);
        $galleryIds = [];
        foreach (['builder-media-contributions', 'builder-curated-contributions', 'builder-section-contributions'] as $directory) {
            foreach (glob($root . '/config/' . $directory . '/*.json') ?: [] as $file) {
                $book = json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
                foreach ($book['designs'] as $design) {
                    if (($design['content']['type'] ?? null) === 'gallery') $galleryIds[] = $design['id'];
                }
            }
        }
        test_assert_true($galleryIds !== [], 'The closed-gate check must have actual gallery definitions to exclude.');
        $catalog = BuilderAuthoredCatalog::snapshot();
        $registeredGalleries = array_values(array_filter($catalog, static fn (array $design): bool => ($design['content']['type'] ?? null) === 'gallery'));
        $catalogIds = array_column($catalog, 'id');
        $probe = json_encode([['type' => 'gallery', 'heading' => 'Library admission release probe',
            'items' => ['/assets/builder-demos/studio-hero.webp'], 'style' => ['layout' => 'stacked']]], JSON_THROW_ON_ERROR);

        if (!$libraryMediaReleaseAdmitted) {
            test_assert_same([], $registeredGalleries, 'CLOSED admission must exclude gallery definitions from the real catalog.');
            foreach ($galleryIds as $id) test_assert_true(!in_array($id, $catalogIds, true), 'CLOSED gallery must not be registered: ' . $id);
            test_assert_throws(static fn () => BuilderBlockStack::parse($probe, [], 'https://platform.example.test'), BuilderPageValidationException::class);
            test_assert_same(true, BuilderLibraryMedia::supports('/assets/builder-demos/studio-hero.webp'), 'Known bytes alone do not establish parser or release-owner admission.');
            return;
        }

        test_assert_true($registeredGalleries !== [], 'OPEN admission must expose the real gallery definitions.');
        foreach ($galleryIds as $id) test_assert_same(1, count(array_keys($catalogIds, $id, true)), 'OPEN gallery must be registered exactly once: ' . $id);
        $parsed = BuilderBlockStack::parse($probe, [], 'https://platform.example.test');
        test_assert_same(['/assets/builder-demos/studio-hero.webp'], $parsed[0]['items']);

        // Only this OPEN branch constitutes positive capture evidence. A parser-only
        // integration reaches the real snapshotter below and fails its media inventory.
        $fixture = new BlogReleaseMediaFixture(true);
        try {
            $app = new Application(['url' => 'https://platform.example.test', 'paths' => ['uploads' => $fixture->configured]]);
            $paths = BuilderLibraryMedia::paths();
            $sourceSpellings = [
                $paths[0],
                'https://platform.example.test' . $paths[1],
                '&#47;assets&#x2F;builder-demos/advisory-hero.webp',
                $paths[3],
            ];
            // Model real galleries (up to twelve images), keeping the original
            // path indices for the mixed entity and absolute URL cases above.
            $groups = array_chunk($paths, 12, true);
            foreach ($groups as $group) {
                $template = '<!doctype html><html><head><title>Library capture evidence</title></head><body>';
                $inputs = [];
                $targets = [];
                $expectedMedia = [];
                foreach ($group as $index => $path) {
                    $source = $sourceSpellings[$index] ?? ($index % 2 === 0 ? $path : 'https://platform.example.test' . $path);
                    $literal = htmlspecialchars($source, ENT_QUOTES, 'UTF-8');
                    $token = '%LIBRARY_' . $index . '%';
                    $bytes = BuilderLibraryMedia::read($path);
                    $relative = 'media/' . hash('sha256', $bytes) . '.webp';
                    $expectedMedia[$relative] = $bytes;
                    $inputs[$token] = $source;
                    $targets[$token] = '/' . $relative;
                    $scriptValue = json_encode($source, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    $scriptMarkup = json_encode('<img src="' . $source . '">', JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    $template .= '<p>Authored reference: ' . $literal . '</p>'
                        . '<a href="' . $literal . '" data-source="' . $literal . '">Authored reference link</a>'
                        . '<script>const reference' . $index . ' = ' . $scriptValue . '; const markup' . $index . ' = ' . $scriptMarkup . ';</script>'
                        . '<!-- <img src="' . $source . '"> -->';
                    $template .= match ($index) {
                        1 => "<IMG SRC='" . $token . "' alt='" . $literal . "' data-src='" . $literal . "'>",
                        3 => '<img src=' . $token . ' alt="' . $literal . '" data-src="' . $literal . '">',
                        default => '<img src="' . $token . '" alt="' . $literal . '" data-src="' . $literal . '">',
                    };
                }
                // The same illustration reached by a platform URL must deduplicate.
                $first = array_key_first($group);
                $inputs['%REPEAT%'] = 'https://platform.example.test' . $group[$first];
                $targets['%REPEAT%'] = $targets['%LIBRARY_' . $first . '%'];
                $template .= '<img src="%REPEAT%" alt="Repeated library illustration"></body></html>';
                $html = strtr($template, $inputs);
                $expectedHtml = strtr($template, $targets);
                $base = builder_release_asset_snapshot($fixture);
                $base['files'] = ['index.html' => $html];
                $before = $fixture->pdo->query('SELECT * FROM website_assets')->fetchAll();
                $release = (new BuilderReleaseAssets($app))->snapshot($base, [
                    'service' => ['id' => 10], 'website' => ['id' => 20, 'assets' => []],
                ]);
                BuilderReleaseAssets::verify($release);
                $expectedFiles = ['index.html' => $expectedHtml] + $expectedMedia;
                ksort($expectedFiles, SORT_STRING);
                test_assert_same(array_keys($expectedFiles), array_keys($release['files']), 'OPEN admission requires the real snapshot owner to capture each immutable WebP.');
                test_assert_same($expectedHtml, $release['files']['index.html'], 'Only active img src value tokens may change; prose, alt, href, data attributes, scripts and comments must remain byte-identical.');
                foreach ($expectedMedia as $relative => $bytes) {
                    test_assert_true($bytes === $release['files'][$relative], 'Captured library bytes must be exact: ' . $relative);
                }
                $expectedInventory = [];
                foreach ($expectedFiles as $relative => $bytes) $expectedInventory[$relative] = ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
                $manifest = json_decode($release['manifestJson'], true, 32, JSON_THROW_ON_ERROR);
                test_assert_same($expectedInventory, $manifest['files'], 'The verified manifest must bind HTML and every immutable library image.');
                test_assert_same($before, $fixture->pdo->query('SELECT * FROM website_assets')->fetchAll(), 'Public library capture must not create or alter tenant ownership records.');
            }

            // The whole catalog now exceeds the size of one checked release.
            // Splitting the positive cases must not relax that production limit.
            $oversized = builder_release_asset_snapshot($fixture);
            $oversized['files'] = ['index.html' => implode('', array_map(
                static fn (string $path): string => '<img src="' . $path . '" alt="">',
                $paths
            ))];
            test_assert_throws(static fn () => (new BuilderReleaseAssets($app))->snapshot($oversized, [
                'service' => ['id' => 10], 'website' => ['id' => 20, 'assets' => []],
            ]), RuntimeException::class, 'six-megabyte snapshot limit');
        } finally {
            $fixture->close();
        }
    },
    'Library media owner adaptation preserves unregistered-path and unrelated-service refusals in both admission states' => static function (): void {
        foreach (['/assets/builder-demos/not-registered.webp', '/assets/builder-demos/studio-hero-thumb.webp',
            '/assets/builder-demos/studio-hero.webp?version=1', '/uploads/service-11/photo.png'] as $path) {
            test_assert_same(false, BuilderLibraryMedia::supports($path));
            $probe = json_encode([['type' => 'gallery', 'heading' => 'Rejected gallery path', 'items' => [$path],
                'style' => ['layout' => 'stacked']]], JSON_THROW_ON_ERROR);
            test_assert_throws(static fn () => BuilderBlockStack::parse($probe, [], 'https://platform.example.test'), BuilderPageValidationException::class);
        }
        $unknown = 'section-gallery-unregistered-library-release-probe';
        test_assert_same(false, BuilderAuthoredCatalog::supports($unknown, 'gallery'));
        test_assert_same('stacked', BuilderBlockStack::options(['layout' => $unknown], 'gallery')['layout']);
        $fixture = new BlogReleaseMediaFixture(true);
        try {
            $source = '/uploads/service-11/photo.png';
            test_assert_throws(static fn () => builder_release_asset_snapshot($fixture, $source,
                [['website_id' => 20, 'public_path' => $source]]), RuntimeException::class, 'does not belong');
        } finally {
            $fixture->close();
        }
    },
    'Library-shaped foreign-origin image URLs remain external and never acquire packaged bytes' => static function (): void {
        $path = '/assets/builder-demos/studio-hero.webp';
        $foreign = 'https://foreign.example.invalid' . $path;
        test_assert_same(true, BuilderLibraryMedia::known((string) parse_url($foreign, PHP_URL_PATH)));
        test_assert_same(false, BuilderLibraryMedia::supports($foreign));
        $parsed = BuilderBlockStack::parse(json_encode([['type' => 'gallery', 'heading' => 'External image reference',
            'items' => [$foreign], 'style' => ['layout' => 'stacked']]], JSON_THROW_ON_ERROR), [], 'https://platform.example.test');
        test_assert_same([$foreign], $parsed[0]['items'], 'The existing external-URL rule must not reinterpret a foreign origin as local library media.');
        $fixture = new BlogReleaseMediaFixture(true);
        try {
            $app = new Application(['url' => 'https://platform.example.test', 'paths' => ['uploads' => $fixture->configured]]);
            $html = '<!doctype html><html><body><img src="' . $foreign . '" alt="' . $foreign . '">'
                . '<p>' . $foreign . '</p><a href="' . $foreign . '">External reference</a></body></html>';
            $base = builder_release_asset_snapshot($fixture);
            $base['files'] = ['index.html' => $html];
            $release = (new BuilderReleaseAssets($app))->snapshot($base, [
                'service' => ['id' => 10], 'website' => ['id' => 20, 'assets' => []],
            ]);
            BuilderReleaseAssets::verify($release);
            test_assert_same(['index.html'], array_keys($release['files']), 'A matching pathname on a foreign origin must not capture any local WebP.');
            test_assert_same($html, $release['files']['index.html']);
            $manifest = json_decode($release['manifestJson'], true, 32, JSON_THROW_ON_ERROR);
            test_assert_same(['index.html' => ['size' => strlen($html), 'sha256' => hash('sha256', $html)]], $manifest['files']);
        } finally {
            $fixture->close();
        }
    },
];
