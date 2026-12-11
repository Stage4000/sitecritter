<?php
declare(strict_types=1);
use App\Services\BackupSnapshotIntegrity;

function snapshot_integrity_fixture(callable $test): void
{
    $root=sys_get_temp_dir().'/sitecritter-integrity-'.bin2hex(random_bytes(8));
    mkdir($root,0700);
    try { $test($root); }
    finally {
        foreach(scandir($root) as $name) {
            if($name==='.' || $name==='..') { continue; }
            $path=$root.'/'.$name;
            if(is_dir($path)) { rmdir($path); } else { unlink($path); }
        }
        rmdir($root);
    }
}
$tests = [
    'Streaming local proof keeps size and exact digest checks without returning bytes' => static function (): void {
        snapshot_integrity_fixture(static function (string $root): void {
            $path = $root . '/backup.json';
            $payload = str_repeat('a', 65536) . "b\0c";
            $metadata = BackupSnapshotIntegrity::write($path, $payload);
            BackupSnapshotIntegrity::verify($path, $metadata, strlen($payload));
            test_assert_throws(static fn () => BackupSnapshotIntegrity::verify($path, $metadata, 1),
                RuntimeException::class, 'exceeds the supported size');
            foreach ([$payload . 'x', substr($payload, 0, -1), substr($payload, 0, -1) . 'd'] as $bad) {
                file_put_contents($path, $bad);
                test_assert_throws(static fn () => BackupSnapshotIntegrity::verify($path, $metadata, strlen($payload)),
                    RuntimeException::class, 'integrity check failed');
            }
            unlink($path);
            test_assert_throws(static fn () => BackupSnapshotIntegrity::verify($path, $metadata, strlen($payload)),
                RuntimeException::class, 'read backup snapshot');
        });
    },
    'Snapshot publication records a verifiable digest of complete UTF-8 bytes' => static function():void {
        snapshot_integrity_fixture(static function($root):void {
            $payload=json_encode(['website'=>['name'=>'Café']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $metadata=BackupSnapshotIntegrity::write($root.'/backup.json',$payload);
            test_assert_same(strlen($payload),$metadata['size_bytes']);
            test_assert_same(hash('sha256',$payload),$metadata['sha256']);
            test_assert_same($payload,BackupSnapshotIntegrity::read($root.'/backup.json',$metadata));
            test_assert_same(['.','..','backup.json'],scandir($root));
        });
    },
    'Snapshot verification rejects same-length valid JSON corruption' => static function():void {
        snapshot_integrity_fixture(static function($root):void {
            $metadata=BackupSnapshotIntegrity::write($root.'/backup.json','{"name":"original"}');
            file_put_contents($root.'/backup.json','{"name":"tampered"}');
            test_assert_throws(static fn()=>BackupSnapshotIntegrity::read($root.'/backup.json',$metadata),RuntimeException::class,'integrity check failed');
        });
    },
    'Snapshot verification rejects truncation' => static function():void {
        snapshot_integrity_fixture(static function($root):void {
            $metadata=BackupSnapshotIntegrity::write($root.'/backup.json','{"website":[]}');
            file_put_contents($root.'/backup.json','{}');
            test_assert_throws(static fn()=>BackupSnapshotIntegrity::read($root.'/backup.json',$metadata),RuntimeException::class,'integrity check failed');
        });
    },
    'Bounded snapshot verification accepts exact bytes and rejects a matching prefix with extra data' => static function (): void {
        snapshot_integrity_fixture(static function (string $root): void {
            $path = $root . '/backup.json';
            $metadata = BackupSnapshotIntegrity::write($path, '{}');
            test_assert_same('{}', BackupSnapshotIntegrity::read($path, $metadata, 2));
            test_assert_throws(static fn () => BackupSnapshotIntegrity::read($path, $metadata, 1), RuntimeException::class, 'exceeds the supported size');
            file_put_contents($path, '{} ');
            test_assert_throws(static fn () => BackupSnapshotIntegrity::read($path, $metadata, 2), RuntimeException::class, 'integrity check failed');
        });
    },
    'Uncapped formats honor the exact saved size without changing valid historical receipts' => static function (): void {
        snapshot_integrity_fixture(static function (string $root): void {
            $path = $root . '/backup.json';
            $metadata = BackupSnapshotIntegrity::write($path, '');
            test_assert_same('', BackupSnapshotIntegrity::read($path, $metadata));
            file_put_contents($path, ' ');
            test_assert_throws(static fn () => BackupSnapshotIntegrity::read($path, $metadata),
                RuntimeException::class, 'integrity check failed');

            $metadata = BackupSnapshotIntegrity::write($path, '{}');
            file_put_contents($path, '{} ');
            test_assert_throws(static fn () => BackupSnapshotIntegrity::read($path, $metadata),
                RuntimeException::class, 'integrity check failed');
            test_assert_throws(static fn () => BackupSnapshotIntegrity::read($path, $metadata, 256),
                RuntimeException::class, 'integrity check failed');
            $metadata['size_bytes'] = PHP_INT_MAX;
            test_assert_throws(static fn () => BackupSnapshotIntegrity::read($path, $metadata),
                RuntimeException::class, 'exceeds the supported size');
        });
    },
    'Saved backup paths resolve only to the generated local service file' => static function (): void {
        snapshot_integrity_fixture(static function (string $root): void {
            $dir = $root . '/service-1';
            $path = $dir . '/backup-5.json';
            mkdir($dir, 0700);
            try {
                file_put_contents($path, '{}');
                file_put_contents($dir . '/backup-6.json', '{}');
                test_assert_same($path, BackupSnapshotIntegrity::resolveSavedPath($root, 1, 5, $path));
                test_assert_same($path, BackupSnapshotIntegrity::resolveSavedPath($root . '/', 1, 5, $root . '//service-1/backup-5.json'));
                test_assert_same(null, BackupSnapshotIntegrity::resolveSavedPath($root, 2, 5, $path));
                test_assert_same(null, BackupSnapshotIntegrity::resolveSavedPath($root, 1, 5, $dir . '/backup-6.json'));
                unlink($path);
                symlink($dir . '/backup-6.json', $path);
                test_assert_same(null, BackupSnapshotIntegrity::resolveSavedPath($root, 1, 5, $path));
            } finally {
                foreach ([$path, $dir . '/backup-6.json'] as $file) {
                    if (is_file($file) || is_link($file)) { unlink($file); }
                }
                rmdir($dir);
            }
        });
    },
    'Snapshot verification reports missing files' => static function():void {
        snapshot_integrity_fixture(static function($root):void {
            test_assert_throws(static fn()=>BackupSnapshotIntegrity::read($root.'/missing.json',['sha256'=>str_repeat('a',64),'size_bytes'=>2]),RuntimeException::class,'read backup snapshot');
        });
    },
    'Failed snapshot publication leaves existing destination intact and removes staging files' => static function():void {
        snapshot_integrity_fixture(static function($root):void {
            mkdir($root.'/backup.json');
            test_assert_throws(static fn()=>BackupSnapshotIntegrity::write($root.'/backup.json','{}'),RuntimeException::class,'publish backup snapshot');
            test_assert_true(is_dir($root.'/backup.json'));
            test_assert_same(['.','..','backup.json'],scandir($root));
        });
    },
];
foreach([null,[],['sha256'=>'invalid','size_bytes'=>2],['sha256'=>str_repeat('a',64),'size_bytes'=>'2'],['sha256'=>str_repeat('a',64),'size_bytes'=>-1]] as $index=>$metadata) {
    $tests['Legacy or malformed snapshot verification metadata is rejected '.$index]=static function() use($metadata):void {
        test_assert_true(!BackupSnapshotIntegrity::isVerifiable($metadata));
        test_assert_throws(static fn()=>BackupSnapshotIntegrity::read('/unused',$metadata),RuntimeException::class,'Create a new backup');
    };
}
if(PHP_OS_FAMILY!=='Windows') {
    $tests['Partial write failure cannot replace a previously valid snapshot']=static function():void {
        snapshot_integrity_fixture(static function($root):void {
            file_put_contents($root.'/backup.json','Original');
            $bootstrap=dirname(__DIR__).'/bootstrap.php';
            file_put_contents($root.'/child.php','<?php require '.var_export($bootstrap,true).'; try { App\\Services\\BackupSnapshotIntegrity::write('.var_export($root.'/backup.json',true).',str_repeat("x",5000)); } catch (RuntimeException $e) { exit(0); } exit(1);');
            $process=proc_open(['bash','-c','ulimit -f 1; trap "" XFSZ; exec "$@"','snapshot-test',PHP_BINARY,$root.'/child.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            test_assert_true(is_resource($process));
            fclose($pipes[0]); stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
            test_assert_same(0,proc_close($process));
            test_assert_same('Original',file_get_contents($root.'/backup.json'));
            test_assert_same(['.','..','backup.json','child.php'],scandir($root));
        });
    };
}
return $tests;
