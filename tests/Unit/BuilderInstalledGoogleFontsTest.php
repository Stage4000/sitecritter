<?php
declare(strict_types=1);

use App\Services\BuilderInstalledGoogleFonts;

return [
    'Installed Google Fonts verify exact notices and faces and reject unsafe or missing local packages' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-installed-fonts-' . bin2hex(random_bytes(8));
        $dir = $root . '/fixture-font';
        mkdir($dir, 0700, true);
        $reader = new BuilderInstalledGoogleFonts($root);
        $font = 'wOF2' . pack('NNnnNN', 65536, 52, 1, 0, 32, 3) . str_repeat("\0", 24) . 'abcd';
        $notice = "Synthetic font notice only\n";
        $sha = hash('sha256', $font);
        $fontPath = $dir . '/' . $sha . '.woff2';
        $noticePath = $dir . '/OFL.txt';
        $manifestPath = $dir . '/manifest.json';
        $manifest = ['version' => 2, 'family_id' => 'fixture-font', 'source_commit' => str_repeat('a', 40),
            'license' => 'OFL.txt', 'license_sha256' => hash('sha256', $notice),
            'transform' => ['format' => 'woff2', 'fonttools' => '4.62.1', 'brotli' => '1.2.0', 'subset' => false],
            'faces' => [['file' => $sha . '.woff2', 'format' => 'woff2', 'sha256' => $sha,
                'source_sha256' => str_repeat('a', 64), 'bytes' => strlen($font), 'css_style' => 'normal',
                'weight_min' => 100.0, 'weight_max' => 900.0]]];
        $write = static fn (array $m) => file_put_contents($manifestPath, json_encode($m, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        try {
            test_assert_same(null, $reader->load('not-installed'));
            test_assert_throws(fn () => $reader->load('../fixture-font'), RuntimeException::class);
            test_assert_throws(fn () => $reader->load('fixture-font'), RuntimeException::class);
            file_put_contents($fontPath, $font);
            file_put_contents($noticePath, $notice);
            $write($manifest);
            $loaded = $reader->load('fixture-font');
            test_assert_same('sc-gf-fixture-font', $loaded['alias']);
            test_assert_same(['path' => 'fonts/' . $sha . '.woff2', 'style' => 'normal', 'weight_min' => 100.0, 'weight_max' => 900.0], $loaded['faces'][0]);
            test_assert_same($font, $loaded['files']['fonts/' . $sha . '.woff2']);
            test_assert_same($notice, $loaded['files']['fonts/' . hash('sha256', $notice) . '.txt']);
            $extraEntries = [];
            try {
                for ($i = 0; $i < 128; $i++) {
                    $extra = $dir . '/fixture-note-' . $i . '.txt';
                    file_put_contents($extra, 'Fixture note');
                    $extraEntries[] = $extra;
                }
                test_assert_throws(fn () => $reader->load('fixture-font'), RuntimeException::class, 'entry limit');
            } finally {
                foreach ($extraEntries as $extra) unlink($extra);
            }
            test_assert_same($loaded, $reader->load('fixture-font'));
            foreach (['file' => '../outside.woff2', 'css_style' => 'normal; background:red', 'bytes' => 2097153,
                      'weight_min' => '400', 'weight_max' => 1001, 'source_sha256' => './other'] as $key => $value) {
                $bad = $manifest;
                $bad['faces'][0][$key] = $value;
                $write($bad);
                test_assert_throws(fn () => $reader->load('fixture-font'), RuntimeException::class);
            }
            $bad = $manifest;
            $bad['faces'][] = $bad['faces'][0];
            $write($bad);
            test_assert_throws(fn () => $reader->load('fixture-font'), RuntimeException::class);
            $write($manifest);
            file_put_contents($fontPath, substr_replace($font, 'e', -1));
            test_assert_throws(fn () => $reader->load('fixture-font'), RuntimeException::class);
            file_put_contents($fontPath, $font);
            file_put_contents($noticePath, 'Incorrect license');
            test_assert_throws(fn () => $reader->load('fixture-font'), RuntimeException::class);
            file_put_contents($noticePath, $notice);
            unlink($fontPath);
            symlink($noticePath, $fontPath);
            test_assert_throws(fn () => $reader->load('fixture-font'), RuntimeException::class);
            symlink($dir, $root . '/other-font');
            test_assert_throws(fn () => $reader->load('other-font'), RuntimeException::class);
        } finally {
            foreach ([$root . '/other-font', $manifestPath, $fontPath, $noticePath] as $file) {
                if (is_link($file) || is_file($file)) unlink($file);
            }
            rmdir($dir);
            rmdir($root);
        }
    },
];
