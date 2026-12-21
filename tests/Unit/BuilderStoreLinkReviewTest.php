<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderLinkReview;
use App\Services\BuilderStoreLinkReview;
use App\Services\StoreCatalogUrls;
use Tests\Support\StoreCatalogPublicationFixture;

require_once dirname(__DIR__) . '/Support/StoreCatalogPublicationFixture.php';

return [
    'A fresh owner review names removed Store products and the saved blocks to repair' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $store = $f->publish([100, 101]);
            $base = StoreCatalogUrls::publicUrl($f->app->config('url'), $store['key']);
            $storeReview = new BuilderStoreLinkReview($f->app);
            $links = new BuilderLinkReview($f->app->managedContentPaths());
            $schema = ['version' => BuilderBlockStack::VERSION, 'sections' => [
                ['type' => 'cta'], ['type' => 'cta', 'draft_only' => true], ['type' => 'cta'],
            ]];
            $pages = [['id' => 55, 'title' => 'Offers', 'slug' => '/', 'current_content_json' => json_encode($schema, JSON_THROW_ON_ERROR)]];
            $render = static fn (): string => '<section data-builder-block data-link-block="0">'
                . '<a href="' . $base . '/products/100">First product</a>'
                . '<a href="' . $base . '/products/100">Same product in the same block</a></section>'
                . '<section data-builder-block data-link-block="1">'
                . '<a href="' . $base . '/products/100">First product again in another block</a>'
                . '<a href="' . $base . '/products/101">Second product</a>'
                . '<a href="' . $base . '">Store catalog</a>'
                . '<a href="' . $base . '/list">Shopping list</a>'
                . '<a href="https://elsewhere.invalid/store/' . $store['key'] . '/products/100">External Store</a>'
                . '<a href="https://panel.example.invalid/store/' . str_repeat('a', 32) . '/products/100">Another Store</a>'
                . '</section>';
            $scan = static fn (): array => $links->review(10, $pages, ['customer.example.invalid'], '', $render, $storeReview->forOwner(1, 10, 1));
            test_assert_same([], $scan()['issues']);
            $f->pdo->exec("UPDATE website_store_products SET name='Private Store edit',available=0,revision=revision+1 WHERE id=100");
            test_assert_same([], $scan()['issues']);
            $f->publish([101], 1);
            $path = '/store/' . $store['key'];
            $f->actor = null;
            test_assert_same(404, $f->dispatch('GET', $path . '/products/100')[0]);
            test_assert_same(200, $f->dispatch('GET', $path . '/products/101')[0]);
            $f->actor = 1;
            $before = [$f->rows('store_catalog_publications'), $f->rows('store_catalog_publication_media'), $f->rows('audit_logs')];
            $f->pdo->exec('PRAGMA query_only = ON');
            $result = $scan();
            test_assert_same([], $result['errors']);
            test_assert_true($result['complete']);
            test_assert_same([[1, 3]], array_values($result['positions']));
            test_assert_same(array_fill(0, 2, $base . '/products/100'), array_column($result['issues'], 'destination'), 'One warning for each distinct repairable block.');
            test_assert_same([55, 55], array_column($result['issues'], 'page_id'));
            test_assert_same([1, 3], array_column($result['issues'], 'block'));
            test_assert_same(['First product', 'First product again in another block'], array_column($result['issues'], 'label'));
            test_assert_same(array_fill(0, 2, BuilderStoreLinkReview::REMOVED), array_column($result['issues'], 'reason'));
            test_assert_same([], $links->review(10, $pages, ['customer.example.invalid'], '', $render)['issues']);
            test_assert_same($before, [$f->rows('store_catalog_publications'), $f->rows('store_catalog_publication_media'), $f->rows('audit_logs')]);
            $f->pdo->exec('PRAGMA query_only = OFF');
            $f->service()->withdraw(1, 10, 1, 2, true);
            $result = $scan();
            test_assert_same(array_fill(0, 5, BuilderStoreLinkReview::WITHDRAWN), array_column($result['issues'], 'reason'));
            test_assert_same([1, 3, 3, 3, 3], array_column($result['issues'], 'block'));
            test_assert_same([], $result['errors']);
        } finally { $f->close(); }
    },
    'Repeated Store advisories retain the report limit across blocks' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $store = $f->publish([100]);
            $base = StoreCatalogUrls::publicUrl($f->app->config('url'), $store['key']);
            $links = new BuilderLinkReview($f->app->managedContentPaths());
            $schema = json_encode(['version' => BuilderBlockStack::VERSION,
                'sections' => array_fill(0, 2, ['type' => 'cta'])], JSON_THROW_ON_ERROR);
            $pages = [['id' => 55, 'title' => 'Offers', 'slug' => '/', 'current_content_json' => $schema]];
            $buttons = '';
            foreach (range(101, 151) as $id) {
                $buttons .= '<a href="' . $base . '/products/' . $id . '">Product ' . $id . '</a>';
            }
            $html = '<section data-builder-block data-link-block="0">' . $buttons . '</section>'
                . '<section data-builder-block data-link-block="1">' . $buttons . '</section>';
            $report = $links->review(10, $pages, ['customer.example.invalid'], '', static fn (): string => $html,
                (new BuilderStoreLinkReview($f->app))->forOwner(1, 10, 1));
            test_assert_same(100, count($report['issues']));
            test_assert_same([1, 2], array_column(array_slice($report['issues'], -2), 'block'));
            test_assert_same(['Only the first 100 link issues are shown.'], $report['errors']);
            test_assert_same(false, $report['complete']);
        } finally { $f->close(); }
    },
    'Store advisory does not classify arbitrary, foreign or unverified destinations' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $store = $f->publish([100]);
            $base = StoreCatalogUrls::publicUrl($f->app->config('url'), $store['key']);
            $checker = new BuilderStoreLinkReview($f->app);
            $link = $checker->forOwner(1, 10, 1);
            foreach ([$base . '/products/100/extra', $base . '/products/100?overridden=1', $base . '/PRODUCTS/100',
                '/store/' . $store['key'], 'https://panel.example.invalid.other.invalid/store/' . $store['key']] as $other) {
                test_assert_same(null, $link($other));
            }
            test_assert_same(true, $link($base . '/products/100'));
            test_assert_same(null, ($checker->forOwner(2, 10, 2))($base));
            test_assert_same(null, ($checker->forOwner(1, 12, 1))($base));
            $f->pdo->exec("UPDATE store_catalog_publications SET snapshot_sha256='" . str_repeat('f', 64) . "'");
            test_assert_same(null, ($checker->forOwner(1, 10, 1))($base . '/products/100'));
            $_SESSION['impersonated_customer'] = 1;
            $f->actor = 3;
            test_assert_same(null, ($checker->forOwner(1, 10, 3))($base));
        } finally { $f->close(); }
    },
];
