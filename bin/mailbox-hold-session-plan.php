<?php

declare(strict_types=1);

use App\Services\NativeMailboxHeldSessionLookup;

// Local preview only. This command cannot open an anvil socket or disconnect a session.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(64); }
if (getenv('SITECRITTER_PRIVATE_MAIL_HOLD_PREVIEW') !== '1') {
    fwrite(STDERR,"Private mailbox hold preview is disabled.\n");
    exit(78);
}
if (count($argv ?? []) !== 4) {
    fwrite(STDERR,"Pass customer, email service, and mailbox IDs; provide the exact recipient on stdin.\n");
    exit(64);
}
$ids = static fn(mixed $input): int|false => filter_var($input,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$customer = $ids($argv[1]);
$service = $ids($argv[2]);
$mailbox = $ids($argv[3]);
$approved = $ids(getenv('SITECRITTER_PRIVATE_MAIL_HOLD_SERVICE'));
$input = stream_get_contents(STDIN,257);
if ($customer === false || $service === false || $mailbox === false || !is_string($input)
    || strlen($input) === 257 || preg_match('/\A([^\r\n]+)\r?\n?\z/D',$input,$recipient) !== 1) {
    fwrite(STDERR,"Invalid mailbox review identity.\n");
    exit(64);
}
$dsn = getenv('SITECRITTER_PILOT_MAIL_DSN');
$user = getenv('SITECRITTER_PILOT_MAIL_DB_USER');
$password = getenv('SITECRITTER_PILOT_MAIL_DB_PASSWORD');
if ($approved !== $service || !is_string($dsn)
    || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~D',$dsn) !== 1
    || !is_string($user) || $user === '' || strtolower($user) === 'root') {
    fwrite(STDERR,"Use a dedicated local mail reader and the exact configured pilot service.\n");
    exit(78);
}

try {
    require_once dirname(__DIR__) . '/src/Services/BusinessEmailAddress.php';
    require_once dirname(__DIR__) . '/src/Services/NativeMailboxHeldSessionLookup.php';
    $pdo = new PDO($dsn,$user,is_string($password) ? $password : '',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    $identity = (new NativeMailboxHeldSessionLookup($pdo))->plan($customer,$service,$mailbox,$recipient[1]);
    fwrite(STDOUT,json_encode(['previewOnly'=>true,'currentHeldIdentity'=>$identity],JSON_THROW_ON_ERROR) . "\n");
} catch (Throwable) {
    fwrite(STDERR,"Current mailbox hold could not be reviewed.\n");
    exit(75);
}
