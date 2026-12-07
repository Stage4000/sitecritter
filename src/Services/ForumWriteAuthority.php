<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class ForumWriteAuthority
{
    /**
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public static function run(PDO $pdo, int $customerId, int $actorId, callable $write, bool $withThread = false, bool $withReplies = false, bool $withModeration = false, bool $withHistory = false, bool $withAudit = false): mixed
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo->inTransaction() || !in_array($driver, ['mysql', 'sqlite'], true)
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
        ) {
            throw new RuntimeException('Forum writes require their own transactional connection.');
        }

        try {
            if (!$pdo->beginTransaction()) {
                throw new RuntimeException('The Forum transaction could not begin.');
            }
            $lock = $driver === 'mysql';
            if ($lock) {
                self::verifyEngines($pdo, $withThread, $withReplies, $withModeration, $withHistory, $withAudit);
            }
            self::requireCurrentActor($pdo, $customerId, $actorId, $lock);

            $result = $write();
            if (!$pdo->commit()) {
                throw new RuntimeException('The Forum save could not be confirmed.');
            }
            return $result;
        } catch (Throwable $error) {
            if ($pdo->inTransaction() && !$pdo->rollBack()) {
                throw new RuntimeException('The Forum rollback could not be confirmed.', 0, $error);
            }
            throw $error;
        }
    }

    private static function requireCurrentActor(PDO $pdo, int $customerId, int $actorId, bool $lock): void
    {
        try {
            PaidAccessActor::requireCurrent($pdo, $actorId, $customerId, $lock ? ' FOR UPDATE' : '');
        } catch (DomainException $error) {
            throw new ForumWritePermissionChanged($error->getMessage(), 0, $error);
        }
    }

    private static function verifyEngines(PDO $pdo, bool $withThread, bool $withReplies, bool $withModeration, bool $withHistory, bool $withAudit): void
    {
        $tables = ['users', 'user_roles', 'roles', 'websites', 'services', 'plans', 'forum_categories'];
        if ($withThread || $withReplies || $withModeration || $withHistory) {
            $tables[] = 'forum_threads';
        }
        if ($withReplies || $withModeration) { $tables[] = 'forum_thread_replies'; }
        if ($withModeration) { $tables[] = 'forum_reply_decisions'; }
        if ($withHistory) { $tables[] = 'forum_thread_versions'; }
        if ($withHistory || $withAudit) { $tables[] = 'audit_logs'; }
        foreach ($tables as $table) {
            // Hold the table metadata lock until the write finishes.
            $probe = $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
            if ($probe === false) {
                throw new RuntimeException('Forum tables could not be verified.');
            }
            $probe->closeCursor();
        }
        $placeholders = implode(',', array_fill(0, count($tables), '?'));
        $check = $pdo->prepare('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $placeholders . ')');
        $check->execute($tables);
        $engines = $check->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($tables as $table) {
            if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') {
                throw new RuntimeException('Forum writes require transactional tables.');
            }
        }
    }
}
