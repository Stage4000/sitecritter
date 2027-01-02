<?php

declare(strict_types=1);

use App\Installer\MigrationInventory;

session_start();

$app = require dirname(__DIR__) . '/bootstrap/app.php';

try {
    $directory = $app->config('paths.migrations');
    $files = MigrationInventory::hashes($directory);
} catch (Throwable) {
    fwrite(STDERR, "Candidate migration files are unavailable or invalid. No migration was run.\n");
    exit(1);
}

$pdo = $app->db()->pdo();

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        migration VARCHAR(255) NOT NULL UNIQUE,
        applied_at DATETIME NOT NULL
    )'
);

try {
    $recorded = MigrationInventory::receipts($pdo);
} catch (Throwable) {
    fwrite(STDERR, "Migration ledger is unavailable or invalid. No migration was run.\n");
    exit(1);
}
if (array_diff($recorded, array_keys($files)) !== []) {
    fwrite(STDERR, "Database receipts outside the candidate release. No migration was run.\n");
    exit(1);
}

foreach (array_diff_key($files, array_fill_keys($recorded, true)) as $name => $digest) {
    try {
        $sql = MigrationInventory::verifiedSql($directory, $name, $digest);
    } catch (Throwable) {
        fwrite(STDERR, "Migration contents changed or became unavailable. Earlier migrations may already be applied. Inspect before retrying.\n");
        exit(1);
    }

    try {
        // MySQL/MariaDB DDL implicitly commits. A migration file is not atomic.
        $pdo->exec($sql);
        $statement = $pdo->prepare('INSERT INTO migrations (migration, applied_at) VALUES (:migration, NOW())');
        $statement->execute(['migration' => $name]);
        echo 'Applied migration: ' . $name . PHP_EOL;
    } catch (Throwable $throwable) {
        fwrite(STDERR, 'Migration failed: ' . $name . PHP_EOL
            . 'Schema or data changes may already be applied; no rollback was performed. '
            . 'Inspect and repair the database before retrying.' . PHP_EOL
            . $throwable->getMessage() . PHP_EOL);
        exit(1);
    }
}

echo 'Migrations complete.' . PHP_EOL;
