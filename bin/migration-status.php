<?php

declare(strict_types=1);

use App\Installer\MigrationInventory;

/** Read-only schema-ledger preflight. This never invokes bin/migrate.php. */
if (PHP_SAPI !== 'cli' || ($argc ?? 0) !== 1) {
    fwrite(STDERR, "Usage: php bin/migration-status.php\n");
    exit(2);
}

const MIGRATION_SCOPE = 'Migration names and target SQL hashes only; no DDL, schema proof, recovery acceptance or release activation.';

try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $files = MigrationInventory::hashes($app->config('paths.migrations'));
    $applied = MigrationInventory::receipts($app->db()->pdo());
    $pending = [];
    foreach (array_diff_key($files, array_fill_keys($applied, true)) as $name => $digest) {
        $pending[] = ['name' => $name, 'sha256' => $digest];
    }
    $unknown = array_values(array_diff($applied, array_keys($files)));
    foreach ($unknown as $name) {
        if (!MigrationInventory::validName($name)) {
            throw new RuntimeException('Migration ledger invalid.');
        }
    }
    $status = $unknown !== [] ? 'blocked_unknown_applied' : ($pending !== [] ? 'pending' : 'current');
    echo json_encode(['format' => 1, 'status' => $status, 'applied_count' => count($applied),
        'target_count' => count($files), 'pending' => $pending, 'unknown_applied' => $unknown,
        'scope' => MIGRATION_SCOPE], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($unknown !== [] ? 1 : ($pending !== [] ? 3 : 0));
} catch (Throwable) {
    // PDO/IO errors can include credentials, paths or SQL. Keep the CLI failure fixed.
    fwrite(STDERR, "Migration status unavailable; inspect the target directory and database privately. No migration was run.\n");
    exit(2);
}
