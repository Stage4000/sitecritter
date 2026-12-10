<?php

declare(strict_types=1);

$rootPath = dirname(__DIR__);
if (!is_file($rootPath . '/.env') || !is_readable($rootPath . '/.env')) {
    echo json_encode(['env' => 'missing_or_unreadable', 'database' => 'not_checked'], JSON_PRETTY_PRINT) . PHP_EOL;
    exit(1);
}

try {
    // Startup diagnostics must not disclose private configuration or corrupt JSON.
    $app = @require $rootPath . '/bootstrap/app.php';
} catch (Throwable) {
    echo json_encode(['bootstrap' => 'failed: verify candidate files and private configuration', 'database' => 'not_checked'], JSON_PRETTY_PRINT) . PHP_EOL;
    exit(1);
}
$checks = [];
$failed = false;
$database = null;

try {
    $connection = $app->db()->pdo();
    if ($connection->query('SELECT 1') === false) {
        throw new RuntimeException('Database query could not be read.');
    }
    $database = $connection;
    $checks['database'] = 'ok';
} catch (Throwable $throwable) {
    $checks['database'] = 'failed: verify PDO MySQL support and the private database configuration';
    $failed = true;
}

$checks['schema_migrations'] = 'not_checked';
if ($database !== null) {
    $migrationPath = $app->config('paths.migrations');
    $files = is_string($migrationPath) && is_dir($migrationPath) && is_readable($migrationPath)
        ? glob($migrationPath . '/*.sql', GLOB_ERR)
        : false;
    if ($files === false || $files === []
        || array_filter($files, static fn (string $file): bool => !is_file($file) || !is_readable($file)) !== []) {
        $checks['schema_migrations'] = 'failed: candidate migration files are unavailable';
    } else {
        try {
            $ledger = $database->query('SELECT migration FROM migrations');
            if ($ledger === false) {
                throw new RuntimeException('Migration ledger could not be read.');
            }
            $recorded = $ledger->fetchAll(PDO::FETCH_COLUMN);
            $expected = array_map('basename', $files);
            $pending = count(array_diff($expected, $recorded));
            $ahead = count(array_diff($recorded, $expected));
            $mismatches = [];
            if ($pending > 0) {
                $mismatches[] = 'missing candidate migration receipts (' . $pending . ')';
            }
            if ($ahead > 0) {
                $mismatches[] = 'database receipts outside the candidate release (' . $ahead . ')';
            }
            $checks['schema_migrations'] = $mismatches === [] ? 'ok' : 'failed: ' . implode('; ', $mismatches);
        } catch (Throwable) {
            $checks['schema_migrations'] = 'failed: migration ledger is unavailable';
        }
    }
    $failed = $failed || $checks['schema_migrations'] !== 'ok';
}

$paths = [
    'env' => $rootPath . '/.env',
    'storage' => $rootPath . '/storage',
    'sites' => $rootPath . '/storage/sites',
    'mail' => $rootPath . '/storage/mail',
    'backups' => $rootPath . '/storage/backups',
    'imports' => $rootPath . '/storage/imports',
    'uploads' => $rootPath . '/public/uploads',
];

foreach ($paths as $name => $path) {
    $ok = $name === 'env' ? (is_file($path) && is_readable($path)) : (is_dir($path) && is_writable($path));
    $checks[$name] = $ok ? 'ok' : 'missing';
    $failed = $failed || !$ok;
}

$offsiteEnabled = (bool) $app->config('backup.offsite_enabled', false);
if ($offsiteEnabled) {
    $required = [
        'backup.offsite_encryption_key',
        'backup.sftp_host',
        'backup.sftp_user',
        'backup.sftp_password',
    ];

    foreach ($required as $key) {
        $value = trim((string) $app->config($key, ''));
        $ok = $value !== '';
        $checks['config:' . $key] = $ok ? 'ok' : 'missing';
        $failed = $failed || !$ok;
    }

    $opensslLoaded = extension_loaded('openssl');
    $checks['runtime:openssl'] = $opensslLoaded ? 'ok' : 'missing';
    $failed = $failed || !$opensslLoaded;
}

echo json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

exit($failed ? 1 : 0);
