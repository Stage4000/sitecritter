<?php

declare(strict_types=1);

namespace Sitecritter;

use PDO;
use RuntimeException;

final class Bootstrap
{
    private static bool $schemaAdjusted = false;

    public static function db(): PDO
    {
        $dsn = getenv('SITECRITTER_DB_DSN') ?: 'sqlite:' . dirname(__DIR__) . '/var/sitecritter.sqlite';
        $user = getenv('SITECRITTER_DB_USER') ?: null;
        $pass = getenv('SITECRITTER_DB_PASS') ?: null;

        if (str_starts_with($dsn, 'sqlite:')) {
            $sqliteFile = substr($dsn, 7);
            $sqliteDir = is_string($sqliteFile) ? dirname($sqliteFile) : null;
            if (is_string($sqliteDir) && $sqliteDir !== '' && !is_dir($sqliteDir)) {
                if (!mkdir($sqliteDir, 0755, true) && !is_dir($sqliteDir)) {
                    throw new RuntimeException('Unable to initialize SQLite storage directory.');
                }
            }
        }

        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        self::ensureSchema($pdo);

        return $pdo;
    }

    private static function ensureSchema(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email VARCHAR(255) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS customers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL UNIQUE,
            company_name VARCHAR(255) NOT NULL,
            status VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY(user_id) REFERENCES users(id)
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS plans (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code VARCHAR(64) NOT NULL UNIQUE,
            name VARCHAR(255) NOT NULL,
            monthly_price_cents INTEGER NOT NULL,
            created_at DATETIME NOT NULL
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS invoices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            status VARCHAR(32) NOT NULL,
            total_cents INTEGER NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY(customer_id) REFERENCES customers(id)
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS services (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            plan_id INTEGER NOT NULL,
            status VARCHAR(32) NOT NULL,
            domain VARCHAR(255) DEFAULT NULL,
            ssl_status VARCHAR(32) NOT NULL,
            email_status VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY(customer_id) REFERENCES customers(id),
            FOREIGN KEY(plan_id) REFERENCES plans(id)
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            plan_id INTEGER NOT NULL,
            invoice_id INTEGER NOT NULL,
            service_id INTEGER NOT NULL,
            status VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY(customer_id) REFERENCES customers(id),
            FOREIGN KEY(plan_id) REFERENCES plans(id),
            FOREIGN KEY(invoice_id) REFERENCES invoices(id),
            FOREIGN KEY(service_id) REFERENCES services(id)
        )');

        $pdo->exec('CREATE TABLE IF NOT EXISTS jobs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            type VARCHAR(64) NOT NULL,
            service_id INTEGER DEFAULT NULL,
            status VARCHAR(32) NOT NULL,
            payload_json TEXT NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0,
            last_error TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )');

        if (!self::$schemaAdjusted && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $jobColumns = $pdo->query('PRAGMA table_info(jobs)')->fetchAll();
            $hasServiceId = false;
            foreach ($jobColumns as $column) {
                if (($column['name'] ?? null) === 'service_id') {
                    $hasServiceId = true;
                    break;
                }
            }
            if (!$hasServiceId) {
                try {
                    $pdo->exec('ALTER TABLE jobs ADD COLUMN service_id INTEGER DEFAULT NULL');
                } catch (\Throwable $e) {
                    if (stripos($e->getMessage(), 'duplicate column') === false) {
                        throw $e;
                    }
                }
            }
            self::$schemaAdjusted = true;
        }
    }
}
