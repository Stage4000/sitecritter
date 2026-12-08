<?php
declare(strict_types=1);

use App\Services\OffsiteBackupCopyProof;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_OFFSITE_COPY_VERIFY') !== '1') {
    fwrite(STDERR, "Private offsite copy verification is disabled.\n");
    exit(78);
}
if (count($argv ?? []) !== 4) {
    fwrite(STDERR, "Usage: offsite-backup-copy-verify.php SERVICE_ID BACKUP_ID REPLICATION_ID\n");
    exit(64);
}
$service = filter_var($argv[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$backup = filter_var($argv[2], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$replication = filter_var($argv[3], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if ($service === false || $backup === false || $replication === false) {
    fwrite(STDERR, "Supply exact positive receipt identifiers.\n");
    exit(64);
}
$dsn = getenv('SITECRITTER_OFFSITE_VERIFY_DSN');
$user = getenv('SITECRITTER_OFFSITE_VERIFY_DB_USER');
$password = getenv('SITECRITTER_OFFSITE_VERIFY_DB_PASSWORD');
$staging = getenv('SITECRITTER_OFFSITE_VERIFY_STAGING');
if (!is_string($dsn) || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~D', $dsn) !== 1
    || !is_string($user) || $user === '' || strtolower($user) === 'root' || !is_string($staging)) {
    fwrite(STDERR, "Use a dedicated read-only local database account and an operator staging directory.\n");
    exit(78);
}
try {
    require_once dirname(__DIR__) . '/src/Services/OffsiteBackupCopyProof.php';
    $pdo = new PDO($dsn, $user, is_string($password) ? $password : '', [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    $result = OffsiteBackupCopyProof::inspect($pdo, $service, $backup, $replication, $staging);
    fwrite(STDOUT, json_encode(['result'=>$result, 'replication_id'=>$replication], JSON_THROW_ON_ERROR) . "\n");
    exit($result === 'verified' ? 0 : 65);
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(78);
} catch (Throwable) {
    fwrite(STDERR, "The saved offsite receipt could not be read. Nothing was changed.\n");
    exit(75);
}
