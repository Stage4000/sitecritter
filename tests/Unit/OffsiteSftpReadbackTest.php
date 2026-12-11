<?php

declare(strict_types=1);

use App\Services\OffsiteSftpReadback;

return [
    'Remote read-back matches only the saved encrypted receipt in the configured storage root' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY, service_id INTEGER);
            CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY, service_id INTEGER, backup_id INTEGER,
                provider TEXT, status TEXT, encrypted INTEGER, destination_path TEXT, size_bytes INTEGER, checksum_sha256 TEXT);
            INSERT INTO backups VALUES(5,1),(6,2)");
        $bytes = 'synthetic encrypted bytes';
        $checksum = hash('sha256',$bytes);
        $insert = $pdo->prepare("INSERT INTO backup_offsite_replications VALUES(?,?,?,?,?,?,?,?,?)");
        $path = '/unit/backups/service-1/2026/12/08/backup-5-replication-8.enc.json';
        $insert->execute([8,1,5,'sftp','completed',1,$path,strlen($bytes),$checksum]);
        $insert->execute([9,2,6,'sftp','completed',1,'/unit/backups/service-2/2026/12/08/backup-6-replication-9.enc.json',strlen($bytes),$checksum]);
        $insert->execute([10,1,5,'sftp','needs_review',1,'/unit/backups/service-1/2026/02/30/backup-5-replication-10.enc.json',strlen($bytes),$checksum]);
        $insert->execute([11,1,5,'sftp','running',1,'/unit/backups/service-1/2026/12/08/backup-5-replication-11.enc.json',strlen($bytes),$checksum]);
        $insert->execute([12,1,5,'sftp','completed',1,'/unit/backups/../backups/service-1/2026/12/08/backup-5-replication-12.enc.json',strlen($bytes),$checksum]);
        $insert->execute([13,1,5,'sftp','completed',1,'/unit/other/service-1/2026/12/08/backup-5-replication-13.enc.json',strlen($bytes),$checksum]);
        $insert->execute([14,1,5,'sftp','completed',0,'/unit/backups/service-1/2026/12/08/backup-5-replication-14.enc.json',strlen($bytes),$checksum]);
        $insert->execute([15,1,5,'sftp','needs_review',1,'/unit/backups/service-1/2026/12/08/backup-5-replication-15.enc.json',strlen($bytes),$checksum]);
        $before = $pdo->query('SELECT * FROM backup_offsite_replications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA query_only=ON');

        $count = 0;
        $known = static function (string $seen, callable $consume) use ($path,$bytes,&$count): bool {
            $count++;
            test_assert_same($path,$seen);
            test_assert_same(5,$consume(substr($bytes,0,5)));
            test_assert_same(strlen($bytes)-5,$consume(substr($bytes,5)));
            return true;
        };
        test_assert_same('verified',OffsiteSftpReadback::verify($pdo,1,5,8,'/unit/backups/',$known));
        foreach ([[1,5,9],[1,6,8],[2,5,8],[1,5,10],[1,5,11],[1,5,12],[1,5,13],[1,5,14],[1,5,99]] as [$service,$backup,$replication]) {
            test_assert_same('receipt_unavailable',OffsiteSftpReadback::verify($pdo,$service,$backup,$replication,'/unit/backups',$known));
        }
        foreach (['/unit','/unit/backups2','/unit/../unit/backups','/','/unit\\backups'] as $root) {
            test_assert_same('receipt_unavailable',OffsiteSftpReadback::verify($pdo,1,5,8,$root,$known));
        }
        test_assert_same(1,$count);

        $verify = static fn (callable $fetch): string => OffsiteSftpReadback::verify($pdo,1,5,8,'/unit/backups',$fetch);
        test_assert_same('checksum_mismatch',$verify(static function (string $path, callable $consume) use ($bytes): bool {
            return $consume(str_repeat('x',strlen($bytes))) > 0;
        }));
        test_assert_same('size_mismatch',$verify(static function (string $path, callable $consume): bool {
            $consume('short');
            return true;
        }));
        test_assert_same('size_mismatch',$verify(static function (string $path, callable $consume) use ($bytes): bool {
            $consume($bytes);
            test_assert_same(0,$consume('one byte too many'));
            test_assert_same(0,$consume('do not restart the stream'));
            return false;
        }));
        test_assert_same('transfer_unverified',$verify(static fn (): bool => throw new RuntimeException('PRIVATE TRANSPORT DIAGNOSTIC')));
        test_assert_same('verified',OffsiteSftpReadback::verify($pdo,1,5,15,'/unit/backups',static function (string $path, callable $consume) use ($bytes): bool {
            test_assert_true(str_ends_with($path,'backup-5-replication-15.enc.json'));
            return $consume($bytes) === strlen($bytes);
        }));
        test_assert_same($before, $pdo->query('SELECT * FROM backup_offsite_replications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
    },
    'Remote matching bytes do not verify a receipt replaced or withdrawn during read-back' => static function (): void {
        $scratch = tempnam(sys_get_temp_dir(), 'sc-offsite-readback-race-');
        if (!is_string($scratch)) { throw new RuntimeException('SQLite fixture unavailable.'); }
        try {
            $writer = new PDO('sqlite:' . $scratch, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $reader = new PDO('sqlite:' . $scratch, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $writer->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY, service_id INTEGER);
                CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY, service_id INTEGER, backup_id INTEGER,
                    provider TEXT, status TEXT, encrypted INTEGER, destination_path TEXT, size_bytes INTEGER, checksum_sha256 TEXT);
                INSERT INTO backups VALUES(5,1)");
            $reader->exec('PRAGMA query_only=ON');
            $bytes = 'synthetic read-back bytes';
            $path = '/unit/backups/service-1/2026/12/08/backup-5-replication-8.enc.json';
            $insert = $writer->prepare('INSERT INTO backup_offsite_replications VALUES(?,?,?,?,?,?,?,?,?)');
            foreach ([
                ['UPDATE backup_offsite_replications SET destination_path = :next WHERE id=8', ['/unit/backups/service-1/2026/12/09/backup-5-replication-8.enc.json'], 'receipt_changed'],
                ['UPDATE backup_offsite_replications SET checksum_sha256 = :next WHERE id=8', [str_repeat('f',64)], 'receipt_changed'],
                ['UPDATE backup_offsite_replications SET size_bytes = :next WHERE id=8', [strlen($bytes)+1], 'receipt_changed'],
                ['UPDATE backup_offsite_replications SET status = :next WHERE id=8', ['failed'], 'receipt_changed'],
                ['UPDATE backups SET service_id = :next WHERE id=5', [2], 'receipt_changed'],
                ['DELETE FROM backup_offsite_replications WHERE id=8', [], 'receipt_changed'],
                ['UPDATE backup_offsite_replications SET status = :next WHERE id=8', ['completed'], 'verified'],
            ] as [$sql, $values, $expected]) {
                $writer->exec('DELETE FROM backup_offsite_replications; UPDATE backups SET service_id=1 WHERE id=5');
                $insert->execute([8,1,5,'sftp','needs_review',1,$path,strlen($bytes),hash('sha256',$bytes)]);
                $calls = 0;
                $result = OffsiteSftpReadback::verify($reader,1,5,8,'/unit/backups',
                    static function (string $seen, callable $consume) use ($path,$bytes,$writer,$sql,$values,&$calls): bool {
                        $calls++;
                        test_assert_same($path, $seen);
                        $winner = $writer->prepare($sql);
                        $winner->execute($values);
                        return $consume($bytes) === strlen($bytes);
                    });
                test_assert_same($expected, $result);
                test_assert_same(1, $calls);
            }
        } finally {
            unset($insert, $reader, $writer);
            unlink($scratch);
        }
    },
];
