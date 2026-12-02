<?php

declare(strict_types=1);

use App\Services\StoreQuoteText;

return [
    'Quote text preserves recorded zero and decimal amounts and private estimate limits' => static function (): void {
        $draft = ['id' => 12, 'product_name' => '<b>Recorded item</b>', 'variant_name' => null, 'sku' => '',
            'quantity' => '3', 'currency' => 'USD', 'unit_price_minor' => '10', 'subtotal_minor' => '30', 'created_at' => '2026-12-02 01:02:03'];
        $text = StoreQuoteText::render($draft);
        foreach (['SiteCritter saved quote 12', 'Item: <b>Recorded item</b>', 'Option: No option selected',
            'Recorded SKU: Not recorded', 'Quantity: 3', 'Estimated unit price: 0.10 USD',
            'Estimated item subtotal: 0.30 USD', 'Saved (recorded time): 2026-12-02 01:02:03',
            'not an order or payment receipt', 'Taxes, delivery and a final checkout total are not calculated',
            'does not reserve stock or take payment'] as $expected) {
            test_assert_true(str_contains($text, $expected), $expected);
        }
        $draft['unit_price_minor'] = 0;
        $draft['subtotal_minor'] = 0;
        $draft['variant_name'] = 'Recorded option';
        $draft['sku'] = 'OLD-SKU';
        $zero = StoreQuoteText::render($draft);
        foreach (['Option: Recorded option', 'Recorded SKU: OLD-SKU', 'Estimated unit price: 0.00 USD', 'Estimated item subtotal: 0.00 USD'] as $expected) {
            test_assert_true(str_contains($zero, $expected), $expected);
        }
    },
];
