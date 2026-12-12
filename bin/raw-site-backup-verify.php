<?php
declare(strict_types=1);

use App\Services\RawSiteBackupStore;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_RAW_BACKUP_VERIFY') !== '1') {
    fwrite(STDERR, "Private raw backup verification is disabled.\n");
    exit(78);
}
$args = $_SERVER['argv'] ?? $argv ?? [];
$fields = ['customer_id','service_id','job_id','attempt_id'];
$binding = [];
foreach ($fields as $index=>$field) {
    $arg = $args[$index + 1] ?? null;
    $id = is_string($arg) && preg_match('/\A[1-9][0-9]*\z/D', $arg) === 1
        ? filter_var($arg, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
    if ($id !== false) { $binding[$field] = $id; }
}
$approved = $args[5] ?? null;
if (count($args) !== 6 || count($binding) !== 4 || !is_string($approved)
    || preg_match('/\A[0-9a-f]{64}\z/D', $approved) !== 1) {
    fwrite(STDERR, "Usage: raw-site-backup-verify.php CUSTOMER_ID SERVICE_ID JOB_ID ATTEMPT_ID LEDGER_RECEIPT_SHA256\n");
    exit(64);
}
$root = getenv('SITECRITTER_RAW_BACKUP_VERIFY_ROOT');
if (!is_string($root) || !str_starts_with($root, '/') || $root === '/') {
    fwrite(STDERR, "Use the configured private raw backup directory.\n");
    exit(78);
}

try {
    require_once dirname(__DIR__) . '/src/Services/RawSiteBackupStore.php';
    $result = (new RawSiteBackupStore($root))->verifyStored($binding, $approved);
    fwrite(STDOUT, json_encode(['mode'=>'stored_ciphertext_only','restore_authorized'=>false] + $result, JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable) {
    fwrite(STDERR, "The recorded raw backup bytes could not be verified. Nothing was restored.\n");
    exit(65);
}
