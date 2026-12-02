<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

return [
    'Store threshold guide is optional, decorative and absent during recovery' => static function (): void {
        with_store_products_fixture(static function (callable $send): void {
            $path = '/services/10/store/settings';
            $normal = $send('GET', $path);
            test_assert_same(200, $normal['status']);
            $html = $normal['body'];
            test_assert_same(1, preg_match('/<details\b(?=[^>]*\bid="store-stock-guide")[^>]*>(.*?)<\/details>/s', $html, $guide));
            test_assert_true(!preg_match('/<details[^>]*\sopen(?:\s|=|>)/', $guide[0]));
            test_assert_true(str_contains($guide[1], 'Help: choose a low-stock threshold'));
            test_assert_true(str_contains($guide[1], 'src="/assets/sitecritter-guide-mascot.webp" width="48" height="48" alt=""'));
            test_assert_true(!str_contains($guide[1], 'type="submit"') && !str_contains($guide[1], 'id="store-low-stock-threshold"'));
            test_assert_true(str_contains($html, 'Set to 0 to turn the label off.') && str_contains($html, 'Save settings'));
            $save = ['_csrf' => 'store-fixture-token', 'revision' => '0', 'low_stock_threshold' => '5', 'settings_identity' => '1:1:10:20'];
            test_assert_same(302, $send('POST', $path, $save)['status']);
            $recovery = $send('POST', $path, array_replace($save, ['low_stock_threshold' => '9']));
            test_assert_same(409, $recovery['status']);
            test_assert_true(str_contains($recovery['body'], 'Open saved settings (new tab)'));
            test_assert_true(!str_contains($recovery['body'], 'id="store-stock-guide"'));
        });
    },
];
