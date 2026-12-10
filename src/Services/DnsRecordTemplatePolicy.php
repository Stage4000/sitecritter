<?php

declare(strict_types=1);

namespace App\Services;

class DnsRecordTemplatePolicy
{
    /**
     * @return array<mixed>
     */
    public function requiredWebRecords(string $domainName, string $target): array
    {
        $type = match (true) {
            filter_var($target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false => 'A',
            filter_var($target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false => 'AAAA',
            default => throw new \RuntimeException('The managed web DNS target must be a literal IPv4 or IPv6 address.'),
        };
        return [
            ['type' => $type, 'host' => '@', 'value' => $target, 'priority' => null],
            ['type' => 'CNAME', 'host' => 'www', 'value' => $domainName, 'priority' => null],
        ];
    }

    /**
     * @return array<mixed>
     */
    public function requiredMailRecords(string $domainName, string $mailHost, string $mailIp, string $dkimKey): array
    {
        return [
            ['type' => 'A', 'host' => 'mail', 'value' => $mailIp, 'priority' => null],
            ['type' => 'MX', 'host' => '@', 'value' => $mailHost, 'priority' => 10],
            ['type' => 'TXT', 'host' => '@', 'value' => 'v=spf1 mx a:' . $mailHost . ' -all', 'priority' => null],
            ['type' => 'TXT', 'host' => '_dmarc', 'value' => 'v=DMARC1; p=none; rua=mailto:postmaster@' . $domainName, 'priority' => null],
            ['type' => 'TXT', 'host' => 'default._domainkey', 'value' => 'v=DKIM1; k=rsa; p=' . $dkimKey, 'priority' => null],
            ['type' => 'CNAME', 'host' => 'autoconfig', 'value' => $mailHost, 'priority' => null],
        ];
    }

    /**
     * @param array<mixed> $existingRecords
     * @param array<mixed> $requiredRecords
     * @return array<mixed>
     */
    public function missingRecords(array $existingRecords, array $requiredRecords): array
    {
        $missing = [];

        foreach ($requiredRecords as $required) {
            $found = false;

            foreach ($existingRecords as $existing) {
                if (
                    ($existing['type'] ?? null) === $required['type']
                    && ($existing['host'] ?? null) === $required['host']
                    && ($existing['value'] ?? null) === $required['value']
                    && (($existing['priority'] ?? null) === $required['priority'])
                ) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                $missing[] = $required;
            }
        }

        return $missing;
    }
}
