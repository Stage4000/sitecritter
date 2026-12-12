<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\UniqueJsonObjectKeys;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use PDOStatement;
use Throwable;

/** Private batch boundary used by the local operator command; never called by website delivery.
 * @psalm-api
 */
final class StatisticsDailyImport
{
    public const MAX_BYTES = 12288;

    /** @return array{new:int,unchanged:int,batch_sha256:string} */
    public static function process(PDO $pdo, string $json, int $pilotService, mixed $pilotZone, DateTimeImmutable $now, ?string $reviewedDigest = null): array
    {
        if (strlen($json) > self::MAX_BYTES || $pilotService < 1 || !StatisticsPeriod::allowsTimezone($pilotZone)) {
            throw new DomainException('The private statistics import is not configured or the batch is too large.');
        }
        $digest = hash('sha256', $json);
        $apply = $reviewedDigest !== null;
        if ($reviewedDigest !== null && (!preg_match('/^[a-f0-9]{64}$/D', $reviewedDigest)
            || !hash_equals($digest, $reviewedDigest))) {
            throw new DomainException('The batch differs from the reviewed preview. Preview this exact file before applying it.');
        }
        /** @var mixed $decoded */
        $decoded = json_decode($json, false, 10, JSON_THROW_ON_ERROR);
        UniqueJsonObjectKeys::requireUnique($json);
        $batch = $decoded instanceof \stdClass ? get_object_vars($decoded) : [];
        if (count($batch) !== 5 || ($batch['service_id'] ?? null) !== $pilotService
            || ($batch['timezone'] ?? null) !== $pilotZone || !is_int($batch['customer_id'] ?? null) || $batch['customer_id'] < 1
            || !is_int($batch['website_binding'] ?? null) || $batch['website_binding'] < 0
            || !is_array($batch['days'] ?? null) || !array_is_list($batch['days']) || count($batch['days']) < 1 || count($batch['days']) > 31) {
            throw new DomainException('The batch does not match the configured statistics pilot.');
        }
        $customer = $batch['customer_id'];
        $website = $batch['website_binding'];
        $zone = new DateTimeZone($pilotZone);
        $utc = new DateTimeZone('UTC');
        $days = [];
        /** @var mixed $row */
        foreach ($batch['days'] as $row) {
            $input = $row instanceof \stdClass ? get_object_vars($row) : [];
            if (count($input) !== 4 || !is_string($input['date'] ?? null)
                || !is_int($input['views'] ?? null) || !array_key_exists('visitor_days', $input)
                || ($input['visitor_days'] !== null && !is_int($input['visitor_days']))
                || !is_string($input['finalized_at_utc'] ?? null)) {
                throw new DomainException('Each row must contain a date, views, an integer or null visitor estimate and a UTC finalization time.');
            }
            $date = $input['date'];
            $stamp = $input['finalized_at_utc'];
            $views = $input['views'];
            $visitors = $input['visitor_days'];
            $boundary = strlen($date) === 10 ? DateTimeImmutable::createFromFormat('!Y-m-d', $date, $zone) : false;
            $finalized = strlen($stamp) === 20 ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $stamp, $utc) : false;
            if (!$boundary || $boundary->format('Y-m-d') !== $date || (int) $boundary->format('Y') < 2000
                || !$finalized || $finalized->format('Y-m-d\TH:i:s\Z') !== $stamp || $finalized > $now
                || $finalized < $boundary->modify('tomorrow') || $views < 0 || $views > 100000000
                || ($visitors !== null && ($visitors < 0 || $visitors > $views)) || isset($days[$date])) {
                throw new DomainException('The batch contains duplicate, unfinished or invalid daily totals.');
            }
            $days[$date] = [$views, $visitors, $finalized->format('Y-m-d H:i:s')];
        }
        ksort($days, SORT_STRING);
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo->inTransaction() || !in_array($driver, ['mysql', 'sqlite'], true)
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new DomainException('The statistics import needs its own supported database transaction.');
        }

        if (!$pdo->beginTransaction()) {
            throw new DomainException('The statistics import could not begin its transaction.');
        }
        try {
            if ($driver === 'mysql') {
                self::requireTransactionalStore($pdo);
            }
            // Lock the parent before checking the exact website identity and immutable daily buckets.
            $lock = $apply && $driver === 'mysql' ? ' FOR UPDATE' : '';
            $scope = $pdo->prepare("SELECT id FROM services WHERE id = ? AND customer_id = ?
                AND service_type = 'website_hosting' AND status = 'active'" . $lock);
            $scope->execute([$pilotService, $customer]);
            if ($scope->fetchColumn() === false) {
                throw new DomainException('The active website service is not available for this owner.');
            }
            $binding = $pdo->prepare('SELECT id FROM websites WHERE service_id = ? ORDER BY id LIMIT 2' . $lock);
            $binding->execute([$pilotService]);
            $ids = $binding->fetchAll(PDO::FETCH_COLUMN);
            if (count($ids) > 1 || (int) ($ids[0] ?? 0) !== $website) {
                throw new DomainException('The saved website binding has changed or is ambiguous.');
            }
            $read = $pdo->prepare('SELECT views, visitor_days, finalized_at_utc FROM website_statistics_pilot_days
                WHERE service_id = ? AND customer_id = ? AND website_binding = ? AND reporting_zone = ? AND local_date = ?' . $lock);
            $insert = $apply ? $pdo->prepare('INSERT INTO website_statistics_pilot_days
                (service_id, customer_id, website_binding, reporting_zone, local_date, views, visitor_days, finalized_at_utc)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)') : null;
            if ($insert === false) {
                throw new DomainException('The statistics write could not be prepared.');
            }
            $added = 0;
            $unchanged = 0;
            foreach ($days as $date => [$views, $visitors, $stamp]) {
                $identity = [$pilotService, $customer, $website, $pilotZone, $date];
                $read->execute($identity);
                $row = $read->fetch(PDO::FETCH_NUM);
                $read->closeCursor();
                if (is_array($row)) {
                    $savedVisitors = $row[1] === null ? null : (int) $row[1];
                    if ((int) $row[0] !== $views || $savedVisitors !== $visitors || $row[2] !== $stamp) {
                        throw new DomainException('A finalized day already exists with different values; no days were imported.');
                    }
                    $unchanged++;
                    continue;
                }
                if ($insert !== null) {
                    $insert->execute([...$identity, $views, $visitors, $stamp]);
                }
                $added++;
            }
            $finished = $apply ? $pdo->commit() : $pdo->rollBack();
            if (!$finished) {
                throw new \RuntimeException('The statistics import transaction outcome is unconfirmed.');
            }
            return ['new' => $added, 'unchanged' => $unchanged, 'batch_sha256' => $digest];
        } catch (Throwable $error) {
            try {
                $pdo->rollBack();
            } catch (Throwable) {
                // The database may already have aborted it; preserve the original failure.
            }
            throw $error;
        }
    }

    private static function requireTransactionalStore(PDO $pdo): void
    {
        // Hold table metadata locks through the batch so a concurrent schema
        // change cannot invalidate the ownership reads or the rollback guarantee.
        foreach (['services', 'websites', 'website_statistics_pilot_days'] as $table) {
            $query = $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
            if (!$query instanceof PDOStatement) {
                throw new DomainException('The private statistics tables are unavailable.');
            }
            $query->closeCursor();
        }
        $statement = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('services','websites','website_statistics_pilot_days')");
        if (!$statement instanceof PDOStatement) {
            throw new DomainException('The private statistics table engines could not be confirmed.');
        }
        $engines = $statement->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (['services', 'websites', 'website_statistics_pilot_days'] as $table) {
            $engine = $engines[$table] ?? null;
            if (!is_string($engine) || strtoupper($engine) !== 'INNODB') {
                throw new DomainException('Use transactional InnoDB tables for private statistics import.');
            }
        }
    }
}
