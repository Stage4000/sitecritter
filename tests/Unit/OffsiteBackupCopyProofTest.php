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
    'Detached verification does not confirm a copy replaced during receipt refresh' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER);
            INSERT INTO backups VALUES(5,1);
            CREATE TABLE replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,
                provider TEXT,status TEXT,encrypted INTEGER,destination_path TEXT,size_bytes INTEGER,checksum_sha256 TEXT);
            CREATE VIEW backup_offsite_replications AS SELECT id,service_id,backup_id,provider,status,encrypted,
                observe_destination(destination_path) AS destination_path,size_bytes,checksum_sha256 FROM replications");
        $filename = 'backup-5-replication-8.enc.json';
        $root = sys_get_temp_dir() . '/sc-detached-refresh-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $path = $root . '/' . $filename;
        $replacement = $root . '/replacement';
        $bytes = 'known synthetic ciphertext';
        $row = $pdo->prepare("INSERT INTO replications VALUES(8,1,5,'sftp','completed',1,?,?,?)");
        $destination = '/store/service-1/2026/12/11/' . $filename;
        $row->execute([$destination,strlen($bytes),hash('sha256',$bytes)]);
        $pdo->exec('PRAGMA query_only=ON');
        try {
            foreach (['unchanged'=>'verified', 'rotate'=>'unreadable_copy', 'receipt'=>'receipt_changed'] as $case => $expected) {
                file_put_contents($path, $bytes);
                file_put_contents($replacement, str_repeat('x', strlen($bytes)));
                $observations = 0;
                $pdo->sqliteCreateFunction('observe_destination',
                    static function (string $saved) use (&$observations, $case, $path, $replacement): string {
                        if (++$observations !== 2) {
                            return $saved;
                        }
                        if ($case === 'rotate') {
                            test_assert_true(rename($replacement, $path));
                        }
                        return $case === 'receipt' ? '/updated' . $saved : $saved;
                    }, 1);
                test_assert_same($expected, OffsiteBackupCopyProof::inspect($pdo,1,5,8,$root));
                test_assert_same(2, $observations);
            }
        } finally {
            foreach ([$path,$replacement] as $file) {
                if (is_file($file)) { unlink($file); }
            }
            rmdir($root);
        }
    },
    'Detached and remote verification require a real receipt date' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER);
            CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,
                provider TEXT,status TEXT,encrypted INTEGER,destination_path TEXT,size_bytes INTEGER,checksum_sha256 TEXT);
            INSERT INTO backups VALUES(5,1)");
        $row = $pdo->prepare('INSERT INTO backup_offsite_replications VALUES(8,1,5,?,?,?,?,?,?)');
        $update = $pdo->prepare('UPDATE backup_offsite_replications SET destination_path = ? WHERE id = 8');
        $bytes = 'exact encrypted fixture';
        $name = 'backup-5-replication-8.enc.json';
        $root = sys_get_temp_dir() . '/sc-offsite-receipt-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        file_put_contents($root . '/' . $name, $bytes);
        $row->execute(['sftp', 'completed', 1, '/store/service-1/2028/02/29/' . $name, strlen($bytes), hash('sha256', $bytes)]);
        $calls = 0;
        $fetch = static function (string $path, callable $consume) use (&$calls, $name, $bytes): bool {
            ++$calls;
            test_assert_same('/store/service-1/2028/02/29/' . $name, $path);
            return $consume($bytes) === strlen($bytes);
        };
        try {
            test_assert_same('verified', OffsiteBackupCopyProof::inspect($pdo, 1, 5, 8, $root));
            test_assert_same('verified', App\Services\OffsiteSftpReadback::verify($pdo, 1, 5, 8, '/store', $fetch));
            foreach ([
                '/store/service-1/2027/02/29/',
                '/store/service-1/2028/04/31/',
                '/store/service-1/0000/01/01/',
            ] as $prefix) {
                $update->execute([$prefix . $name]);
                test_assert_same('receipt_unavailable', OffsiteBackupCopyProof::inspect($pdo, 1, 5, 8, $root));
                test_assert_same('receipt_unavailable', App\Services\OffsiteSftpReadback::verify($pdo, 1, 5, 8, '/store', $fetch));
            }
            test_assert_same(1, $calls);
            test_assert_same($bytes, file_get_contents($root . '/' . $name));
        } finally {
            unlink($root . '/' . $name);
            rmdir($root);
        }
    },
];
