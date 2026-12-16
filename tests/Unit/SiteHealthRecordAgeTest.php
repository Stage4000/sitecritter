<?php
declare(strict_types=1);

use App\Services\SiteHealthChecklist;

return [
    'Launch checklist gives honest elapsed ages at minute hour and day boundaries' => static function (): void {
        $health = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        foreach ([
            0 => 'less than a minute ago', 59 => 'less than a minute ago',
            60 => '1 minute ago', 119 => '1 minute ago', 120 => '2 minutes ago',
            3599 => '59 minutes ago', 3600 => '1 hour ago', 7199 => '1 hour ago',
            7200 => '2 hours ago', 86399 => '23 hours ago', 86400 => '1 day ago',
            172799 => '1 day ago', 172800 => '2 days ago',
        ] as $seconds => $age) {
            $at = $now->modify('-' . $seconds . ' seconds')->format('Y-m-d H:i:s');
            $service = ['id' => 37,
                'domains' => [['id' => 2, 'is_primary' => 1, 'delegation_checked_at' => $at]],
                'certificates' => [['domain_id' => 2, 'provider' => 'acme-dns01-certbot', 'issued_at' => $at]],
                'website' => ['publish_status' => 'published', 'published_at' => $at],
                'backups' => [['status' => 'completed', 'created_at' => $at, 'completed_at' => $at]],
            ];
            $checks = $health->checks($service, $now);
            test_assert_same([$age, $age, $age, $age], array_column($checks, 'recorded_age'), 'Elapsed seconds: ' . $seconds);
            test_assert_same(array_fill(0, 4, $at . ' UTC'), array_column($checks, 'recorded_at'));
            test_assert_same(['', '', '', ''], array_column($checks, 'verified_at'));
            foreach ($checks as $check) {
                test_assert_true(str_starts_with($check['action_url'], '/services/37#'));
            }
        }
    },
    'Launch checklist record ages use instants and UTC despite local or saved timezone offsets' => static function (): void {
        $oldTimezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Auckland');
            $now = new DateTimeImmutable('2026-11-16 15:00:00+03:00');
            $check = (new SiteHealthChecklist())->checks(['id' => 37, 'domains' => [[
                'id' => 2, 'is_primary' => 1, 'delegation_checked_at' => '2026-11-16T06:00:00-05:00',
            ]]], $now)[0];
            test_assert_same('1 hour ago', $check['recorded_age']);
            test_assert_same('2026-11-16 11:00:00 UTC', $check['recorded_at']);
            test_assert_same('', $check['verified_at']);
        } finally {
            date_default_timezone_set($oldTimezone);
        }
    },
    'Launch checklist never invents ages for missing malformed or future record times' => static function (): void {
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        foreach ([null, '', 'tomorrow', '2026-02-30 12:00:00', '2026-11-16 12:00:01'] as $at) {
            $checks = (new SiteHealthChecklist())->checks(['id' => 37,
                'domains' => [['id' => 2, 'is_primary' => 1, 'delegation_checked_at' => $at]],
                'certificates' => [['domain_id' => 2, 'provider' => 'acme-dns01-certbot', 'issued_at' => $at]],
                'website' => ['publish_status' => 'published', 'published_at' => $at],
                'backups' => [['status' => 'completed', 'completed_at' => $at]],
            ], $now);
            test_assert_same(['', '', '', ''], array_column($checks, 'recorded_age'));
            test_assert_same(['', '', '', ''], array_column($checks, 'recorded_at'));
            test_assert_same(['unknown', 'unknown', 'unknown', 'unknown'], array_column($checks, 'state'));
        }
    },
];
