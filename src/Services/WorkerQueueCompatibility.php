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
                            ELSE $targets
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

    // Only hard-coded handler names and paths are used to build the query.
    // The supported list is still read from the pinned worker, never from this map.
    private static function targetChecks(bool $sqlite): string
    {
        $service = self::idCheck('service_id', $sqlite);
        $owner = self::idCheck('expected_customer_id', $sqlite, optional: true);
        $domain = self::idCheck('domain_id', $sqlite);
        $certificate = self::idCheck('certificate_id', $sqlite);
        $backup = self::idCheck('backup_id', $sqlite);
        $lifecycle = "$service AND $owner";
        $size = $sqlite ? '(SELECT COUNT(*) FROM json_each(jobs.payload_json))' : 'JSON_LENGTH(payload_json)';

        $checks = [
            'service.provision' => $lifecycle,
            'service.suspend' => $lifecycle,
            'service.reactivate' => $lifecycle,
            'backup.create' => "$backup AND " . self::idCheck('service_id', $sqlite, optional: true),
            'backup.restore' => "$backup AND " . self::restoreTarget($sqlite),
            'backup.offsite_replicate' => "$backup AND " . self::idCheck('replication_id', $sqlite),
            'notification.deliver' => self::idCheck('notification_id', $sqlite),
            'site_import.process' => self::idCheck('import_job_id', $sqlite),
            'email.mailbox_provision' => self::idCheck('mailbox_id', $sqlite),
            // These handlers require exactly one key with a JSON integer.
            'forms.deliver' => "$size = 1 AND " . self::idCheck('intent_id', $sqlite, integerOnly: true),
            'account.recovery.deliver' => "$size = 1 AND " . self::idCheck('reset_id', $sqlite, integerOnly: true),
            'dns.sync_zone' => "$size = 4 AND " . self::nonemptyText('domain_name', $sqlite)
                . ' AND ' . self::idCheck('zone_id', $sqlite, integerOnly: true)
                . ' AND ' . self::idCheck('domain_id', $sqlite, integerOnly: true)
                . ' AND ' . self::idCheck('service_id', $sqlite, integerOnly: true),
            'domain.verify_delegation' => "$service AND $domain AND $owner",
            'domain.sync' => "$service AND $domain",
            'domain.register' => self::registrarTarget($sqlite, $size, renewal: false),
            'domain.renew' => self::registrarTarget($sqlite, $size, renewal: true),
            'ssl.request' => "$certificate AND $domain AND $service",
            'ssl.renew_certificate' => "$certificate AND " . self::renewalTarget($sqlite),
        ];

        $cases = [];
        foreach ($checks as $type => $valid) {
            $cases[] = "WHEN HEX('$type') THEN CASE WHEN $valid THEN 0 ELSE 1 END";
        }
        // Sweeps have no individual target. Unsupported names are counted separately.
        return 'CASE HEX(type) ' . implode("\n", $cases) . ' ELSE 0 END';
    }

    private static function restoreTarget(bool $sqlite): string
    {
        // Metadata restores can resolve the service from the backup. Checked repairs cannot.
        $restore = self::idCheck('backup_restore_id', $sqlite);
        $service = self::idCheck('service_id', $sqlite);
        $optionalService = self::idCheck('service_id', $sqlite, optional: true);
        $kind = self::kind('recovery_scope', $sqlite);
        $name = self::value('recovery_scope', $sqlite);
        return "$restore AND (CASE
            WHEN $kind IS NULL OR $kind = 'NULL' OR HEX($name) = HEX('builder_metadata') THEN $optionalService
            WHEN HEX($name) = HEX('checked_builder_release') THEN $service
            ELSE 0 END)";
    }

    private static function registrarTarget(bool $sqlite, string $size, bool $renewal): string
    {
        $provider = self::value('expected_provider', $sqlite);
        $providerKind = self::kind('expected_provider', $sqlite);
        $customerKind = self::kind('expected_customer_id', $sqlite);
        $nameKind = self::kind('expected_domain_name', $sqlite);
        $expiryKind = self::kind('expected_expires_at', $sqlite);
        $years = self::value('years', $sqlite);
        $count = $sqlite ? "CAST($years AS INTEGER)" : "CAST($years AS SIGNED)";
        $period = self::kind('years', $sqlite) . ' IS NULL OR ('
            . self::idCheck('years', $sqlite) . " AND $count <= 10)";
        $service = self::idCheck('service_id', $sqlite);
        $target = $renewal ? self::idCheck('domain_id', $sqlite) : self::nonemptyText('domain_name', $sqlite);

        // A simulated job can predate provider binding. A registrar ledger operation
        // requires the original integer IDs and period, plus the full renewal snapshot.
        $ledger = self::idCheck('service_id', $sqlite, integerOnly: true)
            . ' AND ' . self::idCheck('expected_customer_id', $sqlite, integerOnly: true)
            . ' AND ' . self::kind('years', $sqlite) . " = 'INTEGER'";
        $binding = $renewal
            ? "$size = 7 AND " . self::idCheck('domain_id', $sqlite, integerOnly: true)
                . ' AND ' . self::nonemptyText('expected_domain_name', $sqlite)
                . ' AND ' . self::nonemptyText('expected_expires_at', $sqlite)
            : "$size = 5";

        return "$service AND $target AND ($period) AND (CASE
            WHEN $providerKind IS NULL THEN $customerKind IS NULL AND $nameKind IS NULL AND $expiryKind IS NULL
            WHEN HEX($provider) = HEX('simulated') THEN 1
            WHEN HEX($provider) = HEX('namesilo') THEN $ledger AND $binding
            ELSE 0 END)";
    }

    private static function renewalTarget(bool $sqlite): string
    {
        $service = self::idCheck('service_id', $sqlite);
        $domain = self::idCheck('domain_id', $sqlite);
        $serviceKind = self::kind('service_id', $sqlite);
        $domainKind = self::kind('domain_id', $sqlite);
        $versionKind = self::kind('saved_validity', $sqlite);
        $version = self::value('saved_validity', $sqlite);
        $lowerHex = $sqlite ? "$version NOT GLOB '*[^a-f0-9]*'" : "BINARY $version NOT REGEXP '[^a-f0-9]'";

        // A legacy renewal has just a certificate. Once bound it needs both IDs.
        return "(CASE WHEN $serviceKind IS NULL AND $domainKind IS NULL THEN $versionKind IS NULL
            ELSE $service AND $domain AND ($versionKind IS NULL OR
                ($versionKind IN ('STRING', 'TEXT') AND LENGTH($version) = 64 AND $lowerHex)) END)";
    }

    /** @param literal-string $key */
    private static function kind(string $key, bool $sqlite): string
    {
        return $sqlite ? "UPPER(JSON_TYPE(payload_json, '$.{$key}'))" : "JSON_TYPE(JSON_EXTRACT(payload_json, '$.{$key}'))";
    }

    /** @param literal-string $key */
    private static function value(string $key, bool $sqlite): string
    {
        $extract = "JSON_EXTRACT(payload_json, '$.{$key}')";
        return $sqlite ? $extract : "JSON_UNQUOTE($extract)";
    }

    /** @param literal-string $key */
    private static function nonemptyText(string $key, bool $sqlite): string
    {
        $kind = self::kind($key, $sqlite);
        $value = self::value($key, $sqlite);
        return "($kind IN ('STRING', 'TEXT') AND LENGTH(TRIM($value)) > 0)";
    }

    /** @param literal-string $key */
    private static function idCheck(string $key, bool $sqlite, bool $optional = false, bool $integerOnly = false): string
    {
        $kind = self::kind($key, $sqlite);
        $value = self::value($key, $sqlite);
        $integer = $sqlite ? "CAST($value AS INTEGER)" : "CAST($value AS SIGNED)";
        $accepted = $integerOnly ? "$kind = 'INTEGER'" : "$kind IN ('INTEGER', 'STRING', 'TEXT')";

        // Round-trip decimal text byte for byte. A cast alone accepts fractions,
        // overflow and strings with a numeric prefix. Booleans are not IDs.
        $valid = "$accepted AND $integer > 0
            AND HEX(CAST($value AS CHAR)) = HEX(CAST($integer AS CHAR))";
        return $optional ? "($kind IS NULL OR ($valid))" : "($valid)";
    }
}
