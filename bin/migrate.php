<?php

declare(strict_types=1);

use App\Installer\MigrationInventory;

session_start();

try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $directory = $app->config('paths.migrations');
    $files = MigrationInventory::hashes($directory);
} catch (Throwable) {
    fwrite(STDERR, "Candidate migration files are unavailable or invalid. No migration was run.\n");
    exit(1);
}

try {
    $pdo = $app->db()->pdo();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS migrations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(255) NOT NULL UNIQUE,
            applied_at DATETIME NOT NULL
        )'
    );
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

    $stage = 'applying SQL';
    try {
        // MySQL/MariaDB DDL implicitly commits. A migration file is not atomic.
        $pdo->exec($sql);
        $stage = 'recording the receipt';
        $statement = $pdo->prepare('INSERT INTO migrations (migration, applied_at) VALUES (:migration, NOW())');
        $statement->execute(['migration' => $name]);
        echo 'Applied migration: ' . $name . PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, 'Migration failed: ' . $name . ' while ' . $stage . PHP_EOL
            . migrationDiagnostic($error, $sql) . PHP_EOL
            . 'Schema or data changes may already be applied; no rollback was performed. '
            . 'Inspect and repair the database before retrying.' . PHP_EOL);
        exit(1);
    }
}

echo 'Migrations complete.' . PHP_EOL;

/** Driver messages can quote row values, SQL fragments and connection details. */
function migrationDiagnostic(Throwable $error, string $sql): string
{
    $info = $error instanceof PDOException ? $error->errorInfo : null;
    $state = $info[0] ?? null;
    $code = $info[1] ?? null;
    if (!is_string($state) || !preg_match('/\A[A-Z0-9]{5}\z/', $state)
        || !is_int($code) || $code < 1 || $code > 65535) {
        return 'Database operation failed.';
    }

    $report = "SQLSTATE[$state] (driver $code)";
    // Preserve the existing missing-table hint only for a literal schema
    // identifier in the reviewed migration. Omit the database qualifier.
    if ($state === '42S02' && $code === 1146 && is_string($info[2] ?? null)
        && preg_match("/'[^'.\r\n]+\.([a-zA-Z_][a-zA-Z0-9_]{0,63})'/", $info[2], $match)
        && str_contains($sql, $match[1])) {
        $report .= ' Missing table ' . $match[1] . '.';
    }
    return $report;
}
