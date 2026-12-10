<?php

declare(strict_types=1);

namespace App\Services;

class DomainDelegationPolicy
{
    /** A later failed check does not change an older DNS-ready status. */
    public static function savedCheckFailed(mixed $error): bool
    {
        return is_string($error) ? trim($error) !== '' : $error !== null;
    }

    /**
     * @param list<string> $nameservers
     * @return list<string>
     */
    public function normalizeNameservers(array $nameservers): array
    {
        $normalized = [];

        foreach ($nameservers as $nameserver) {
            $value = strtolower(trim((string) $nameserver));
            $value = rtrim($value, '.');

            if ($value === '' || in_array($value, $normalized, true)) {
                continue;
            }

            $normalized[] = $value;
        }

        sort($normalized);

        return $normalized;
    }

    /**
     * @param list<string> $expected
     * @param list<string> $observed
     */
    public function matchesExpectedNameservers(array $observed, array $expected): bool
    {
        $observed = $this->normalizeNameservers($observed);
        $expected = $this->normalizeNameservers($expected);

        if ($expected === []) {
            return false;
        }

        foreach ($expected as $nameserver) {
            if (!in_array($nameserver, $observed, true)) {
                return false;
            }
        }

        return true;
    }
}
