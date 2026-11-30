<?php

declare(strict_types=1);
namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** One SQL-only backup request, including every job, notification, event and audit row. */
final class ManualBackupTransaction
{
    private const TABLES = ['services', 'users', 'backups', 'service_events', 'notifications', 'audit_logs', 'jobs'];

    /** @template T
     * @param callable(): T $write
     * @param list<string> $additionalTables
     * @return T
     */
    public static function run(PDO $pdo, callable $write, array $additionalTables = []): mixed
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('Backup request cannot join an existing transaction.'); }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Backup requests require a supported transactional connection.');
        }
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('Backup request transaction could not begin.'); }
            // Hold metadata locks until commit so table engines cannot change after verification.
            $tables = array_values(array_unique([...self::TABLES, ...$additionalTables]));
            foreach ($tables as $table) {
                if (preg_match('/\A[a-z_]+\z/', $table) !== 1) { throw new RuntimeException('Invalid backup table binding.'); }
                $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0');
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Backup request tables could not be verified.'); }
                $query->closeCursor();
            }
            if ($driver === 'mysql') {
                $names = "'" . implode("','", $tables) . "'";
                $query = $pdo->query('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (' . $names . ')');
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Backup request engines could not be verified.'); }
                $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach ($tables as $table) {
                    if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') { throw new RuntimeException('Backup requests require InnoDB tables.'); }
                }
                if (count($engines) !== count($tables)) { throw new RuntimeException('Backup request table set could not be verified.'); }
            }
            $result = $write();
            if (!$pdo->commit()) { throw new RuntimeException('Backup request commit could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            try {
                self::rollBackIfActive($pdo);
            } catch (Throwable $rollbackError) {
                throw new RuntimeException('Backup request outcome could not be confirmed. Check the backup list before trying again.', 0, $rollbackError);
            }
            if ($error instanceof \DomainException) { throw $error; }
            throw new RuntimeException('Backup request outcome could not be confirmed. Check the backup list before trying again.', 0, $error);
        }
    }
    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) { throw new RuntimeException('Backup request rollback could not be confirmed.'); }
    }
}
