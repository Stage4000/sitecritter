<?php

declare(strict_types=1);
namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** One SQL-only restore execution transition, including every job, notification, event and audit row. */
final class RestoreExecutionTransaction
{
    private const TABLES = ['services', 'backups', 'backup_restores', 'service_events', 'notifications', 'audit_logs', 'jobs'];

    /** @template T
     * @param callable(): T $write
     * @return T
     */
    public static function run(PDO $pdo, callable $write): mixed
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('Restore execution transition cannot join an existing transaction.'); }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Restore execution transitions require a supported transactional connection.');
        }
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('Restore execution transition transaction could not begin.'); }
            // Hold metadata locks until commit so table engines cannot change after verification.
            foreach (self::TABLES as $table) {
                $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0');
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Restore execution transition tables could not be verified.'); }
                $query->closeCursor();
            }
            if ($driver === 'mysql') {
                $query = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('services','backups','backup_restores','service_events','notifications','audit_logs','jobs')");
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Restore execution transition engines could not be verified.'); }
                $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach (self::TABLES as $table) {
                    if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') { throw new RuntimeException('Restore execution transitions require InnoDB tables.'); }
                }
                if (count($engines) !== count(self::TABLES)) { throw new RuntimeException('Restore execution transition table set could not be verified.'); }
            }
            $result = $write();
            if (!$pdo->commit()) { throw new RuntimeException('Restore execution transition commit could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            try {
                self::rollBackIfActive($pdo);
            } catch (Throwable $rollbackError) {
                throw new RuntimeException('Restore execution transition outcome could not be confirmed. Check the restore history before trying again.', 0, $rollbackError);
            }
            if ($error instanceof RestoreExecutionRejected) { throw $error; }
            throw new RuntimeException('Restore execution transition outcome could not be confirmed. Check the restore history before trying again.', 0, $error);
        }
    }
    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) { throw new RuntimeException('Restore execution transition rollback could not be confirmed.'); }
    }
}
