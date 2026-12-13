<?php

declare(strict_types=1);

namespace App\Services;

use JsonException;

/** A bounded snapshot of the exact saved DNS fields already visible to the customer. */
final class SavedDnsRecordExport
{
    public const MAX_RECORDS = 250;
    private const MAX_BYTES = 262144;

    /** @param array{records:array<mixed>,type:string,host:string,zone?:string,notice:string} $filter */
    public static function json(int $service, array $filter): string
    {
        if ($service < 1 || $filter['notice'] !== '' || $filter['records'] === []) {
            throw SavedDnsExportException::invalidSelection();
        }
        if (count($filter['records']) > self::MAX_RECORDS) {
            throw SavedDnsExportException::tooManyRecords();
        }
        $records = [];
        foreach ($filter['records'] as $record) {
            if (!is_array($record)) {
                throw SavedDnsExportException::unavailableRecord();
            }
            $fields = [];
            foreach (['zone_name'=>255, 'type'=>16, 'host'=>255, 'value'=>8192] as $key=>$limit) {
                $value = $record[$key] ?? null;
                if (!is_string($value) || strlen($value) > $limit) {
                    throw SavedDnsExportException::unavailableRecord();
                }
                $fields[$key] = $value;
            }
            foreach (['ttl', 'priority'] as $key) {
                $fields[$key] = self::unsignedField($record[$key] ?? null);
            }
            $records[] = $fields;
        }
        $selection = ['type'=>$filter['type'],'host'=>$filter['host']];
        $zone = $filter['zone'] ?? '';
        if ($zone !== '') { $selection['zone'] = $zone; }
        try {
            $body = json_encode(['source'=>'SiteCritter saved DNS records', 'verified_live'=>false,
                'service_id'=>$service, 'filter'=>$selection, 'records'=>$records],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        } catch (JsonException) {
            throw SavedDnsExportException::unavailableRecord();
        }
        if (strlen($body) > self::MAX_BYTES) {
            throw SavedDnsExportException::oversized();
        }
        return $body;
    }
    private static function unsignedField(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $number = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]) : false;
        if (!is_int($number)) {
            throw SavedDnsExportException::unavailableRecord();
        }
        return $number;
    }

}
