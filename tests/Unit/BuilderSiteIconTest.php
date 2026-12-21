<?php

declare(strict_types=1);

use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteIcon;
use App\Services\BuilderSiteStyles;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Site icons allow only recognized marks or a fixed square of canonical visible pixels' => static function (): void {
        $defaults = BuilderSiteStyles::forEditor([]);
        $letters = ['type' => 'initials', 'value' => 'É7', 'shape' => 'soft', 'color' => 'accent'];
        $pixels = str_repeat("\x11\x22\x33\xff", 4096);
        $picture = ['type' => 'picture', 'value' => base64_encode($pixels)];
        $invalid = [null, false, '', [], $letters + ['script' => true], $picture + ['shape' => 'square'],
            ['type' => 'picture', 'value' => base64_encode(str_repeat("\0", 16384))],
            ['type' => 'picture', 'value' => base64_encode(substr($pixels, 1))],
            ['type' => 'picture', 'value' => base64_encode($pixels . 'a')],
            ['type' => 'picture', 'value' => substr($picture['value'], 0, -3) . 'x=='],
            ['type' => 'picture', 'value' => 'data:image/svg+xml,<svg/>'],
        ];
        foreach ([
            ['type' => 'url'], ['value' => ''], ['value' => 'abc'], ['value' => '♥'], ['value' => "A\n"],
            ['value' => '<>'], ['value' => 3], ['value' => ['symbol']], ['shape' => 'oval'], ['color' => '#123'],
            ['color' => 'url(foo)'], ['type' => 'symbol', 'value' => 'unknown'], ['type' => 'symbol', 'value' => '../sun'],
        ] as $change) {
            $invalid[] = $change + $letters;
        }
        foreach ($invalid as $icon) {
            test_assert_same(null, BuilderSiteIcon::stored($icon));
            $json = json_encode($defaults + ['icon' => $icon], JSON_THROW_ON_ERROR);
            test_assert_throws(static fn () => BuilderSiteStyles::fromRequest($json), InvalidArgumentException::class);
        }
        test_assert_throws(static fn () => BuilderSiteStyles::fromRequest(str_repeat(' ', 1024) . json_encode($defaults)), InvalidArgumentException::class);
        foreach ([$letters, $picture, ['type' => 'picture', 'value' => base64_encode(str_repeat("\xff", 16384))]] as $icon) {
            $theme = new stdClass();
            BuilderSiteStyles::fromRequest(json_encode($defaults + ['icon' => $icon], JSON_THROW_ON_ERROR))->apply($theme);
            test_assert_same($icon, BuilderSiteStyles::forEditor((array) $theme)['icon']);
        }
    },
    'Site icon symbols use the same artwork at selection and release and initials preserve Unicode' => static function (): void {
        $contrast = static fn (string $color) => $color === '#ffffff' ? '#000' : '#fff';
        $symbol = ['type' => 'symbol', 'shape' => 'circle', 'color' => 'accent'];
        test_assert_same('', BuilderSiteIcon::tag(null, '#fff', $contrast));
        test_assert_same('', BuilderSiteIcon::tag($symbol + ['value' => '<path/>'], '#fff', $contrast));
        foreach (BuilderSiteIcon::SYMBOLS as $name => $path) {
            $html = BuilderSiteIcon::tag($symbol + ['value' => $name], '#fff', $contrast);
            test_assert_same(1, preg_match('~href="data:image/svg\+xml;base64,([^"]+)"~', $html, $match));
            $svg = base64_decode($match[1], true);
            test_assert_true(str_contains($svg, 'rx="32" fill="#ffffff"'));
            test_assert_true(str_contains($svg, '<g fill="#000">'));
            test_assert_true(str_contains($svg, 'd="' . $path . '"'));
        }
        $icon = ['type' => 'initials', 'value' => '東京', 'shape' => 'square', 'color' => '#113355'];
        $html = BuilderSiteIcon::tag($icon, '#fff', $contrast);
        test_assert_same(1, preg_match('~base64,([^"]+)"~', $html, $match));
        $svg = base64_decode($match[1], true);
        test_assert_true(str_contains($svg, 'rx="0" fill="#113355"'));
        test_assert_true(str_contains($svg, '<g fill="#fff">'));
        test_assert_true(str_contains($svg, '>東京</text>'));
    },
    'Icon edits survive settings, isolate stale writes and change all visitor pages only at checked publication' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $fixture->publish();
            $selected = $fixture->publication->selectedDelivery(1, 10);
            $editor = new BuilderSiteDesignEditor($app);
            $read = static fn () => $editor->read(1, 1, 10, '1:1:10:20', 'styles');
            $save = static fn (string $version, array $draft) => $editor->save(1, 1, 10, '1:1:10:20', $version,
                BuilderSiteStyles::fromRequest(json_encode($draft, JSON_THROW_ON_ERROR)), static function (): void {});
            $before = $read();
            test_assert_true(!isset($before['design']['icon']));
            $pixels = str_repeat("\x11\x22\x33\xff\xff\x66\x77\x80", 2048);
            $icon = ['type' => 'picture', 'value' => base64_encode($pixels)];
            $design = $before['design'] + ['icon' => $icon];
            $after = $save($before['version'], $design);
            test_assert_same(false, $after['conflict']);
            test_assert_same($after, $save($before['version'], $design));
            test_assert_true($save($before['version'], $before['design'])['conflict']);
            $app->builder()->updateWebsiteSettings(1, 10, ['website_name' => $before['name']], 1);
            test_assert_same($icon, $read()['design']['icon']);
            test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
            $impact = $fixture->publication->review(1, 10)['impact'];
            test_assert_same([1 => ['icon'], 2 => ['icon']], $impact->pages);
            $fixture->publish();
            $files = $fixture->publication->selectedDelivery(1, 10)['artifact']['files'];
            foreach (['index.html', 'contact/index.html'] as $path) {
                test_assert_same(1, preg_match('~<link rel="icon" type="image/png" sizes="64x64" href="data:image/png;base64,([^"]+)">~', $files[$path], $match));
                $png = base64_decode($match[1], true);
                test_assert_same("\x89PNG\r\n\x1a\n", substr($png, 0, 8));
                test_assert_same(pack('NNCCCCC', 64, 64, 8, 6, 0, 0, 0), substr($png, 16, 13));
                $offset = 8;
                foreach (['IHDR', 'IDAT', 'IEND'] as $expected) {
                    $length = unpack('N', substr($png, $offset, 4))[1];
                    $chunk = substr($png, $offset + 4, 4 + $length);
                    test_assert_same($expected, substr($chunk, 0, 4));
                    if ($expected === 'IDAT') {
                        test_assert_same("\0" . implode("\0", str_split($pixels, 256)), gzuncompress(substr($chunk, 4)));
                    }
                    test_assert_same(pack('N', crc32($chunk)), substr($png, $offset + 8 + $length, 4));
                    $offset += 12 + $length;
                }
                test_assert_same(strlen($png), $offset);
            }
            test_assert_same(false, $save($read()['version'], $before['design'])['conflict']);
            test_assert_true(!str_contains($app->builder()->previewHtml(1, 10, 1), 'rel="icon"'));
            test_assert_same($files, $fixture->publication->selectedDelivery(1, 10)['artifact']['files']);
            test_assert_same([1 => ['icon'], 2 => ['icon']], $fixture->publication->review(1, 10)['impact']->pages);
        } finally {
            $fixture->cleanup();
        }
    },
];
