<?php

declare(strict_types=1);

use App\Services\RawRestoreCurrentIntent;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_RAW_RESTORE_INTENT_READ') !== '1') {
    fwrite(STDERR, "Private raw restore intent inspection is disabled.\n");
    exit(78);
}
$positive = static fn (string $value): int|false => preg_match('/\A[1-9][0-9]*\z/D', $value) === 1
    ? filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])
    : false;
$args = $_SERVER['argv'] ?? $argv ?? [];
$jobArg = $args[1] ?? null;
$attemptArg = $args[2] ?? null;
$job = is_string($jobArg) ? $positive($jobArg) : false;
$attempt = is_string($attemptArg) ? $positive($attemptArg) : false;
if (count($args) !== 3 || $job === false || $attempt === false) {
    fwrite(STDERR, "Usage: raw-site-current-restore-intent.php JOB_ID ATTEMPT_ID\n");
    exit(64);
}
$dsn = getenv('SITECRITTER_RAW_RESTORE_READ_DSN');
$user = getenv('SITECRITTER_RAW_RESTORE_READ_USER');
$password = getenv('SITECRITTER_RAW_RESTORE_READ_PASSWORD');
if (!is_string($dsn) || preg_match('~\Amysql:(?:unix_socket=/[a-zA-Z0-9_./-]+|host=127[.]0[.]0[.]1;port=[1-9][0-9]{0,4});charset=utf8mb4;dbname=[a-zA-Z0-9_]+\z~D', $dsn) !== 1
    || !is_string($user) || preg_match('/\A[a-zA-Z0-9_-]{1,80}\z/D', $user) !== 1
    || strcasecmp($user,'root') === 0) {
    fwrite(STDERR, "Use a dedicated local read-only database account for restore inspection.\n");
    exit(78);
}
try {
    require_once dirname(__DIR__) . '/src/Services/RawSiteRestoreReview.php';
    require_once dirname(__DIR__) . '/src/Services/RawRestoreCurrentIntent.php';
    $pdo = new PDO($dsn,$user,is_string($password) ? $password : '',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    $pdo->exec('SET SESSION TRANSACTION READ ONLY');
    $intent = (new RawRestoreCurrentIntent($pdo))->read($job,$attempt);
    // Report readiness of this observation only, not any effect authorization.
    echo json_encode([
        'mode'=>'observation_only',
        'restore_request_id'=>$intent['restore_request_id'],
        'job_id'=>$intent['job_id'],
        'attempt_id'=>$intent['attempt_id'],
        'restore_authorized'=>false,
    ],JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable) {
    fwrite(STDERR, "The current raw restore intent could not be confirmed. No restore was attempted.\n");
    exit(65);
}
