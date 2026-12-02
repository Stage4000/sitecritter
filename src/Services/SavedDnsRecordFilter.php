<?php
declare(strict_types=1);
namespace App\Services;

/** Filter already scoped saved records; never queries a provider or changes records. */
final class SavedDnsRecordFilter
{
    /** @param array<mixed> $records
     * @return array{records:array<mixed>,types:list<string>,type:string,notice:string}
     */
    public static function apply(array $records, mixed $input): array
    {
        $types = [];
        foreach ($records as $record) {
            $type = is_array($record) && is_string($record['type'] ?? null) ? strtoupper($record['type']) : '';
            if (preg_match('/\A[A-Z][A-Z0-9]{0,15}\z/D', $type)) { $types[$type] = true; }
        }
        $types = array_keys($types);
        sort($types, SORT_STRING);
        $type = is_string($input) && strlen($input) <= 16 ? strtoupper(trim($input)) : '';
        $invalid = ($input !== null && !is_string($input)) || (is_string($input) && strlen($input) > 16)
            || ($type !== '' && !in_array($type, $types, true));
        if ($invalid) { $type = ''; }
        $shown = $type === '' ? $records : array_values(array_filter($records, static fn (mixed $record): bool =>
            is_array($record) && is_string($record['type'] ?? null) && strtoupper($record['type']) === $type));
        return ['records'=>$shown, 'types'=>$types, 'type'=>$type,
            'notice'=>$invalid ? 'Choose a type from this website’s saved records. Showing all saved records.' : ''];
    }
}
