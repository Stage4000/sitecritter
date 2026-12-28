<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/**
 * Saved registrar dates only. This does not fetch, renew, or modify any domain.
 *
 * @phpstan-type ExpiryView 'due'|'passed'|'today'|'next-7-days'|'days-8-30'|'missing'|'update-failed'
 */
final class DomainExpiryQueue
{
    public const PAGE_SIZE = 30;
    public const MAX_PAGE = 10000;
    private const SCOPE = "
        FROM domains d
        JOIN services s ON s.id = d.service_id AND s.customer_id = d.customer_id
        WHERE d.registrar_provider IS NOT NULL AND d.registrar_provider <> ''
          AND d.registrar_status IN ('active', 'expired')
          AND d.domain_name <> ''";
    private const FAILED_UPDATE = " AND TRIM(COALESCE(d.registrar_last_error, '')) <> ''";

    /** @return ExpiryView */
    public static function filter(mixed $input): string
    {
        return match ($input) {
            'passed', 'today', 'next-7-days', 'days-8-30', 'missing', 'update-failed' => $input,
            default => 'due',
        };
    }

    /** @param ExpiryView $filter */
    public static function count(PDO $pdo, DateTimeImmutable $now, string $filter = 'due'): int
    {
        $statement = $pdo->prepare('SELECT COUNT(*) ' . self::SCOPE . self::where($pdo, $filter));
        if ($statement === false || !$statement->execute(self::bounds($now, $filter))) {
            throw new RuntimeException('The saved domain expiry count is unavailable.');
        }

        return (int) $statement->fetchColumn();
    }

    /** @param ExpiryView $filter
     * @return array{records:list<array{id:int,serviceId:int,name:string,date:?string,past:bool,refreshFailed:bool,daysUntil:?int}>,total:int,page:int,lastPage:int,reviewDay:string,deadlines:array<string,int>} */
    public static function listing(PDO $pdo, DateTimeImmutable $now, int $page, string $filter = 'due'): array
    {
        $deadlines = in_array($filter, ['missing', 'update-failed'], true) ? [] : self::deadlines($pdo, $now);
        $total = $deadlines === [] ? self::count($pdo, $now, $filter)
            : ($filter === 'due' ? array_sum($deadlines) : $deadlines[$filter]);
        $lastPage = min(self::MAX_PAGE, max(1, (int) ceil($total / self::PAGE_SIZE)));
        $page = max(1, min($lastPage, $page));
        $statement = $pdo->prepare("SELECT d.id, d.service_id, d.domain_name, d.expires_at,
            CASE WHEN TRIM(COALESCE(d.registrar_last_error, '')) <> '' THEN 1 ELSE 0 END AS refresh_failed "
            . self::SCOPE . self::where($pdo, $filter) . ($filter === 'missing' ? ' ORDER BY d.id' : ' ORDER BY d.expires_at, d.id')
            . ' LIMIT ? OFFSET ?');
        if ($statement === false) { throw new RuntimeException('Saved domain expiry records are unavailable.'); }

        $params = self::bounds($now, $filter);
        $params[] = self::PAGE_SIZE;
        $params[] = ($page - 1) * self::PAGE_SIZE;
        foreach ($params as $index => $value) {
            if (!$statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR)) {
                throw new RuntimeException('Saved domain expiry records are unavailable.');
            }
        }
        if (!$statement->execute()) { throw new RuntimeException('Saved domain expiry records are unavailable.'); }

