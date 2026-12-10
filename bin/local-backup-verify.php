<?php

declare(strict_types=1);

use App\Services\LocalBackupProof;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_LOCAL_BACKUP_VERIFY') !== '1') {
    fwrite(STDERR, "Private local backup verification is disabled.\n");
    exit(78);
}
if (count($argv ?? []) !== 3) {
    fwrite(STDERR, "Usage: local-backup-verify.php SERVICE_ID BACKUP_ID\n");
    exit(64);
}
$positive = static fn (string $value): int|false => preg_match('/\A[1-9][0-9]*\z/', $value) === 1
    ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$service = $positive($argv[1]);
$backup = $positive($argv[2]);
if ($service === false || $backup === false) {
    fwrite(STDERR, "Supply exact positive receipt identifiers.\n");
    exit(64);
}

$dsn = getenv('SITECRITTER_LOCAL_BACKUP_VERIFY_DSN');
$user = getenv('SITECRITTER_LOCAL_BACKUP_VERIFY_DB_USER');
$password = getenv('SITECRITTER_LOCAL_BACKUP_VERIFY_DB_PASSWORD');
$root = getenv('SITECRITTER_LOCAL_BACKUP_VERIFY_ROOT');
if (!is_string($dsn) || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~', $dsn) !== 1
    || !is_string($user) || trim($user) === '' || strtolower(trim($user)) === 'root'
    || !is_string($root) || !str_starts_with($root, '/') || $root === '/') {
    fwrite(STDERR, "Use the configured backup directory and a dedicated read-only local database account.\n");
    exit(78);
}

try {
    require_once dirname(__DIR__) . '/src/Services/BackupSnapshotIntegrity.php';
    require_once dirname(__DIR__) . '/src/Services/LocalBackupProof.php';
    $pdo = new PDO($dsn, $user, is_string($password) ? $password : '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $result = LocalBackupProof::inspect($pdo, $service, $backup, $root);
    fwrite(STDOUT, json_encode(['result' => $result, 'backup_id' => $backup], JSON_THROW_ON_ERROR) . "\n");
    exit($result === 'verified' ? 0 : 65);
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(78);
} catch (Throwable) {
    fwrite(STDERR, "The saved local backup could not be verified. Nothing was changed.\n");
    exit(75);
}
