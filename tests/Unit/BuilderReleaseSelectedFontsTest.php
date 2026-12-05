<?php

declare(strict_types=1);

use App\Services\BuilderInstalledGoogleFonts;
use App\Services\BuilderReleaseAssets;
use App\Services\BuilderReleaseCandidate;
use App\Services\BuilderReleaseSelectedFonts;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Checked candidate packages installed faces only for roles emitted on a page' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        $root = sys_get_temp_dir() . '/sc-release-roles-' . bin2hex(random_bytes(8));
        $dir = $root . '/example';
        mkdir($dir, 0700, true);
        $face = 'wOF2' . pack('NNnnNN', 65536, 52, 1, 0, 32, 3) . str_repeat("\0", 24) . 'abcd';
        $notice = "Fixture license\n";
        $sha = hash('sha256', $face);
        $fontPath = $dir . '/' . $sha . '.woff2';
        $manifest = ['version' => 2, 'family_id' => 'example', 'source_commit' => str_repeat('a', 40),
            'license' => 'OFL.txt', 'license_sha256' => hash('sha256', $notice),
            'transform' => ['format' => 'woff2', 'fonttools' => '4.62.1', 'brotli' => '1.2.0', 'subset' => false],
            'faces' => [['file' => $sha . '.woff2', 'format' => 'woff2', 'sha256' => $sha,
                'source_sha256' => str_repeat('a', 64), 'bytes' => strlen($face), 'css_style' => 'normal',
                'weight_min' => 300, 'weight_max' => 800]]];
        try {
            file_put_contents($fontPath, $face);
            file_put_contents($dir . '/OFL.txt', $notice);
            file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
            $website = $fixture->app->builder()->websiteForCustomerService(1, 10)['website'];
            $reader = new BuilderInstalledGoogleFonts($root);
            $builder = new BuilderReleaseCandidate($fixture->app->managedContentPaths());
            $build = static fn (array $families) => $builder->build(
                20, 10, 1, 'https://site.customer-1.invalid', $website['pages'], '',
                static fn (array $page): string => '<html><head><title>Sample</title></head><body>'
                    . ($page['slug'] === '/' ? '<h1 data-text-style="heading">Home</h1><p data-text-style="body">Sample</p>'
                        : '&lt;p data-text-style=&quot;small&quot;&gt;Not a role&lt;/p&gt;')
                    . '</body></html>',
                selectedFonts: new BuilderReleaseSelectedFonts($reader, $families),
            );
            $plain = $build([]);
            $unused = $build(['small' => 'not-installed']);
            test_assert_same($plain, $unused);
            $selected = $build(['heading' => 'example', 'body' => 'example', 'small' => 'not-installed']);
            BuilderReleaseAssets::verify($selected);
            $home = $selected['files']['index.html'];
            test_assert_true(str_contains($home, 'font-weight:300 800'));
            test_assert_true(str_contains($home, '--sc-text-heading-family:sc-gf-example,Georgia,serif;'));
            test_assert_true(str_contains($home, '--sc-text-body-family:sc-gf-example,system-ui,sans-serif;'));
            test_assert_true(str_contains($home, 'src:url(/fonts/' . $sha . '.woff2)'));
            test_assert_same(1, substr_count($home, '@font-face'));
            test_assert_same($plain['files']['contact/index.html'], $selected['files']['contact/index.html']);
            test_assert_same($face, $selected['files']['fonts/' . $sha . '.woff2']);
            test_assert_same($notice, $selected['files']['fonts/' . hash('sha256', $notice) . '.txt']);
            test_assert_throws(fn () => $build(['body' => 'not-installed']), RuntimeException::class, 'not installed');
            file_put_contents($fontPath, substr_replace($face, 'x', -1));
            test_assert_throws(fn () => $build(['heading' => 'example']), RuntimeException::class, 'verification');
        } finally {
            foreach ([$fontPath, $dir . '/OFL.txt', $dir . '/manifest.json'] as $file) {
                if (is_file($file)) unlink($file);
            }
            rmdir($dir);
            rmdir($root);
            $fixture->cleanup();
        }
    },
];
