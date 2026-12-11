<?php

declare(strict_types=1);

use App\Services\NativeMailboxDeliveryLookup;

// Operator-only preview. Never registered in HTTP, Dovecot, Postfix or systemd.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_MAIL_PILOT') !== '1') {
    fwrite(STDERR, "Private mailbox preview is disabled.\n");
    exit(78);
}
$arguments = $argv ?? [];
$generationRequested = count($arguments) === 4 && $arguments[3] === '--session-generation';
$sessionRequested = $generationRequested || (count($arguments) === 4 && $arguments[3] === '--session');
if (count($arguments) !== 3 && !$sessionRequested) {
    fwrite(STDERR, "Pass the expected customer and email service IDs (optional --session or --session-generation); provide a JSON address/password object on stdin.\n");
    exit(64);
}
$customer = filter_var($arguments[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$service = filter_var($arguments[2], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$input = stream_get_contents(STDIN, 32769);
$parts = is_string($input) && strlen($input) <= 32768 ? json_decode($input, true) : null;
if ($customer === false || $service === false || !is_array($parts)
    || !is_string($parts['address'] ?? null) || !is_string($parts['password'] ?? null)
    || strlen($parts['address']) > 254 || $parts['address'] === ''
    || strlen($parts['password']) > 4096 || $parts['password'] === '') {
    fwrite(STDERR, "Invalid mailbox preview input.\n");
    exit(64);
}
if ($generationRequested && filter_var(getenv('MAIL_NATIVE_SESSION_ROTATION_SERVICE_ID'),FILTER_VALIDATE_INT,
    ['options'=>['min_range'=>1]]) !== $service) {
    fwrite(STDERR, "Session generation preview is disabled for this mailbox service.
");
    exit(78);
}
$dsn = getenv('SITECRITTER_PILOT_MAIL_DSN');
$user = getenv('SITECRITTER_PILOT_MAIL_DB_USER');
$secret = getenv('SITECRITTER_PILOT_MAIL_DB_PASSWORD');
if (!is_string($dsn) || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~D', $dsn) !== 1
    || !is_string($user) || $user === '' || strtolower($user) === 'root') {
    fwrite(STDERR, "A dedicated local mail pilot database reader is required.\n");
    exit(78);
}
try {
    require_once dirname(__DIR__) . '/src/Services/NativeMailboxDeliveryLookup.php';
    $pdo = new PDO($dsn, $user, is_string($secret) ? $secret : '', [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    $lookup = new NativeMailboxDeliveryLookup($pdo);
    $session = $lookup->authenticatedSession($parts['address'], $parts['password'], $customer, $service, $generationRequested);
    $result = ['authenticated'=>$session !== null];
    if ($sessionRequested && $session !== null) {
        $result['session'] = $session;
    }
    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable) {
    fwrite(STDERR, "Private mailbox authority is temporarily unavailable.\n");
    exit(75);
}
