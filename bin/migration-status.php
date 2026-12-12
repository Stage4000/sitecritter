<?php

declare(strict_types=1);

/** Read-only schema-ledger preflight. This never invokes bin/migrate.php. */
if (PHP_SAPI !== 'cli' || ($argc ?? 0) !== 1) {
    fwrite(STDERR, "Usage: php bin/migration-status.php\n");
    exit(2);
}

const MIGRATION_NAME = '/\A[0-9]{3}_[A-Za-z0-9_]+\.sql\z/D';
const MIGRATION_SCOPE = 'Migration names and target SQL hashes only; no DDL, schema proof, recovery acceptance or release activation.';

try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $directory = $app->config('paths.migrations');
    if (!is_string($directory) || !is_dir($directory) || is_link($directory)) {
        throw new RuntimeException('Target migration directory unavailable.');
    }
    $entries = scandir($directory);
    if ($entries === false) { throw new RuntimeException('Target migration inventory unavailable.'); }
    $files = [];
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..') { continue; }
        if (preg_match(MIGRATION_NAME, $name) !== 1) {
            throw new RuntimeException('Unexpected target migration entry.');
        }
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        if (is_link($path) || !is_file($path) || ($size = filesize($path)) === false || $size < 1 || $size > 1048576) {
            throw new RuntimeException('Target migration file unavailable.');
        }
        $digest = hash_file('sha256', $path);
        if ($digest === false) {
            throw new RuntimeException('Target migration file unreadable.');
        }
        $files[$name] = $digest;
    }
    if ($files === []) { throw new RuntimeException('Target migration inventory empty.'); }
    ksort($files, SORT_STRING);

    $rows = $app->db()->pdo()->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    $applied = [];
    foreach ($rows as $name) {
        if (!is_string($name) || preg_match(MIGRATION_NAME, $name) !== 1 || isset($applied[$name])) {
            throw new RuntimeException('Migration ledger invalid.');
        }
        $applied[$name] = true;
    }
    ksort($applied, SORT_STRING);
    $pending = [];
    foreach ($files as $name => $digest) {
        if (!isset($applied[$name])) { $pending[] = ['name' => $name, 'sha256' => $digest]; }
    }
    $unknown = array_values(array_diff(array_keys($applied), array_keys($files)));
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
