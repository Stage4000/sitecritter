<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

class RegistrarDomainPolicy
{
    public function normalizeDomain(string $domainName): string
    {
        $domainName = strtolower(trim($domainName));
        $domainName = preg_replace('/^https?:\/\//', '', $domainName) ?? $domainName;
        $domainName = trim($domainName, "/ \t\n\r\0\x0B");

        // Accept one DNS root dot without hiding additional empty labels.
        return str_ends_with($domainName, '.') && !str_ends_with($domainName, '..')
            ? substr($domainName, 0, -1)
            : $domainName;
    }

    public function assertValidDomain(string $domainName): string
    {
        $domainName = $this->normalizeDomain($domainName);

        if (!$this->isValidDomain($domainName)) {
            throw new RuntimeException('Enter a valid domain name, for example example.com.');
        }

        return $domainName;
    }

    public function normalizeRegistrationYears(int $years): int
    {
        if ($years < 1) {
            throw new RuntimeException('Domain registration period must be at least 1 year.');
        }

        if ($years > 10) {
            throw new RuntimeException('Domain registration period cannot exceed 10 years.');
        }

        return $years;
    }

    public function normalizeRegistrarStatus(string $status): string
    {
        $status = strtolower(trim($status));

        return match ($status) {
            'active', 'expired', 'pending', 'failed', 'external' => $status,
            default => 'pending',
        };
    }

    private function isValidDomain(string $domain): bool
    {
        if (strlen($domain) > 253 || !str_contains($domain, '.')) {
            return false;
        }

        return (bool) preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $domain);
    }
}
