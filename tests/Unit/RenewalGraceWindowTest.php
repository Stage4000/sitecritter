<?php
declare(strict_types=1);

use App\Services\RenewalGraceWindow;

return [
    'Renewal grace follows the invoice calendar over leap days and year boundaries' => static function (): void {
        foreach ([
            ['2028-02-28 23:15:00', 2, '2028-03-01T23:15:00'],
            ['2026-12-31 23:59:59', 1, '2027-01-01T23:59:59'],
            ['2026-12-31', 0, '2026-12-31'],
            ['2027-03-14 02:30:00', 1, '2027-03-15T02:30:00'],
        ] as [$date, $days, $expected]) {
            $window = RenewalGraceWindow::describe($date, $days);
            test_assert_same($expected, $window['datetime']);
            test_assert_same($days, $window['days']);
        }
    },
    'Renewal grace omits invalid and overflowing thresholds' => static function (): void {
        foreach (['', '0000-00-00', '2027-02-29', '2026-12-10 24:00:00', "2026-12-10\0", '9999-12-31'] as $date) {
            test_assert_same(null, RenewalGraceWindow::describe($date, 1));
        }
        test_assert_same(null, RenewalGraceWindow::describe('2026-12-10', PHP_INT_MAX));
    },
];
