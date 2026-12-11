<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;

/** Read-only operator inventory; never invoked by a public route or scheduler.
 * @psalm-api
 */
final class StatisticsRetentionPreview
{
    /** @return array{before_local_date:string,eligible_days:int,days_at_or_after_cutoff:int,other_binding_or_zone_days:int,
     *     oldest_eligible_local_date:?string,newest_eligible_local_date:?string, page_breakdown?:array{eligible_days:int,days_at_or_after_cutoff:int}} */
    public static function inspect(PDO $pdo, int $service, int $customer, int $website, mixed $zone, string $before, DateTimeImmutable $now, bool $includePages = false): array
    {
        if ($service < 1 || $customer < 1 || $website < 0 || !StatisticsPeriod::allowsTimezone($zone)) {
            throw new DomainException('Supply the exact configured site identity and statistics timezone.');
        }
        $timezone = new DateTimeZone($zone);
        $cutoff = strlen($before) === 10 ? DateTimeImmutable::createFromFormat('!Y-m-d', $before, $timezone) : false;
        if (!$cutoff || $cutoff->format('Y-m-d') !== $before || (int) $cutoff->format('Y') < 2000
            || $before > $now->setTimezone($timezone)->format('Y-m-d')) {
            throw new DomainException('Supply an exclusive cutoff in YYYY-MM-DD using the source timezone, no later than today.');
        }
        // Resolve identity and count in one read, without taking writer locks. Limit even
        // mismatched-binding counts to the currently authorized customer and service.
        // Inventory only whether each exact day has a page breakdown. Do
        // not select its JSON, page IDs, view totals, or other saved payload.
        $pageJoin = $includePages ? " LEFT JOIN website_statistics_pilot_page_days pd
            ON pd.service_id=d.service_id AND pd.customer_id=d.customer_id
            AND pd.website_binding=d.website_binding AND pd.reporting_zone=d.reporting_zone
            AND pd.local_date=d.local_date" : '';
        $pageFlag = $includePages ? ', pd.local_date AS page_day' : '';
        $pageCounts = $includePages ? ",
                COUNT(CASE WHEN bucket='eligible' AND page_day IS NOT NULL THEN 1 END) AS page_old_count,
                COUNT(CASE WHEN bucket='retained' AND page_day IS NOT NULL THEN 1 END) AS page_keep_count" : '';
        $query = $pdo->prepare("WITH binding AS (
                SELECT COUNT(*) AS matches_count, COALESCE(MAX(id), 0) AS website_id
                FROM websites WHERE service_id = ?
            ), scope AS (
                SELECT services.id, services.customer_id FROM services CROSS JOIN binding
                WHERE services.id = ? AND services.customer_id = ? AND service_type = 'website_hosting'
                AND status = 'active' AND matches_count <= 1 AND website_id = ?
            ), daily_inventory AS (
                SELECT scope.id AS scoped_service, d.local_date,
                    CASE
                        WHEN d.local_date IS NULL THEN 'none'
                        WHEN d.website_binding <> ? OR d.reporting_zone <> ? THEN 'other'
                        WHEN d.local_date < ? THEN 'eligible'
                        ELSE 'retained'
                    END AS bucket" . $pageFlag . "
                FROM scope LEFT JOIN website_statistics_pilot_days d ON d.service_id = scope.id AND d.customer_id = scope.customer_id" . $pageJoin . "
            )
            SELECT COUNT(scoped_service) > 0 AS valid_scope,
                COUNT(CASE WHEN bucket='eligible' THEN 1 END) AS old_count,
                COUNT(CASE WHEN bucket='retained' THEN 1 END) AS keep_count,
                COUNT(CASE WHEN bucket='other' THEN 1 END) AS mismatched_count,
                MIN(CASE WHEN bucket='eligible' THEN local_date END) AS oldest_eligible,
                MAX(CASE WHEN bucket='eligible' THEN local_date END) AS newest_eligible" . $pageCounts . "
            FROM daily_inventory");
        foreach ([$service, $service, $customer, $website, $website, $zone, $before] as $i => $value) {
            $query->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $query->execute();
        $row = $query->fetch(PDO::FETCH_NUM);
        if (!is_array($row) || (string) $row[0] !== '1') {
            throw new DomainException('The active owner and exact website binding could not be verified.');
        }
        $oldest = $row[4] ?? null;
        $newest = $row[5] ?? null;
        if ((int) $row[1] > 0) {
            $oldest = self::savedLocalDate($oldest, $before);
            $newest = self::savedLocalDate($newest, $before);
            if ($oldest > $newest) {
                throw new DomainException('Stored retention date bounds could not be verified.');
            }
        } elseif ($oldest !== null || $newest !== null) {
            throw new DomainException('Stored retention date bounds could not be verified.');
        }
        $result = [
            'before_local_date' => $before,
            'eligible_days' => (int) $row[1],
            'days_at_or_after_cutoff' => (int) $row[2],
            'other_binding_or_zone_days' => (int) $row[3],
            'oldest_eligible_local_date' => $oldest,
            'newest_eligible_local_date' => $newest,
        ];
        if ($includePages) {
            $result['page_breakdown'] = ['eligible_days'=>(int) $row[6], 'days_at_or_after_cutoff'=>(int) $row[7]];
        }
        return $result;
    }

    private static function savedLocalDate(mixed $value, string $before): string
    {
        $date = is_string($value) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value) === 1
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC')) : false;
        if (!is_string($value) || $date === false || $date->format('Y-m-d') !== $value
            || (int) $date->format('Y') < 2000 || $value >= $before) {
            throw new DomainException('Stored retention date bounds could not be verified.');
        }
        return $value;
    }
}
