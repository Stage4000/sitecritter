<?php
declare(strict_types=1);
use App\Services\AdminTrialEnrollments;

return [
    'Trial monitor filters retain exact literal customer search and accepted record states' => static function(): void {
        foreach (array_keys(AdminTrialEnrollments::STATES) as $state) {
            $filter = AdminTrialEnrollments::filters($state, '  Café_100%!  ', null);
            test_assert_same($state, $filter['state']); test_assert_same('Café_100%!', $filter['q']);
            parse_str((string)parse_url(AdminTrialEnrollments::url($filter), PHP_URL_QUERY), $query);
            test_assert_same(['view' => 'enrollments', 'state' => $state, 'q' => 'Café_100%!'], $query);
        }
        test_assert_same(['state' => 'all', 'q' => '', 'before' => null], AdminTrialEnrollments::filters(null, null, null));
    },
    'Trial monitor bounds filter shapes search bytes and UTF8 without query coercion' => static function(): void {
        foreach ([[], true, 1, 'unknown', 'ALL', ' active'] as $state) {
            test_assert_throws(static fn() => AdminTrialEnrollments::filters($state, '', null), InvalidArgumentException::class);
        }
        foreach ([[], true, 1, "line\nbreak", "null\0byte", "\xff", str_repeat('é', 121)] as $q) {
            test_assert_throws(static fn() => AdminTrialEnrollments::filters('all', $q, null), InvalidArgumentException::class);
        }
        test_assert_same(120, mb_strlen(AdminTrialEnrollments::filters('all', str_repeat('é', 120), null)['q']));
    },
    'Trial monitor cursor preserves tied timestamp order and scoped filters without replacing search' => static function(): void {
        $cursor = '2026-12-03T00:00:00Z~4294967296';
        $filters = AdminTrialEnrollments::filters('ended', 'name & email@example.invalid', $cursor);
        test_assert_same(['at' => '2026-12-03 00:00:00', 'id' => 4294967296], $filters['before']);
        parse_str((string)parse_url(AdminTrialEnrollments::url($filters, $cursor), PHP_URL_QUERY), $query);
        test_assert_same('ended', $query['state']); test_assert_same($cursor, $query['before']);
        test_assert_same('name & email@example.invalid', $query['q']);
        test_assert_true(!str_contains(AdminTrialEnrollments::url($filters), 'before='));
    },
    'Trial monitor cursor rejects invalid dates timezone changes booleans overflow and injected SQL' => static function(): void {
        foreach ([[], true, 1, '', '2026-02-30T00:00:00Z~1', '2026-12-03T24:00:00Z~1',
            '2026-12-03T00:00:00+01:00~1', '2026-12-03T00:00:00Z~0', '2026-12-03T00:00:00Z~01',
            '2026-12-03T00:00:00Z~9223372036854775808', '2026-12-03T00:00:00Z~1 OR 1=1'] as $cursor) {
            test_assert_throws(static fn() => AdminTrialEnrollments::filters('all', '', $cursor), InvalidArgumentException::class);
        }
    },
];
