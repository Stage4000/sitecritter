<?php
declare(strict_types=1);

use App\Services\StatisticsRetentionPreview;

require_once dirname(__DIR__) . '/Support/StatisticsSavedDaysFixture.php';

function statistics_retention_database(): PDO
{
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, service_type TEXT NOT NULL, status TEXT NOT NULL);
        CREATE TABLE websites(id INTEGER PRIMARY KEY, service_id INTEGER NOT NULL);
        INSERT INTO services VALUES
            (10, 1, 'website_hosting', 'active'), (11, 1, 'email_service', 'active'),
            (12, 2, 'website_hosting', 'active'), (13, 1, 'website_hosting', 'suspended');
        INSERT INTO websites VALUES (51, 12)");
    statistics_saved_days_schema($db);
    return $db;
}

return [
    'retention preview counts only eligible daily rows and never writes' => static function (): void {
        $db = statistics_retention_database();
        $db->exec("INSERT INTO website_statistics_pilot_days VALUES
            (10,1,0,'America/Los_Angeles','2026-10-15',0,0,'2026-10-16 09:00:00'),
            (10,1,0,'America/Los_Angeles','2026-10-31',1,1,'2026-11-01 09:00:00'),
            (10,1,0,'America/Los_Angeles','2026-11-01',0,0,'2026-11-02 09:00:00'),
            (10,1,0,'America/Los_Angeles','2026-11-02',1,0,'2026-11-03 09:00:00'),
            (10,1,0,'UTC','2026-09-01',1,1,'2026-11-01 09:00:00'),
            (10,1,99,'America/Los_Angeles','2026-10-31',1,1,'2026-11-01 09:00:00'),
            (10,2,0,'America/Los_Angeles','2026-09-01',1,1,'2026-11-01 09:00:00'),
            (12,2,51,'America/Los_Angeles','2026-10-31',1,1,'2026-11-01 09:00:00')");
        $db->exec('PRAGMA query_only=ON');
        $now = new DateTimeImmutable('2026-11-05T00:30:00Z');
        $zone = 'America/Los_Angeles';
        test_assert_same(['before_local_date'=>'2026-11-01', 'eligible_days'=>2, 'days_at_or_after_cutoff'=>2, 'other_binding_or_zone_days'=>2,
            'oldest_eligible_local_date'=>'2026-10-15','newest_eligible_local_date'=>'2026-10-31'],
            StatisticsRetentionPreview::inspect($db, 10, 1, 0, $zone, '2026-11-01', $now));
        test_assert_same(['before_local_date'=>'2026-11-04', 'eligible_days'=>1, 'days_at_or_after_cutoff'=>0, 'other_binding_or_zone_days'=>0,
            'oldest_eligible_local_date'=>'2026-10-31','newest_eligible_local_date'=>'2026-10-31'],
            StatisticsRetentionPreview::inspect($db, 12, 2, 51, $zone, '2026-11-04', $now));
        test_assert_same(8, (int) $db->query('SELECT COUNT(*) FROM website_statistics_pilot_days')->fetchColumn());
    },
    'retention preview does not return an unverified saved date bound' => static function (): void {
        $db = statistics_retention_database();
        $db->exec("INSERT INTO website_statistics_pilot_days VALUES
            (10,1,0,'UTC','2026-02-30',1,1,'2026-03-01 00:00:00')");
        $db->exec('PRAGMA query_only=ON');
        test_assert_throws(static fn () => StatisticsRetentionPreview::inspect($db, 10, 1, 0, 'UTC', '2026-11-01',
            new DateTimeImmutable('2026-11-05T00:30:00Z')), DomainException::class, 'date bounds');
    },
    'retention preview reports zero for valid empty scope and rejects uncertain identities or dates' => static function (): void {
        $db = statistics_retention_database();
        $now = new DateTimeImmutable('2026-11-05T00:30:00Z');
        $zone = 'America/Los_Angeles';
        test_assert_same(['before_local_date'=>'2026-11-04', 'eligible_days'=>0, 'days_at_or_after_cutoff'=>0, 'other_binding_or_zone_days'=>0,
            'oldest_eligible_local_date'=>null,'newest_eligible_local_date'=>null],
            StatisticsRetentionPreview::inspect($db, 10, 1, 0, $zone, '2026-11-04', $now));
        $db->exec('INSERT INTO websites VALUES (52, 12)');
        foreach ([
            [10, 2, 0, $zone, '2026-11-04'],
            [11, 1, 0, $zone, '2026-11-04'],
            [13, 1, 0, $zone, '2026-11-04'],
            [10, 1, 99, $zone, '2026-11-04'],
            [12, 2, 51, $zone, '2026-11-04'],
            [10, 1, 0, 'not-a-zone', '2026-11-04'],
            [10, 1, 0, $zone, '2026-11-05'],
            [10, 1, 0, $zone, '2026-02-30'],
        ] as [$service, $owner, $website, $tz, $cutoff]) {
            try {
                StatisticsRetentionPreview::inspect($db, $service, $owner, $website, $tz, $cutoff, $now);
            } catch (DomainException) {
                continue;
            }
            throw new RuntimeException('An invalid retention scope was accepted.');
        }
    },
];
