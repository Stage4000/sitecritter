<?php

declare(strict_types=1);

namespace App\Support;

use App\Application;
use PDO;
use RuntimeException;

/** @psalm-api Shared by the two development-only CLI observation commands. */
final class DevelopmentObservation
{
    public static function connect(Application $app): PDO
    {
        $dsn = getenv('DB_DSN');
        $user = getenv('DB_USER');
        if (PHP_SAPI !== 'cli'
            || !in_array($app->config('url'), ['https://test.sitecritter.com', 'https://test.sitecritter.com/'], true)
            || !is_string($dsn) || !str_starts_with($dsn, 'mysql:')
            || !is_string($user) || trim($user) === '') {
            throw new RuntimeException('Development target unavailable.');
        }

        $db = $app->db()->pdo();
        $db->exec('SET SESSION TRANSACTION READ ONLY');
        $mode = $db->query('SELECT @@session.tx_read_only AND @@session.autocommit');
        if (!$mode || (int) $mode->fetchColumn() !== 1 || $db->inTransaction()) {
            throw new RuntimeException('Read-only observation unavailable.');
        }
        return $db;
    }
}
