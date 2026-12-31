<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/**
 * Saved registrar data for the direct owner's website services. Do not derive
 * registration ownership, payment or renewal consent from a DNS connection.
 *
 * @phpstan-type Group 'past'|'soon'|'review'|'later'|'external'
 * @phpstan-type Entry array{service:int,id:int,domain:string,site:string,group:Group,date:?string,failed:bool,simulated:bool}
 */
final class CustomerDomainDirectory
{
    private const PAGE_SIZE = 12;

    /**
     * @return array{today:string,query:string,filter:string,counts:array<string,int>,records:list<Entry>,page:int,lastPage:int}
     */
    public static function listing(
        PDO $pdo,
        int $customerId,
        DateTimeImmutable $now,
        mixed $search = null,
        mixed $show = null,
        mixed $number = null
    ): array {
        if ($customerId < 1) {
            throw new RuntimeException('A customer account is required.');
        }
        $utc = $now->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0);
        $today = $utc->format('Y-m-d');
        $query = DashboardServiceSearch::query($search);
        $filter = match ($show) {
            'past', 'soon', 'review', 'later', 'external' => $show,
            default => 'all',
        };
        $page = filter_var($number, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;

        // Keep the same scope and date rules for counts and page boundaries.
        // In particular, never put an old date from a failed refresh in "soon".
        $valid = DomainRenewalNotice::validExpirySql($pdo);
        $sql = "SELECT d.id, d.domain_name, d.service_id, s.name AS site_name, d.expires_at,
                CASE WHEN LENGTH(COALESCE(d.registrar_last_error,'')) > 0 THEN 1 ELSE 0 END AS failed,
                CASE WHEN d.registrar_provider = 'simulated' THEN 1 ELSE 0 END AS simulated,
                CASE
                    WHEN LENGTH(COALESCE(d.registrar_last_error,'')) > 0 THEN 'review'
                    WHEN COALESCE(d.registrar_provider,'') = '' AND d.registrar_status = 'external' THEN 'external'
                    WHEN HEX(COALESCE(d.registrar_provider,'')) NOT IN (HEX('namesilo'),HEX('simulated'))
                        OR HEX(COALESCE(d.registrar_status,'')) NOT IN (HEX('active'),HEX('expired'))
                        OR NOT COALESCE(($valid), 0)
                        OR (d.registrar_status = 'expired' AND d.expires_at >= ?) THEN 'review'
                    WHEN d.expires_at < ? THEN 'past'
                    WHEN d.expires_at < ? THEN 'soon'
                    ELSE 'later'
                END AS bucket
            FROM domains d JOIN services s ON s.id = d.service_id AND s.customer_id = d.customer_id
            WHERE d.customer_id = ? AND s.service_type = 'website_hosting' AND TRIM(d.domain_name) <> ''";
        $params = [$utc->modify('+1 day')->format('Y-m-d'), $today, $utc->modify('+31 days')->format('Y-m-d'), $customerId];
        if ($query !== '') {
            $sql .= " AND (LOWER(d.domain_name) LIKE LOWER(?) ESCAPE '!' OR LOWER(s.name) LIKE LOWER(?) ESCAPE '!')";
            $needle = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $params[] = $needle;
            $params[] = $needle;
        }
        $totals = $pdo->prepare("SELECT bucket, COUNT(*) FROM ($sql) owned GROUP BY bucket");
        if (!$totals || !$totals->execute($params)) {
            throw new RuntimeException('Domain totals unavailable.');
        }
        $counts = ['past' => 0, 'soon' => 0, 'review' => 0, 'later' => 0, 'external' => 0];
        foreach ($totals->fetchAll(PDO::FETCH_KEY_PAIR) as $bucket => $count) {
            $counts[(string) $bucket] = (int) $count;
        }
        $counts['all'] = array_sum($counts);
        $lastPage = max(1, (int) ceil($counts[$filter] / self::PAGE_SIZE));
        $page = min($page, $lastPage);
        $where = '';
        if ($filter !== 'all') {
            $where = ' WHERE bucket = ?';
            $params[] = $filter;
        }
        $offset = ($page - 1) * self::PAGE_SIZE;
        $list = $pdo->prepare("SELECT * FROM ($sql) owned $where
            ORDER BY CASE bucket WHEN 'past' THEN 0 WHEN 'soon' THEN 1 WHEN 'review' THEN 2 WHEN 'later' THEN 3 ELSE 4 END,
                CASE WHEN bucket IN ('past','soon','later') THEN expires_at END, domain_name, id
            LIMIT " . self::PAGE_SIZE . " OFFSET $offset");
        if (!$list || !$list->execute($params)) {
            throw new RuntimeException('Domain records unavailable.');
        }
        $records = [];
        /** @var list<array{id:int|string,service_id:int|string,domain_name:string,site_name:string,bucket:Group,expires_at:?string,failed:int|string,simulated:int|string}> $rows */
        $rows = $list->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $records[] = [
                'id' => (int) $row['id'], 'service' => (int) $row['service_id'],
                'domain' => $row['domain_name'], 'site' => $row['site_name'], 'group' => $row['bucket'],
                'date' => $row['bucket'] === 'external' ? null : DomainRenewalNotice::savedDate($row['expires_at']),
                'failed' => (bool) $row['failed'], 'simulated' => (bool) $row['simulated'],
            ];
        }

        return compact('today', 'query', 'filter', 'counts', 'records', 'page', 'lastPage');
    }
}
