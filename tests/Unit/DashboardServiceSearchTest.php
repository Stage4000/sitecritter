<?php

declare(strict_types=1);

use App\Services\DashboardServiceSearch;

return [
    'a service reference is exact and never matches another site or a partial number' => static function (): void {
        $service = ['id' => '12', 'name' => 'Project #1', 'service_type' => 'website_hosting',
            'website' => ['name' => ' Jardin d’été ', 'id' => 123]];
        test_assert_true(DashboardServiceSearch::matches($service, '#12'));
        test_assert_true(DashboardServiceSearch::matches($service, 'D’ÉTÉ'));
        test_assert_same('Jardin d’été', DashboardServiceSearch::websiteName($service));
        foreach (['#1', '#123', '#12' . str_repeat('0', 35)] as $query) {
            test_assert_true(!DashboardServiceSearch::matches($service, $query));
        }
        test_assert_true(!DashboardServiceSearch::matches(['id' => 12, 'website' => $service['website']], 'Jardin'));
        test_assert_same(null, DashboardServiceSearch::websiteName(['website' => ['name' => []]] + $service));
        test_assert_same(null, DashboardServiceSearch::websiteName(['website' => 'unavailable'] + $service));
    },
    'dashboard search validates and bounds customer input' => static function (): void {
        test_assert_same('Éxample', DashboardServiceSearch::query(' Éxample '));
        test_assert_same('', DashboardServiceSearch::query(['wrong']));
        test_assert_same('', DashboardServiceSearch::query(str_repeat('é', 121)));
        test_assert_same('', DashboardServiceSearch::query("contains\ncontrol"));
        test_assert_same('', DashboardServiceSearch::query("\xff"));
    },
    'dashboard search treats punctuation literally and only matches names and rendered domains' => static function (): void {
        $site = ['name' => 'Éxample studio [ready]', 'dashboard_domains' => ['sample.example.invalid'], 'notes' => 'private notes'];
        foreach (['éXAMPLE studio', '[ready]', 'EXAMPLE.invalid'] as $query) {
            test_assert_true(DashboardServiceSearch::matches($site, $query));
        }
        foreach (['.*', 'sampleXexample', 'private notes'] as $query) {
            test_assert_true(!DashboardServiceSearch::matches($site, $query));
        }
    },
    'dashboard domain shortcuts use the matching saved alias without guessing a primary address' => static function (): void {
        $service = [
            'name' => 'Studio',
            'dashboard_domains' => [null, '', '  ', ['private'], 'main.example.test', 'École.example.test'],
        ];
        test_assert_same('main.example.test', DashboardServiceSearch::matchingDomain($service, ''));
        test_assert_same('École.example.test', DashboardServiceSearch::matchingDomain($service, 'éCOLE.'));
        test_assert_same(null, DashboardServiceSearch::matchingDomain($service, 'écoleX'));
        test_assert_same(null, DashboardServiceSearch::matchingDomain($service, 'Studio'));
        test_assert_same(null, DashboardServiceSearch::matchingDomain(['dashboard_domains' => 'not-a-list'], ''));
        test_assert_true(!DashboardServiceSearch::matches($service, 'private'));
    },
];
