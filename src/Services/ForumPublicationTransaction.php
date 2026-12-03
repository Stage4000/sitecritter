<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Keeps authority, reviewed source, publication selection and its audit in one checked commit. */
final class ForumPublicationTransaction
{
    private const TABLES = ['users', 'user_roles', 'roles', 'customers', 'websites', 'services', 'plans',
        'forum_categories', 'forum_threads', 'forum_publications', 'audit_logs'];

    /** @template T
     * @param callable(string):T $operation
     * @return T
     */
    public static function run(PDO $pdo, callable $operation): mixed
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $pdo->inTransaction()) {
            throw new RuntimeException('The Forum publication transaction could not start.');
        }
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('The Forum publication transaction could not start.'); }
            if ($driver === 'mysql') {
                foreach (self::TABLES as $table) {
                    $probe = $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
                    if ($probe === false) { throw new RuntimeException('Forum publication tables could not be verified.'); }
                    $probe->closeCursor();
                }
                $placeholders = implode(',', array_fill(0, count(self::TABLES), '?'));
                $check = $pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (' . $placeholders . ')');
                $check->execute(self::TABLES);
                $engines = $check->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach (self::TABLES as $table) {
                    if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') {
                        throw new RuntimeException('Forum publication requires transactional tables.');
                    }
                }
            }
            $result = $operation($driver === 'mysql' ? ' FOR UPDATE' : '');
            if (!$pdo->commit()) { throw new RuntimeException('The Forum publication commit could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            self::rollBack($pdo, $error);
            throw $error;
        }
    }

    private static function rollBack(PDO $pdo, Throwable $error): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            throw new RuntimeException('The Forum publication rollback could not be confirmed.', 0, $error);
        }
    }
}
