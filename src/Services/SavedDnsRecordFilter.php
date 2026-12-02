<?php
declare(strict_types=1);
namespace App\Services;

/** Filter already scoped saved records; never queries a provider or changes records. */
final class SavedDnsRecordFilter
{
    /** @param array<mixed> $records
     * @return array{records:array<mixed>,types:list<string>,type:string,host:string,notice:string}
     */
    public static function apply(array $records, mixed $input, mixed $hostInput = null): array
    {
        $types = [];
        foreach ($records as $record) {
            $type = is_array($record) && is_string($record['type'] ?? null) ? strtoupper($record['type']) : '';
            if (preg_match('/\A[A-Z][A-Z0-9]{0,15}\z/D', $type)) { $types[$type] = true; }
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
        $notices = [];
        if ($invalid) {
            $notices[] = 'Choose a type from this website\'s saved records. '
                . ($host === '' ? 'Showing all saved records.' : 'The host filter still applies.');
        }
        if ($hostInvalid) {
            $notices[] = 'Enter a host search up to 120 characters. '
                . ($type === '' ? 'Showing all saved hosts.' : 'The type filter still applies.');
        }
        return ['records'=>$shown, 'types'=>$types, 'type'=>$type, 'host'=>$host,
            'notice'=>implode(' ', $notices)];
    }
}
