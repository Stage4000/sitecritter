<?php
declare(strict_types=1);
return [
    'Saved quote cards expose recorded metadata and escape it without introducing actions' => static function (): void {
        $service=['id'=>10,'service_type'=>'website_hosting'];
        $website=['name'=>'Fixture store'];
        $authUser=['roles'=>['customer']];
        $canEdit=false;$workspaceSection='store';
        $productsPath='/services/10/store/products';$quotesPath='/services/10/store/quotes';
        $before=null;$nextBefore=null;
        $drafts=[['id'=>37,'product_name'=>'Saved mug','variant_name'=>'Blue','sku'=>'<b>OLD-01</b>',
            'quantity'=>2,'subtotal_minor'=>3980,'currency'=>'USD','created_at'=>'2026-12-02 12:30:00']];
        ob_start();require dirname(__DIR__,2).'/views/customer/store-quotes.php';$html=(string)ob_get_clean();
        test_assert_true(str_contains($html,'Recorded SKU: &lt;b&gt;OLD-01&lt;/b&gt; · Quantity: 2'));
        test_assert_true(!str_contains($html,'<b>OLD-01</b>'));
        test_assert_true(str_contains($html,'Saved 2026-12-02 12:30:00 (recorded time)'));
        test_assert_true(str_contains($html,'39.80 USD'));
        test_assert_true(str_contains($html,'href="/services/10/store/quotes/37"'));
        test_assert_true(!str_contains($html,'method="post"'));
        $drafts[0]['sku']='';
        ob_start();require dirname(__DIR__,2).'/views/customer/store-quotes.php';$empty=(string)ob_get_clean();
        test_assert_true(str_contains($empty,'Recorded SKU: Not recorded · Quantity: 2'));
    },
];
