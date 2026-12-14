<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class OperatorAlertFilters
{
    public const DEFAULTS = ['state'=>'unresolved', 'severity'=>'all', 'source'=>'all', 'number'=>'', 'since'=>'all'];

    /** @param array<string,string> $filters */
    public static function suffix(array $filters, ?int $before = null): string
    {
        $query = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (isset($filters[$key]) && $filters[$key] !== $default) {
                $query[$key] = $filters[$key];
            }
        }
        if ($before !== null) { $query['before'] = $before; }
        return $query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<mixed> $input
     * @return array{state:string,severity:string,source:string,number:string,since:string}
     */
    public static function normalize(array $input = []): array
    {
        if (array_diff_key($input, self::DEFAULTS) !== []) {
            throw new InvalidArgumentException('Choose the recorded alert filters shown on this page.');
        }
        $state = self::choice($input['state'] ?? 'unresolved', ['unresolved', 'open', 'acknowledged', 'resolved', 'all']);
        $severity = self::choice($input['severity'] ?? 'all', ['all', 'info', 'warning', 'error', 'critical']);
        $source = $input['source'] ?? 'all';
        if (!is_string($source) || (!in_array($source, ['all', 'job_queue', 'other'], true)
            && OperatorAlertPatterns::jobType($source) === null)) {
            throw new InvalidArgumentException('Choose a valid recorded source.');
        }
        $since = self::choice($input['since'] ?? 'all', ['all', '7d', '30d']);
        $number = $input['number'] ?? '';
        if ($number !== '') { $number = (string) self::positive($number); }
        return ['state' => $state, 'severity' => $severity, 'source' => $source, 'number' => $number, 'since' => $since];
    }

    public static function cursor(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : self::positive($value);
    }

    private static function positive(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1) {
            throw new InvalidArgumentException('Use a positive alert or job number.');
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($number === false) { throw new InvalidArgumentException('Use a supported alert or job number.'); }
        return $number;
    }

    /** @param list<string> $choices */
    private static function choice(mixed $value, array $choices): string
    {
        if (!is_string($value) || !in_array($value, $choices, true)) { throw new InvalidArgumentException('Choose a valid recorded alert filter.'); }
        return $value;
    }
}
