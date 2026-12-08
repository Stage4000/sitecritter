<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/** Saved registrar dates only. This does not fetch, renew, or modify any domain. */
final class DomainExpiryQueue
{
    public const PAGE_SIZE = 30;
    public const MAX_PAGE = 10000;
    private const SCOPE = "
        FROM domains d
        JOIN services s ON s.id = d.service_id AND s.customer_id = d.customer_id
        WHERE d.registrar_provider IS NOT NULL AND d.registrar_provider <> ''
          AND d.registrar_status IN ('active', 'expired')
          AND d.domain_name <> ''
          AND d.expires_at >= '1000-01-01 00:00:00' AND d.expires_at < ?";

    public static function count(PDO $pdo, DateTimeImmutable $now): int
    {
        $statement = $pdo->prepare('SELECT COUNT(*) ' . self::SCOPE);
        if ($statement === false || !$statement->execute([self::cutoff($now)])) {
            throw new RuntimeException('The saved domain expiry count is unavailable.');
        }

        return (int) $statement->fetchColumn();
    }

    /** @return array{records:list<array{id:int,serviceId:int,name:string,date:string,past:bool,refreshFailed:bool}>,total:int,page:int,lastPage:int} */
    public static function listing(PDO $pdo, DateTimeImmutable $now, int $page): array
    {
        $total = self::count($pdo, $now);
        $lastPage = min(self::MAX_PAGE, max(1, (int) ceil($total / self::PAGE_SIZE)));
        $page = max(1, min($lastPage, $page));
        $statement = $pdo->prepare("SELECT d.id, d.service_id, d.domain_name, d.expires_at,
            CASE WHEN d.registrar_last_error IS NOT NULL AND d.registrar_last_error <> '' THEN 1 ELSE 0 END AS refresh_failed "
            . self::SCOPE . ' ORDER BY d.expires_at, d.id LIMIT ? OFFSET ?');
        if ($statement === false || !$statement->bindValue(1, self::cutoff($now), PDO::PARAM_STR)
            || !$statement->bindValue(2, self::PAGE_SIZE, PDO::PARAM_INT)
            || !$statement->bindValue(3, ($page - 1) * self::PAGE_SIZE, PDO::PARAM_INT)
            || !$statement->execute()) {
            throw new RuntimeException('Saved domain expiry records are unavailable.');
        }

        /** @var list<array<string,mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $records = [];
        $today = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
        foreach ($rows as $row) {
            if (!is_string($row['domain_name'] ?? null) || !is_string($row['expires_at'] ?? null)) {
                continue;
            }
            $date = substr($row['expires_at'], 0, 10);
            $records[] = ['id' => (int) $row['id'], 'serviceId' => (int) $row['service_id'],
                'name' => $row['domain_name'], 'date' => $date, 'past' => $date < $today,
                'refreshFailed' => (int) $row['refresh_failed'] === 1];
        }

        return ['records' => $records, 'total' => $total, 'page' => $page, 'lastPage' => $lastPage];
    }

    private static function cutoff(DateTimeImmutable $now): string
    {
        return $now->setTimezone(new DateTimeZone('UTC'))->modify('+31 days')->format('Y-m-d') . ' 00:00:00';
    }
}
