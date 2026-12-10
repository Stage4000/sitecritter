<?php
declare(strict_types=1);

use App\Services\StatisticsDailyImport;
use App\Services\StatisticsPeriod;
use App\Services\StatisticsSavedDays;

require_once dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';

function statistics_import_synthetic_database(): PDO
{
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, service_type TEXT NOT NULL, status TEXT NOT NULL);
        CREATE TABLE websites(id INTEGER PRIMARY KEY, service_id INTEGER NOT NULL);
        INSERT INTO services VALUES
          (10, 1, 'website_hosting', 'active'), (11, 1, 'email_service', 'active'),
          (12, 2, 'website_hosting', 'active'), (13, 1, 'website_hosting', 'runtime_ready');
        INSERT INTO websites VALUES (51, 12)");
    statistics_saved_days_schema($db);
    return $db;
}

/** @return array{date:string,views:int,visitor_days:int,finalized_at_utc:string} */
function statistics_import_day(string $date, int $views = 0, string $stamp = '2026-11-03T09:00:00Z'): array
{
    return ['date' => $date, 'views' => $views, 'visitor_days' => min(2, $views), 'finalized_at_utc' => $stamp];
}

/** @param list<array<mixed>> $days */
function statistics_import_envelope(array $days, int $service = 10, int $customer = 1, int $website = 0, string $zone = 'America/Los_Angeles'): string
{
    return json_encode(['service_id'=>$service, 'customer_id'=>$customer, 'website_binding'=>$website, 'timezone'=>$zone, 'days'=>$days], JSON_THROW_ON_ERROR);
}

