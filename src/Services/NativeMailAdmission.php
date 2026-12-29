<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * Admission for the platform's native PHP mail handoff, not a general SPF
 * evaluator. Accept only the documented single-server DNS profiles. Never
 * use a recipient, form field, saved zone or an MX address as the egress IP.
 */
final class NativeMailAdmission
{
    /** @param array<mixed> $binding */
    public function __construct(private readonly array $binding, private readonly ?\Closure $resolver = null)
    {
    }

    /** Static configuration only. Never resolve DNS in an anonymous request. */
    public function configuredFor(string $sender): bool
    {
        return $this->identity($sender) !== null;
    }

    /** @return null|array{string,string} */
    private function identity(string $sender): ?array
    {
        $domain = $this->domain('domain');
        $ip = $this->binding['ipv4'] ?? null;
        if ($domain === '' || !is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || !filter_var($sender, FILTER_VALIDATE_EMAIL) || !str_ends_with(strtolower($sender), '@' . $domain)) {
            return null;
        }

        return [$domain, $ip];
    }

    public function allows(string $sender): bool
    {
        $identity = $this->identity($sender);
        if ($identity === null) {
            return false;
        }
        [$domain, $ip] = $identity;

        // Each attempt asks the host resolver again. No last-known-good
        // authorization survives a subsequent lookup error or policy change.
        try {
            $spf = $this->policy($domain, 'v=spf1');
            $dmarc = $this->policy('_dmarc.' . $domain, 'v=DMARC1');
            return $this->dmarc($dmarc) && $this->spf($spf, $domain, $ip);
        } catch (Throwable) {
            return false;
        }
    }

    private function domain(string $key): string
    {
        $name = $this->binding[$key] ?? null;
        if (!is_string($name) || strlen($name) > 246 || !str_contains($name, '.')
            || !preg_match('/[a-z]$/iD', $name) || filter_var($name, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return '';
        }

        return strtolower($name);
    }

    private function policy(string $owner, string $version): string
    {
        $policy = null;
        foreach ($this->records($owner, DNS_TXT, 'TXT') as $record) {
            $text = $record['txt'] ?? null;
            if (!is_string($text)) {
                throw new RuntimeException('Missing TXT data.');
            }
            if (!str_starts_with(strtolower(ltrim($text)), strtolower($version))) {
                continue;
            }
            if ($policy !== null || strlen($text) > 1024 || preg_match('/[^\x20-\x7e]/', $text)) {
                throw new RuntimeException('Ambiguous or unsupported sender policy.');
            }
            $policy = $text;
        }
        return $policy ?? '';
    }

    private function spf(string $policy, string $domain, string $ip): bool
    {
        $policy = strtolower($policy);
        if ($policy === 'v=spf1 ip4:' . $ip . ' -all') {
            return true;
        }

        // The managed template uses mx and a:<mail host>. Require one MX
        // pointing at the configured host. Never follow arbitrary DNS targets.
        $host = $this->domain('host');
        if ($host === '' || $policy !== 'v=spf1 mx a:' . $host . ' -all') {
            return false;
        }
        $mx = $this->records($domain, DNS_MX, 'MX');
        $target = $mx[0]['target'] ?? null;
        if (count($mx) !== 1 || !is_string($target) || !in_array(strtolower($target), [$host, $host . '.'], true)) {
            return false;
        }
        $addresses = $this->records($host, DNS_A, 'A');
        $matches = false;
        foreach ($addresses as $answer) {
            $address = $answer['ip'] ?? null;
            if (!is_string($address) || !filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return false;
            }
            $matches = $matches || $address === $ip;
        }

        return $matches;
    }

    private function dmarc(string $policy): bool
    {
        // Require an exact author-domain policy, never inherited or ambiguous.
        // A monitoring policy is valid. It does not grant permission to send.
        $parts = explode(';', $policy);
        if (rtrim(array_shift($parts)) !== 'v=DMARC1') {
            return false;
        }
        if (str_ends_with(rtrim($policy), ';')) {
            array_pop($parts);
        }
        $seen = [];
        foreach ($parts as $pair) {
            $fields = explode('=', trim($pair), 2);
            $tag = trim($fields[0]);
            $value = trim($fields[1] ?? '');
            if (isset($seen[$tag]) || ($seen === [] && $tag !== 'p')) {
                return false;
            }
            $valid = match ($tag) {
                'p', 'sp' => in_array($value, ['none', 'quarantine', 'reject'], true),
                'aspf', 'adkim' => in_array($value, ['s', 'r'], true),
                'rua' => str_starts_with($value, 'mailto:') && filter_var(substr($value, 7), FILTER_VALIDATE_EMAIL) !== false,
                default => false,
            };
            if (!$valid) {
                return false;
            }
            $seen[$tag] = true;
        }
        return isset($seen['p']);
    }

    /** @return list<array<mixed>> */
    private function records(string $owner, int $type, string $expected): array
    {
        $rows = $this->resolver === null ? @dns_get_record($owner . '.', $type) : ($this->resolver)($owner . '.', $type);
        if (!is_array($rows) || !array_is_list($rows) || !$rows || count($rows) > 64) {
            throw new RuntimeException('Sender DNS unavailable.');
        }
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['type'] ?? null) !== $expected
                || !is_string($row['host'] ?? null) || !in_array(strtolower($row['host']), [$owner, $owner . '.'], true)) {
                throw new RuntimeException('Unexpected DNS answer.');
            }
            $result[] = $row;
        }

        return $result;
    }
}
