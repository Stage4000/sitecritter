<?php

declare(strict_types=1);

$candidateMigrations = null;
$args = array_slice($argv ?? [], 1);
if ($args !== []) {
    if (PHP_SAPI !== 'cli' || count($args) !== 1 || !str_starts_with($args[0], '--candidate-migrations=/')) {
        echo json_encode(['schema_migrations'=>'failed: an explicit absolute candidate migration directory is required'],
            JSON_PRETTY_PRINT) . PHP_EOL;
        exit(1);
    }
    $candidateMigrations = substr($args[0], strlen('--candidate-migrations='));
}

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
    $migrationPath = $candidateMigrations ?? $app->config('paths.migrations');
    // Treat the explicit path literally; shell glob characters are valid in paths.
    $entries = is_string($migrationPath) && is_dir($migrationPath) && is_readable($migrationPath)
        ? @scandir($migrationPath) : false;
    $expected = [];
    $unavailable = $entries === false;
    if (is_string($migrationPath) && $entries !== false) {
        foreach ($entries as $name) {
            if (!str_ends_with($name, '.sql')) { continue; }
            $file = $migrationPath . '/' . $name;
            if (!is_file($file) || !is_readable($file)) { $unavailable = true; break; }
            $expected[] = $name;
        }
    }
    if ($unavailable || $expected === []) {
        $checks['schema_migrations'] = 'failed: candidate migration files are unavailable';
    } else {
        try {
            $ledger = $database->query('SELECT migration FROM migrations');
            if ($ledger === false) {
                throw new RuntimeException('Migration ledger could not be read.');
            }
            $recorded = $ledger->fetchAll(PDO::FETCH_COLUMN);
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
    if ($checks['schema_migrations'] === 'ok') {
        try {
            $approval = App\Installer\RawHostingApprovalSchema::check($database, $expected);
        } catch (Throwable) {
            $approval = 'failed: approval schema metadata is unavailable';
        }
        if ($approval !== null) {
            $checks['schema:raw_hosting_approval'] = $approval;
            $failed = $failed || $approval !== 'ok';
        }
    }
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

// Check the same local binding as the workers, without DNS, mail or customer reads.
// A healthy sender configuration says nothing about the relay or live policy.
$notificationTransport = strtolower(trim((string) $app->config('notifications.email_transport', 'log')));
if ($notificationTransport !== 'log' && $notificationTransport !== '') {
    $mailer = App\Services\TransactionalEmailService::fromConfig((array) $app->config('notifications', []), []);
    $ok = $mailer->hasNativeSender();
    $checks['config:notifications.sender'] = $ok ? 'ok' : 'failed: check transport, From domain and outbound IPv4';
    $failed = $failed || !$ok;
}
if ($app->config('forms_delivery.enabled', false) === true && $app->config('forms_delivery.transport') !== 'log') {
    $ok = (new App\Services\FormsDeliveryService($app))->platformEnabled();
    $checks['config:forms_delivery.sender'] = $ok ? 'ok' : 'failed: check transport, From domain and outbound IPv4';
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
