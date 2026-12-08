<?php
declare(strict_types=1);

use App\Services\OffsiteBackupCopyProof;

return [
    'Detached offsite verification binds exact receipt and compares size and hash without writes' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER);
            CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,
                provider TEXT,status TEXT,encrypted INTEGER,destination_path TEXT,size_bytes INTEGER,checksum_sha256 TEXT);
            INSERT INTO backups VALUES(5,1),(6,2)");
        $root = sys_get_temp_dir() . '/sc-detached-offsite-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $name = '/backup-5-replication-8.enc.json';
        $path = $root . $name;
        $bytes = 'synthetic ciphertext only';
        $row = $pdo->prepare('INSERT INTO backup_offsite_replications VALUES(?,?,?,?,?,?,?,?,?)');
        $row->execute([8,1,5,'sftp','needs_review',1,'/offsite/service-1/2026/12/08'.$name,strlen($bytes),hash('sha256',$bytes)]);
        $row->execute([9,2,6,'sftp','completed',1,'/offsite/service-2/2026/12/08/backup-6-replication-9.enc.json',strlen($bytes),hash('sha256',$bytes)]);
        $row->execute([10,1,5,'sftp','completed',1,'/wrong/service-1/2026/12/08/backup-5-replication-10.enc.json',67108865,hash('sha256',$bytes)]);
        $row->execute([11,1,5,'sftp','running',1,'/offsite/service-1/2026/12/08/backup-5-replication-11.enc.json',strlen($bytes),hash('sha256',$bytes)]);
        $row->execute([12,1,5,'sftp','completed',1,'/offsite/service-2/2026/12/08/backup-5-replication-12.enc.json',strlen($bytes),hash('sha256',$bytes)]);
        $before = $pdo->query('SELECT * FROM backup_offsite_replications')->fetchAll(PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA query_only=ON');
        try {
            test_assert_same('missing_local_copy', OffsiteBackupCopyProof::inspect($pdo,1,5,8,$root));
            file_put_contents($root.'/other', $bytes);
            symlink($root.'/other', $path);
            test_assert_same('unreadable_copy', OffsiteBackupCopyProof::inspect($pdo,1,5,8,$root));
            unlink($path);
            file_put_contents($path, $bytes.'x');
            test_assert_same('size_mismatch', OffsiteBackupCopyProof::inspect($pdo,1,5,8,$root));
            file_put_contents($path, str_repeat('x',strlen($bytes)));
            test_assert_same('checksum_mismatch', OffsiteBackupCopyProof::inspect($pdo,1,5,8,$root));
            file_put_contents($path, $bytes);
            test_assert_same('verified', OffsiteBackupCopyProof::inspect($pdo,1,5,8,$root));
            test_assert_same($bytes, file_get_contents($path));
            foreach ([[1,5,9],[2,5,8],[1,6,8],[1,5,10],[1,5,11],[1,5,12]] as [$service,$backup,$replication]) {
                test_assert_same('receipt_unavailable', OffsiteBackupCopyProof::inspect($pdo,$service,$backup,$replication,$root));
            }
            test_assert_same($before, $pdo->query('SELECT * FROM backup_offsite_replications')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_throws(static fn()=>OffsiteBackupCopyProof::inspect($pdo,1,5,8,'relative'), DomainException::class);
        } finally {
            foreach ([$path, $root.'/other'] as $file) {
                if (is_file($file) || is_link($file)) unlink($file);
            }
            rmdir($root);
        }
    },
];
