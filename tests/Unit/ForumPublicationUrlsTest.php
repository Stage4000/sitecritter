<?php

declare(strict_types=1);

use App\Services\ForumPublicationUrls;

return [
    'Public Forum links use only canonical publication and selected record identifiers' => static function (): void {
        $key = str_repeat('a1', 16);
        test_assert_same('/community/' . $key, ForumPublicationUrls::path($key));
        test_assert_same('/community/' . $key . '/categories/12', ForumPublicationUrls::path($key, 'category', 12));
        test_assert_same('/community/' . $key . '/threads/51', ForumPublicationUrls::path($key, 'thread', 51));
        foreach (['../other', strtoupper($key), str_repeat('0', 31), $key . '?customer=2'] as $invalid) {
            test_assert_throws(static fn () => ForumPublicationUrls::path($invalid), InvalidArgumentException::class);
        }
        foreach ([['category', 0], ['thread', null], ['redirect', 1]] as [$kind, $id]) {
            test_assert_throws(static fn () => ForumPublicationUrls::path($key, $kind, $id), InvalidArgumentException::class);
        }
    },
    'Visitor URL configuration rejects credentials query strings aliases and unverified external HTTP origins' => static function (): void {
        $key = str_repeat('b2', 16);
        test_assert_same('https://test.sitecritter.com/community/' . $key, ForumPublicationUrls::publicUrl('https://test.sitecritter.com/', $key));
        test_assert_same('http://localhost:8000/community/' . $key, ForumPublicationUrls::publicUrl('http://localhost:8000', $key));
        foreach ([null, ['url'], 'https://user:password@example.test', 'https://example.test?token=private',
            'https://example.test/#fragment', 'https://example.test/subpath', 'http://example.test',
            "https://example.test\r\nLocation:elsewhere", '//example.test', 'https://invalid..test'] as $invalid) {
            test_assert_throws(static fn () => ForumPublicationUrls::publicUrl($invalid, $key), InvalidArgumentException::class);
        }
    },
];
