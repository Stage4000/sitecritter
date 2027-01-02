<?php

declare(strict_types=1);

namespace App\Installer;

use PDO;
use RuntimeException;

/**
 * The planner, installer and rollback health check must agree on the same literal target.
 *
 * @psalm-api Used by the migrate, migration-status and install-healthcheck CLIs outside the application scan.
 */
final class MigrationInventory
{
    private const MAX_BYTES = 1_048_576;

    public static function validName(string $name): bool
    {
        return preg_match('/\A[0-9]{3}_[A-Za-z0-9_]+\.sql\z/D', $name) === 1;
    }

    /** @return array<string,string> Ordered migration name to SHA-256 of the observed bytes. */
    public static function hashes(string $directory): array
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        if ($directory === '' || is_link($directory) || !is_dir($directory)) {
            throw new RuntimeException('Target migration directory unavailable.');
        }

        // Brackets and other glob characters in a release path are literal.
        $entries = @scandir($directory, SCANDIR_SORT_NONE);
        if ($entries === false) {
            throw new RuntimeException('Target migration inventory unavailable.');
        }
        $files = [];
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $files[$name] = hash('sha256', self::read($directory, $name));
        }
        if ($files === []) {
            throw new RuntimeException('Target migration inventory empty.');
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    /** @return list<string> Keep unknown names for the health check's redacted counts. */
    public static function receipts(PDO $database): array
    {
        $result = $database->query('SELECT migration FROM migrations');
        if ($result === false) {
            throw new RuntimeException('Migration ledger unavailable.');
        }

        $names = [];
        $seen = [];
        foreach ($result->fetchAll(PDO::FETCH_COLUMN) as $name) {
            if (!is_string($name) || isset($seen[$name])) {
                throw new RuntimeException('Migration ledger invalid.');
            }
            $seen[$name] = true;
            $names[] = $name;
        }
        sort($names, SORT_STRING);
        return $names;
    }

    public static function verifiedSql(string $directory, string $name, string $digest): string
    {
        $sql = self::read($directory, $name);
        if (hash('sha256', $sql) !== $digest) {
            throw new RuntimeException('Migration changed after inventory.');
        }
        return $sql;
    }

    private static function read(string $directory, string $name): string
    {
        if (!self::validName($name)) {
            throw new RuntimeException('Unexpected target migration entry.');
        }
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('Target migration file unavailable.');
        }
        $size = @filesize($path);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) {
            throw new RuntimeException('Invalid migration size.');
        }
        $sql = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($sql === false || strlen($sql) !== $size || trim($sql) === '') {
            throw new RuntimeException('Target migration file incomplete.');
        }
        return $sql;
    }
}
