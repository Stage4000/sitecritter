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

try {
    $app->db()->pdo()->query('SELECT 1');
    $checks['database'] = 'ok';
} catch (Throwable $throwable) {
    $checks['database'] = 'failed: verify PDO MySQL support and the private database configuration';
    $failed = true;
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
