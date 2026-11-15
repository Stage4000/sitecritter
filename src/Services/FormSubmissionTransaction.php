<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Owns Forms receipt, settings, intent and queue SQL across an explicit nine-table profile; never retries or joins another unit of work. */
final class FormSubmissionTransaction
{
    /** @template T
     * @param callable(): T $write
     * @return T
     */
    public static function run(PDO $pdo, callable $write): mixed
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('Form receipt cannot join an existing transaction.'); }
        $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql','sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Form receipt requires a supported transactional connection with exception reporting.');
        }
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('Form receipt transaction could not begin.'); }
            // Hold metadata locks through engine verification and all writes on MySQL.
            foreach (['website_form_submissions','service_events','audit_logs','form_delivery_settings','form_delivery_intents','jobs','job_attempts','websites','services'] as $table) {
                $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0');
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Form receipt tables could not be verified.'); }
                $query->closeCursor();
            }
            if ($driver === 'mysql') {
                $query = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('website_form_submissions','service_events','audit_logs','form_delivery_settings','form_delivery_intents','jobs','job_attempts','websites','services')");
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Form receipt engines could not be verified.'); }
                $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach (['website_form_submissions','service_events','audit_logs','form_delivery_settings','form_delivery_intents','jobs','job_attempts','websites','services'] as $table) {
                    if (strtolower((string)($engines[$table] ?? '')) !== 'innodb') { throw new RuntimeException('Form receipt requires all receipt and delivery tables to use InnoDB.'); }
                }
                if (count($engines) !== 9) { throw new RuntimeException('Form receipt table set could not be verified.'); }
            }
            $result = $write();
            if (!$pdo->commit()) { throw new RuntimeException('Form receipt commit could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            try {
                self::rollBackIfActive($pdo);
            } catch (Throwable $rollbackError) {
                throw new RuntimeException('Form receipt outcome could not be confirmed; do not retry automatically.', 0, $rollbackError);
            }
            throw new RuntimeException('Form receipt could not be confirmed; do not retry automatically.', 0, $error);
        }
    }

    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            throw new RuntimeException('Rollback was not confirmed.');
        }
    }
}
