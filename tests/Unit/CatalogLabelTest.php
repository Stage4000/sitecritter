<?php

declare(strict_types=1);

use App\Services\CatalogLabel;

return [
    'Catalog labels preserve short names, ordinary trial wording and the exact 255 character boundary' => static function (): void {
        test_assert_same('Studio - Plus', CatalogLabel::service('Studio', 'Plus'));
        test_assert_same('Trial: Studio - Plus', CatalogLabel::service('Studio', 'Plus', trial: true));
        test_assert_same('After trial - Studio / Plus', CatalogLabel::charge('Studio', 'Plus', 'After trial - '));
        $product = str_repeat('池', 250);
        test_assert_same($product . ' / AB', CatalogLabel::charge($product, 'AB'));
        $oneOver = CatalogLabel::charge($product, 'ABC');
        test_assert_same(255, mb_strlen($oneOver, 'UTF-8'));
        test_assert_true(str_ends_with($oneOver, '池 / ABC') && substr_count($oneOver, '…') === 1);
        $trial = CatalogLabel::service('Studio', $product . ' East', trial: true);
        test_assert_true(str_starts_with($trial, 'Trial: Studio - 池') && str_ends_with($trial, ' East'));
        test_assert_same(255, mb_strlen($trial, 'UTF-8'));
    },
    'Long invoice names retain graphemes, regions, tiers and the full recurring rate' => static function (): void {
        $accent = str_repeat("e\u{0301}", 110);
        $label = CatalogLabel::charge('Studio ' . $accent . ' North', 'Mail ' . $accent . ' Pro', 'Renewal - ',
            ['quantity' => 3, 'unit' => '4.17', 'total' => '12.51']);
        test_assert_true(mb_strlen($label, 'UTF-8') <= 255);
        test_assert_same(1, preg_match('/^Renewal - Studio (?:e\x{301})+…(?:e\x{301})+ North \/ Mail (?:e\x{301})+…(?:e\x{301})+ Pro /u', $label));
        test_assert_true(str_ends_with($label, ' (3 × $4.17 per inbox/month)'));
        test_assert_throws(fn() => CatalogLabel::charge('Studio', 'Mail', str_repeat('x', 251)), RuntimeException::class);
    },
];
