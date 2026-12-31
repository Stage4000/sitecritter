<?php

declare(strict_types=1);

use App\Services\StoreCatalogUrls;
use Tests\Support\StoreCatalogPublicationFixture;

require_once dirname(__DIR__) . '/Support/StoreCatalogPublicationFixture.php';

return [
    'Builder Store choices are read-only and include only approved public fields and visitor routes' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $route = '/services/10/store/publication';
            $query = ['for' => 'builder-destinations', 'service' => '12', 'url' => 'https://foreign.invalid'];
            $read = static function () use ($f, $route, $query): ?array {
                [$status, $headers, $body] = $f->dispatch('GET', $route, [], $query);
                test_assert_same(200, $status);
                test_assert_same('application/json; charset=utf-8', $headers['Content-Type']);
                test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
                test_assert_same('no-referrer', $headers['Referrer-Policy']);
                test_assert_same('nosniff', $headers['X-Content-Type-Options']);
                test_assert_same('noindex, nofollow', $headers['X-Robots-Tag']);
                $response = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
                test_assert_same(['service', 'catalog'], array_keys($response));
                test_assert_same('10', $response['service']);
                return $response['catalog'];
            };
            test_assert_same(null, $read());
            test_assert_same([], $f->rows('store_catalog_publications'));
            $review = $f->review([100, 101, 102]);
            test_assert_same(null, $read());
            $key = $review['publication']['key'];
            $published = $f->publish([100, 101, 102]);
            $url = 'https://panel.example.invalid/store/' . $key;
            $f->pdo->exec("UPDATE website_store_products SET name='Private name',price_usd='17.32',available=0,revision=revision+1 WHERE id=100");
            $before = [$f->rows('store_catalog_publications'), $f->rows('store_catalog_publication_media'), $f->rows('audit_logs')];
            $media = $before[1][0];
            $photo = StoreCatalogUrls::mediaPath($key, $media['sha256'], $media['extension']);
            $catalog = $read();
            test_assert_same([
                'url' => $url, 'revision' => $published['revision'],
                'products' => [
                    ['id' => '100', 'name' => 'Handmade <bowl>', 'price' => '12.34', 'photo' => $photo],
                    ['id' => '101', 'name' => 'Catalog item 101', 'price' => '0.00', 'photo' => $photo],
                    ['id' => '102', 'name' => 'Catalog item 102', 'price' => '99999999.99', 'photo' => null],
                ],
            ], $catalog);
            $approved = $f->service()->approvedCatalogForBuilder(1, 10, 1);
            test_assert_same($url, $approved['url'] ?? null);
            test_assert_same($catalog, $approved);
            test_assert_same($before, [$f->rows('store_catalog_publications'), $f->rows('store_catalog_publication_media'), $f->rows('audit_logs')]);
            $f->actor = null;
            foreach (['', '/list', '/products/100', '/products/101', '/products/102'] as $suffix) {
                test_assert_same(200, $f->dispatch('GET', '/store/' . $key . $suffix)[0], $suffix);
            }
            test_assert_same(200, $f->dispatch('GET', $photo)[0]);
            test_assert_same(404, $f->dispatch('GET', '/store/' . $key . '/products/104')[0]);
        } finally { $f->close(); }
    },
    'Builder Store choices recheck actor, service, publication and enrollment on every read' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $published = $f->publish();
            $read = static fn (int $id = 10): array => $f->dispatch('GET', '/services/' . $id . '/store/publication', [], ['for' => 'builder-destinations']);
            $key = $published['key'];
            foreach ([null, 2, 3, 4, 5] as $actor) {
                $f->actor = $actor;
                [$status, , $body] = $read();
                test_assert_true(in_array($status, [302, 403, 404], true));
                test_assert_true(!str_contains($body, $key));
            }
            $f->actor = 1;
            test_assert_true(!str_contains($read(11)[2], $key));
            test_assert_true(!str_contains($read(12)[2], $key));
            $empty = static function () use ($read): void {
                [$status, , $body] = $read();
                test_assert_same(200, $status);
                test_assert_same(['service' => '10', 'catalog' => null], json_decode($body, true, 8, JSON_THROW_ON_ERROR));
            };
            $f->pdo->exec("UPDATE services SET status='suspended' WHERE id=10");
            $empty();
            $f->pdo->exec("UPDATE services SET status='active' WHERE id=10; UPDATE websites SET builder_enrolled=0 WHERE id=20");
            $empty();
            $f->pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');
            test_assert_true(str_contains($read()[2], $key));
            $f->publish([101], 1);
            $current = json_decode($read()[2], true, 16, JSON_THROW_ON_ERROR)['catalog'];
            test_assert_same(2, $current['revision']);
            test_assert_same(['101'], array_column($current['products'], 'id'));
            $f->pdo->exec("UPDATE store_catalog_publications SET snapshot_sha256='" . str_repeat('f', 64) . "'");
            $empty();
            $f->service()->withdraw(1, 10, 1, 2, true);
            $empty();
        } finally { $f->close(); }
    },
];
