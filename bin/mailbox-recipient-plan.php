<?php

declare(strict_types=1);

use App\Services\NativeMailboxAliasLookup;
use App\Services\NativeMailboxDeliveryLookup;

// Operator-only preview. Not registered in HTTP, Postfix, Dovecot or systemd.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_MAIL_PILOT') !== '1') {
    fwrite(STDERR, "Private mailbox preview is disabled.\n");
    exit(78);
}
$arguments = $argv ?? [];
$aliasPreview = count($arguments) === 4 && $arguments[3] === '--local-alias';
if (count($arguments) !== 3 && !$aliasPreview) {
    fwrite(STDERR, "Pass customer and email service IDs and optionally --local-alias; provide one recipient on stdin.\n");
    exit(64);
}
$customer = filter_var($arguments[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$service = filter_var($arguments[2], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$input = stream_get_contents(STDIN, 257);
if ($customer === false || $service === false || !is_string($input) || strlen($input) === 257
    || preg_match('/\A([^\r\n]+)\r?\n?\z/D', $input, $recipient) !== 1) {
    fwrite(STDERR, "Invalid mailbox preview input.\n");
    exit(64);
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
    $plan = ['eligible' => false];
    if ($aliasPreview) {
        require_once dirname(__DIR__) . '/src/Services/NativeMailboxAliasLookup.php';
        $alias = (new NativeMailboxAliasLookup($pdo))->plan($recipient[1], $customer, $service);
        if ($alias !== null) {
            $plan = ['eligible' => true] + $alias;
        }
    } else {
        $row = (new NativeMailboxDeliveryLookup($pdo))->recipient($recipient[1]);
        if ($row !== null && $row['customerId'] === $customer && $row['serviceId'] === $service) {
            $plan = ['eligible'=>true, 'relativeMaildir'=>$row['relativeMaildir'], 'quotaMb'=>$row['quotaMb']];
        }
    }
    fwrite(STDOUT, json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n");
} catch (Throwable) {
    fwrite(STDERR, "Private mailbox authority is temporarily unavailable.\n");
    exit(75);
}
