<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

class BindZoneRenderer
{
    /**
     * @param array<mixed> $records
     * @param list<string> $nameservers
     */
    public function render(
        string $zoneName,
        array $records,
        array $nameservers,
        int $defaultTtl = 3600,
        ?int $serial = null,
        ?string $soaMname = null,
        ?string $soaRname = null
    ): string {
        $zoneName = $this->normalizeZoneName($zoneName);
        $defaultTtl = max(60, $defaultTtl);
        $nameservers = $this->normalizeNameservers($nameservers, $zoneName);
        // An SOA serial is an unsigned 32-bit field, not a 12-digit wall-clock string.
        $serial ??= time() % 4294967296;
        if ($serial < 0 || $serial > 4294967295) {
            throw new InvalidArgumentException('DNS SOA serial must be an unsigned 32-bit integer.');
        }
        $mname = $this->qualifyHostname($soaMname ?: $nameservers[0], $zoneName);
        $rname = $this->qualifyHostname($soaRname ?: 'hostmaster.' . $zoneName, $zoneName);

        $lines = [
            '$TTL ' . $defaultTtl,
            '@ IN SOA ' . $mname . ' ' . $rname . ' (',
            '    ' . $serial . ' ; serial',
            '    3600 ; refresh',
            '    900 ; retry',
            '    1209600 ; expire',
            '    ' . $defaultTtl . ' ; minimum',
            ')',
            '',
        ];

        foreach ($nameservers as $nameserver) {
            $lines[] = '@ IN NS ' . $this->qualifyHostname($nameserver, $zoneName);
        }

        if ($records !== []) {
            $lines[] = '';
        }

        foreach ($records as $record) {
            if (!is_array($record)) {
                throw new \RuntimeException('A saved DNS record has an invalid format.');
            }
            $type = strtoupper(trim((string) ($record['type'] ?? '')));
            $host = $this->normalizeHost((string) ($record['host'] ?? '@'), $zoneName);
            $value = (string) ($record['value'] ?? '');

            if ($type === '' || $value === '') {
                continue;
            }

            $ttl = max(60, (int) ($record['ttl'] ?? $defaultTtl));
            $priority = isset($record['priority']) ? (int) $record['priority'] : null;
            $rdata = $this->normalizeRecordValue($type, $value, $zoneName);

            if ($type === 'MX') {
                $priority = $priority ?? 10;
                $lines[] = sprintf('%s %d IN %s %d %s', $host, $ttl, $type, $priority, $rdata);
                continue;
            }

            $lines[] = sprintf('%s %d IN %s %s', $host, $ttl, $type, $rdata);
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function normalizeZoneName(string $zoneName): string
    {
        return rtrim(strtolower(trim($zoneName)), '.');
    }

    /**
     * @param list<string> $nameservers
     * @return list<string>
     */
    private function normalizeNameservers(array $nameservers, string $zoneName): array
    {
        $normalized = [];

        foreach ($nameservers as $nameserver) {
            $value = rtrim(strtolower(trim($nameserver)), '.');

            if ($value === '' || in_array($value, $normalized, true)) {
                continue;
            }

            $normalized[] = $value;
        }

        if ($normalized === []) {
            $normalized[] = 'ns1.' . $zoneName;
            $normalized[] = 'ns2.' . $zoneName;
        }

        return $normalized;
    }

    private function normalizeHost(string $host, string $zoneName): string
    {
        $host = strtolower(trim($host));
        if ($host === '' || $host === '@') {
            return '@';
        }

        $absolute = str_ends_with($host, '.');
        $owner = $absolute ? substr($host, 0, -1) : $host;
        foreach (explode('.', $owner) as $index => $label) {
            if ($index === 0 && $label === '*') {
                continue;
            }
            if (preg_match('/\A[a-z0-9_-]{1,63}\z/D', $label) !== 1) {
                throw new \RuntimeException('The saved DNS record owner is not a valid zone label.');
            }
        }
        if ($absolute && $owner !== $zoneName && !str_ends_with($owner, '.' . $zoneName)) {
            throw new \RuntimeException('The saved DNS record owner is outside its authoritative zone.');
        }
        $fullName = $absolute ? $owner : $owner . '.' . $zoneName;
        if (strlen($fullName) > 253) {
            throw new \RuntimeException('The saved DNS record owner exceeds the DNS name length.');
        }

        return $absolute && $owner === $zoneName ? '@' : $host;
    }

    private function normalizeRecordValue(string $type, string $value, string $zoneName): string
    {
        if ($type === 'TXT') {
            return $this->formatTxtRecord($value);
        }

        if (in_array($type, ['CNAME', 'MX', 'NS', 'PTR', 'SRV'], true)) {
            return $this->qualifyHostname($value, $zoneName);
        }

        return trim($value);
    }

    private function formatTxtRecord(string $value): string
    {
        // DNS stores each character-string with a one-byte length. Split the
        // raw bytes before escaping so each segment decodes to at most 255.
        $segments = [];
        foreach (str_split($value, 255) as $bytes) {
            $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $bytes);
            $escaped = preg_replace_callback('/[\x00-\x1F\x7F-\xFF]/',
                static fn (array $match): string => sprintf('\\%03d', ord($match[0])), $escaped);
            if ($escaped === null) {
                throw new \RuntimeException('The DNS TXT record could not be encoded.');
            }
            $segments[] = '"' . $escaped . '"';
        }

        return implode(' ', $segments);
    }

    private function qualifyHostname(string $value, string $zoneName): string
    {
        $value = trim($value);

        if ($value === '' || $value === '@') {
            return $zoneName . '.';
        }

        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return $value;
        }

        if (str_ends_with($value, '.')) {
            return strtolower($value);
        }

        $value = strtolower($value);

        if (!str_contains($value, '.')) {
            return $value . '.' . $zoneName . '.';
        }

        return $value . '.';
    }
}
