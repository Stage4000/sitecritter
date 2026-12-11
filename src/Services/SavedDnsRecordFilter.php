<?php
declare(strict_types=1);
namespace App\Services;

/** Filter already scoped saved records; never queries a provider or changes records. */
final class SavedDnsRecordFilter
{
    /** @param array<mixed> $records
     * @return array{records:array<mixed>,types:list<string>,zones:list<string>,type:string,host:string,zone:string,notice:string}
     */
    public static function apply(array $records, mixed $input, mixed $hostInput = null, mixed $zoneInput = null): array
    {
        $types = [];
        $zones = [];
        foreach ($records as $record) {
            $type = is_array($record) && is_string($record['type'] ?? null) ? strtoupper($record['type']) : '';
            if (preg_match('/\A[A-Z][A-Z0-9]{0,15}\z/D', $type)) { $types[$type] = true; }
            $savedZone = is_array($record) ? self::zone($record['zone_name'] ?? null) : null;
            if ($savedZone !== null) { $zones[$savedZone] = $savedZone; }
        }
        $types = array_keys($types);
        sort($types, SORT_STRING);
        $invalid = $input !== null && (!is_string($input) || strlen($input) > 16);
        $type = !$invalid && is_string($input) ? strtoupper(trim($input)) : '';
        $invalid = $invalid || ($type !== '' && !in_array($type, $types, true));
        if ($invalid) { $type = ''; }
        $shown = $type === '' ? $records : array_values(array_filter($records, static fn (mixed $record): bool =>
            is_array($record) && is_string($record['type'] ?? null) && strtoupper($record['type']) === $type));
        $hostInvalid = ($hostInput !== null && !is_string($hostInput)) || (is_string($hostInput) && strlen($hostInput) > 120);
        $host = $hostInvalid ? '' : trim((string) ($hostInput ?? ''));
        if ($host !== '') {
            $shown = array_values(array_filter($shown, static fn (mixed $record): bool =>
                is_array($record) && is_string($record['host'] ?? null) && stripos($record['host'], $host) !== false));
        }
        $zones = array_values($zones);
        sort($zones, SORT_STRING);
        $zone = $zoneInput === null || $zoneInput === '' ? '' : self::zone($zoneInput);
        $zoneInvalid = $zone === null || ($zone !== '' && !in_array($zone, $zones, true));
        if ($zoneInvalid) {
            // A stale or unrelated zone must not silently select other domains.
            $shown = [];
        } elseif ($zone !== '') {
            $shown = array_values(array_filter($shown, static fn (mixed $record): bool =>
                is_array($record) && self::zone($record['zone_name'] ?? null) === $zone));
        }
        $notices = [];
        if ($zoneInvalid) {
            $notices[] = 'That saved DNS zone is not available for this service. Select a saved zone or clear the filters.';
        }
        if ($invalid) {
            $notices[] = 'Choose a type from this website\'s saved records. '
                . ($zoneInvalid ? '' : ($zone !== '' ? 'The selected zone still applies.'
                    : ($host === '' ? 'Showing all saved records.' : 'The host filter still applies.')));
        }
        if ($hostInvalid) {
            $notices[] = 'Enter a host search up to 120 characters. '
                . ($zoneInvalid ? '' : ($zone !== '' ? 'The selected zone still applies.'
                    : ($type === '' ? 'Showing all saved hosts.' : 'The type filter still applies.')));
        }
        return ['records'=>$shown, 'types'=>$types, 'zones'=>$zones, 'type'=>$type, 'host'=>$host,
            'zone'=>$zoneInvalid ? '' : (string) $zone, 'notice'=>implode(' ', $notices)];
    }

    private static function zone(mixed $value): ?string
    {
        // Zone names are DNS case-insensitive; keep stored record bytes unchanged.
        return is_string($value) && preg_match('/\A[a-z0-9_][a-z0-9_.-]{0,254}\z/iD', $value) === 1
            ? strtolower($value) : null;
    }
}
