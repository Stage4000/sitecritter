<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use Throwable;

/** SQL only. Never hold this transaction across a DNS or HTTPS observation. */
final class SiteConnectionTransaction
{
    private const TABLES = ['users','roles','user_roles','customers','services','domains','websites',
        'site_connection_heads','site_connection_operations','audit_logs'];

    /** @template T
     * @param callable(string):T $operation
     * @return T
     */
    public static function run(PDO $pdo, callable $operation, ?int $reserveCustomer = null): mixed
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql','sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || $pdo->inTransaction()) {
            throw new SiteConnectionUnavailable();
        }
        try {
            if (!$pdo->beginTransaction()) { throw new SiteConnectionUnavailable(); }
            foreach (self::TABLES as $table) {
                $query = $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
                if ($query === false) { throw new SiteConnectionUnavailable(); }
                $query->closeCursor();
            }
            if ($driver === 'mysql') {
                $query = $pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (' . implode(',',array_fill(0,count(self::TABLES),'?')) . ')');
                $query->execute(self::TABLES);
                $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach (self::TABLES as $table) {
                    if (strtolower((string)($engines[$table] ?? '')) !== 'innodb') { throw new SiteConnectionUnavailable(); }
                }
            } elseif ($reserveCustomer !== null) {
                // Reserve the SQLite writer before any authority reads or initial-head decisions.
                $query = $pdo->prepare('UPDATE customers SET id=id WHERE id=?');
                $query->execute([$reserveCustomer]);
            }
            $result = $operation($driver === 'mysql' ? ' FOR UPDATE' : '');
            if (!$pdo->commit()) { throw new SiteConnectionUnavailable(); }
            return $result;
        } catch (Throwable $error) {
            try {
                self::rollback($pdo);
            } catch (Throwable) { throw new SiteConnectionUnavailable(); }
            if ($error instanceof SiteConnectionException) { throw $error; }
            throw new SiteConnectionUnavailable();
        }
    }

    private static function rollback(PDO $pdo): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) { throw new SiteConnectionUnavailable(); }
    }
}
