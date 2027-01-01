<?php
declare(strict_types=1);

use Tests\Support\StoreCatalogPublicationFixture;

require_once dirname(__DIR__) . '/Support/StoreCatalogPublicationFixture.php';

return [
    'Builder link helper exposes only an authorized existing public catalog without mutating the draft or publication' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $route = '/services/10/store/publication';
            $query = ['for'=>'builder-link'];
            [$status,,$body] = $f->dispatch('GET',$route,[],$query);
            test_assert_same(200,$status);
            test_assert_true(str_contains($body,'No published catalog link is available'));
            test_assert_same([],$f->rows('store_catalog_publications'));
            $prepare = $f->service()->review(1,10,1,[100],0);
            $key = $prepare['publication']['key'];
            [$status,,$body] = $f->dispatch('GET',$route,[],$query);
            test_assert_same(200,$status);
            test_assert_true(!str_contains($body,$key),'A private preview key must not be offered as a public destination.');
            $f->service()->publish(1,10,1,[100],0,$prepare['fingerprint'],true);
            $before = [$f->rows('store_catalog_publications'),$f->rows('store_catalog_publication_media'),$f->rows('audit_logs')];
            [$status,$headers,$body] = $f->dispatch('GET',$route,[],$query+['service'=>'12','url'=>'https://foreign.invalid']);
            test_assert_same(200,$status);
            test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            test_assert_same('no-referrer',$headers['Referrer-Policy']);
            test_assert_same('noindex, nofollow',$headers['X-Robots-Tag']);
            test_assert_true(str_contains($body,'id="builder-approved-store-address" type="text" inputmode="url" readonly'));
            test_assert_true(str_contains($body,'/store/'.$key));
            test_assert_true(!str_contains($body,'foreign.invalid')&&!str_contains($body,$prepare['fingerprint']));
            test_assert_same($before,[$f->rows('store_catalog_publications'),$f->rows('store_catalog_publication_media'),$f->rows('audit_logs')]);
            $f->actor=null;
            [$denied,,$deniedBody] = $f->dispatch('GET',$route,[],$query);
            test_assert_true(in_array($denied,[302,403],true));
            test_assert_true(!str_contains($deniedBody,$key));
            $f->actor=2;
            [$foreign,,$foreignBody] = $f->dispatch('GET',$route,[],$query);
            test_assert_true(in_array($foreign,[403,404],true));
            test_assert_true(!str_contains($foreignBody,$key));
        } finally { $f->close(); }
    },
    'Builder product links are scoped to the published revision and track replacement, holds and withdrawal' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $owner = '/services/10/store/publication';
            $query = ['for' => 'builder-link', 'id' => '102', 'url' => 'https://foreign.invalid'];
            $saved = $f->publish([100, 101]);
            $key = $saved['key'];
            $address = 'https://panel.example.invalid/store/' . $key;
            $f->pdo->exec("UPDATE website_store_products SET name='PRIVATE_CHANGED',price_usd='55.55',revision=revision+1 WHERE id=100");
            $read = static fn (): array => $f->dispatch('GET', $owner, [], $query);
            [$status, , $body] = $read();
            test_assert_same(200, $status);
            foreach (['/list', '/products/100', '/products/101'] as $suffix) {
                test_assert_true(str_contains($body, 'href="' . $address . $suffix . '"'));
                test_assert_true(str_contains($body, 'readonly value="' . $address . $suffix . '"'));
            }
            test_assert_true(str_contains($body, 'Handmade &lt;bowl&gt;'));
            test_assert_true(str_contains($body, '$12.34 USD'));
            foreach (['PRIVATE_CHANGED', '55.55 USD', 'foreign.invalid', '/products/102', 'PRIVATE_SKU', 'PRIVATE_LIBRARY'] as $absent) {
                test_assert_true(!str_contains($body, $absent), $absent);
            }
            $f->actor = 2;
            [$denied, , $private] = $read();
            test_assert_true(in_array($denied, [403, 404], true));
            test_assert_true(!str_contains($private, $key) && !str_contains($private, 'Handmade'));
            $f->actor = 1;
            $replacement = $f->service()->review(1, 10, 1, [102], 1);
            test_assert_true(!str_contains($read()[2], '/products/102'));
            $f->service()->publish(1, 10, 1, [102], 1, $replacement['fingerprint'], true);
            $new = $read()[2];
            test_assert_true(str_contains($new, $address . '/products/102'));
            test_assert_true(!str_contains($new, '/products/100') && !str_contains($new, '/products/101'));
            $f->pdo->exec("UPDATE services SET parent_hold_service_id=11 WHERE id=10");
            test_assert_true(!str_contains($read()[2], $key));
            test_assert_true(!str_contains($f->dispatch('GET', $owner)[2], 'href="' . $address . '"'));
            $f->pdo->exec("UPDATE services SET parent_hold_service_id=NULL WHERE id=10");
            test_assert_true(str_contains($read()[2], $address . '/products/102'));
            $f->service()->withdraw(1, 10, 1, 2, true);
            test_assert_true(!str_contains($read()[2], $key));
        } finally { $f->close(); }
    },
    'Owner never offers a visitor link for a saved copy with an unverified publication receipt' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $route = '/services/10/store/publication';
            $saved = $f->publish();
            $f->pdo->exec("UPDATE store_catalog_publications SET last_fingerprint='invalid' WHERE website_id=20");
            $before = $f->rows('store_catalog_publications');
            [$status, , $body] = $f->dispatch('GET', $route);
            test_assert_same(200, $status);
            test_assert_true(str_contains($body, 'We couldn’t verify this copy'));
            test_assert_true(str_contains($body, 'Withdraw public catalog'));
            test_assert_true(!str_contains($body, '/store/' . $saved['key']));
            test_assert_true(!str_contains($f->dispatch('GET', $route, [], ['for'=>'builder-link'])[2], $saved['key']));
            $f->actor = null;
            test_assert_same(404, $f->dispatch('GET', '/store/' . $saved['key'])[0]);
            test_assert_same($before, $f->rows('store_catalog_publications'));
        } finally { $f->close(); }
    },
    'Builder link withholds paused, corrupted and withdrawn public destinations' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $p = $f->publish();
            $route = '/services/10/store/publication';
            $query = ['for'=>'builder-link'];
            $read = static fn (): array => $f->dispatch('GET',$route,[],$query);
            $f->pdo->exec("UPDATE services SET status='suspended' WHERE id=10");
            [$status,,$body] = $read();
            test_assert_same(200,$status);
            test_assert_true(!str_contains($body,$p['key']));
            $f->pdo->exec("UPDATE services SET status='active' WHERE id=10");
            test_assert_true(str_contains($read()[2],$p['key']));
            $f->pdo->exec("UPDATE store_catalog_publications SET snapshot_sha256='".str_repeat('f',64)."'");
            test_assert_true(!str_contains($read()[2],$p['key']));
            $f->service()->withdraw(1,10,1,1,true);
            [$status,,$body] = $read();
            test_assert_same(200,$status);
            test_assert_true(str_contains($body,'No published catalog link is available')&&!str_contains($body,$p['key']));
        } finally { $f->close(); }
    },
];
