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
            if (empty($domain['registrar_provider']) || !self::hasResolvedStatus($domain['registrar_status'] ?? null)
                || !empty($domain['registrar_last_error'])) {
                continue;
            }
            $id = (int) ($domain['id'] ?? 0);
            $name = (string) ($domain['domain_name'] ?? '');
            $date = self::savedDate($domain['expires_at'] ?? null);
            if ($id < 1 || $name === '' || $date === null) {
                continue;
            }
            if ($date <= $cutoff) {
                $notices[] = ['id' => $id, 'name' => $name, 'date' => $date, 'past' => $date < $today];
            }
        }
        usort($notices, static fn (array $a, array $b): int => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
        return $notices;
    }

    /** @param array<array<mixed>> $domains
     *  @return list<array{id:int,name:string,date:?string,refreshFailed:bool}>
     */
    public static function needsRecordReview(array $domains): array
    {
        $review = [];
        foreach ($domains as $domain) {
            if (empty($domain['registrar_provider']) || !self::hasResolvedStatus($domain['registrar_status'] ?? null)) {
                continue;
            }
            $id = (int) ($domain['id'] ?? 0);
            if (!is_string($domain['domain_name'] ?? null)) {
                continue;
            }
            $name = $domain['domain_name'];
            $date = self::savedDate($domain['expires_at'] ?? null);
            $failed = !empty($domain['registrar_last_error']);
            if ($id > 0 && trim($name) !== '' && ($date === null || $failed)) {
                $review[] = ['id'=>$id, 'name'=>$name, 'date'=>$date, 'refreshFailed'=>$failed];
            }
        }
        usort($review, static fn(array $a, array $b): int => [$a['name'], $a['id']] <=> [$b['name'], $b['id']]);
        return $review;
    }

    /** @param array<mixed> $domain The already authorized current registrar record. */
    public static function hasUsableRenewalRecord(array $domain): bool
    {
        return self::hasResolvedStatus($domain['registrar_status'] ?? null)
            && self::savedDate($domain['expires_at'] ?? null) !== null
            && empty($domain['registrar_last_error']);
    }

    /** Matches the saved status scope used in the staff domain expiry queue. */
    public static function hasResolvedStatus(mixed $status): bool
    {
        return in_array($status, ['active', 'expired'], true);
    }

    public static function savedDate(mixed $value): ?string
    {
        return is_string($value)
            && preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})(?: (?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9])?$/D',$value,$parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? substr($value, 0, 10) : null;
    }
}
