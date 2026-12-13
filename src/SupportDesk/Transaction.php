<?php
declare(strict_types=1);
namespace App\SupportDesk;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Database-only support effects commit together; no host or transport calls. */
final class Transaction
{
    public const TABLES = ['users', 'support_workspaces', 'support_members', 'support_sites',
        'support_conversations', 'support_messages', 'support_events', 'support_assignment_events', 'support_reads'];

    /** @template T
     * @param callable(): T $operation
     * @param list<string> $tables
     * @return T
     */
    public static function run(PDO $db, callable $operation, array $tables = self::TABLES): mixed
    {
        if ($tables === [] || array_diff($tables, [...self::TABLES, 'support_devices', 'roles', 'user_roles',
            'support_workspace_settings', 'support_site_settings', 'support_admin_operations', 'support_admin_events',
            'support_requester_keys', 'support_recovery_operations','support_recovery_enrollments','support_builder_widgets','support_builder_operations',
            'websites','services','plans','domains','audit_logs']) !== []) {
            throw new RuntimeException('Unsupported support transaction participants.');
        }
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($db->inTransaction() || !in_array($driver, ['sqlite', 'mysql'], true)
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || !$db->beginTransaction()) {
            throw new RuntimeException('Support requires an owned transaction.');
        }
        try {
            if ($driver === 'mysql') {
                // Keep metadata locks until commit so DDL cannot replace an
                // accepted participant with nontransactional storage mid-write.
                foreach ($tables as $table) {
                    $probe = $db->query("SELECT 1 FROM $table LIMIT 0 FOR UPDATE");
                    if (!$probe instanceof PDOStatement) { throw new RuntimeException('Support tables could not be verified.'); }
                    $probe->closeCursor();
                }
                $names = "'" . implode("','", $tables) . "'";
                $probe = $db->query("SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'
                    AND ENGINE='InnoDB' AND TABLE_NAME IN ($names)");
                if (!$probe instanceof PDOStatement || (int) $probe->fetchColumn() !== count($tables)) {
                    throw new RuntimeException('Support requires InnoDB tables.');
                }
            }
            $result = $operation();
            if (!$db->commit()) { throw new RuntimeException('Support commit could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            self::rollBackIfActive($db);
            throw $error;
        }
    }

    private static function rollBackIfActive(PDO $db): void
    {
        if ($db->inTransaction()) { $db->rollBack(); }
    }
}
