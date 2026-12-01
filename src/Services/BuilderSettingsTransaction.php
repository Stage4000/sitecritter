<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;

/** Settings metadata, event and audit SQL only; never file/provider work. */
final class BuilderSettingsTransaction
{
    private const SETTINGS_TABLES = ['services', 'plans', 'websites', 'service_events', 'audit_logs'];
    private const RELEASE_CAPTURE_TABLES = [
        'services', 'plans', 'websites', 'domains', 'website_redirect_drafts',
        'website_builder_releases', 'website_pages', 'website_page_revisions',
    ];

    /**
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public static function run(PDO $pdo, callable $write, bool $releaseCapture = false): mixed
    {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Website settings cannot join an existing transaction.');
        }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Website settings require MySQL/MariaDB or SQLite.');
        }
        if ($releaseCapture && $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Checked release backup capture requires database exception reporting.');
        }
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Cannot begin website settings transaction.');
        }
        try {
            if ($driver === 'mysql' && $releaseCapture) {
                self::pinReleaseCaptureTables($pdo);
            } elseif ($driver === 'mysql') {
                foreach (self::SETTINGS_TABLES as $table) {
                    $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0 FOR UPDATE');
                    if (!$query instanceof PDOStatement) throw new RuntimeException('Cannot pin website settings tables.');
                    $query->closeCursor();
                }
                $query = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('services','plans','websites','service_events','audit_logs')");
                if (!$query instanceof PDOStatement) throw new RuntimeException('Cannot verify website settings table engines.');
                $tables = $query->fetchAll(PDO::FETCH_ASSOC);
                if (count($tables) !== count(self::SETTINGS_TABLES)) throw new RuntimeException('Website settings require transactional database tables.');
                foreach ($tables as $table) {
                    if (strtolower((string) ($table['ENGINE'] ?? '')) !== 'innodb') throw new RuntimeException('Website settings require InnoDB database tables.');
                }
            }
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

    private static function pinReleaseCaptureTables(PDO $pdo): void
    {
        // Pin the schema before checking engines. Hold these metadata locks through capture.
        foreach (self::RELEASE_CAPTURE_TABLES as $table) {
            $query = $pdo->query('SELECT * FROM ' . $table . ' LIMIT 0 FOR UPDATE');
            if (!$query instanceof PDOStatement) {
                throw new RuntimeException('Checked release backup capture could not verify its tables.');
            }
            $query->closeCursor();
        }

        $placeholders = implode(',', array_fill(0, count(self::RELEASE_CAPTURE_TABLES), '?'));
        $query = $pdo->prepare("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME IN ($placeholders)");
        if (!$query instanceof PDOStatement || !$query->execute(self::RELEASE_CAPTURE_TABLES)) {
            throw new RuntimeException('Checked release backup capture could not verify its table engines.');
        }
        $engines = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (self::RELEASE_CAPTURE_TABLES as $table) {
            if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') {
                throw new RuntimeException('Checked release backup capture requires InnoDB tables.');
            }
        }
    }

    private static function rollBackIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
