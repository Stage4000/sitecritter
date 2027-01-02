<?php

declare(strict_types=1);

namespace App\Installer;

use PDO;
use RuntimeException;

/**
 * A migration receipt does not prove that a restored grant can be changed atomically.
 *
 * @psalm-api Invoked by the installer and rollback health check in bin/install-healthcheck.php.
 */
final class RawHostingApprovalSchema
{
    private const GRANTS = '087_customer_raw_hosting_access.sql';
    private const REVISION = '104_raw_hosting_approval_revision.sql';

    /**
     * Check only the contract required by the selected, ledger-matched release.
     *
     * @param list<string> $migrations
     * @return string|null null for inventories before raw hosting or non-appliance fixtures
     */
    public static function check(PDO $database, array $migrations): ?string
    {
        if ($database->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return null;
        }
        $revision = in_array(self::REVISION, $migrations, true);
        if (!in_array(self::GRANTS, $migrations, true)) {
            return $revision ? 'failed: incomplete approval migration inventory' : null;
        }

        // RawHostingAccess changes the grant, revision and audit in one transaction.
        if (self::count($database, "SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE = 'InnoDB'
                  AND TABLE_NAME IN ('customers', 'customer_raw_hosting_access', 'audit_logs')") !== 3) {
            return 'failed: check transactional approval and audit tables';
        }
        if ($revision && self::count($database, "SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers'
                  AND COLUMN_NAME = 'raw_hosting_approval_revision' AND DATA_TYPE = 'bigint'
                  AND COLUMN_TYPE LIKE '% unsigned' AND IS_NULLABLE = 'NO'
                  AND COLUMN_DEFAULT = '0' AND EXTRA = ''") !== 1) {
            return 'failed: check the customer approval revision';
        }
        if (self::count($database, "SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_raw_hosting_access'
                  AND EXTRA = '' AND (
                    (COLUMN_NAME = 'approved_at' AND DATA_TYPE = 'datetime' AND IS_NULLABLE = 'NO')
                    OR (DATA_TYPE = 'bigint' AND COLUMN_TYPE LIKE '% unsigned' AND (
                        (COLUMN_NAME = 'customer_id' AND IS_NULLABLE = 'NO' AND COLUMN_KEY = 'PRI')
                        OR (COLUMN_NAME = 'approved_by' AND IS_NULLABLE = 'YES')
                    ))
                  )") !== 3
            || self::count($database, "SELECT COUNT(*) FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_raw_hosting_access'
                  AND INDEX_NAME = 'PRIMARY'") !== 1) {
            return 'failed: check approval columns and the customer primary key';
        }

        // Compare the relationships themselves. Constraint names can differ after a restore.
        $keys = $database->query("SELECT CONCAT(k.COLUMN_NAME, ':', k.REFERENCED_TABLE_NAME, ':', k.REFERENCED_COLUMN_NAME, ':', r.DELETE_RULE)
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.TABLE_NAME = k.TABLE_NAME
             AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'customer_raw_hosting_access'
              AND k.REFERENCED_TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY k.COLUMN_NAME");
        if (!$keys || $keys->fetchAll(PDO::FETCH_COLUMN) !== ['approved_by:users:id:SET NULL', 'customer_id:customers:id:CASCADE']) {
            return 'failed: check approval references to customers and administrators';
        }
        return 'ok';
    }

    /** @param literal-string $query */
    private static function count(PDO $database, string $query): int
    {
        $statement = $database->query($query);
        if (!$statement) {
            throw new RuntimeException('Approval schema unavailable.');
        }
        return (int) $statement->fetchColumn();
    }
}
