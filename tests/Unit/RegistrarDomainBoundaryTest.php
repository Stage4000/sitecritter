<?php

declare(strict_types=1);

use App\Services\RegistrarDomainPolicy;

return [
    'registrar policy rejects leading and trailing hyphens in every hostname label' => static function (): void {
        $policy = new RegistrarDomainPolicy();
        foreach (['-bad.com', 'bad-.com', 'a.-bad.com', 'a.bad-.com', 'a.-.com', 'a.b.-bad.example', 'a.b.bad-.example'] as $domain) {
            test_assert_throws(static fn (): string => $policy->assertValidDomain($domain), RuntimeException::class, 'valid domain name');
        }
    },
    'registrar policy does not hide empty labels behind root-dot normalization' => static function (): void {
        $policy = new RegistrarDomainPolicy();
        foreach (['example.com..', 'EXAMPLE.COM...', ' https://example.com../ ', 'a..com', '.example.com', '..'] as $domain) {
            test_assert_throws(static fn (): string => $policy->assertValidDomain($domain), RuntimeException::class, 'valid domain name');
        }
    },
    'registrar policy normalization cannot peel repeated root dots across successive calls' => static function (): void {
        $policy = new RegistrarDomainPolicy();
        foreach (['example.com..', 'example.com...', ' HTTPS://Example.COM../ '] as $input) {
            $normalized = $policy->normalizeDomain($input);
            test_assert_same($normalized, $policy->normalizeDomain($normalized));
            test_assert_throws(static fn (): string => $policy->assertValidDomain($normalized), RuntimeException::class, 'valid domain name');
        }
    },
    'registrar policy preserves supported URL root-dot case and interior-hyphen inputs' => static function (): void {
        $policy = new RegistrarDomainPolicy();
        foreach (['a.com' => 'a.com', 'a-b.com' => 'a-b.com', 'a.b-c.example' => 'a.b-c.example', ' HTTPS://Example.COM./ ' => 'example.com', 'http://A-B.example/' => 'a-b.example', 'xn--bcher-kva.example' => 'xn--bcher-kva.example', '0.example' => '0.example'] as $input => $expected) {
            test_assert_same($expected, $policy->assertValidDomain($input));
        }
    },
    'registrar policy enforces individual label and total hostname length boundaries' => static function (): void {
        $policy = new RegistrarDomainPolicy();
        $maximum = str_repeat('a', 63) . '.' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.' . str_repeat('d', 61);
        test_assert_same(253, strlen($maximum));
        foreach ([str_repeat('a', 63) . '.com', $maximum, $maximum . '.'] as $domain) {
            test_assert_same(rtrim($domain, '.'), $policy->assertValidDomain($domain));
        }
        foreach ([str_repeat('a', 64) . '.com', 'a.' . str_repeat('b', 64) . '.com', $maximum . 'd', $maximum . '..'] as $domain) {
            test_assert_throws(static fn (): string => $policy->assertValidDomain($domain), RuntimeException::class, 'valid domain name');
        }
    },
];
