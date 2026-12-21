<?php

declare(strict_types=1);

use Tests\Support\StoreCatalogPublicationFixture;

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/StoreCatalogPublicationFixture.php';

$store = new StoreCatalogPublicationFixture();
try {
    $read = static function () use ($store): array {
        [$status, , $body] = $store->dispatch('GET', '/services/10/store/publication', [], ['for' => 'builder-destinations']);
        test_assert_same(200, $status);
        return json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    };
    $empty = $read();
    $published = $store->publish([100, 101, 102]);
    $store->pdo->exec("UPDATE website_store_products SET name='Pending name', price_usd='19.95', revision=revision+1 WHERE id=100");
    $first = $read();
    $store->actor = null;
    $root = '/store/' . $published['key'];
    [$status, , $product] = $store->dispatch('GET', $root . '/products/100');
    test_assert_same(200, $status);
    [$status, $headers, $image] = $store->dispatch('GET', $first['catalog']['products'][0]['photo']);
    test_assert_same(200, $status);
    test_assert_same('image/png', $headers['Content-Type']);
    $store->actor = 1;
    $store->publish([101, 102], 1);
    $second = $read();
    $store->service()->withdraw(1, 10, 1, 2, true);
    $withdrawn = $read();
    echo json_encode(compact('empty', 'first', 'second', 'withdrawn', 'product') + [
        'photo' => base64_encode($image),
    ], JSON_THROW_ON_ERROR);
} finally { $store->close(); }
