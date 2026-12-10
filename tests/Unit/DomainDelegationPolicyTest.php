<?php

declare(strict_types=1);

use App\Services\DomainDelegationPolicy;

return [
    'delegation matching normalizes case and trailing dots' => static function (): void {
        test_assert_true(class_exists(DomainDelegationPolicy::class), 'DomainDelegationPolicy class is missing.');

        $policy = new DomainDelegationPolicy();

        test_assert_true($policy->matchesExpectedNameservers(
            ['NS1.EXAMPLE.NET.', 'Ns2.Example.Net'],
            ['ns1.example.net', 'ns2.example.net.']
        ));
    },
    'delegation requires the full expected nameserver set' => static function (): void {
        test_assert_true(class_exists(DomainDelegationPolicy::class), 'DomainDelegationPolicy class is missing.');

        $policy = new DomainDelegationPolicy();

        test_assert_true(!$policy->matchesExpectedNameservers(
            ['ns1.example.net'],
            ['ns1.example.net', 'ns2.example.net']
        ));
    },
    'deployment readiness rejects unexpected nameservers and accepts the same normalized set' => static function (): void {
        $policy = new DomainDelegationPolicy();
        $expected = ['ns1.example.net','ns2.example.net'];
        test_assert_true(!$policy->matchesExpectedNameservers(['ns1.example.net','ns2.example.net','old.example.net'], $expected));
        test_assert_true($policy->matchesExpectedNameservers(['NS2.EXAMPLE.NET.','ns1.example.net','ns2.example.net'], $expected));
        test_assert_true(!$policy->matchesExpectedNameservers([], []));
        test_assert_true(!$policy->matchesExpectedNameservers(['ns1.example.net'], []));
    },
    'configured nameservers are parsed into a stable normalized list' => static function (): void {
        test_assert_true(class_exists(DomainDelegationPolicy::class), 'DomainDelegationPolicy class is missing.');

        $policy = new DomainDelegationPolicy();
        $normalized = $policy->normalizeNameservers([' NS1.example.net. ', 'ns2.example.net', '', 'NS1.example.net']);

        test_assert_same(['ns1.example.net', 'ns2.example.net'], $normalized);
    },
];
