<?php

declare(strict_types=1);

use App\Services\LocalBackupProof;

return [
    'Local backup CLI is disabled by default and rejects invalid arguments before database configuration' => static function (): void {
        $entry = dirname(__DIR__, 2) . '/bin/local-backup-verify.php';
        foreach ([
            [['4','6'], [], 78, 'disabled'],
            [['4'], ['SITECRITTER_PRIVATE_LOCAL_BACKUP_VERIFY'=>'1'], 64, 'Usage:'],
            [['4','6e0'], ['SITECRITTER_PRIVATE_LOCAL_BACKUP_VERIFY'=>'1'], 64, 'exact positive'],
            [['4','6'], ['SITECRITTER_PRIVATE_LOCAL_BACKUP_VERIFY'=>'1'], 78, 'dedicated read-only'],
            [['4','6'], ['SITECRITTER_PRIVATE_LOCAL_BACKUP_VERIFY'=>'1',
                'SITECRITTER_LOCAL_BACKUP_VERIFY_DSN'=>'mysql:host=localhost;dbname=unreachable;charset=utf8mb4',
                'SITECRITTER_LOCAL_BACKUP_VERIFY_DB_USER'=>'fixture', 'SITECRITTER_LOCAL_BACKUP_VERIFY_ROOT'=>'/unused'], 78, 'dedicated read-only'],
        ] as [$arguments,$env,$exit,$message]) {
            $process = proc_open([PHP_BINARY,$entry,...$arguments], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes, null, $env);
            test_assert_true(is_resource($process));
            fclose($pipes[0]);
            $out = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            test_assert_same($exit, proc_close($process));
            test_assert_same('', $out);
            test_assert_true(is_string($error) && str_contains($error, $message));
        }
    },
    'Local verification checks only the exact completed receipt and current file without writes' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER,status TEXT,
            storage_path TEXT,size_bytes INTEGER,content_summary_json TEXT)');
        $root = sys_get_temp_dir() . '/sc-local-proof-' . bin2hex(random_bytes(8));
        $dir = $root . '/service-4';
        mkdir($dir, 0700, true);
        $path = $dir . '/backup-6.json';
        $other = $root . '/not-a-backup';
        $bytes = '{"synthetic":"private backup data"}';
        $size = strlen($bytes);
        $integrity = ['size_bytes'=>$size,'sha256'=>hash('sha256', $bytes)];
        $summary = json_encode(['integrity'=>$integrity], JSON_THROW_ON_ERROR);
        $create = $pdo->prepare('INSERT INTO backups VALUES(?,?,?,?,?,?)');
        $create->execute([6,4,'completed',$path,$size,$summary]);
        $create->execute([7,4,'queued',$path,$size,$summary]);
        $create->execute([8,9,'completed',$path,$size,$summary]);
        $create->execute([9,4,'completed',$other,$size,$summary]);
        $create->execute([10,4,'completed',$path,$size+1,$summary]);
        $create->execute([11,4,'completed',$path,33554433,$summary]);
        $create->execute([12,4,'completed',$path,$size,str_repeat('x',65537)]);
        $before = $pdo->query('SELECT * FROM backups')->fetchAll(PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA query_only=ON');
        try {
            $read = static fn (int $site, int $backup): string => LocalBackupProof::inspect($pdo,$site,$backup,$root);
            test_assert_same('file_unavailable', $read(4,6));
            foreach ([[4,7],[4,8],[9,6]] as [$service,$backup]) {
                test_assert_same('receipt_unavailable', $read($service,$backup));
            }
            foreach ([10,11,12] as $backup) {
                test_assert_same('invalid_receipt', $read(4,$backup));
            }
            file_put_contents($other, $bytes);
            test_assert_same('file_unavailable', $read(4,9));
            if (PHP_OS_FAMILY !== 'Windows') {
                symlink($other, $path);
                test_assert_same('file_unavailable', $read(4,6));
                unlink($path);
            }
            file_put_contents($path, $bytes.'x');
            test_assert_same('integrity_unconfirmed', $read(4,6));
            file_put_contents($path, str_repeat('x',$size));
            test_assert_same('integrity_unconfirmed', $read(4,6));
            file_put_contents($path, $bytes);
            test_assert_same('verified', $read(4,6));
            test_assert_same($bytes, file_get_contents($path));
            test_assert_same($before, $pdo->query('SELECT * FROM backups')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_throws(static fn () => LocalBackupProof::inspect($pdo,4,6,'relative'), DomainException::class);
            test_assert_throws(static fn () => LocalBackupProof::inspect($pdo,4,6,'/'), DomainException::class);
        } finally {
            foreach ([$path,$other] as $file) {
                if (is_file($file) || is_link($file)) {
                    unlink($file);
                }
            }
            rmdir($dir);
            rmdir($root);
        }
    },
    'Local verification does not confirm a file rotated during the final receipt read' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $root = sys_get_temp_dir() . '/sc-local-proof-rotation-' . bin2hex(random_bytes(8));
        $dir = $root . '/service-4';
        mkdir($dir, 0700, true);
        $path = $dir . '/backup-6.json';
        $next = $dir . '/replacement';
        $bytes = '{"snapshot":"old"}';
        $replacement = '{"snapshot":"new"}';
        try {
            file_put_contents($path, $bytes);
            file_put_contents($next, $replacement);
            $calls = 0;
            $pdo->sqliteCreateFunction('observe_path', static function (string $saved) use (&$calls, $next, $path): string {
                if (++$calls === 2) { test_assert_true(rename($next, $path)); }
                return $saved;
            }, 1);
            $pdo->exec("CREATE TABLE receipts(id INTEGER PRIMARY KEY, service_id INTEGER, status TEXT,
                storage_path TEXT, size_bytes INTEGER, content_summary_json TEXT);
                CREATE VIEW backups AS SELECT id, service_id, status,
                observe_path(storage_path) AS storage_path, size_bytes, content_summary_json FROM receipts;");
            $receipt = $pdo->prepare('INSERT INTO receipts VALUES(6,4,?,?,?,?)');
            $receipt->execute(['completed', $path, strlen($bytes), json_encode(
                ['integrity'=>['size_bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)]], JSON_THROW_ON_ERROR)]);
            $pdo->exec('PRAGMA query_only=ON');
            $result = LocalBackupProof::inspect($pdo,4,6,$root);
            test_assert_same(2, $calls);
            test_assert_same($replacement, file_get_contents($path));
            test_assert_same('integrity_unconfirmed', $result);
        } finally {
            foreach ([$next,$path] as $file) {
                if (is_file($file)) { unlink($file); }
            }
            rmdir($dir);
            rmdir($root);
        }
    },
];
