<?php
declare(strict_types=1);

use App\Services\OffsiteBackupCopyProof;
use App\Services\OffsiteSftpReadback;
use App\Services\OffsiteSftpTrust;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_OFFSITE_REMOTE_VERIFY') !== '1') {
    fwrite(STDERR, "Private remote offsite verification is disabled.\n");
    exit(78);
}
if (count($argv ?? []) !== 4) {
    fwrite(STDERR, "Usage: offsite-backup-remote-verify.php SERVICE_ID BACKUP_ID REPLICATION_ID\n");
    exit(64);
}
$positive = static fn (string $value): int|false => preg_match('/\A[1-9][0-9]*\z/D', $value) === 1
    ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$service = $positive($argv[1]);
$backup = $positive($argv[2]);
$replication = $positive($argv[3]);
if ($service === false || $backup === false || $replication === false) {
    fwrite(STDERR, "Supply exact positive receipt identifiers.\n");
    exit(64);
}

$dsn = getenv('SITECRITTER_OFFSITE_VERIFY_DSN');
$user = getenv('SITECRITTER_OFFSITE_VERIFY_DB_USER');
$password = getenv('SITECRITTER_OFFSITE_VERIFY_DB_PASSWORD');
$root = getenv('BACKUP_OFFSITE_SFTP_REMOTE_PATH');
if (!is_string($dsn) || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~D', $dsn) !== 1
    || !is_string($user) || $user === '' || strtolower(trim($user)) === 'root') {
    fwrite(STDERR, "Use a dedicated read-only local database account for receipt verification.\n");
    exit(78);
}

try {
    require_once dirname(__DIR__) . '/src/Services/OffsiteBackupCopyProof.php';
    require_once dirname(__DIR__) . '/src/Services/OffsiteSftpTrust.php';
    require_once dirname(__DIR__) . '/src/Services/OffsiteSftpReadback.php';
    $portInput = getenv('BACKUP_OFFSITE_SFTP_PORT');
    $port = filter_var($portInput === false ? '22' : $portInput, FILTER_VALIDATE_INT, [
        'options'=>['min_range'=>1, 'max_range'=>65535],
    ]);
    if ($port === false) { throw new RuntimeException('Invalid offsite port.'); }
    $trust = OffsiteSftpTrust::validate(
        trim((string) getenv('BACKUP_OFFSITE_SFTP_HOST')),
        $port,
        trim((string) getenv('BACKUP_OFFSITE_SFTP_USER')),
        (string) getenv('BACKUP_OFFSITE_SFTP_PASSWORD'),
        (string) getenv('BACKUP_OFFSITE_SFTP_KNOWN_HOSTS')
    );
    $pdo = new PDO($dsn, $user, is_string($password) ? $password : '', [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    $result = OffsiteSftpReadback::verify($pdo, $service, $backup, $replication,
        is_string($root) ? $root : '/unified-hosting-backups', OffsiteSftpReadback::transport($trust));
    fwrite(STDOUT, json_encode(['result'=>$result, 'replication_id'=>$replication], JSON_THROW_ON_ERROR) . "\n");
    exit($result === 'verified' ? 0 : 65);
} catch (Throwable) {
    fwrite(STDERR, "Remote offsite verification could not be prepared. Nothing was changed.\n");
    exit(75);
}
