<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Owns article revisions and audit; never joins or retries another transaction. */
final class BlogTransaction
{
    /** @template T
     * @param callable(): T $write
     * @return T
     */
    public static function run(PDO $pdo, callable $write): mixed
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('Article draft cannot join an existing transaction.'); }
        $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql','sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Article draft requires a supported transactional connection with exception reporting.');
        }
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('Article draft transaction could not begin.'); }
            // Hold metadata locks through engine verification and all writes on MySQL.
            foreach (['website_articles','website_article_revisions','audit_logs','websites','services','plans','website_assets'] as $table) {
                $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0');
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Article draft tables could not be verified.'); }
                $query->closeCursor();
            }
            if ($driver === 'mysql') {
                $query = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('website_articles','website_article_revisions','audit_logs','websites','services','plans','website_assets')");
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Article draft engines could not be verified.'); }
                $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach (['website_articles','website_article_revisions','audit_logs','websites','services','plans','website_assets'] as $table) {
                    if (strtolower((string)($engines[$table] ?? '')) !== 'innodb') { throw new RuntimeException('Article draft requires all article tables to use InnoDB.'); }
                }
                if (count($engines) !== 7) { throw new RuntimeException('Article draft table set could not be verified.'); }
            }
            $result = $write();
            if (!$pdo->commit()) { throw new RuntimeException('Article draft commit could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            try {
                self::rollBackIfActive($pdo);
            } catch (Throwable $rollbackError) {
                throw new RuntimeException('Article draft outcome could not be confirmed; do not retry automatically.', 0, $rollbackError);
            }
            if ($error instanceof BlogConflict || $error instanceof \DomainException) { throw $error; }
            throw new RuntimeException('Article draft could not be confirmed; do not retry automatically.', 0, $error);
        }
    }

    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            throw new RuntimeException('Rollback was not confirmed.');
        }
    }
}
