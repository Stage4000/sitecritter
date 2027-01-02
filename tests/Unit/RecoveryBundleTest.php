<?php
declare(strict_types=1);

use App\Installer\RecoveryBundle;

function recovery_bundle_fixture(callable $test): void
{
    $root = str_replace('\\','/',sys_get_temp_dir()).'/sitecritter-recovery-'.bin2hex(random_bytes(8));
    mkdir($root.'/staging',0700,true);
    foreach (RecoveryBundle::FILES as $file) {
        file_put_contents($root.'/staging/'.$file,'Synthetic private fixture for '.$file); chmod($root.'/staging/'.$file,0600);
    }
    try { $test(new RecoveryBundle(),$root,str_repeat('a',40),str_repeat('b',40)); }
    finally {
        $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($entries as $entry) { if($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
        rmdir($root);
    }
}

$tests = [
    'Recovery refuses unknown or insufficient destination space without starting a copy' => static function(): void {
        recovery_bundle_fixture(static function($unused,$root,$from,$target): void {
            $required = 1048576;
            foreach (RecoveryBundle::FILES as $file) { $required += (int) filesize($root.'/staging/'.$file); }
            foreach ([false, NAN, (float) ($required - 1), (float) $required] as $index => $available) {
                $bundle = new class($available) extends RecoveryBundle {
                    public function __construct(private readonly float|false $available) {}
                    protected function destinationFreeBytes(string $parent): float|false { return $this->available; }
                };
                $destination = $root.'/space-'.$index;
                if ($available === (float) $required) {
                    test_assert_same('integrity_verified', $bundle->create($root.'/staging',$destination,$from,$target)['state']);
                    continue;
                }
                $before = hash_file('sha256', $root.'/staging/database.sql');
                test_assert_throws(static fn() => $bundle->create($root.'/staging',$destination,$from,$target),
                    RuntimeException::class, 'verified free space');
                test_assert_true(!file_exists($destination));
                test_assert_same($before, hash_file('sha256', $root.'/staging/database.sql'));
            }
        });
    },
    'Recovery creation issues no digest when an artifact, manifest or directory cannot sync' => static function(): void {
        recovery_bundle_fixture(static function($unused,$root,$from,$target): void {
            $before = hash_file('sha256', $root.'/staging/database.sql');
            foreach ([1, 6, 7, 8] as $failedSync) {
                $destination = $root.'/failed-sync-'.$failedSync;
                $bundle = new class($failedSync) extends RecoveryBundle {
                    private int $calls = 0;
                    public function __construct(private readonly int $failedSync) {}
                    protected function sync($handle): bool
                    {
                        return ++$this->calls !== $this->failedSync && parent::sync($handle);
                    }
                };
                test_assert_throws(static fn() => $bundle->create($root.'/staging', $destination, $from, $target),
                    RuntimeException::class, 'Cannot sync');
                test_assert_same($before, hash_file('sha256', $root.'/staging/database.sql'));
                test_assert_true(is_dir($destination));
                test_assert_same($failedSync >= 7, file_exists($destination.'/manifest.json'));
                if ($failedSync < 7) {
                    test_assert_throws(static fn() => $bundle->verify($destination, str_repeat('c',64), $from, $target),
                        RuntimeException::class);
                }
                test_assert_throws(static fn() => (new RecoveryBundle())->create($root.'/staging', $destination, $from, $target),
                    RuntimeException::class, 'never overwritten');
            }
        });
    },
    'Partial artifact write retains an unverifiable private candidate and unchanged source' => static function(): void {
        recovery_bundle_fixture(static function($unused,$root,$from,$target): void {
            $bundle=new class extends RecoveryBundle {
                protected function write($handle,string $bytes): void {
                    fwrite($handle,substr($bytes,0,3));
                    throw new RuntimeException('Synthetic interrupted write');
                }
            };
            $before=hash_file('sha256',$root.'/staging/database.sql');
            test_assert_throws(static fn()=>$bundle->create($root.'/staging',$root.'/partial',$from,$target),RuntimeException::class,'Synthetic interrupted');
            test_assert_true(file_exists($root.'/partial/database.sql'));
            test_assert_true(!file_exists($root.'/partial/manifest.json'));
            test_assert_same($before,hash_file('sha256',$root.'/staging/database.sql'));
            test_assert_throws(static fn()=>(new RecoveryBundle())->verify($root.'/partial',str_repeat('c',64),$from,$target),RuntimeException::class);
        });
    },
    'Offline recovery bundle copies complete inventory and verifies exact bytes without claiming recovery' => static function(): void {
        recovery_bundle_fixture(static function($bundle,$root,$from,$target): void {
            $result=$bundle->create($root.'/staging',$root.'/bundle',$from,$target);
            test_assert_same('integrity_verified',$result['state']);
            test_assert_same(false,$result['updates_enabled']);
            test_assert_same('not_demonstrated',$result['database_rollback']);
            test_assert_same('not_demonstrated',$result['code_rollback']);
            test_assert_same(5,$result['artifact_count']);
            foreach(RecoveryBundle::FILES as $file) {
                test_assert_same(file_get_contents($root.'/staging/'.$file),file_get_contents($root.'/bundle/'.$file));
            }
            test_assert_same($result,$bundle->verify($root.'/bundle',$result['manifest_sha256'],$from,$target));
            test_assert_true(!str_contains(json_encode($result),'Synthetic private'));
        });
    },
    'Recovery bundle never replaces existing material and leaves staging unchanged' => static function(): void {
        recovery_bundle_fixture(static function($bundle,$root,$from,$target): void {
            $before=hash_file('sha256',$root.'/staging/database.sql');
            $result=$bundle->create($root.'/staging',$root.'/bundle',$from,$target);
            test_assert_throws(static fn()=>$bundle->create($root.'/staging',$root.'/bundle',$from,$target),RuntimeException::class,'never overwritten');
            test_assert_same($before,hash_file('sha256',$root.'/staging/database.sql'));
            test_assert_same($result,$bundle->verify($root.'/bundle',$result['manifest_sha256'],$from,$target));
        });
    },
    'Interrupted and partial recovery directories remain unusable' => static function(): void {
        recovery_bundle_fixture(static function($bundle,$root,$from,$target): void {
            mkdir($root.'/partial',0700);
            file_put_contents($root.'/partial/database.sql','Partial fixture');chmod($root.'/partial/database.sql',0600);
            test_assert_throws(static fn()=>$bundle->verify($root.'/partial',str_repeat('c',64),$from,$target),RuntimeException::class);
            test_assert_throws(static fn()=>$bundle->create($root.'/staging',$root.'/partial',$from,$target),RuntimeException::class);
            test_assert_same('Partial fixture',file_get_contents($root.'/partial/database.sql'));
        });
    },
    'Recovery manifests cannot silently change versions scope inventory or trusted digest' => static function(): void {
        recovery_bundle_fixture(static function($bundle,$root,$from,$target): void {
            $result=$bundle->create($root.'/staging',$root.'/bundle',$from,$target);
            test_assert_throws(static fn()=>$bundle->verify($root.'/bundle',str_repeat('c',64),$from,$target),RuntimeException::class,'digest');
            test_assert_throws(static fn()=>$bundle->verify($root.'/bundle',$result['manifest_sha256'],$target,$from),RuntimeException::class,'versions');
            $original=file_get_contents($root.'/bundle/manifest.json');
            foreach (['scope'=>'full_recovery','restoration'=>'passed','files'=>['../escape'=>[]]] as $key=>$value) {
                $manifest=json_decode($original,true);$manifest[$key]=$value;$bytes=json_encode($manifest);
                file_put_contents($root.'/bundle/manifest.json',$bytes);
                test_assert_throws(static fn()=>$bundle->verify($root.'/bundle',hash('sha256',$bytes),$from,$target),RuntimeException::class);
            }
        });
    },
    'Invalid staging and mutable version references fail before reserving a bundle' => static function(): void {
        recovery_bundle_fixture(static function($bundle,$root,$from,$target): void {
            foreach (['main','',str_repeat('A',40)] as $bad) {
                test_assert_throws(static fn()=>$bundle->create($root.'/staging',$root.'/bundle',$bad,$target),RuntimeException::class);
            }
            test_assert_throws(static fn()=>$bundle->create($root.'/staging',$root.'/bundle',$from,$from),RuntimeException::class);
            unlink($root.'/staging/database.sql');
            test_assert_throws(static fn()=>$bundle->create($root.'/staging',$root.'/bundle',$from,$target),RuntimeException::class);
            test_assert_true(!file_exists($root.'/bundle'));
        });
    },
];
if (PHP_OS_FAMILY !== 'Windows') {
    $tests['Recovery refuses a busy input before writing and releases earlier locks'] = static function(): void {
        recovery_bundle_fixture(static function(RecoveryBundle $bundle, string $root, string $from, string $target): void {
            $busy = fopen($root.'/staging/release.tar', 'rb');
            test_assert_true(is_resource($busy));
            try {
                test_assert_true(flock($busy, LOCK_EX | LOCK_NB));
                test_assert_throws(static fn() => $bundle->create($root.'/staging', $root.'/out', $from, $target),
                    RuntimeException::class, 'lock staged');
                test_assert_true(!file_exists($root.'/out'));
                $first = fopen($root.'/staging/database.sql', 'rb');
                test_assert_true(is_resource($first));
                try { test_assert_true(flock($first, LOCK_EX | LOCK_NB)); }
                finally { fclose($first); }
            } finally { fclose($busy); }
            $result = $bundle->create($root.'/staging', $root.'/out', $from, $target);
            test_assert_same('integrity_verified', $result['state']);
        });
    };

    // Simulate an offline export being rotated or rewritten by a producer
    // that does not participate in advisory locking. No timing assumptions.
    foreach (['grow', 'replace later', 'replace earlier', 'rewrite earlier', 'rewrite later'] as $change) {
        $tests['Recovery withholds the manifest on staged file change: '.$change] = static function() use ($change): void {
            recovery_bundle_fixture(static function($unused, string $root, string $from, string $target) use ($change): void {
                $file = str_ends_with($change, 'earlier') ? 'database.sql' : 'release.tar';
                $source = $root.'/staging/'.$file;
                $bundle = new class($source, $change) extends RecoveryBundle {
                    private bool $first = true;
                    public function __construct(private string $source, private string $change) {}

                    protected function sync($handle): bool
                    {
                        $result = parent::sync($handle);
                        if (!$this->first) { return $result; }
                        $this->first = false;
                        $size = (int) filesize($this->source);
                        if (str_starts_with($this->change, 'replace')) {
                            // Even a byte-identical replacement is a different generation.
                            rename($this->source, $this->source.'.old');
                            copy($this->source.'.old', $this->source);
                            chmod($this->source, 0600);
                        } elseif ($this->change === 'grow') {
                            file_put_contents($this->source, 'more', FILE_APPEND);
                        } else {
                            file_put_contents($this->source, str_repeat('x', $size));
                        }
                        return $result;
                    }
                };
                test_assert_throws(static fn() => $bundle->create($root.'/staging', $root.'/out', $from, $target),
                    RuntimeException::class, 'changed');
                test_assert_true(is_file($root.'/out/database.sql'));
                test_assert_true(!file_exists($root.'/out/manifest.json'));
                test_assert_true(is_file($source));
                if ($change === 'grow') { test_assert_true(!file_exists($root.'/out/release.tar')); }
            });
        };
    }
    $tests['Recovery bundle rejects source links and nonprivate staging'] = static function(): void {
        recovery_bundle_fixture(static function($bundle,$root,$from,$target): void {
            chmod($root.'/staging',0755);
            test_assert_throws(static fn()=>$bundle->create($root.'/staging',$root.'/bundle',$from,$target),RuntimeException::class,'private');
            chmod($root.'/staging',0700);
            unlink($root.'/staging/database.sql');symlink($root.'/staging/shared-state.tar',$root.'/staging/database.sql');
            test_assert_throws(static fn()=>$bundle->create($root.'/staging',$root.'/bundle',$from,$target),RuntimeException::class,'without links');
            test_assert_true(!file_exists($root.'/bundle'));
        });
    };
}
foreach (['corrupt','missing','directory','extra','truncated_manifest'] as $failure) {
    $tests['Recovery verification fails closed: '.$failure] = static function() use($failure): void {
        recovery_bundle_fixture(static function($bundle,$root,$from,$target) use($failure): void {
            $result=$bundle->create($root.'/staging',$root.'/bundle',$from,$target);
            match($failure) {
                'corrupt'=>file_put_contents($root.'/bundle/database.sql','Synthetic corruption'),
                'missing'=>unlink($root.'/bundle/shared-state.tar'),
                'directory'=>(static function() use($root): void { unlink($root.'/bundle/host-configuration.tar');mkdir($root.'/bundle/host-configuration.tar'); })(),
                'extra'=>file_put_contents($root.'/bundle/unexpected','Extra'),
                'truncated_manifest'=>file_put_contents($root.'/bundle/manifest.json','{'),
            };
            test_assert_throws(static fn()=>$bundle->verify($root.'/bundle',$result['manifest_sha256'],$from,$target),RuntimeException::class);
        });
    };
}
return $tests;
