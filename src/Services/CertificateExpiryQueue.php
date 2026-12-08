<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/** A saved-record review queue. It never checks, renews or changes public HTTPS. */
final class CertificateExpiryQueue
{
    public const REVIEW_WINDOW_DAYS = 30;
    public const PAGE_SIZE = 40;
    public const MAX_PAGE = 10000;
    private const SCOPE = "
        FROM certificates c
        JOIN domains d ON d.id=c.domain_id AND d.service_id=c.service_id
        JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
        WHERE c.status='active' AND HEX(c.provider)=HEX('acme-dns01-certbot')
          AND s.service_type='website_hosting' AND s.status='active' AND s.parent_hold_service_id IS NULL
          AND d.domain_name <> '' AND HEX(c.common_name)=HEX(d.domain_name)
          AND c.issued_at >= '1000-01-01 00:00:00' AND c.expires_at > c.issued_at AND c.expires_at <= ?";

    public static function count(PDO $pdo, DateTimeImmutable $now): int
    {
        $statement = $pdo->prepare('SELECT COUNT(*) ' . self::SCOPE);
        if ($statement === false || !$statement->execute([self::cutoff($now)])) {
            throw new RuntimeException('The saved certificate count is unavailable.');
        }
        return (int) $statement->fetchColumn();
    }

    /** @return array{records:list<array{id:int,serviceId:int,domain:string,expiresAt:string,expired:bool}>,total:int,page:int,lastPage:int} */
    public static function listing(PDO $pdo, DateTimeImmutable $now, int $page): array
    {
        $total = self::count($pdo, $now);
        $lastPage = min(self::MAX_PAGE, max(1, (int) ceil($total / self::PAGE_SIZE)));
        $page = max(1, min($lastPage, $page));
        $offset = ($page - 1) * self::PAGE_SIZE;
        $statement = $pdo->prepare('SELECT c.id, c.service_id, d.domain_name, c.expires_at ' . self::SCOPE
            . ' ORDER BY c.expires_at ASC, c.id ASC LIMIT ? OFFSET ?');
        if ($statement === false || !$statement->bindValue(1, self::cutoff($now), PDO::PARAM_STR)
            || !$statement->bindValue(2, self::PAGE_SIZE, PDO::PARAM_INT)
            || !$statement->bindValue(3, $offset, PDO::PARAM_INT) || !$statement->execute()) {
            throw new RuntimeException('Saved certificate records are unavailable.');
        }
        /** @var list<array<string,mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $records = [];
        $utc = $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        foreach ($rows as $row) {
            if (!is_string($row['domain_name'] ?? null) || !is_string($row['expires_at'] ?? null)) {
                continue;
            }
            $records[] = ['id'=>(int) ($row['id'] ?? 0), 'serviceId'=>(int) ($row['service_id'] ?? 0),
                'domain'=>$row['domain_name'], 'expiresAt'=>$row['expires_at'], 'expired'=>$row['expires_at'] <= $utc];
        }
        return ['records'=>$records, 'total'=>$total, 'page'=>$page, 'lastPage'=>$lastPage];
    }

    private static function cutoff(DateTimeImmutable $now): string
    {
        return $now->setTimezone(new DateTimeZone('UTC'))->modify('+' . self::REVIEW_WINDOW_DAYS . ' days')->format('Y-m-d H:i:s');
    }
}
