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
    public const NEAR_TERM_WINDOW_DAYS = 10;
    public const PAGE_SIZE = 40;
    public const MAX_PAGE = 10000;
    /** @var string */
    private const FROM = "
        FROM certificates c
        JOIN domains d ON d.id=c.domain_id AND d.service_id=c.service_id
        JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
        ";
    /** @var string */
    private const RENEWAL = "
        LEFT JOIN job_attempts latest ON latest.id = (
            SELECT a.id FROM jobs j JOIN job_attempts a ON a.job_id=j.id
            WHERE j.type='ssl.renew_certificate'
              AND CASE WHEN JSON_VALID(j.payload_json) THEN JSON_EXTRACT(j.payload_json, '$.certificate_id')=c.id ELSE 0 END
              AND a.status IN ('completed','requeued','failed')
            ORDER BY j.id DESC, a.id DESC LIMIT 1
        )";
    /** @var string */
    private const PENDING_RENEWAL = "
        LEFT JOIN jobs pending ON pending.id = (
            SELECT j.id FROM jobs j
            WHERE j.type='ssl.renew_certificate' AND j.status IN ('queued','running')
              AND CASE WHEN JSON_VALID(j.payload_json) THEN JSON_EXTRACT(j.payload_json, '$.certificate_id')=c.id ELSE 0 END
            ORDER BY j.id DESC LIMIT 1
        )";
    /** @var string */
    private const FILTER = "
        WHERE c.status='active' AND HEX(c.provider)=HEX('acme-dns01-certbot')
          AND s.service_type='website_hosting' AND s.status='active' AND s.parent_hold_service_id IS NULL
          AND d.domain_name <> '' AND HEX(c.common_name)=HEX(d.domain_name)
          AND c.issued_at >= '1000-01-01 00:00:00' AND c.expires_at > c.issued_at AND c.expires_at <= ?";

    /** @return 'all'|'expired'|'renewal-failed'|'next-10-days' */
    public static function filter(mixed $input): string
    {
        return match ($input) {
            'expired' => 'expired', 'renewal-failed' => 'renewal-failed',
            'next-10-days' => 'next-10-days', default => 'all',
        };
    }

    /** @param 'all'|'expired'|'renewal-failed'|'next-10-days' $filter */
    public static function count(PDO $pdo, DateTimeImmutable $now, string $filter = 'all'): int
    {
        $statement = $pdo->prepare('SELECT COUNT(*) ' . self::FROM
            . ($filter === 'renewal-failed' ? self::RENEWAL : '') . self::FILTER . self::narrowing($filter));
        $params = self::windowParams($now, $filter);
        if ($statement === false || !$statement->execute($params)) {
            throw new RuntimeException('The saved certificate count is unavailable.');
        }
        return (int) $statement->fetchColumn();
    }

    /** @param 'all'|'expired'|'renewal-failed'|'next-10-days' $filter
     * @return array{records:list<array{id:int,serviceId:int,domain:string,expiresAt:string,expired:bool,renewalJobId:?int,renewalFailedAt:?string,pendingRenewalJobId:?int,pendingRenewalStatus:'queued'|'running'|null}>,total:int,page:int,lastPage:int} */
    public static function listing(PDO $pdo, DateTimeImmutable $now, int $page, string $filter = 'all'): array
    {
        $total = self::count($pdo, $now, $filter);
        $lastPage = min(self::MAX_PAGE, max(1, (int) ceil($total / self::PAGE_SIZE)));
        $page = max(1, min($lastPage, $page));
        $offset = ($page - 1) * self::PAGE_SIZE;
        $statement = $pdo->prepare('SELECT c.id, c.service_id, d.domain_name, c.expires_at,
                latest.job_id AS renewal_job_id, latest.finished_at AS renewal_failed_at, latest.status AS renewal_attempt_status,
                pending.id AS pending_renewal_job_id, pending.status AS pending_renewal_status '
            . self::FROM . self::RENEWAL . self::PENDING_RENEWAL . self::FILTER
            . self::narrowing($filter) . ' ORDER BY c.expires_at ASC, c.id ASC LIMIT ? OFFSET ?');
        $params = self::windowParams($now, $filter);
        $params[] = self::PAGE_SIZE;
        $params[] = $offset;
        if ($statement === false) { throw new RuntimeException('Saved certificate records are unavailable.'); }
        foreach ($params as $index => $value) {
            if (!$statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR)) {
                throw new RuntimeException('Saved certificate records are unavailable.');
            }
        }
        if (!$statement->execute()) { throw new RuntimeException('Saved certificate records are unavailable.'); }
        /** @var list<array<string,mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $records = [];
        $utc = self::utc($now);
        foreach ($rows as $row) {
            if (!is_string($row['domain_name'] ?? null) || !is_string($row['expires_at'] ?? null)) {
                continue;
            }
            $failed = in_array($row['renewal_attempt_status'] ?? null, ['requeued', 'failed'], true)
                && is_string($row['renewal_failed_at'] ?? null);
            $pending = match ($row['pending_renewal_status'] ?? null) {
                'queued' => 'queued',
                'running' => 'running',
                default => null,
            };
            $records[] = ['id'=>(int) ($row['id'] ?? 0), 'serviceId'=>(int) ($row['service_id'] ?? 0),
                'domain'=>$row['domain_name'], 'expiresAt'=>$row['expires_at'], 'expired'=>$row['expires_at'] <= $utc,
                'renewalJobId'=>$failed ? (int) $row['renewal_job_id'] : null,
                'renewalFailedAt'=>$failed ? $row['renewal_failed_at'] : null,
                'pendingRenewalJobId'=>$pending === null ? null : (int) $row['pending_renewal_job_id'],
                'pendingRenewalStatus'=>$pending];
        }
        return ['records'=>$records, 'total'=>$total, 'page'=>$page, 'lastPage'=>$lastPage];
    }

    /** @param 'all'|'expired'|'renewal-failed'|'next-10-days' $filter */
    private static function narrowing(string $filter): string
    {
        return match ($filter) {
            'expired' => ' AND c.expires_at <= ?',
            'next-10-days' => ' AND c.expires_at > ?',
            'renewal-failed' => " AND latest.status IN ('requeued','failed') AND latest.finished_at IS NOT NULL",
            'all' => '',
        };
    }

    private static function utc(DateTimeImmutable $now): string
    {
        return $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** @return list<string> */
    private static function windowParams(DateTimeImmutable $now, string $filter): array
    {
        $days = $filter === 'next-10-days' ? self::NEAR_TERM_WINDOW_DAYS : self::REVIEW_WINDOW_DAYS;
        $params = [self::utc($now->setTimezone(new DateTimeZone('UTC'))->modify('+' . $days . ' days'))];
        if ($filter === 'expired' || $filter === 'next-10-days') { $params[] = self::utc($now); }
        return $params;
    }
}
