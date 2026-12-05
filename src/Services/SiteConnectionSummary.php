<?php

declare(strict_types=1);

namespace App\Services;

/** Deliberately small projection of one recorded observation, not a live check. */
final class SiteConnectionSummary
{
    /** @param array<string,mixed> $observation */
    public static function text(array $observation): string
    {
        $hostname = $observation['hostname'] ?? null;
        $target = is_string($hostname) && preg_match('/\A[a-z0-9.-]{1,253}\z/D', $hostname) === 1
            ? $hostname : 'Unavailable';
        $lines = [
            'SiteCritter website connection summary',
            'Website: ' . $target,
            'Recorded: ' . self::time($observation['completedAt'] ?? null),
            'Saved observation only; this does not confirm current availability or launch readiness.',
        ];
        if (($observation['matchesCurrentTarget'] ?? false) !== true) {
            $lines[] = 'This check belongs to an earlier target or verification file.';
        }
        if (($observation['isStale'] ?? false) === true) {
            $lines[] = 'This observation is over 15 minutes old. Check again when ready.';
        }
        $lines[] = '';
        foreach ([
            'dns' => ['Public DNS', 'Review the primary domain setup and nameservers.'],
            'tls' => ['HTTPS connection', 'Review the certificate and hostname in HTTPS details.'],
            'content' => ['Verification file', 'Review the current file instructions and make the file directly available over HTTPS.'],
        ] as $kind => [$label, $next]) {
            $part = $observation[$kind] ?? [];
            $state = is_array($part) ? ($part['state'] ?? null) : null;
            $lines[] = $label . ': ' . match ($state) {
                'passed' => 'Passed',
                'failed' => 'Needs attention',
                'not_checked' => 'Not checked',
                default => 'Unavailable',
            };
            if ($state !== 'passed') {
                $lines[] = 'Next step: ' . $next;
            }
        }
        return implode("\n", $lines) . "\n";
    }

    private static function time(mixed $value): string
    {
        return is_string($value) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/D', $value) === 1
            ? str_replace(['T', 'Z'], [' ', ' UTC'], $value) : 'Not available';
    }
}
