<?php

declare(strict_types=1);

use App\Services\RawSiteBackupEnvelope;
use App\Services\RawSiteBackupStore;

require dirname(__DIR__) . '/bootstrap.php';

if (PHP_SAPI !== 'cli' || !preg_match('~^/tmp/sc-db-[a-z0-9_]+$~D', (string) getcwd())) {
    exit(2);
}
$binding = ['service_id'=>311,'customer_id'=>71,'job_id'=>9,'attempt_id'=>12];
$envelope = new RawSiteBackupEnvelope(random_bytes(32));
$files = file_get_contents('files.json');
$dump = file_get_contents('tables.sql');
$receipt = static fn(string $sql): array => [
    'scope'=>'raw_site_mariadb_base_tables','service_id'=>311,'customer_id'=>71,'tables'=>128,
    'bytes'=>strlen($sql),'sha256'=>hash('sha256',$sql),
];
$store = new RawSiteBackupStore(getcwd() . '/store');
$sha = hash('sha256', $files);
$sealed = $envelope->seal($binding, $files, $sha, $dump, $receipt($dump));
$saved = $store->commit($binding, $sealed['bytes'], $sealed['sha256']);
unset($sealed);
$larger = $dump . 'x';
test_assert_throws(static fn() => $envelope->seal($binding, $files, $sha, $larger, $receipt($larger)), RuntimeException::class);
$unsupported = $receipt($dump);
$unsupported['tables']++;
test_assert_throws(static fn() => $envelope->seal($binding, $files, $sha, $dump, $unsupported), RuntimeException::class);
$original = $store->read($binding, $saved['receipt_sha256']);
$opened = $envelope->inspect($binding, $original, $saved['payload_sha256']);
test_assert_true($opened['files'] === $files && $opened['database'] === $dump);
file_put_contents('recovered.json', $opened['files']);
file_put_contents('recovered.sql', $opened['database']);
echo json_encode(['entries'=>count(json_decode($files, true, 512, JSON_THROW_ON_ERROR)['entries']),
    'archive_bytes'=>strlen($files), 'sql_bytes'=>strlen($dump), 'stored_bytes'=>strlen($original)], JSON_THROW_ON_ERROR);
