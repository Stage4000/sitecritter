<?php

declare(strict_types=1);

use App\Services\PixabayService;

return [
    'pixabay service reports configuration error when api key is missing' => static function (): void {
        test_assert_true(class_exists(PixabayService::class), 'PixabayService class is missing.');

        $service = PixabayService::fromConfig([]);
        $result = $service->search('landscape');

        test_assert_same('landscape', $result['query']);
        test_assert_same([], $result['results']);
        test_assert_true((string) $result['error'] !== '');
    },
    'pixabay service parses search hits from injected http client' => static function (): void {
        test_assert_true(class_exists(PixabayService::class), 'PixabayService class is missing.');

        $service = new PixabayService(
            'test-key',
            'https://pixabay.com/api/',
            static function (string $method, string $url, array $headers, string $body): array {
                return [
                    'status' => 200,
                    'body' => json_encode([
                        'hits' => [
                            [
                                'id' => 101,
                                'pageURL' => 'https://pixabay.com/photos/forest-101/',
                                'previewURL' => 'https://cdn.pixabay.test/preview-forest.jpg',
                                'webformatURL' => 'https://cdn.pixabay.test/webformat-forest.jpg',
                                'largeImageURL' => 'https://cdn.pixabay.test/large-forest.jpg',
                                'user' => 'demo-user',
                                'tags' => 'forest, trees',
                                'imageWidth' => 1920,
                                'imageHeight' => 1080,
                            ],
                        ],
                    ], JSON_THROW_ON_ERROR),
                ];
            }
        );

        $result = $service->search('forest');

        test_assert_same('forest', $result['query']);
        test_assert_same(null, $result['error']);
        test_assert_count(1, $result['results']);
        test_assert_same(101, $result['results'][0]['id']);
        test_assert_same('https://cdn.pixabay.test/large-forest.jpg', $result['results'][0]['url']);
    },
    'pixabay service returns an error when provider request fails' => static function (): void {
        test_assert_true(class_exists(PixabayService::class), 'PixabayService class is missing.');

        $service = new PixabayService(
            'test-key',
            'https://pixabay.com/api/',
            static function (string $method, string $url, array $headers, string $body): array {
                return [
                    'status' => 503,
                    'body' => '{"error":"temporarily unavailable"}',
                ];
            }
        );

        $result = $service->search('flowers');

        test_assert_same('flowers', $result['query']);
        test_assert_same([], $result['results']);
        test_assert_true((string) $result['error'] !== '');
    },
];
