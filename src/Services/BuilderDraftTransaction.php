<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;

/** Draft metadata, revision, event and audit SQL; no publication/file effects. */
final class BuilderDraftTransaction
{
    private const TABLES = ['services', 'plans', 'websites', 'website_pages',
        'website_page_revisions', 'service_events', 'audit_logs'];

    /**
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public static function run(PDO $pdo, callable $write): mixed
    {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Builder draft saves cannot join an existing transaction.');
        }
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Builder draft saves require MySQL/MariaDB or SQLite with exception reporting.');
        }
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Cannot begin builder draft transaction.');
        }
        try {
            if ($driver === 'mysql') {
                // Pin each table definition before checking engines. Concurrent DDL
                // must wait until this transaction commits or rolls back.
                foreach (self::TABLES as $table) {
                    $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0 FOR UPDATE');
                    if (!$query instanceof PDOStatement) {
                        throw new RuntimeException('Cannot pin builder draft tables.');
                    }
                    $query->closeCursor();
                }
                $parameters = implode(',', array_fill(0, count(self::TABLES), '?'));
                $query = $pdo->prepare("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME IN ($parameters)");
                if (!$query instanceof PDOStatement || !$query->execute(self::TABLES)) {
                    throw new RuntimeException('Cannot verify builder draft table engines.');
                }
                $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach (self::TABLES as $table) {
                    if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') {
                        throw new RuntimeException('Builder draft saves require InnoDB tables.');
                    }
                }
            }
            $result = $write();
            if (!$pdo->commit()) {
                throw new RuntimeException('Builder draft commit could not be confirmed.');
            }
            return $result;
        } catch (\Throwable $error) {
            self::rollBackIfActive($pdo);
            throw $error;
        }
    }

    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}
