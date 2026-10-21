<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;

/** Settings metadata, event and audit SQL only; never file/provider work. */
final class BuilderSettingsTransaction
{
    /**
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public static function run(PDO $pdo, callable $write): mixed
    {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Website settings cannot join an existing transaction.');
        }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $query = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('websites', 'service_events', 'audit_logs')");
            if (!$query instanceof PDOStatement) {
                throw new RuntimeException('Cannot verify website settings table engines.');
            }
            $tables = $query->fetchAll(PDO::FETCH_ASSOC);
            if (count($tables) !== 3) {
                throw new RuntimeException('Website settings require transactional database tables.');
            }
            foreach ($tables as $table) {
                if (strtolower((string) ($table['ENGINE'] ?? '')) !== 'innodb') {
                    throw new RuntimeException('Website settings require InnoDB database tables.');
                }
            }
        } elseif ($driver !== 'sqlite') {
            throw new RuntimeException('Website settings require MySQL/MariaDB or SQLite.');
        }
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Cannot begin website settings transaction.');
        }
        try {
            $result = $write();
            if (!$pdo->commit()) {
                throw new RuntimeException('Website settings commit could not be confirmed.');
            }
            return $result;
        } catch (\Throwable $error) {
            self::rollBackIfActive($pdo);
            throw $error;
        }
    }

    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
