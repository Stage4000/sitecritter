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
    private static function renewal(string $matches): string
    {
        return "
        LEFT JOIN job_attempts latest ON latest.id = (
            SELECT a.id FROM jobs j JOIN job_attempts a ON a.job_id=j.id
            WHERE j.type='ssl.renew_certificate'
              AND " . $matches . "
              AND a.status IN ('completed','requeued','failed')
            ORDER BY j.id DESC, a.id DESC LIMIT 1
        )";
    }

    private static function pendingRenewal(string $matches): string
    {
        return "
        LEFT JOIN jobs pending ON pending.id = (
            SELECT j.id FROM jobs j
            WHERE j.type='ssl.renew_certificate' AND j.status IN ('queued','running')
              AND " . $matches . "
            ORDER BY j.id DESC LIMIT 1
        )";
    }

    /** Match the same exact positive ID forms and legacy bindings admitted by the worker. */
    private static function matchingTarget(PDO $pdo): string
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $fields = [];
        foreach (['certificate_id' => 'c.id', 'service_id' => 'c.service_id', 'domain_id' => 'c.domain_id'] as $key => $column) {
            $path = '$.' . $key;
            $extract = "JSON_EXTRACT(j.payload_json, '$path')";
            $value = $mysql ? "JSON_UNQUOTE($extract)" : $extract;
            $type = $mysql ? "LOWER(JSON_TYPE($extract))" : "JSON_TYPE(j.payload_json, '$path')";
            $textType = $mysql ? 'string' : 'text';
            $fields[$key] = [$type, "($type IN ('integer', '$textType') AND HEX($value) = HEX(CAST($column AS CHAR)))"];
        }
        [$serviceType, $service] = $fields['service_id'];
        [$domainType, $domain] = $fields['domain_id'];
        [, $certificate] = $fields['certificate_id'];

        $versionPath = '$.saved_validity';
        $versionExtract = "JSON_EXTRACT(j.payload_json, '$versionPath')";
        $versionValue = $mysql ? "JSON_UNQUOTE($versionExtract)" : $versionExtract;
        $versionType = $mysql ? "LOWER(JSON_TYPE($versionExtract))" : "JSON_TYPE(j.payload_json, '$versionPath')";
        $versionText = $mysql ? 'string' : 'text';
        $validity = self::validityExpression($pdo, $mysql);
        // Certificate-only and previously bound legacy jobs have no version.
        // Explicit null or a stale/malformed version is not legacy evidence.
        return "CASE WHEN JSON_VALID(j.payload_json) THEN $certificate AND (
            ($versionType IS NULL AND (($serviceType IS NULL AND $domainType IS NULL) OR ($service AND $domain)))
            OR ($service AND $domain AND $versionType='$versionText' AND HEX($versionValue)=HEX($validity))
        ) ELSE 0 END";
    }

    private static function validityExpression(PDO $pdo, bool $mysql): string
    {
        // These are the same two ASCII date strings/nulls that the renewal
        // worker hashes as a compact JSON array, not a provider certificate ID.
        if ($mysql) {
            return "SHA2(CONCAT('[',COALESCE(JSON_QUOTE(CAST(c.issued_at AS CHAR)),'null'),',',
                COALESCE(JSON_QUOTE(CAST(c.expires_at AS CHAR)),'null'),']'),256)";
        }
        $digest = static fn (?string $issued, ?string $expires): string =>
            hash('sha256', json_encode([$issued, $expires], JSON_THROW_ON_ERROR));
        if ($pdo instanceof \Pdo\Sqlite) {
            $available = $pdo->createFunction('sitecritter_certificate_validity', $digest, 2);
        } elseif (PHP_VERSION_ID < 80400) {
            // The dynamic PDO SQLite API is only used on PHP versions that
            // predate the driver-specific class.
            $legacy = [$pdo, 'sqliteCreateFunction'];
            $available = $legacy('sitecritter_certificate_validity', $digest, 2) === true;
        } else {
            $available = false;
        }
        if (!$available) { throw new RuntimeException('The saved certificate version could not be verified.'); }
        return 'sitecritter_certificate_validity(CAST(c.issued_at AS TEXT),CAST(c.expires_at AS TEXT))';
    }

    /** @var string */
    private const FILTER = "
        WHERE c.status='active' AND HEX(c.provider)=HEX('acme-dns01-certbot')
          AND s.service_type='website_hosting' AND s.status IN ('active','runtime_ready') AND s.parent_hold_service_id IS NULL
          AND d.domain_name <> '' AND HEX(c.common_name)=HEX(d.domain_name)";

    /** @return 'all'|'expired'|'renewal-failed'|'next-10-days'|'incomplete-dates' */
    public static function filter(mixed $input): string
    {
        return match ($input) {
            'expired' => 'expired', 'renewal-failed' => 'renewal-failed',
            'next-10-days' => 'next-10-days', 'incomplete-dates' => 'incomplete-dates', default => 'all',
        };
    }

    /** @param 'all'|'expired'|'renewal-failed'|'next-10-days'|'incomplete-dates' $filter */
    public static function count(PDO $pdo, DateTimeImmutable $now, string $filter = 'all', ?int $certificateId = null): int
    {
        $statement = $pdo->prepare('SELECT COUNT(*) ' . self::FROM
            . ($filter === 'renewal-failed' ? self::renewal(self::matchingTarget($pdo)) : '') . self::FILTER . self::narrowing($filter)
            . ($certificateId === null ? '' : ' AND c.id = ?'));
        $params = self::windowParams($now, $filter);
        if ($certificateId !== null) { $params[] = (string) $certificateId; }
        if ($statement === false || !$statement->execute($params)) {
            throw new RuntimeException('The saved certificate count is unavailable.');
        }
        return (int) $statement->fetchColumn();
    }

    /** @param 'all'|'expired'|'renewal-failed'|'next-10-days'|'incomplete-dates' $filter
     * @return array{records:list<array{id:int,serviceId:int,domain:string,expiresAt:?string,expired:bool,deliveryHeld:bool,renewalJobId:?int,renewalFailedAt:?string,pendingRenewalJobId:?int,pendingRenewalStatus:'queued'|'running'|null}>,total:int,page:int,lastPage:int} */
    public static function listing(PDO $pdo, DateTimeImmutable $now, int $page, string $filter = 'all', ?int $certificateId = null): array
    {
        $total = self::count($pdo, $now, $filter, $certificateId);
        $lastPage = min(self::MAX_PAGE, max(1, (int) ceil($total / self::PAGE_SIZE)));
        $page = max(1, min($lastPage, $page));
        $offset = ($page - 1) * self::PAGE_SIZE;
        $matches = self::matchingTarget($pdo);
        $statement = $pdo->prepare('SELECT c.id, c.service_id, d.domain_name, c.expires_at, s.suspension_reason,
                latest.job_id AS renewal_job_id, latest.finished_at AS renewal_failed_at, latest.status AS renewal_attempt_status,
                pending.id AS pending_renewal_job_id, pending.status AS pending_renewal_status '
            . self::FROM . self::renewal($matches) . self::pendingRenewal($matches) . self::FILTER
            . self::narrowing($filter) . ($certificateId === null ? '' : ' AND c.id = ?')
            . ' ORDER BY c.expires_at ASC, c.id ASC LIMIT ? OFFSET ?');
        $params = self::windowParams($now, $filter);
        if ($certificateId !== null) { $params[] = $certificateId; }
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
            if (!is_string($row['domain_name'] ?? null)) {
                continue;
            }
            $expiry = $filter !== 'incomplete-dates' && is_string($row['expires_at'] ?? null) ? $row['expires_at'] : null;
            $failed = in_array($row['renewal_attempt_status'] ?? null, ['requeued', 'failed'], true)
                && is_string($row['renewal_failed_at'] ?? null);
            $pending = match ($row['pending_renewal_status'] ?? null) {
                'queued' => 'queued',
                'running' => 'running',
                default => null,
            };
            $records[] = ['id'=>(int) ($row['id'] ?? 0), 'serviceId'=>(int) ($row['service_id'] ?? 0),
                'domain'=>$row['domain_name'], 'expiresAt'=>$expiry, 'expired'=>$expiry !== null && $expiry <= $utc,
                'deliveryHeld'=>is_string($row['suspension_reason'] ?? null) && trim($row['suspension_reason']) !== '',
                'renewalJobId'=>$failed ? (int) $row['renewal_job_id'] : null,
                'renewalFailedAt'=>$failed ? $row['renewal_failed_at'] : null,
                'pendingRenewalJobId'=>$pending === null ? null : (int) $row['pending_renewal_job_id'],
                'pendingRenewalStatus'=>$pending];
        }
        return ['records'=>$records, 'total'=>$total, 'page'=>$page, 'lastPage'=>$lastPage];
    }

    /** @param 'all'|'expired'|'renewal-failed'|'next-10-days'|'incomplete-dates' $filter */
    private static function narrowing(string $filter): string
    {
        if ($filter === 'incomplete-dates') {
            return " AND (c.issued_at IS NULL OR c.expires_at IS NULL OR c.issued_at < '1000-01-01 00:00:00'
                OR c.expires_at <= c.issued_at OR c.issued_at > ?)";
        }
        return " AND c.issued_at >= '1000-01-01 00:00:00' AND c.issued_at <= ?
            AND c.expires_at > c.issued_at AND c.expires_at <= ?" . match ($filter) {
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
        $utc = self::utc($now);
        if ($filter === 'incomplete-dates') { return [$utc]; }
        $days = $filter === 'next-10-days' ? self::NEAR_TERM_WINDOW_DAYS : self::REVIEW_WINDOW_DAYS;
        $params = [$utc, self::utc($now->setTimezone(new DateTimeZone('UTC'))->modify('+' . $days . ' days'))];
        if ($filter === 'expired' || $filter === 'next-10-days') { $params[] = $utc; }
        return $params;
    }
}
