<?php

declare(strict_types=1);

use App\Services\RawHostingBillingCalendar;

return [
    'Website coverage shows only exact bound paid periods, not newer unpaid quotes or foreign invoices' => static function (): void {
        $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE services(id INTEGER,customer_id INTEGER,service_type TEXT);
            CREATE TABLE subscriptions(id INTEGER,customer_id INTEGER,service_id INTEGER);
            CREATE TABLE invoices(id INTEGER,customer_id INTEGER,order_id INTEGER,status TEXT,paid_at TEXT,total_amount TEXT,currency TEXT);
            CREATE TABLE orders(id INTEGER,customer_id INTEGER,order_type TEXT,status TEXT,paid_at TEXT,total_amount TEXT,currency TEXT);
            CREATE TABLE order_items(order_id INTEGER,service_id INTEGER,quantity INTEGER,unit_amount TEXT,total_amount TEXT);
            CREATE TABLE service_events(service_id INTEGER,event_type TEXT);
            CREATE TABLE payments(invoice_id INTEGER,amount TEXT,gateway TEXT,paid_at TEXT);
            CREATE TABLE raw_hosting_invoice_coverage(id INTEGER,subscription_id INTEGER,invoice_id INTEGER,
              period_kind TEXT,starts_at_utc TEXT,ends_at_utc TEXT,amount_cents INTEGER,currency TEXT);
            INSERT INTO services VALUES(11,1,'website_hosting'),(12,2,'website_hosting'),(13,1,'website_hosting');
            INSERT INTO subscriptions VALUES(21,1,11),(22,2,12),(23,1,13);
            INSERT INTO service_events VALUES(11,'raw_hosting_prepaid'),(12,'raw_hosting_prepaid');
            INSERT INTO orders VALUES(31,1,'initial','paid','2026-10-31','24.90','USD'),(32,1,'renewal','pending',NULL,'10.00','USD'),
              (33,2,'renewal','paid','2026-11-30','10.00','USD'),(34,1,'renewal','paid','2026-11-30','10.00','USD');
            INSERT INTO order_items VALUES(31,11,1,'24.90','24.90'),(32,11,1,'10.00','10.00'),
              (33,12,1,'10.00','10.00'),(34,13,1,'10.00','10.00');
            INSERT INTO invoices VALUES(41,1,31,'paid','2026-10-31','24.90','USD'),(42,1,32,'unpaid',NULL,'10.00','USD'),
              (43,2,33,'paid','2026-11-30','10.00','USD'),(44,1,34,'paid','2026-11-30','10.00','USD');
            INSERT INTO payments VALUES(41,'24.90','stripe','2026-10-31'),
              (42,'10.00','stripe','2026-11-30'),(43,'10.00','stripe','2026-11-30'),(44,'10.00','stripe','2026-11-30');
            INSERT INTO raw_hosting_invoice_coverage VALUES
              (1,21,41,'first','2026-10-31 12:00:00.123456','2026-11-30 12:00:00.123456',2490,'USD'),
              (2,21,42,'bridge','2026-11-30 12:00:00','2026-12-01 00:00:00',1000,'USD'),
              (3,21,43,'bridge','2026-11-30 12:00:00','2026-12-01 00:00:00',1000,'USD'),
              (4,21,44,'bridge','2026-11-30 12:00:00','2026-12-01 00:00:00',1000,'USD')");
        $before=$db->query('SELECT total_changes()')->fetchColumn();
        $show=static fn(int $customer,int $service):?array=>App\Services\RawHostingCoverageSummary::latestForWebsite($db,$customer,$service);
        test_assert_same(['invoiceId'=>41,'label'=>'First prepaid period','startsAt'=>'2026-10-31 12:00:00.123456 UTC',
            'endsAt'=>'2026-11-30 12:00:00.123456 UTC','firstMonthCents'=>2490],$show(1,11));
        test_assert_same(null,$show(2,11));test_assert_same(null,$show(1,13));
        test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
        $db->exec("UPDATE invoices SET status='paid',paid_at='2026-11-30' WHERE id=42;
            UPDATE orders SET status='paid',paid_at='2026-11-30' WHERE id=32");
        test_assert_same(['invoiceId'=>42,'label'=>'Prorated period to the next billing month','startsAt'=>'2026-11-30 12:00:00 UTC',
            'endsAt'=>'2026-12-01 00:00:00 UTC'],$show(1,11));
        // Make the scheduled transition adjacent at an exact microsecond.
        $db->exec("UPDATE raw_hosting_invoice_coverage SET starts_at_utc='2026-11-30 12:00:00.123456' WHERE id=2");
        $billing = App\Services\RawHostingCoverageSummary::class;
        $beforeNew = new DateTimeImmutable('2026-11-30T12:00:00.123455Z');
        $boundary = new DateTimeImmutable('2026-11-30T12:00:00.123456Z');
        $afterAll = new DateTimeImmutable('2026-12-01T00:00:00Z');
        $latest = $show(1,11);
        test_assert_same('upcoming',$billing::position($latest,$beforeNew));
        test_assert_same('current',$billing::position($latest,$boundary));
        test_assert_same('ended',$billing::position($latest,$afterAll));
        test_assert_same(41,$billing::currentForWebsite($db,1,11,$beforeNew)['invoiceId']);
        test_assert_same(42,$billing::currentForWebsite($db,1,11,$boundary)['invoiceId']);
        test_assert_same(null,$billing::currentForWebsite($db,1,11,$afterAll));
        test_assert_same(null,$billing::currentForWebsite($db,2,11,$boundary));
        $db->exec("UPDATE raw_hosting_invoice_coverage SET ends_at_utc='2026-11-30 12:00:00.123457' WHERE id=1");
        test_assert_same(null,$billing::currentForWebsite($db,1,11,$boundary));

        $db->exec("UPDATE payments SET amount='9.99' WHERE invoice_id=42");
        test_assert_same(null,$show(1,11)); // Do not substitute the earlier paid period.
        $db->exec("UPDATE payments SET amount='10.00' WHERE invoice_id=42;
            INSERT INTO payments VALUES(42,'10.00','stripe','2026-11-30')");
        test_assert_same(null,$show(1,11));
        $db->exec("DELETE FROM payments WHERE invoice_id=42");
        test_assert_same(null,$show(1,11));
        $db->exec("INSERT INTO payments VALUES(42,'10.00','stripe','2026-11-30')");
        $db->exec("UPDATE raw_hosting_invoice_coverage SET amount_cents=1001 WHERE id=2");
        test_assert_same(null,$show(1,11));
        $db->exec("DROP TABLE raw_hosting_invoice_coverage");
        test_assert_same(null,$show(1,11));
    },
    'First paid month begins at verified availability; second bridge aligns renewal to the first' => static function (): void {
        $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable('2026-12-04T12:00:00Z'), 9000);
        test_assert_same('2027-01-04 12:00:00', $schedule['first_end']->format('Y-m-d H:i:s'));
        test_assert_same('2027-02-01 00:00:00', $schedule['bridge_end']->format('Y-m-d H:i:s'));
        test_assert_same(7984, $schedule['bridge_cents']);
    },
    'Start on first at midnight requires no bridging charge' => static function (): void {
        $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable('2026-12-01T00:00:00Z'), 9000);
        test_assert_same('2027-01-01 00:00:00', $schedule['first_end']->format('Y-m-d H:i:s'));
        test_assert_same($schedule['first_end'], $schedule['bridge_end']);
        test_assert_same(0, $schedule['bridge_cents']);
    },
    'Leap February uses all 29 days and keeps a 50-cent partial period payable' => static function (): void {
        $available = new DateTimeImmutable('2028-01-31T04:00:00-08:00');
        $first = RawHostingBillingCalendar::schedule($available, 2900);
        test_assert_same('2028-02-29T12:00:00+00:00', $first['first_end']->format(DATE_ATOM));
        $partial = RawHostingBillingCalendar::nextPeriod($available, $first['first_end'], 2900);
        test_assert_same('bridge', $partial['kind']);
        test_assert_same(50, $partial['amount_cents']);
        test_assert_true(!RawHostingBillingCalendar::waivesPeriod($partial['kind'], $partial['amount_cents']));
        test_assert_same('2028-03-01T00:00:00+00:00', $partial['ends_at']->format(DATE_ATOM));
        $full = RawHostingBillingCalendar::nextPeriod($available, $partial['ends_at'], 2900);
        test_assert_same('monthly', $full['kind']);
        test_assert_same(2900, $full['amount_cents']);
        test_assert_same('2028-04-01T00:00:00+00:00', $full['ends_at']->format(DATE_ATOM));
    },
    'Month-end anniversary clamps instead of rolling into another month' => static function (): void {
        $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable('2027-01-31T00:00:00Z'), 9000);
        test_assert_same('2027-02-28 00:00:00', $schedule['first_end']->format('Y-m-d H:i:s'));
        test_assert_same('2027-03-01 00:00:00', $schedule['bridge_end']->format('Y-m-d H:i:s'));
        test_assert_same(321, $schedule['bridge_cents']);
    },
    'Tiny partial months keep the same next first regardless of amount' => static function (): void {
        $cases = [
            '2027-01-31T23:59:59Z' => 0,
            '2027-01-31T22:00:00Z' => 27,
            '2027-01-31T20:16:00Z' => 50,
        ];
        foreach ($cases as $available => $cents) {
            $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable($available), 9000);
            test_assert_same('2027-03-01 00:00:00', $schedule['bridge_end']->format('Y-m-d H:i:s'));
            test_assert_true($schedule['first_end'] < $schedule['bridge_end']);
            test_assert_same($cents, $schedule['bridge_cents']);
        }
    },
    'Renewals use covered dates and not the date a late payment arrives' => static function (): void {
        $available = new DateTimeImmutable('2027-01-20T00:00:00Z');
        $bridge = RawHostingBillingCalendar::nextPeriod($available, new DateTimeImmutable('2027-02-20T00:00:00Z'), 9000);
        test_assert_same('bridge', $bridge['kind']);
        test_assert_same('2027-02-20T00:00:00+00:00', $bridge['starts_at']->format(DATE_ATOM));
        test_assert_same('2027-03-01T00:00:00+00:00', $bridge['ends_at']->format(DATE_ATOM));
        test_assert_same(2893, $bridge['amount_cents']);
        $renewal = RawHostingBillingCalendar::nextPeriod($available, $bridge['ends_at'], 9000);
        test_assert_same('monthly', $renewal['kind']);
        test_assert_same('2027-03-01T00:00:00+00:00', $renewal['starts_at']->format(DATE_ATOM));
        test_assert_same('2027-04-01T00:00:00+00:00', $renewal['ends_at']->format(DATE_ATOM));
        test_assert_same(9000, $renewal['amount_cents']);
        try {
            RawHostingBillingCalendar::nextPeriod($available, new DateTimeImmutable('2027-03-03T00:00:00Z'), 9000);
            throw new RuntimeException('A payment date must not silently become a coverage boundary.');
        } catch (InvalidArgumentException $e) {
            test_assert_true(str_contains($e->getMessage(), 'coverage'));
        }
    },
    'An aligned anniversary starts a full month without an empty bridge' => static function (): void {
        $available = new DateTimeImmutable('2026-12-31T16:00:00-08:00');
        $next = RawHostingBillingCalendar::nextPeriod($available, new DateTimeImmutable('2027-02-01T00:00:00Z'), 9000);
        test_assert_same('monthly', $next['kind']);
        test_assert_same('2027-03-01T00:00:00+00:00', $next['ends_at']->format(DATE_ATOM));
        test_assert_same(9000, $next['amount_cents']);
    },
    'February pilot availability keeps the same UTC hour in March and aligns to April 1' => static function (): void {
        foreach ([16=>612, 23=>329] as $day => $prorate) {
            $available = new DateTimeImmutable("2027-02-$day 12:00:00", new DateTimeZone('America/Los_Angeles'));
            $calendar = RawHostingBillingCalendar::schedule($available, 1250);
            test_assert_same("2027-03-$day 20:00:00", $calendar['first_end']->format('Y-m-d H:i:s'));
            test_assert_same($prorate, $calendar['bridge_cents']);
            $next = RawHostingBillingCalendar::nextPeriod($available, $calendar['bridge_end'], 1250);
            test_assert_same('2027-04-01T00:00:00+00:00', $next['starts_at']->format(DATE_ATOM));
            test_assert_same('2027-05-01T00:00:00+00:00', $next['ends_at']->format(DATE_ATOM));
            test_assert_same(1250, $next['amount_cents']);
        }
    },
    'Waive only the rounded partial month, including a zero-cent interval and the half-cent cutoff' => static function (): void {
        // At $29 over leap-year February, one day is exactly $1.
        foreach ([1=>0, 864=>1, 42767=>49, 42768=>50, 44064=>51] as $seconds => $expected) {
            $available = (new DateTimeImmutable('2028-01-30T00:00:00Z'))->modify("-$seconds seconds");
            $end = RawHostingBillingCalendar::schedule($available, 2900)['first_end'];
            $period = RawHostingBillingCalendar::nextPeriod($available, $end, 2900);
            test_assert_same('bridge', $period['kind']);
            test_assert_same($expected, $period['amount_cents']);
            test_assert_same($expected < 50, RawHostingBillingCalendar::waivesPeriod($period['kind'], $period['amount_cents']));
            test_assert_same('2028-03-01T00:00:00+00:00', $period['ends_at']->format(DATE_ATOM));
        }
        test_assert_true(!RawHostingBillingCalendar::waivesPeriod('monthly', 49));
        test_assert_true(!RawHostingBillingCalendar::waivesPeriod('first', 0));
        test_assert_true(!RawHostingBillingCalendar::waivesPeriod('bridge', -1));
    },
    'A subminimum bridge remains a coverage period and is not rounded up to a payable invoice' => static function (): void {
        $available = new DateTimeImmutable('2027-01-31T22:00:00Z');
        $edge = RawHostingBillingCalendar::schedule($available, 9000)['first_end'];
        $plan = RawHostingBillingCalendar::nextPeriod($available, $edge, 9000);
        test_assert_same('bridge', $plan['kind']);
        test_assert_same(27, $plan['amount_cents']);
        test_assert_same('2027-03-01T00:00:00+00:00', $plan['ends_at']->format(DATE_ATOM));
    },
    'Exact half-cent partial months use one rounding step in every month length' => static function (): void {
        // Each exact instant leaves 49.5 cents of the anniversary month.
        foreach ([
            ['2027-01-31T01:49:26.400000Z', 1500], // 79,833.6 s of 28 days
            ['2028-01-18T12:23:02.400000Z', 125],
            ['2027-03-30T09:44:38.400000Z', 2500],
            ['2027-07-30T04:10:19.200000-07:00', 1000],
        ] as [$instant, $monthly]) {
            $tie = new DateTimeImmutable($instant);
            foreach ([-1 => 50, 0 => 50, 1 => 49] as $microseconds => $expected) {
                $start = $tie->modify("$microseconds microseconds");
                $schedule = RawHostingBillingCalendar::schedule($start, $monthly);
                $next = RawHostingBillingCalendar::nextPeriod($start, $schedule['first_end'], $monthly);
                test_assert_same($expected, $schedule['bridge_cents'], $instant);
                test_assert_same('bridge', $next['kind']);
                test_assert_same($expected, $next['amount_cents']);
                test_assert_same($expected < 50, RawHostingBillingCalendar::waivesPeriod('bridge', $next['amount_cents']));
                test_assert_same('01 00:00:00.000000', $next['ends_at']->format('d H:i:s.u'));
            }
        }
    },
    'Large rates retain the rounding boundary without overflowing the intermediate product' => static function (): void {
        foreach ([
            ['2027-07-01T00:00:00.000001Z', 99_999_999],
            ['2027-03-01T00:02:03.456789Z', 99_995_236],
            ['2027-03-16T00:00:00.000000Z', 50_000_000],
            ['2027-03-16T00:00:00.000001Z', 49_999_999],
        ] as [$time, $expected]) {
            $schedule = RawHostingBillingCalendar::schedule(new DateTimeImmutable($time), 99_999_999);
            test_assert_same($expected, $schedule['bridge_cents']);
        }
        $half = RawHostingBillingCalendar::schedule(new DateTimeImmutable('2027-03-16T00:00:00Z'), PHP_INT_MAX);
        test_assert_same(intdiv(PHP_INT_MAX, 2) + 1, $half['bridge_cents']);
    },
];