function statistics_import_test_rejection(callable $call): void
{
    try {
        $call();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException('The unsupported batch should have been refused.');
}

return [
    'private statistics preview is read-only and saved totals reach the exact owner reader' => static function (): void {
        $db = statistics_import_synthetic_database();
        $zone = 'America/Los_Angeles';
        $now = new DateTimeImmutable('2026-11-04T10:00:00Z');
        $json = statistics_import_envelope([statistics_import_day('2026-11-02', 5), statistics_import_day('2026-11-01')]);
        $preview = StatisticsDailyImport::process($db, $json, 10, $zone, $now);
        $digest = hash('sha256', $json);
        test_assert_same(['new'=>2,'unchanged'=>0,'batch_sha256'=>$digest], $preview);
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_statistics_pilot_days')->fetchColumn());
        test_assert_same(['new'=>2,'unchanged'=>0,'batch_sha256'=>$digest], StatisticsDailyImport::process($db, $json, 10, $zone, $now, $digest));
        test_assert_same(['new'=>0,'unchanged'=>2,'batch_sha256'=>$digest], StatisticsDailyImport::process($db, $json, 10, $zone, $now, $digest));
        $period = new StatisticsPeriod(['period'=>'custom', 'start'=>'2026-11-01', 'end'=>'2026-11-02', 'timezone'=>$zone], $now);
        $report = StatisticsSavedDays::report($db, 10, 1, 0, $period, $now);
        test_assert_same([0, 5], array_column($report['daily'], 'views'));
        test_assert_same(5, $report['views']);
        test_assert_same(null, $report['previousViews']);
        test_assert_same('noSavedDays', StatisticsSavedDays::report($db, 10, 2, 0, $period, $now)['state']);
        $bound = statistics_import_envelope([statistics_import_day('2026-11-02', 8)], 12, 2, 51);
        $boundDigest = StatisticsDailyImport::process($db, $bound, 12, $zone, $now)['batch_sha256'];
        test_assert_same(['new'=>1,'unchanged'=>0,'batch_sha256'=>$boundDigest], StatisticsDailyImport::process($db, $bound, 12, $zone, $now, $boundDigest));
        test_assert_same('noSavedDays', StatisticsSavedDays::report($db, 12, 2, 0, $period, $now)['state']);
        test_assert_same([null, 8], array_column(StatisticsSavedDays::report($db, 12, 2, 51, $period, $now)['daily'], 'views'));
    },
    'private statistics import refuses mismatched ownership, website, lifecycle and ambiguous day boundaries' => static function (): void {
        $db = statistics_import_synthetic_database();
        $zone = 'America/Los_Angeles';
        $now = new DateTimeImmutable('2026-11-04T10:00:00Z');
        $day = statistics_import_day('2026-11-01');
        foreach ([
            [statistics_import_envelope([$day], 10, 2), 10, $zone],
            [statistics_import_envelope([$day], 12, 2, 0), 12, $zone],
            [statistics_import_envelope([$day], 11), 11, $zone],
            [statistics_import_envelope([$day], 13), 13, $zone],
            [statistics_import_envelope([$day], 12, 2, 51), 10, $zone],
            [statistics_import_envelope([$day], 10, 1, 0, 'UTC'), 10, $zone],
            [statistics_import_envelope([$day + ['url'=>'example.test']]), 10, $zone],
            [statistics_import_envelope([$day, $day]), 10, $zone],
            [statistics_import_envelope([statistics_import_day('2026-11-01', 0, '2026-11-02T07:59:59Z')]), 10, $zone],
            [statistics_import_envelope([statistics_import_day('2026-11-04', 0, '2026-11-05T09:00:00Z')]), 10, $zone],
            [statistics_import_envelope([statistics_import_day('2026-11-01', 100000001)]), 10, $zone],
            [statistics_import_envelope([statistics_import_day('2026-11-01', -1)]), 10, $zone],
        ] as [$json, $service, $configured]) {
            statistics_import_test_rejection(static fn () => StatisticsDailyImport::process($db, $json, $service, $configured, $now, hash('sha256', $json)));
        }
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_statistics_pilot_days')->fetchColumn());
    },
    'an apply receipt does not authorize changed bytes or bypass a fresh binding check' => static function (): void {
        $db = statistics_import_synthetic_database();
        $zone = 'America/Los_Angeles';
        $now = new DateTimeImmutable('2026-11-04T10:00:00Z');
        $json = statistics_import_envelope([statistics_import_day('2026-11-02', 5)]);
        $digest = StatisticsDailyImport::process($db, $json, 10, $zone, $now)['batch_sha256'];
        foreach ([$json . "\n", statistics_import_envelope([statistics_import_day('2026-11-02', 6)])] as $changed) {
            statistics_import_test_rejection(static fn () => StatisticsDailyImport::process($db, $changed, 10, $zone, $now, $digest));
        }
        statistics_import_test_rejection(static fn () => StatisticsDailyImport::process($db, $json, 10, $zone, $now, 'not-a-receipt'));
        $db->exec('INSERT INTO websites VALUES (52, 10)');
        statistics_import_test_rejection(static fn () => StatisticsDailyImport::process($db, $json, 10, $zone, $now, $digest));
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_statistics_pilot_days')->fetchColumn());
    },
    'a conflicting finalized statistics day rolls back new dates and never overwrites the original' => static function (): void {
        $db = statistics_import_synthetic_database();
        $zone = 'America/Los_Angeles';
        $now = new DateTimeImmutable('2026-11-04T10:00:00Z');
        $older = statistics_import_day('2026-11-01');
        $later = statistics_import_day('2026-11-02', 5);
        $original = statistics_import_envelope([$later]);
        StatisticsDailyImport::process($db, $original, 10, $zone, $now, hash('sha256', $original));
        $conflict = statistics_import_envelope([$older, statistics_import_day('2026-11-02', 6)]);
        statistics_import_test_rejection(static fn () => StatisticsDailyImport::process($db, $conflict, 10, $zone, $now, hash('sha256', $conflict)));
        test_assert_same(['2026-11-02'], $db->query('SELECT local_date FROM website_statistics_pilot_days')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_same(5, (int) $db->query('SELECT views FROM website_statistics_pilot_days')->fetchColumn());
        test_assert_same(false, $db->inTransaction());
    },
    'statistics imports refuse ambiguous JSON before preview or any reviewed write' => static function (): void {
        $db = statistics_import_synthetic_database();
        $now = new DateTimeImmutable('2026-11-04T10:00:00Z');
        $good = statistics_import_envelope([
            statistics_import_day('2026-11-01', 5), statistics_import_day('2026-11-02', 6),
        ]);
        $decoded = json_decode($good);
        $numberedObject = json_encode(['days'=>(object) $decoded->days] + (array) $decoded, JSON_THROW_ON_ERROR);
        $duplicate = [
            str_replace('"customer_id":1', '"customer_id":2,"customer_id":1', $good),
            str_replace('"views":5', '"views":99,"v\u0069ews":5', $good),
            str_replace('"date":"2026-11-01"', '"date":"2026-10-01","date":"2026-11-01"', $good),
        ];
        foreach ($duplicate as $batch) {
            foreach ([null,hash('sha256',$batch)] as $reviewed) {
                test_assert_throws(fn () => StatisticsDailyImport::process($db,$batch,10,'America/Los_Angeles',$now,$reviewed),
                    DomainException::class,'repeats a field');
                test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_statistics_pilot_days')->fetchColumn());
                test_assert_same(false, $db->inTransaction());
            }
        }
        test_assert_throws(fn () => StatisticsDailyImport::process($db,$numberedObject,10,'America/Los_Angeles',$now),
            DomainException::class,'does not match');
        $preview = StatisticsDailyImport::process($db,$good,10,'America/Los_Angeles',$now);
        test_assert_same(2, $preview['new']);
        test_assert_same($preview, StatisticsDailyImport::process($db,$good,10,'America/Los_Angeles',$now,$preview['batch_sha256']));
    },
];
