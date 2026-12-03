<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class OperatorAlertTransaction
{
    private const TABLES = ['operator_alerts', 'operator_alert_triage_heads', 'operator_alert_triage_events', 'users',
        'roles', 'user_roles', 'platform_owner', 'platform_super_admin_grants', 'audit_logs', 'jobs'];

    /** @template T
     * @param callable(string):T $operation
     * @return T
     */
    public static function run(PDO $pdo, callable $operation): mixed
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || $pdo->inTransaction()) {
            throw new RuntimeException('Alert triage requires its own supported transaction.');
        }
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('Alert triage transaction could not begin.'); }
            if ($driver === 'mysql') {
                foreach (self::TABLES as $table) {
                    $probe = $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
                    if ($probe === false) { throw new RuntimeException('Alert triage storage could not be verified.'); }
                    $probe->closeCursor();
                }
                $query = $pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                    AND TABLE_NAME IN (' . implode(',', array_fill(0, count(self::TABLES), '?')) . ')');
                $query->execute(self::TABLES);
                $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach (self::TABLES as $table) {
                    if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') { throw new RuntimeException('Alert triage requires transactional storage.'); }
                }
            }
            $result = $operation($driver === 'mysql' ? ' FOR UPDATE' : '');
            if (!$pdo->commit()) { throw new RuntimeException('Alert triage commit could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            self::rollback($pdo, $error);
            throw $error;
        }
    }

    private static function rollback(PDO $pdo, Throwable $error): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) { throw new RuntimeException('Alert triage rollback could not be confirmed.', 0, $error); }
    }
}
