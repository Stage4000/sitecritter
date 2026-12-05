<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** Private file export only; no invitations, alarms, subscriptions or delivery. */
final class BlogPlannerCalendar
{
    /** @param array<mixed> $plans */
    public static function render(int $website, string $websiteName, array $plans, DateTimeImmutable $now, string $instance): string
    {
        if ($website < 1 || $instance === '' || count($plans) > BlogEditorialPlanner::CALENDAR_LIMIT) {
            throw new RuntimeException('Calendar unavailable.');
        }
        $stamp = self::date($now);
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//SiteCritter//Editorial Planner//EN',
            'CALSCALE:GREGORIAN', 'X-WR-CALNAME:' . self::text($websiteName . ' editorial plans')];
        $zones = array_fill_keys(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
        $seen = [];
        foreach ($plans as $plan) {
            if (!is_array($plan) || !is_int($plan['id'] ?? null) || $plan['id'] < 1
                || !is_int($plan['planVersion'] ?? null) || $plan['planVersion'] < 1 || $plan['planVersion'] > 2147483647
                || !is_string($plan['title'] ?? null) || !is_string($plan['utc'] ?? null)
                || !is_string($plan['localTime'] ?? null) || !is_string($plan['timezone'] ?? null)
                || !is_bool($plan['cancelled'] ?? null) || !is_bool($plan['stale'] ?? null)
                || !is_bool($plan['approvalNeedsReview'] ?? null) || isset($seen[$plan['id']])) {
                throw new RuntimeException('Calendar unavailable.');
            }
            $seen[$plan['id']] = true;
            $instant = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $plan['utc'], new DateTimeZone('UTC'));
            if (!$instant || $instant->format('Y-m-d\TH:i:s\Z') !== $plan['utc']) throw new RuntimeException('Calendar unavailable.');
            if (!isset($zones[$plan['timezone']]) || ($plan['timezone'] !== 'UTC' && !str_contains($plan['timezone'], '/'))
                || $instant->setTimezone(new DateTimeZone($plan['timezone']))->format('Y-m-d\TH:i') !== $plan['localTime']) {
                throw new RuntimeException('Calendar unavailable.');
            }
            $description = 'Private editorial plan. This does not confirm publication. Recorded local time: '
                . $plan['localTime'] . ' in ' . $plan['timezone'] . '.';
            if ($plan['cancelled']) $description .= ' This private plan was cancelled.';
            if ($plan['stale']) $description .= ' The saved article changed; review this plan again.';
            if ($plan['approvalNeedsReview']) $description .= ' The recorded release approval needs another review.';
            $uid = hash('sha256', $instance . "\0" . $website . "\0" . $plan['id']) . '@sitecritter.com';
            array_push($lines, 'BEGIN:VEVENT', 'UID:' . $uid, 'DTSTAMP:' . $stamp,
                'DTSTART:' . self::date($instant), 'SEQUENCE:' . $plan['planVersion'],
                'SUMMARY:' . self::text('Blog plan: ' . $plan['title']),
                'DESCRIPTION:' . self::text($description), 'CLASS:PRIVATE', 'TRANSP:TRANSPARENT',
                'STATUS:' . ($plan['cancelled'] ? 'CANCELLED' : 'TENTATIVE'), 'END:VEVENT');
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    private static function date(DateTimeImmutable $date): string
    {
        if ((int)$date->format('Y') < 1 || (int)$date->format('Y') > 9999) throw new RuntimeException('Calendar unavailable.');
        $value = $date->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        if (preg_match('/\A[0-9]{8}T[0-9]{6}Z\z/D', $value) !== 1) throw new RuntimeException('Calendar unavailable.');
        return $value;
    }

    private static function text(string $value): string
    {
        if (strlen($value) > 4096 || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new RuntimeException('Calendar unavailable.');
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }

    /** RFC 5545 content lines: fold at UTF-8 boundaries, including continuation whitespace. */
    private static function fold(string $line): string
    {
        $characters = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) throw new RuntimeException('Calendar unavailable.');
        $result = ''; $current = '';
        foreach ($characters as $character) {
            if (strlen($current) + strlen($character) > 75) {
                $result .= $current . "\r\n";
                $current = ' ';
            }
            $current .= $character;
        }
        return $result . $current;
    }
}
