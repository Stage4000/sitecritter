<?php

declare(strict_types=1);

use App\Services\BlogPublicationTimePreview;

return [
    'saved publication offsets use only the strict persisted local minute and UTC instant' => static function (): void {
        foreach ([
            ['2099-12-01T17:00','2099-12-01T11:15:00Z',20700],
            ['2099-12-01T17:00','2099-12-01T11:30:00Z',19800],
            ['2026-12-01T23:30','2026-12-02T07:30:00Z',-28800],
            ['2026-12-01T00:15','2026-11-30T10:15:00Z',50400],
            ['1900-01-01T12:00','1900-01-01T06:18:44Z',20476],
            ['2026-12-01T17:00','2026-12-01T17:00:00Z',0],
            ['2028-02-29T00:00','2028-02-28T23:59:59Z',1],
        ] as [$local,$utc,$offset]) {
            test_assert_same($offset, BlogPublicationTimePreview::recordedOffsetSeconds($local,$utc));
        }
        foreach ([
            [null,'2099-12-01T11:15:00Z'], [['2099-12-01T17:00'],'2099-12-01T11:15:00Z'],
            ['2099-02-30T17:00','2099-12-01T11:15:00Z'], ['0000-01-01T00:00','0000-01-01T00:00:00Z'],
            ['2099-12-01T24:00','2099-12-01T11:15:00Z'], ['2099-12-01T17:00:00','2099-12-01T11:15:00Z'],
            ['2099-12-01T17:00','2099-02-30T11:15:00Z'], ['2099-12-01T17:00','2099-12-01T11:15:60Z'],
            ['2099-12-01T17:00','2099-12-01T11:15:00+00:00'], ['2099-12-01T17:00','2099-12-02T17:00:00Z'],
            ['2099-12-01T17:00','2099-11-30T17:00:00Z'], ['2099-12-01T17:00',[]],
        ] as [$local,$utc]) {
            test_assert_same(null,BlogPublicationTimePreview::recordedOffsetSeconds($local,$utc));
        }
    },
    'blog time preview requires an explicit named timezone and strict calendar input' => static function (): void {
        $preview = new BlogPublicationTimePreview();
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        foreach (['', 'EST', 'CET', 'GMT', '+02:00', 'Z', 'Europe/Unknown', ' UTC', 'UTC '] as $zone) {
            test_assert_throws(static fn () => $preview->check('2026-12-01T17:00', $zone, $now), DomainException::class, 'named timezone');
        }
        foreach (['', '2026-02-29T12:00', '2026-04-31T12:00', '0000-01-01T00:00',
            '2026-01-01T24:00', '2026-01-01T12:60', '2026-1-01T12:00', '2026-01-01 12:00',
            '2026-01-01T12:00:00', '2026-01-01T12:00Z', '2026-01-01T12:00+02:00',
            "2026-01-01T12:00\n", "2026-01-01T12:00\0", 'tomorrow', '10000-01-01T00:00'] as $local) {
            test_assert_throws(static fn () => $preview->check($local, 'UTC', $now), DomainException::class);
        }
        test_assert_same('unique', $preview->check('2028-02-29T12:00', 'UTC', $now)['status']);
    },
    'blog time preview converts explicit UTC without machine timezone defaults' => static function (): void {
        $preview = new BlogPublicationTimePreview();
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Honolulu');
            $result = $preview->check('2026-12-01T17:00', 'UTC', new DateTimeImmutable('2026-11-16T12:00:00Z'));
            test_assert_same([
                'status' => 'unique', 'localTime' => '2026-12-01T17:00', 'timezone' => 'UTC',
                'instants' => [['utc' => '2026-12-01T17:00:00Z', 'offsetSeconds' => 0]], 'relativeToNow' => 'future',
            ], $result);
            test_assert_same('Pacific/Honolulu', date_default_timezone_get());
        } finally {
            date_default_timezone_set($previous);
        }
    },
    'blog time preview applies seasonal and fractional named offsets' => static function (): void {
        $preview = new BlogPublicationTimePreview();
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        foreach ([
            ['2026-07-01T12:00', 'Europe/London', '2026-07-01T11:00:00Z', 3600],
            ['2026-12-01T12:00', 'Europe/London', '2026-12-01T12:00:00Z', 0],
            ['2026-12-01T12:00', 'Asia/Kathmandu', '2026-12-01T06:15:00Z', 20700],
            ['2026-12-01T00:15', 'Pacific/Kiritimati', '2026-11-30T10:15:00Z', 50400],
            ['2026-12-01T23:30', 'America/Los_Angeles', '2026-12-02T07:30:00Z', -28800],
        ] as [$local, $zone, $utc, $offset]) {
            $result = $preview->check($local, $zone, $now);
            test_assert_same('unique', $result['status']);
            test_assert_same([['utc' => $utc, 'offsetSeconds' => $offset]], $result['instants']);
        }
    },
    'blog time preview never guesses through a spring clock gap' => static function (): void {
        $preview = new BlogPublicationTimePreview();
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $result = $preview->check('2026-03-08T02:30', 'America/New_York', $now);
        test_assert_same('nonexistent', $result['status']);
        test_assert_same([], $result['instants']);
        test_assert_same(null, $result['relativeToNow']);
        test_assert_same('2026-03-08T02:30', $result['localTime']);
        test_assert_same('unique', $preview->check('2026-03-08T01:59', 'America/New_York', $now)['status']);
        test_assert_same('unique', $preview->check('2026-03-08T03:00', 'America/New_York', $now)['status']);
    },
    'blog time preview exposes both autumn instants without selecting either' => static function (): void {
        $result = (new BlogPublicationTimePreview())->check('2026-11-01T01:30', 'America/New_York', new DateTimeImmutable('2026-11-01T06:00:00Z'));
        test_assert_same('ambiguous', $result['status']);
        test_assert_same([
            ['utc' => '2026-11-01T05:30:00Z', 'offsetSeconds' => -14400],
            ['utc' => '2026-11-01T06:30:00Z', 'offsetSeconds' => -18000],
        ], $result['instants']);
        test_assert_same(null, $result['relativeToNow']);
    },
    'blog time preview handles half hour gaps and folds' => static function (): void {
        $preview = new BlogPublicationTimePreview();
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        test_assert_same('nonexistent', $preview->check('2026-10-04T02:15', 'Australia/Lord_Howe', $now)['status']);
        $fold = $preview->check('2026-04-05T01:45', 'Australia/Lord_Howe', $now);
        test_assert_same('ambiguous', $fold['status']);
        test_assert_same([
            ['utc' => '2026-04-04T14:45:00Z', 'offsetSeconds' => 39600],
            ['utc' => '2026-04-04T15:15:00Z', 'offsetSeconds' => 37800],
        ], $fold['instants']);
    },
    'blog time preview handles a skipped calendar day' => static function (): void {
        $preview = new BlogPublicationTimePreview();
        $now = new DateTimeImmutable('2011-12-01T00:00:00Z');
        test_assert_same('nonexistent', $preview->check('2011-12-30T12:00', 'Pacific/Apia', $now)['status']);
        test_assert_same('unique', $preview->check('2011-12-29T12:00', 'Pacific/Apia', $now)['status']);
        test_assert_same('unique', $preview->check('2011-12-31T12:00', 'Pacific/Apia', $now)['status']);
    },
    'blog time preview reports past present and future without deciding publication policy' => static function (): void {
        $preview = new BlogPublicationTimePreview();
        foreach ([
            ['2026-12-01T16:59:59Z', 'future'],
            ['2026-12-01T17:00:00+00:00', 'present'],
            ['2026-12-01T12:00:00-05:00', 'present'],
            ['2026-12-01T17:00:00.000001Z', 'past'],
            ['2026-12-01T17:00:01Z', 'past'],
        ] as [$clock, $expected]) {
            test_assert_same($expected, $preview->check('2026-12-01T17:00', 'UTC', new DateTimeImmutable($clock))['relativeToNow']);
        }
    },
    'blog time preview can recover from invalid and ambiguous input and repeat checks without state' => static function (): void {
        $preview = new BlogPublicationTimePreview();
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        $initial = $preview->check('2026-11-01T02:30', 'America/New_York', $now);
        test_assert_throws(static fn () => $preview->check('2026-02-30T00:00', 'UTC', $now), DomainException::class);
        test_assert_same('ambiguous', $preview->check('2026-11-01T01:30', 'America/New_York', $now)['status']);
        test_assert_same($initial, $preview->check('2026-11-01T02:30', 'America/New_York', $now));
        test_assert_same($initial, $preview->check('2026-11-01T02:30', 'America/New_York', $now));
        test_assert_same('2026-01-01T00:00:00+00:00', $now->format(DateTimeInterface::ATOM));
    },
];
