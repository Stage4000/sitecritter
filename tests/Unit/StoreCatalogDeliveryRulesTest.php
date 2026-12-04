<?php

declare(strict_types=1);

use App\Services\StoreCatalogQuery;
use App\Services\StoreCatalogUrls;

return [
    'Public catalog addresses are pinned to verified application origins and canonical approved media paths' => static function (): void {
        $key = str_repeat('a', 32);
        $sha = str_repeat('b', 64);
        test_assert_same('https://test.sitecritter.com/store/' . $key, StoreCatalogUrls::publicUrl('https://test.sitecritter.com/', $key));
        test_assert_same('/store/' . $key . '/media/' . $sha . '.png', StoreCatalogUrls::mediaPath($key, $sha, 'png'));
        foreach (['https://owner:secret@example.invalid', 'https://example.invalid/?return=https://other.invalid', 'https://example.invalid/path',
            'http://example.invalid', '//example.invalid', 'https://example.invalid#fragment', "https://example.invalid\r\nHost:other.invalid"] as $origin) {
            test_assert_throws(fn () => StoreCatalogUrls::publicUrl($origin, $key), InvalidArgumentException::class);
        }
        foreach ([['../' . $key, $sha, 'png'], [$key, '../' . $sha, 'png'], [$key, strtoupper($sha), 'png'],
            [$key, $sha, 'svg'], [$key, $sha, 'png/../../secret']] as [$publication, $digest, $extension]) {
            test_assert_throws(fn () => StoreCatalogUrls::mediaPath($publication, $digest, $extension), InvalidArgumentException::class);
        }
    },
    'Native catalog search accepts bounded literal Unicode names and refuses malformed search or page fallbacks' => static function (): void {
        test_assert_same(['q' => 'Ω bolts', 'page' => 1], StoreCatalogQuery::normalize('  Ω bolts  ', null));
        test_assert_same(['q' => str_repeat('🙂', 120), 'page' => 5], StoreCatalogQuery::normalize(str_repeat('🙂', 120), '5'));
        foreach ([['q', '0'], ['q', '6'], ['q', '01'], ['q', []], ['q', true], ['q', 1.0],
            [str_repeat('🙂', 121), 1], [[1], 1], ["broken\xff", 1], ["name\nheader", 1]] as [$q, $page]) {
            test_assert_throws(fn () => StoreCatalogQuery::normalize($q, $page), InvalidArgumentException::class);
        }
    },
];
