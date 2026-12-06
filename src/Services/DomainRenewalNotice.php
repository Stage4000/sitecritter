<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class DomainRenewalNotice
{
    /**
     * @param array<array<string,mixed>> $domains
     * @return list<array{id:int,name:string,date:string,past:bool}>
     */
    public static function fromSavedDomains(array $domains, ?DateTimeImmutable $now = null): array
    {
        $utc = new DateTimeZone('UTC');
        $today = ($now ?? new DateTimeImmutable('now', $utc))->setTimezone($utc)->format('Y-m-d');
        $cutoff = (new DateTimeImmutable($today, $utc))->modify('+30 days')->format('Y-m-d');
        $notices = [];
        foreach ($domains as $domain) {
            if (empty($domain['registrar_provider']) || !empty($domain['registrar_last_error'])) {
                continue;
            }
            $id = (int) ($domain['id'] ?? 0);
            $name = (string) ($domain['domain_name'] ?? '');
            $saved = (string) ($domain['expires_at'] ?? '');
            if ($id < 1 || $name === '' || preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D', $saved, $parts) !== 1
                || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                continue;
            }
            $date = substr($saved, 0, 10);
            if ($date <= $cutoff) {
                $notices[] = ['id' => $id, 'name' => $name, 'date' => $date, 'past' => $date < $today];
            }
        }
        usort($notices, static fn (array $a, array $b): int => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
        return $notices;
    }
}
