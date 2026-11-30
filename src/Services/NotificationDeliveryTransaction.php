<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

final class NotificationDeliveryTransaction
{
    /** @template T
     * @param callable(): T $operation
     * @return T
     */
    public static function run(PDO $pdo, callable $operation): mixed
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo->inTransaction() || !in_array($driver, ['sqlite', 'mysql'], true)
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || !$pdo->beginTransaction()) {
            throw new RuntimeException('Could not start the notification delivery transaction.');
        }
        try {
            if ($driver === 'mysql') {
                foreach (['notifications', 'notification_deliveries'] as $table) {
                    $tableProbe = $pdo->query("SELECT id FROM $table LIMIT 0 FOR UPDATE");
                    if (!$tableProbe instanceof PDOStatement) { throw new RuntimeException('Notification tables could not be verified.'); }
                    $tableProbe->closeCursor();
                }
                $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_TYPE = 'BASE TABLE' AND ENGINE = 'InnoDB' AND TABLE_NAME IN ('notifications', 'notification_deliveries')");
                if (!$engines instanceof PDOStatement || (int) $engines->fetchColumn() !== 2) {
                    throw new RuntimeException('Notification delivery requires InnoDB tables.');
                }
            }
            $result = $operation();
            if (!$pdo->commit()) { throw new RuntimeException('Notification delivery commit could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            self::rollBackIfActive($pdo);
            throw new RuntimeException('Notification delivery storage could not be confirmed.', 0, $error);
        }
    }

    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}
