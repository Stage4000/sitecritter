<?php

declare(strict_types=1);

use App\View\StoreSavedQuoteView;

return [
    'named saved quote views preserve exact recorded amounts and selected list context' => static function (): void {
        $links = ['productsPath' => '/services/10/store/products', 'quotesPath' => '/services/10/store/quotes'];
        $actor = ['roles' => ['customer']];
        $quote = [
            'id' => 18, 'product_name' => 'Fixture product', 'variant_name' => null, 'sku' => 'SKU-A', 'quantity' => 2,
            'currency' => 'USD', 'unit_price_minor' => '4503599627370497', 'subtotal_minor' => '9007199254740994',
            'created_at' => '2026-12-12 10:00:00', 'current_product_id' => null, 'current_variant_id' => null,
        ];
        $context = ['website' => ['name' => 'Fixture website'], 'canEdit' => true];
        $suffix = '?saved_from=2026-12-01';
        $list = StoreSavedQuoteView::indexBody(10, $actor, $context + ['drafts' => [$quote], 'quoteResultTotal' => 1],
            $links, $suffix, '', null, false, false, '2026-12-01', '');
        test_assert_true(str_contains($list, '90071992547409.94 USD'));
        test_assert_true(str_contains($list, '/services/10/store/quotes/18' . $suffix));
        $detail = StoreSavedQuoteView::detailBody(10, $actor, $context + ['draft' => $quote], $links, $suffix, null);
        test_assert_true(str_contains($detail, '45035996273704.97 USD'));
        test_assert_true(str_contains($detail, '90071992547409.94 USD'));
        test_assert_true(str_contains($detail, '/services/10/store/quotes' . $suffix));
        test_assert_true(str_contains($detail, 'The original item is not available'));
    },
];
