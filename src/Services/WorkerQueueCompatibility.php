<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** @psalm-api Invoked by the explicit operator CLI. */
final class WorkerQueueCompatibility
{
    /** @return list<string> */
    public static function jobTypes(string $source): array
    {
        $tokens = array_values(array_filter(token_get_all($source, TOKEN_PARSE),
            static fn (array|string $t): bool => !is_array($t) || !in_array($t[0], [T_WHITESPACE,T_COMMENT,T_DOC_COMMENT], true)));
        $text = array_map(static fn (array|string $t): string => is_array($t) ? $t[1] : $t, $tokens);
        $types = [];
        $found = false;
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_SWITCH
                || array_slice($text, $i + 1, 7) !== ['(', '$job', '[', "'type'", ']', ')', '{']) {
                continue;
            }
            if ($found) {
                throw new RuntimeException('More than one worker job dispatch was found.');
            }
            $found = true;
            $default = false;
            $depth = 1;
            for ($j = $i + 8; $j < $count && $depth > 0; $j++) {
                $t = $tokens[$j];
                if ($t === '{') { $depth++; }
                if ($t === '}') { $depth--; }
                if ($depth !== 1 || !is_array($t)) { continue; }
                if ($t[0] === T_DEFAULT) { $default = true; }
                if ($t[0] !== T_CASE) { continue; }
                $label = $tokens[$j + 1] ?? null;
                if (!is_array($label) || $label[0] !== T_CONSTANT_ENCAPSED_STRING
                    || preg_match("/\\A'([a-z][a-z0-9_]*(?:\\.[a-z][a-z0-9_]*)+)'\\z/D", $label[1], $matches) !== 1
                    || ($tokens[$j + 2] ?? null) !== ':' || isset($types[$matches[1]])) {
                    throw new RuntimeException('Worker job dispatch is not a unique literal list.');
                }
                $types[$matches[1]] = true;
            }
            if ($depth !== 0 || !$default) {
                throw new RuntimeException('Worker job dispatch is incomplete.');
            }
        }
        if ($types === []) {
            throw new RuntimeException('No supported worker job dispatch was found.');
        }
        return array_keys($types);
    }

    /**
     * @param list<string> $known
     * @param list<string> $supported
     * @return array{compatible:bool,running:int,unsupported_queued:int,unknown_queued:int,invalid_queued_payloads:int,types:array<string,int>}
     */
    public static function inspect(PDO $pdo, array $known, array $supported): array
    {
        // JobQueue decodes JSON into associative arrays. A scalar or malformed
        // document costs an attempt before any handler runs. Keep the inspection
        // and counts in one snapshot and never fetch the payload from SQL.
        $targets = self::targetChecks($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $result = $pdo->query("SELECT HEX(type) AS type_hex, HEX(status) AS status_hex, COUNT(*) AS total,
                SUM(CASE
                    WHEN HEX(status) <> HEX('queued') THEN 0
                    WHEN JSON_VALID(payload_json) = 1 THEN
                        CASE
                            WHEN UPPER(JSON_TYPE(payload_json)) NOT IN ('OBJECT', 'ARRAY') THEN 1
                            WHEN HEX(type) IN (HEX('service.provision'), HEX('service.suspend'), HEX('service.reactivate'))
                                THEN CASE WHEN {$targets['lifecycle']} THEN 0 ELSE 1 END
                            WHEN HEX(type) = HEX('backup.create')
                                THEN CASE WHEN {$targets['create']} THEN 0 ELSE 1 END
                            WHEN HEX(type) = HEX('backup.restore')
                                THEN CASE WHEN {$targets['restore']} THEN 0 ELSE 1 END
                            WHEN HEX(type) = HEX('backup.offsite_replicate')
                                THEN CASE WHEN {$targets['replicate']} THEN 0 ELSE 1 END
                            ELSE 0
                        END
                    ELSE 1
                END) AS invalid_payloads
            FROM jobs WHERE status IN ('queued', 'running')
            GROUP BY HEX(type), HEX(status)");
        if ($result === false) {
            throw new RuntimeException('Queue could not be read.');
        }
        $running = 0;
        $unsupported = 0;
        $unknown = 0;
        $invalid = 0;
        $types = [];
        while (($row = $result->fetch(PDO::FETCH_ASSOC)) !== false) {
            $status = hex2bin((string) $row['status_hex']);
            if ($status === 'running') {
                $running += (int) $row['total'];
                continue;
            }
            if ($status !== 'queued') {
                // A case-insensitive or padded database comparison matched a
                // noncanonical state. Do not treat a possible claim as idle.
                throw new RuntimeException('An active job state could not be confirmed.');
            }
            $invalid += (int) $row['invalid_payloads'];
            $type = hex2bin((string) $row['type_hex']);
            if (in_array($type, $supported, true)) { continue; }
            $unsupported += (int) $row['total'];
            if (!is_string($type) || !in_array($type, $known, true)) {
                $unknown += (int) $row['total'];
                continue;
            }
            $types[$type] = ($types[$type] ?? 0) + (int) $row['total'];
        }
        ksort($types);
        return [
            'compatible' => $running === 0 && $unsupported === 0 && $invalid === 0,
            'running' => $running,
            'unsupported_queued' => $unsupported,
            'unknown_queued' => $unknown,
            'invalid_queued_payloads' => $invalid,
            'types' => $types,
        ];
    }

    /** @return array{lifecycle:string,create:string,restore:string,replicate:string} */
    private static function targetChecks(bool $sqlite): array
    {
        $service = self::idCheck('service_id', $sqlite);
        $optionalService = self::idCheck('service_id', $sqlite, true);
        $owner = self::idCheck('expected_customer_id', $sqlite, true);
        $backup = self::idCheck('backup_id', $sqlite);
        $restore = self::idCheck('backup_restore_id', $sqlite);
        $replication = self::idCheck('replication_id', $sqlite);

        // Legacy metadata restores default the scope and resolve the service
        // from the restore and backup records. Checked repairs require all three IDs.
        $scope = "JSON_EXTRACT(payload_json, '$.recovery_scope')";
        $kind = $sqlite ? "UPPER(JSON_TYPE(payload_json, '$.recovery_scope'))" : "JSON_TYPE($scope)";
        $name = $sqlite ? $scope : "JSON_UNQUOTE($scope)";
        $binding = "CASE
            WHEN $kind IS NULL OR $kind = 'NULL' OR HEX($name) = HEX('builder_metadata') THEN $optionalService
            WHEN HEX($name) = HEX('checked_builder_release') THEN $service
            ELSE 0 END";

        return [
            'lifecycle' => "$service AND $owner",
            'create' => "$backup AND $optionalService",
            'restore' => "$backup AND $restore AND ($binding)",
            'replicate' => "$backup AND $replication",
        ];
    }

    /** @param 'service_id'|'expected_customer_id'|'backup_id'|'backup_restore_id'|'replication_id' $key */
    private static function idCheck(string $key, bool $sqlite, bool $optional = false): string
    {
        $extract = "JSON_EXTRACT(payload_json, '$.{$key}')";
        $kind = $sqlite ? "UPPER(JSON_TYPE(payload_json, '$.{$key}'))" : "JSON_TYPE($extract)";
        $value = $sqlite ? $extract : "JSON_UNQUOTE($extract)";
        $integer = $sqlite ? "CAST($value AS INTEGER)" : "CAST($value AS SIGNED)";

        // Round-trip decimal text byte for byte. A cast alone accepts fractions,
        // overflow and strings with a numeric prefix. Booleans are not IDs.
        $valid = "$kind IN ('INTEGER', 'STRING', 'TEXT') AND $integer > 0
            AND HEX(CAST($value AS CHAR)) = HEX(CAST($integer AS CHAR))";
        return $optional ? "($kind IS NULL OR ($valid))" : "($valid)";
    }
}
