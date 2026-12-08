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
    /** @return array{before_local_date:string,eligible_days:int,days_at_or_after_cutoff:int,other_binding_or_zone_days:int} */
    public static function inspect(PDO $pdo, int $service, int $customer, int $website, mixed $zone, string $before, DateTimeImmutable $now): array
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
        $query = $pdo->prepare("WITH binding AS (
                SELECT COUNT(*) AS matches_count, COALESCE(MAX(id), 0) AS website_id
                FROM websites WHERE service_id = ?
            ), scope AS (
                SELECT services.id, services.customer_id FROM services CROSS JOIN binding
                WHERE services.id = ? AND services.customer_id = ? AND service_type = 'website_hosting'
                AND status = 'active' AND matches_count <= 1 AND website_id = ?
            )
            SELECT COUNT(scope.id) > 0 AS valid_scope,
                COUNT(CASE WHEN d.website_binding = ? AND d.reporting_zone = ? AND d.local_date < ? THEN 1 END) AS old_count,
                COUNT(CASE WHEN d.website_binding = ? AND d.reporting_zone = ? AND d.local_date >= ? THEN 1 END) AS keep_count,
                COUNT(CASE WHEN d.website_binding <> ? OR d.reporting_zone <> ? THEN 1 END) AS mismatched_count
            FROM scope LEFT JOIN website_statistics_pilot_days d ON d.service_id = scope.id AND d.customer_id = scope.customer_id");
        foreach ([$service, $service, $customer, $website, $website, $zone, $before, $website, $zone, $before, $website, $zone] as $i => $value) {
            $query->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $query->execute();
        $row = $query->fetch(PDO::FETCH_NUM);
        if (!is_array($row) || (string) $row[0] !== '1') {
            throw new DomainException('The active owner and exact website binding could not be verified.');
        }
        return [
            'before_local_date' => $before,
            'eligible_days' => (int) $row[1],
            'days_at_or_after_cutoff' => (int) $row[2],
            'other_binding_or_zone_days' => (int) $row[3],
        ];
    }
}
