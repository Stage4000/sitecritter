<?php

declare(strict_types=1);

use Tests\Support\StoreCatalogPublicationFixture;

require_once dirname(__DIR__) . '/Support/StoreCatalogPublicationFixture.php';

return [
    'a product without options can start an estimate bound to the exact published revision' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $publication = $f->publish([102]);
            $base = '/store/' . $publication['key'];
            $version = (string)$f->service()->publicCatalog($publication['key'])['publication']['revision'];
            $f->actor = null;
            [$code,,$product] = $f->dispatch('GET',$base . '/products/102');
            test_assert_same(200,$code);
            test_assert_true(str_contains($product,'method="get" action="' . $base . '/list"'));
            test_assert_true(str_contains($product,'name="version" value="' . $version . '"'));
            test_assert_true(str_contains($product,'name="qty[102]" value="1"'));
            test_assert_true(!str_contains($product,'name="choice[102]"'));
            [$status,,$estimate] = $f->dispatch('GET',$base . '/list',[],['version'=>$version,'qty'=>[102=>'1']]);
            test_assert_same(200,$status);
            test_assert_true(str_contains($estimate,'Merchandise subtotal: 99999999.99 USD'));
        } finally { $f->close(); }
    },
    'public shopping list uses only immutable approved catalog prices and exact cents without mutation' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $publication = $f->publish([100,101,102]);
            $path = '/store/' . $publication['key'] . '/list';
            $version = (string)$f->service()->publicCatalog($publication['key'])['publication']['revision'];
            $f->actor = null;
            $before = [$f->rows('store_catalog_publications'), $f->rows('store_catalog_publication_media'), $f->rows('audit_logs')];
            $query = ['version'=>$version, 'qty'=>[100=>'2',101=>'1',102=>'99'], 'choice'=>[100=>'200']];
            [$status,$headers,$body] = $f->dispatch('GET',$path,[],$query);
            test_assert_same(200,$status);
            test_assert_true(str_contains($body, 'alt="Authored &lt;bowl&gt; photo"'));
            test_assert_true(str_contains($body, 'class="product-photo" src="' . '/store/' . $publication['key'] . '/media/'));
            foreach (['Option &lt;200&gt;', 'Quantity: 2', 'Merchandise subtotal: 9900000023.69 USD', '12.34 USD each for any listed option',
                '0.00 USD', 'No payment is taken', 'value="99"'] as $text) {
                test_assert_true(str_contains($body,$text), 'Expected shopping list text ' . $text);
            }
            foreach (['PRIVATE','/uploads/','/services/','/admin','_csrf','<script','method="post"','stock_quantity'] as $text) {
                test_assert_true(!str_contains($body,$text));
            }
            test_assert_same('noindex, nofollow',$headers['X-Robots-Tag']);
            test_assert_true(str_contains($headers['Cache-Control'],'no-store'));
            [$head,$headHeaders,$empty] = $f->dispatch('HEAD',$path,[],$query);
            test_assert_same($status,$head);
            test_assert_same($headers,$headHeaders);
            test_assert_same('', $empty);
            [$exportStatus,$exportHeaders,$note] = $f->dispatch('GET',$path,[],['download'=>'1']+$query);
            test_assert_same(200,$exportStatus);
            test_assert_same('text/plain; charset=utf-8',$exportHeaders['Content-Type']);
            test_assert_same('attachment; filename="sitecritter-shopping-estimate.txt"',$exportHeaders['Content-Disposition']);
            foreach (['Quantity: 2','Option: Option <200>','Merchandise subtotal: 9900000023.69 USD','No order was placed'] as $text) {
                test_assert_true(str_contains($note,$text));
            }
            test_assert_true(!str_contains($note,'PRIVATE') && !str_contains($note,'/uploads/'));
            test_assert_same([200,$exportHeaders,''],$f->dispatch('HEAD',$path,[],['download'=>'1']+$query));
            $variantOnly = ['version'=>$version, 'qty'=>[100=>'2'], 'choice'=>[100=>'200']];
            [$variantCode,,$variantBody] = $f->dispatch('GET',$path,[],$variantOnly);
            test_assert_same(200,$variantCode);
            test_assert_true(str_contains($variantBody,'Merchandise subtotal: 24.68 USD'));
            $f->pdo->exec("UPDATE website_store_products SET name='PRIVATE_FUTURE',price_usd=1.00,revision=2 WHERE id IN (100,102)");
            test_assert_same($variantBody,$f->dispatch('GET',$path,[],$variantOnly)[2]);
            test_assert_same($body,$f->dispatch('GET',$path,[],$query)[2]);
            test_assert_same(0,$f->identityRefreshes);
            test_assert_same($before,[$f->rows('store_catalog_publications'), $f->rows('store_catalog_publication_media'), $f->rows('audit_logs')]);
        } finally { $f->close(); }
    },
    'Removing a public estimate line preserves other edits and never accepts another revision or invisible product' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $public = $f->publish([100, 102]);
            $path = '/store/' . $public['key'] . '/list';
            $version = (string) $f->service()->publicCatalog($public['key'])['publication']['revision'];
            $f->actor = null;
            $before = [$f->rows('store_catalog_publications'), $f->rows('audit_logs')];
            $input = ['version' => $version, 'qty' => [100 => '4', 102 => '2'], 'choice' => [100 => '200']];
            $get = static fn (array $extra): array => $f->dispatch('GET', $path, [], $extra + $input);
            [$status, $headers, $body] = $get(['remove' => '102']);
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            test_assert_true(str_contains($body, 'Merchandise subtotal: 49.36 USD'));
            test_assert_true(str_contains($body, 'Quantity: 4 · Option &lt;200&gt;'));
            test_assert_true(str_contains($body, 'href="#choice-100"'));
            test_assert_true(!str_contains($body, 'name="remove" value="102"'));
            test_assert_true(!str_contains($body, 'qty%5B102%5D'));
            [$status, , $noOption] = $get(['remove' => '100']);
            test_assert_same(200, $status);
            test_assert_true(str_contains($noOption, 'Merchandise subtotal: 199999999.98 USD'));
            test_assert_true(!str_contains($noOption, 'value="200" selected'));
            test_assert_true(str_contains($noOption, 'href="#qty-102"'));
            foreach (['', '0', '0100', '101', '-1', '100.0', ['100'], str_repeat('9', 19)] as $invalid) {
                test_assert_same(422, $get(['remove' => $invalid])[0]);
            }
            test_assert_same(422, $get(['remove' => '102', 'qty' => [100 => '1']])[0]);
            test_assert_same(422, $get(['remove' => '100', 'choice' => [100 => '9999']])[0]);
            test_assert_same(422, $get(['remove' => '102', 'qty' => [102 => '100']])[0]);
            test_assert_same(422, $get(['remove' => '102', 'download' => '1'])[0]);
            test_assert_same(409, $get(['remove' => '102', 'version' => '0'])[0]);
            test_assert_same(0, $f->identityRefreshes);
            test_assert_same($before, [$f->rows('store_catalog_publications'), $f->rows('audit_logs')]);
        } finally {
            $f->close();
        }
    },
    'public shopping list retains valid choices on a missing option, refuses invalid and foreign input, and fences stale revisions' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $publication = $f->publish([100,101,102]);
            $path = '/store/' . $publication['key'] . '/list';
            $version = (string)$f->service()->publicCatalog($publication['key'])['publication']['revision'];
            $f->actor = null;
            [$code,,$missing] = $f->dispatch('GET',$path,[],['version'=>$version,'qty'=>[100=>'2',102=>'3']]);
            test_assert_same(422,$code);
            test_assert_true(str_contains($missing,'href="#choice-100"'));
            test_assert_true(str_contains($missing,'value="3"'));
            test_assert_true(!str_contains($missing,'Your merchandise estimate'));
            foreach ([['qty'=>[105=>'1']],['qty'=>[102=>'100']],['qty'=>[102=>['1']]],
                ['qty'=>[102=>'1'],'choice'=>[102=>'200']],['qty'=>[100=>'1'],'choice'=>[100=>'999999']]] as $input) {
                test_assert_same(422,$f->dispatch('GET',$path,[],['version'=>$version]+$input)[0]);
            }
            [$code,,$stale] = $f->dispatch('GET',$path,[],['version'=>(string)((int)$version + 1),'qty'=>[102=>'3']]);
            test_assert_same(409,$code);
            test_assert_true(str_contains($stale,'catalog version changed'));
            test_assert_true(!str_contains($stale,'Your merchandise estimate'));
            test_assert_true(!str_contains($stale,'value="3"'));
            $download = ['download'=>'1','version'=>$version];
            foreach ([
                [$download,422],
                [['download'=>['1'],'version'=>$version,'qty'=>[102=>'1']],422],
                [$download+['qty'=>[100=>'2']],422],
                [['download'=>'1','version'=>(string)((int)$version+1),'qty'=>[102=>'1']],409],
            ] as [$request,$expected]) {
                [$result,$headers,$text] = $f->dispatch('GET',$path,[],$request);
                test_assert_same($expected,$result);
                test_assert_true(!isset($headers['Content-Disposition']) && !str_contains($text,'Download estimate (text)'));
            }
            $f->service()->withdraw(1,10,1,(int)$version,true);
            test_assert_same(404,$f->dispatch('GET',$path,[],['version'=>$version,'qty'=>[102=>'1']])[0]);
            test_assert_same(404,$f->dispatch('HEAD',$path)[0]);
        } finally { $f->close(); }
    },
];
