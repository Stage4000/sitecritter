<?php

declare(strict_types=1);

use App\Services\PublicPlanComparison;
use App\Services\RecurringPrice;

$website = [
    'id' => '2', 'name' => 'Studio', 'product_name' => 'Hosting', 'service_type' => 'website_hosting',
    'price_monthly' => '19.10', 'currency' => 'USD', 'storage_gb' => 5, 'builder_enabled' => 1,
];
$mail = [
    'id' => '3', 'name' => 'Team', 'service_type' => 'email_service', 'currency' => 'USD',
    'billing_model' => RecurringPrice::EMAIL, 'billing_unit_amount' => '3.17', 'email_accounts' => '20',
];

return [
    'website comparison only highlights genuine differences in the public snapshot' => static function (): void {
        $base = ['cents' => 1000, 'storage' => 10];
        $large = ['cents' => 1850, 'storage' => 25];
        $unknown = ['cents' => 1899, 'storage' => 0];
        test_assert_same([], PublicPlanComparison::priorities([]));
        test_assert_same([], PublicPlanComparison::priorities([$base]));
        test_assert_same([], PublicPlanComparison::priorities([$base, $base]));
        test_assert_same(['price' => 1000], PublicPlanComparison::priorities([$unknown, $base, $large]));
        test_assert_same(['storage' => 25], PublicPlanComparison::priorities([$base, ['storage' => 25] + $base]));
        test_assert_same(['price' => 1000, 'storage' => 25], PublicPlanComparison::priorities([$large, $base, $large, $base]));
    },
    'public plan rates use the same cents and quantity bounds as an order' => static function () use ($website, $mail): void {
        $offers = PublicPlanComparison::fromPlans([
            $website, $mail, ['id' => 4, 'billing_unit_amount' => '250000.00'] + $mail,
            ['id' => 5, 'service_type' => 'email_service'] + $website,
        ]);
        test_assert_same([1910], array_column($offers['websites'], 'cents'));
        test_assert_same([true], array_column($offers['websites'], 'builder'));
        test_assert_same([317, 25000000, 1910], array_column($offers['email'], 'cents'));
        test_assert_same([20, 3, 0], array_column($offers['email'], 'maximum'));
        test_assert_same(false, $offers['approval']);
    },
    'public plans omit pilot, invalid rates and unsupported billing models' => static function () use ($website, $mail): void {
        $offers = PublicPlanComparison::fromPlans([
            ['raw_hosting_pilot' => 1] + $website, ['id' => -1] + $website,
            ['free_website_signup' => 1] + $website, ['price_monthly' => '0.00'] + $website,
            ['service_type' => 'domain_service'] + $website, ['billing_model' => 'annual'] + $website,
            ['currency' => 'EUR'] + $website, ['price_monthly' => '2.111'] + $website,
            ['email_accounts' => 0] + $mail, ['billing_unit_amount' => '0.00'] + $mail,
            ['billing_unit_amount' => '1000000.00'] + $mail,
        ]);
        test_assert_same(['websites' => [], 'email' => [], 'approval' => false], $offers);
    },
    'an eligible free rate only enables approval guidance' => static function () use ($website): void {
        $free = ['free_website_signup' => '1', 'price_monthly' => '0.00'] + $website;
        test_assert_same(['websites' => [], 'email' => [], 'approval' => true], PublicPlanComparison::fromPlans([$free]));
        test_assert_same(false, PublicPlanComparison::fromPlans([['raw_hosting_pilot' => 1] + $free])['approval']);
    },
];
