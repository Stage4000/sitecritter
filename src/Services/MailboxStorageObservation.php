<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;

/**
 * A bounded, informational storage sample; it is never used to enforce quota.
 * Observed counts refer to IMAP STORAGE units (1024 octets), not message totals.
 */
final class MailboxStorageObservation
{
    /** @return array{usedBytes:int,limitBytes:int,observedAt:string,stale:bool}|null */
    public static function validate(mixed $usedKiB, mixed $limitKiB, mixed $observed, int $savedQuotaMiB, DateTimeImmutable $now): ?array
    {
        $used = self::count($usedKiB);
        $limit = self::count($limitKiB);
        $stamp = SavedTimestamp::parse($observed);
        if ($used === null || $limit === null || $limit < 1 || $stamp === null || $stamp > $now
            || $savedQuotaMiB < 1 || $savedQuotaMiB > intdiv(PHP_INT_MAX,1048576)
            || $limit !== $savedQuotaMiB * 1024) {
            return null;
        }
        return [
            'usedBytes'=>$used * 1024, 'limitBytes'=>$limit * 1024,
            'observedAt'=>$stamp->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'stale'=>$now->getTimestamp() - $stamp->getTimestamp() > 86400,
        ];
    }

    /**
     * Warn from an exact saved byte count, not a rounded display value.
     * @param array{usedBytes:int,limitBytes:int,observedAt:string,stale:bool} $sample
     * @return 'near'|'reached'|null
     */
    public static function capacityWarning(array $sample): ?string
    {
        $limit = $sample['limitBytes'];
        $used = $sample['usedBytes'];
        if ($sample['stale'] || $limit <= 0 || $used < 0) {
            return null;
        }
        if ($used >= $limit) {
            return 'reached';
        }
        // Ceiling of 90%, without float rounding or multiplying large counts.
        return $used >= $limit - intdiv($limit, 10) ? 'near' : null;
    }

    private static function count(mixed $value): ?int
    {
        if (!is_int($value) && (!is_string($value) || preg_match('/\A(?:0|[1-9][0-9]{0,15})\z/D',$value)!==1)) {
            return null;
        }
        $number = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>intdiv(PHP_INT_MAX,1024)]]);
        return $number === false ? null : $number;
    }
}
