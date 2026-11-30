<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/** Owns Blog revisions and audit; never joins or retries another transaction. */
final class BlogTransaction
{
    /** @template T
     * @param callable(): T $write
     * @return T
     */
    public static function run(PDO $pdo, int $actor, int $customer, callable $write, bool $withLayout = false, bool $withPlan = false,
        bool $withRelease = false, bool $withSchedule = false): mixed
    {
        if ($pdo->inTransaction()) { throw new RuntimeException('Article draft cannot join an existing transaction.'); }
        $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql','sqlite'], true) || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Article draft requires a supported transactional connection with exception reporting.');
        }
        $tables = ['users', 'roles', 'user_roles', 'website_articles', 'website_article_revisions', 'audit_logs', 'websites', 'services', 'plans', 'website_assets'];
        if ($withLayout) {
            $tables[] = 'website_blog_layouts';
        }
        if ($withPlan || $withSchedule) {
            $tables[] = 'website_blog_publication_plans';
        }
        if ($withRelease) {
            array_push($tables, 'domains', 'website_pages', 'website_page_revisions', 'website_redirect_drafts',
                'website_builder_releases', 'website_blog_checked_releases', 'website_blog_release_heads');
        }
        if ($withSchedule) {
            $tables[] = 'website_blog_scheduled_releases';
        }
        try {
            if (!$pdo->beginTransaction()) { throw new RuntimeException('Article draft transaction could not begin.'); }
            // Hold metadata locks through engine verification and all writes on MySQL.
            foreach ($tables as $table) {
                $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0');
                if (!$query instanceof PDOStatement) { throw new RuntimeException('Article draft tables could not be verified.'); }
                $query->closeCursor();
            }
            if ($driver === 'mysql') {
                $placeholders = implode(',', array_fill(0, count($tables), '?'));
                $query = $pdo->prepare('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (' . $placeholders . ')');
                if (!$query instanceof PDOStatement || !$query->execute($tables)) {
                    throw new RuntimeException('Blog transaction engines could not be verified.');
                }
                $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach ($tables as $table) {
                    if (strtolower((string)($engines[$table] ?? '')) !== 'innodb') { throw new RuntimeException('Article draft requires all article tables to use InnoDB.'); }
                }
                if (count($engines) !== count($tables)) { throw new RuntimeException('Blog transaction table set could not be verified.'); }
            }
            // Match Builder publication and other website writers: lock the actor before the site.
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, $driver === 'mysql' ? ' FOR UPDATE' : '');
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
