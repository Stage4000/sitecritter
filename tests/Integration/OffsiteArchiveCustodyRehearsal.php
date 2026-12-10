<?php

declare(strict_types=1);

use App\Services\BackupEncryptionService;
use App\Services\BackupSnapshotIntegrity;
use App\Services\OffsiteBackupCopyProof;

if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    exit(64);
}
require dirname(__DIR__) . '/bootstrap.php';

$root = sys_get_temp_dir() . '/sc-custody-' . bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot make private synthetic workspace.');
}
$make = static function (string $dir): void {
    if (!mkdir($dir, 0700)) {
        throw new RuntimeException('Cannot prepare synthetic workspace.');
    }
};
$store = static function (string $path, string $data): void {
    test_assert_same(strlen($data), file_put_contents($path, $data));
    test_assert_true(chmod($path, 0600));
};
$read = static function (string $path): string {
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Synthetic evidence is missing.');
    }
    return $contents;
};
$catalog = static function (string $path): PDO {
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER);
        CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,
            provider TEXT,status TEXT,encrypted INTEGER,destination_path TEXT,size_bytes INTEGER,checksum_sha256 TEXT);");
    return $pdo;
};
$record = static function (PDO $pdo, array $receipt): void {
    $pdo->prepare('INSERT INTO backups VALUES(?,?)')->execute([$receipt['backup_id'],$receipt['service_id']]);
    $pdo->prepare('INSERT INTO backup_offsite_replications VALUES(?,?,?,?,?,?,?,?,?)')->execute([
        $receipt['copy_id'],$receipt['service_id'],$receipt['backup_id'],'sftp','completed',1,
        $receipt['destination'],$receipt['size'],$receipt['sha256'],
    ]);
};
$source = $root . '/disposable-source';
$target = $root . '/clean-target';
$objects = $root . '/independent-objects';
$receipts = $root . '/independent-receipts';
$keys = $root . '/independent-keys';
$restore = static function (PDO $pdo, int $backup, int $copy, string $objects, string $key): string {
    if (OffsiteBackupCopyProof::inspect($pdo, 10, $backup, $copy, $objects) !== 'verified') {
        throw new RuntimeException('No exact trusted receipt and matching encrypted bytes.');
    }
    if ($key === '') {
        throw new RuntimeException('Authorized synthetic archive key is unavailable.');
    }
    $bound = OffsiteBackupCopyProof::savedReceipt($pdo, 10, $backup, $copy);
    if ($bound === null) {
        throw new RuntimeException('Trusted receipt became unavailable.');
    }
    $raw = BackupSnapshotIntegrity::read($objects . '/' . $bound['name'],
        ['sha256'=>$bound['checksum'],'size_bytes'=>$bound['size']], 64 * 1024 * 1024);
    $envelope = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($envelope)) {
        throw new RuntimeException('Synthetic envelope was invalid.');
    }
    return (new BackupEncryptionService($key))->decrypt($envelope);
};
try {
    foreach ([$source,$objects,$receipts,$keys] as $dir) {
        $make($dir);
    }
    $original = $catalog($source . '/control.sqlite');
    $checkpoints = [
        ['old',5,8,'{"version":1,"synthetic":"prior Builder content","checkpoint":"2026-12-08T13:00:00Z"}'],
        ['current',6,9,'{"version":1,"synthetic":"new Builder content","checkpoint":"2026-12-09T13:00:00Z"}'],
    ];
    foreach ($checkpoints as [$generation,$backup,$copy,$payload]) {
        $key = bin2hex(random_bytes(32));
        $store($source . '/configured.key', $key);
        $encrypted = (new BackupEncryptionService($key))->encrypt($payload);
        test_assert_true(!array_key_exists('key_generation', $encrypted));
        $bytes = json_encode($encrypted, JSON_THROW_ON_ERROR);
        $name = "backup-$backup-replication-$copy.enc.json";
        $store($objects . '/' . $name, $bytes);
        $receipt = ['service_id'=>10,'backup_id'=>$backup,'copy_id'=>$copy,'destination'=>'/offsite/service-10/2026/12/09/'.$name,
            'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'key_generation'=>$generation];
        $record($original, $receipt);
        $store($receipts . "/$copy.json", json_encode($receipt, JSON_THROW_ON_ERROR));
        $store($keys . "/$generation.key", $key);
        unset($key);
    }

    // Original host database and configured key are no longer available to the target.
    $original = null;
    unlink($source . '/configured.key');
    unlink($source . '/control.sqlite');
    rmdir($source);
    test_assert_true(!file_exists($source));
    $started = hrtime(true);
    $make($target);
    $restored = $catalog($target . '/control.sqlite');
    test_assert_same('receipt_unavailable', OffsiteBackupCopyProof::inspect($restored,10,5,8,$objects));
    test_assert_throws(static fn () => $restore($restored,5,8,$objects,$read($keys.'/old.key')),
        RuntimeException::class,'No exact trusted receipt');
    echo "PASS: preserved ciphertext and correct key do not replace the trusted receipt.\n";

    foreach ($checkpoints as [$generation,$backup,$copy,$payload]) {
        $receipt = json_decode($read($receipts . "/$copy.json"), true, 16, JSON_THROW_ON_ERROR);
        test_assert_true(is_array($receipt));
        test_assert_same($generation,$receipt['key_generation']);
        test_assert_same($backup,$receipt['backup_id']);
        test_assert_same($copy,$receipt['copy_id']);
        $record($restored, $receipt);
        test_assert_same('verified', OffsiteBackupCopyProof::inspect($restored,10,$backup,$copy,$objects));
        test_assert_throws(static fn () => $restore($restored,$backup,$copy,$objects,''), RuntimeException::class,'key is unavailable');
        $wrongGeneration = $generation === 'old' ? 'current' : 'old';
        test_assert_throws(static fn () => $restore($restored,$backup,$copy,$objects,$read($keys."/$wrongGeneration.key")),
            RuntimeException::class,'Failed to decrypt backup payload');
        test_assert_true(!file_exists($target . "/recovered-$copy.json"));

        $clear = $restore($restored,$backup,$copy,$objects,$read($keys."/$generation.key"));
        test_assert_same($payload,$clear);
        $store($target . "/recovered-$copy.json",$clear);
        test_assert_same($payload,$read($target . "/recovered-$copy.json"));
        echo "PASS: $generation generation verifies as ciphertext, refuses a wrong or missing key, and restores exact synthetic bytes.\n";
    }
    test_assert_same('receipt_unavailable', OffsiteBackupCopyProof::inspect($restored,10,5,9,$objects));
    test_assert_throws(static fn () => $restore($restored,5,9,$objects,$read($keys.'/old.key')),
        RuntimeException::class,'No exact trusted receipt');
    echo "PASS: a receipt for another preserved copy cannot authorize this archive.\n";
    printf("Synthetic checkpoint endpoints: 2026-12-08T13:00:00Z and 2026-12-09T13:00:00Z. Isolated fixture elapsed %d ms (not a recovery SLA).\n",
        (int) ((hrtime(true) - $started) / 1000000));
    $restored = null;
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($root);
}
