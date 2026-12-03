<?php

declare(strict_types=1);

namespace App\Services;

/** Conservative global-unicast policy; special-use and transition addresses are never probe targets. */
final class SiteConnectionAddress
{
    private const IPV4_DENY = ['0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8',
        '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24',
        '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '168.63.129.16/32'];
    private const IPV6_DENY = ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20'];

    public static function hostname(string $hostname): bool
    {
        return strlen($hostname) <= 253 && preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $hostname) === 1;
    }

    public static function canonical(string $address): ?string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) { return null; }
        $packed = @inet_pton($address);
        if ($packed === false) { return null; }
        $canonical = inet_ntop($packed);
        return $canonical === false ? null : $canonical;
    }

    public static function isPublic(string $address): bool
    {
        $canonical = self::canonical($address);
        if ($canonical === null) { return false; }
        $packed = inet_pton($canonical);
        if ($packed === false) { return false; }
        if (strlen($packed) === 16 && !self::within($packed, '2000::/3')) { return false; }
        foreach (strlen($packed) === 4 ? self::IPV4_DENY : self::IPV6_DENY as $cidr) {
            if (self::within($packed, $cidr)) { return false; }
        }
        return true;
    }

    private static function within(string $packed, string $cidr): bool
    {
        [$network, $prefix] = explode('/', $cidr);
        $net = inet_pton($network);
        if ($net === false || strlen($net) !== strlen($packed)) { return false; }
        $bits = (int) $prefix; $whole = intdiv($bits, 8); $remaining = $bits % 8;
        return substr($packed, 0, $whole) === substr($net, 0, $whole)
            && ($remaining === 0 || (ord($packed[$whole]) & (255 << (8 - $remaining))) === (ord($net[$whole]) & (255 << (8 - $remaining))));
    }
}
