<?php
declare(strict_types=1);

use App\Services\SavedMailboxStorage;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(64); }
if (getenv('SITECRITTER_PRIVATE_MAIL_STORAGE_IMPORT') !== '1') {
    fwrite(STDERR,"The private mailbox storage importer is disabled.\n"); exit(78);
}

$arguments = $argv ?? [];
$mode = $arguments[1] ?? '';
$mailbox = filter_var($arguments[2] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (($mode !== '--binding' || count($arguments)!==3 || $mailbox===false)
    && ($mode !== '--record' || count($arguments)!==2)) {
    fwrite(STDERR,"Use --binding MAILBOX_ID or --record with one measurement on stdin.\n"); exit(64);
}
$dsn = getenv('SITECRITTER_PILOT_MAIL_STORAGE_DSN');
$user = getenv('SITECRITTER_PILOT_MAIL_STORAGE_DB_USER');
$password = getenv('SITECRITTER_PILOT_MAIL_STORAGE_DB_PASSWORD');
$customer = filter_var(getenv('MAIL_STORAGE_PILOT_CUSTOMER'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$service = filter_var(getenv('MAIL_STORAGE_PILOT_SERVICE'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!is_string($dsn) || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~D',$dsn)!==1
    || !is_string($user) || trim($user)==='' || strtolower(trim($user))==='root' || $customer===false || $service===false) {
    fwrite(STDERR,"Use a dedicated socket-only database account and an exact pinned customer and service.\n"); exit(78);
}

try {
    foreach (['Support/SavedTimestamp','Services/MailboxStorageObservation','Services/SavedMailboxStorage'] as $file) {
        require_once dirname(__DIR__) . '/src/' . $file . '.php';
    }
    $db = new PDO($dsn,$user,is_string($password)?$password:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $samples = new SavedMailboxStorage($db);
    if ($mode==='--binding' && $mailbox!==false) {
        $value = $samples->binding($customer,$service,$mailbox);
        if ($value===null) { throw new RuntimeException(); }
        fwrite(STDOUT,json_encode($value,JSON_THROW_ON_ERROR)."\n");
    } else {
        $json = stream_get_contents(STDIN,4097);
        if (!is_string($json) || strlen($json)>4096) { throw new RuntimeException(); }
        $value = json_decode($json,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($value)) { throw new RuntimeException(); }
        $result = $samples->record($customer,$service,$value,new DateTimeImmutable('now'));
        fwrite(STDOUT,json_encode(['result'=>$result],JSON_THROW_ON_ERROR)."\n");
    }
} catch (Throwable) {
    fwrite(STDERR,"The measurement could not be read or saved. Verify the pinned scope and input before retrying.\n");
    exit(65);
}