        /** @var list<array<string,mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $records = [];
        $midnight = $now->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0);
        $today = $midnight->format('Y-m-d');
        foreach ($rows as $row) {
            if (!is_string($row['domain_name'] ?? null)) {
                continue;
            }
            $date = $filter === 'missing' ? null : DomainRenewalNotice::savedDate($row['expires_at'] ?? null);
            if ($deadlines !== [] && $date === null) {
                continue;
            }
            $records[] = ['id' => (int) $row['id'], 'serviceId' => (int) $row['service_id'],
                'name' => $row['domain_name'], 'date' => $date, 'past' => $date !== null && $date < $today,
                'refreshFailed' => (int) $row['refresh_failed'] === 1,
                'daysUntil' => $date === null ? null
                    : (int) $midnight->diff(new DateTimeImmutable($date, $midnight->getTimezone()))->format('%r%a')];
        }

        return ['records' => $records, 'total' => $total, 'page' => $page, 'lastPage' => $lastPage,
            'reviewDay' => $today, 'deadlines' => $deadlines];
    }

    /** @param ExpiryView $filter */
    private static function where(PDO $pdo, string $filter): string
    {
        if ($filter === 'update-failed') {
            return self::FAILED_UPDATE;
        }

        // Shared by the dashboard count and paginated queue. Do not count a
        // date that savedDate() will discard only after LIMIT has been applied.
        $valid = match ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql' => "YEAR(d.expires_at) BETWEEN 1000 AND 9999
                AND MONTH(d.expires_at) BETWEEN 1 AND 12
                AND DAYOFMONTH(d.expires_at) BETWEEN 1 AND DAYOFMONTH(LAST_DAY(d.expires_at))",
            'sqlite' => "SUBSTR(d.expires_at,1,4) BETWEEN '1000' AND '9999'
                AND CASE LENGTH(d.expires_at)
                    WHEN 10 THEN strftime('%Y-%m-%d',d.expires_at,'+0 days') = d.expires_at
                    WHEN 19 THEN strftime('%Y-%m-%d %H:%M:%S',d.expires_at,'+0 seconds') = d.expires_at
                    ELSE 0 END",
            default => throw new RuntimeException('Saved domain expiry dates cannot be verified on this database.'),
        };

        return match ($filter) {
            'missing' => " AND NOT COALESCE(($valid), 0)",
            'due', 'passed' => " AND d.expires_at < ? AND ($valid)",
            default => " AND d.expires_at >= ? AND d.expires_at < ? AND ($valid)",
        };
    }

    /**
     * Use inclusive calendar days in UTC. A date-only value for the first
     * excluded day sorts before that day's midnight timestamp in SQLite.
     *
     * @param ExpiryView $filter
     * @return list<string>
     */
    private static function bounds(DateTimeImmutable $now, string $filter): array
    {
        [$today, $tomorrow, $dayEight, $end] = self::boundaries($now);
        return match ($filter) {
            'due' => [$end],
            'passed' => [$today],
            'today' => [$today, $tomorrow],
            'next-7-days' => [$tomorrow, $dayEight],
            'days-8-30' => [$dayEight, $end],
            'missing', 'update-failed' => [],
        };
    }

    /** @return array{string,string,string,string} */
    private static function boundaries(DateTimeImmutable $now): array
    {
        $utc = $now->setTimezone(new DateTimeZone('UTC'));
        return [
            $utc->format('Y-m-d'),
            $utc->modify('+1 day')->format('Y-m-d'),
            $utc->modify('+8 days')->format('Y-m-d'),
            $utc->modify('+31 days')->format('Y-m-d'),
        ];
    }

    /** Count all four intervals before pagination in one pass over the due queue.
     * @return array<string,int>
     */
    private static function deadlines(PDO $pdo, DateTimeImmutable $now): array
    {
        $statement = $pdo->prepare("SELECT CASE
            WHEN d.expires_at < ? THEN 'passed'
            WHEN d.expires_at < ? THEN 'today'
            WHEN d.expires_at < ? THEN 'next-7-days'
            ELSE 'days-8-30' END AS window_name, COUNT(*) AS registrations "
            . self::SCOPE . self::where($pdo, 'due') . ' GROUP BY window_name');
        if ($statement === false || !$statement->execute(self::boundaries($now))) {
            throw new RuntimeException('The saved domain expiry summary is unavailable.');
        }

        $counts = ['passed' => 0, 'today' => 0, 'next-7-days' => 0, 'days-8-30' => 0];
        foreach ($statement->fetchAll(PDO::FETCH_KEY_PAIR) as $window => $count) {
            $counts[(string) $window] = (int) $count;
        }
        return $counts;
    }
}
