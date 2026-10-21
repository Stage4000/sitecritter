<?php
declare(strict_types=1);

use App\Services\UsdAmount;

return [
    'Catalog USD decimals preserve zero cent and full storage boundaries exactly' => static function(): void {
        foreach ([[0, '0.00'], ['0.0', '0.00'], ['0.01', '0.01'], [19, '19.00'], [12.5, '12.50'],
            ['19.99', '19.99'], ['99999999.99', '99999999.99']] as [$input, $expected]) {
            test_assert_same($expected, UsdAmount::decimal($input, 'uSd'));
        }
        foreach (['0.00', '1000000.00', '99999999.99'] as $stored) {
            test_assert_same($stored, UsdAmount::decimal($stored));
            test_assert_throws(static fn() => UsdAmount::minorUnits($stored), RuntimeException::class);
        }
    },
    'Catalog malformed unsupported overflow and nonfinite price values never coerce or round' => static function(): void {
        foreach ([null, true, false, [], ['19.99'], new stdClass(), INF, -INF, NAN, 0.1 + 0.2,
            '', '-1', '-0', '+1', ' 1', '1 ', '01', '.99', '1.', '1,000', '1e2', '19.999', '0.001',
            '100000000', '999999999999999999999', "19\0", "\xff", 'NaN', 'INF'] as $price) {
            test_assert_throws(static fn() => UsdAmount::decimal($price), RuntimeException::class);
        }
        foreach (['EUR', 'JPY', '', ' USD', null, [], true] as $currency) {
            test_assert_throws(static fn() => UsdAmount::decimal('19.99', $currency), RuntimeException::class, 'USD');
        }
    },
];
