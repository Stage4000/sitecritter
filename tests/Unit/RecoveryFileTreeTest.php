<?php
declare(strict_types=1);

use App\Installer\RecoveryFileTree;

function recovery_tree_fixture(callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-file-tree-' . bin2hex(random_bytes(8));
    mkdir($root, 0700); $root = str_replace('\\', '/', (string) realpath($root));
    mkdir($root . '/source', 0700);
    try { $test($root, new RecoveryFileTree()); }
    finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

/** @param array<mixed> $entries */
function recovery_tree_manifest(string $root, array $entries): string
{
    $bytes = json_encode(['schema_version'=>1, 'scope'=>'offline_file_tree', 'entries'=>$entries], JSON_THROW_ON_ERROR) . "\n";
    file_put_contents($root . '/archive/manifest.json', $bytes);
    return hash('sha256', $bytes);
}

$tests = [
    'Recovery space is checked on the output volume including manifest, empty paths and a separate reserve' => static function (): void {
        recovery_tree_fixture(static function (string $root): void {
            mkdir($root . '/output', 0700);
            mkdir($root . '/source/empty', 0700);
            file_put_contents($root . '/source/header.jpg', 'image');
            touch($root . '/source/blank');
            $tree = new class extends RecoveryFileTree {
                public float|false $free = 0;
                public string $parent = '';
                protected function destinationFreeBytes(string $parent): float|false
                {
                    $this->parent = str_replace('\\', '/', $parent);
                    return $this->free;
                }
            };
            $source = $root . '/source';
            $archive = $root . '/output/archive';
            $restored = $root . '/output/site';
            $reserve = 900001;
            $capture = $tree->capture($source, $archive, $reserve, true);
            test_assert_same($root . '/output', $tree->parent);
            test_assert_same(5, $capture['file_bytes']);
            test_assert_same(5, $capture['new_entries']); // Root, blob folder, manifest, two blobs.
            test_assert_same(1048576 + 5 * 4096, $capture['allowance_bytes']);
            test_assert_same($reserve + 5 + $capture['manifest_bytes'] + $capture['allowance_bytes'], $capture['required_free_bytes']);
            test_assert_same($capture['required_free_bytes'], $capture['shortfall_bytes']);
            test_assert_true(!file_exists($archive));

            $tree->free = $capture['required_free_bytes'] - 1;
            test_assert_same(1, $tree->capture($source, $archive, $reserve, true)['shortfall_bytes']);
            test_assert_throws(static fn() => $tree->capture($source, $archive, $reserve), RuntimeException::class);
            test_assert_true(!file_exists($archive));
            $tree->free = $capture['required_free_bytes'];
            $saved = $tree->capture($source, $archive, $reserve);
            test_assert_same(filesize($archive . '/manifest.json'), $capture['manifest_bytes']);
            $digest = $saved['manifest_sha256'];
            $restore = $tree->restore($archive, $digest, $restored, $reserve, true);
            test_assert_same(4, $restore['new_entries']); // Root, empty directory and both files.
            test_assert_same(0, $restore['manifest_bytes']);
            test_assert_same('byte_budget_met', $restore['status']);
            test_assert_same(5 + 1048576 + 4 * 4096 + $reserve, $restore['required_free_bytes']);
            test_assert_true(!file_exists($restored));

            // A previous plan must not authorize a write if available space has changed.
            $tree->free = $restore['required_free_bytes'] - 1;
            test_assert_throws(static fn() => $tree->restore($archive, $digest, $restored, $reserve), RuntimeException::class);
            test_assert_true(!file_exists($restored));
            foreach ([false, -1.0, NAN, INF] as $unknown) {
                $tree->free = $unknown;
                test_assert_throws(static fn() => $tree->capture($source, $root . '/blocked'), RuntimeException::class);
                test_assert_throws(static fn() => $tree->restore($archive, $digest, $restored), RuntimeException::class);
                test_assert_true(!file_exists($restored) && !file_exists($root . '/blocked'));
                test_assert_same('archive_integrity_verified', $tree->inspect($archive, $digest)['status']);
            }
            $tree->free = $restore['required_free_bytes'];
            $tree->restore($archive, $digest, $restored, $reserve);
            test_assert_same('image', file_get_contents($restored . '/header.jpg'));
            test_assert_true(is_dir($restored . '/empty') && is_file($restored . '/blank'));
        });
    },
    'Capture and restore issue no receipt when a file or directory cannot sync' => static function(): void {
        if (PHP_OS_FAMILY === 'Windows') { return; }
        recovery_tree_fixture(static function($root,$tree): void {
            mkdir($root.'/source/nested',0700);
            file_put_contents($root.'/source/nested/data','unchanged fixture');
            $archive = $tree->capture($root.'/source',$root.'/good');
            $originalManifest = file_get_contents($root.'/good/manifest.json');
            foreach ([1, 2, 3, 4, 5] as $point) {
                $failing = new class($point) extends RecoveryFileTree {
                    private int $calls = 0;
                    public function __construct(private readonly int $point) { parent::__construct(); }
                    protected function sync($handle): bool { return ++$this->calls !== $this->point && parent::sync($handle); }
                };
                $candidate = $root.'/capture-'.$point;
                test_assert_throws(static fn() => $failing->capture($root.'/source',$candidate),RuntimeException::class,'Cannot sync');
                test_assert_same($point >= 4,file_exists($candidate.'/manifest.json'));
                test_assert_same('unchanged fixture',file_get_contents($root.'/source/nested/data'));
            }
            foreach ([1, 2, 3, 4] as $point) {
                $failing = new class($point) extends RecoveryFileTree {
                    private int $calls = 0;
                    public function __construct(private readonly int $point) { parent::__construct(); }
                    protected function sync($handle): bool { return ++$this->calls !== $this->point && parent::sync($handle); }
                };
                $candidate = $root.'/restore-'.$point;
                test_assert_throws(static fn() => $failing->restore($root.'/good',$archive['manifest_sha256'],$candidate),RuntimeException::class,'Cannot sync');
                test_assert_same($originalManifest,file_get_contents($root.'/good/manifest.json'));
                test_assert_same('unchanged fixture',file_get_contents($root.'/source/nested/data'));
            }
        });
    },
    'File recovery restores PHP assets mail configuration and release bytes including empty paths' => static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            foreach (['website/assets','mail/inbox','configuration','release/bin','empty'] as $directory) { mkdir($root.'/source/'.$directory,0700,true); }
            $files=['website/index.php'=>'<?php echo "synthetic";', 'website/.htaccess'=>'DirectoryIndex index.php',
                'website/assets/logo.bin'=>"\0\xff\x01", 'mail/inbox/message.eml'=>"Subject: Synthetic\r\n\r\nBody\0", '.env'=>'SYNTHETIC_ONLY=1',
                'configuration/site.conf'=>'synthetic configuration', 'release/bin/worker.php'=>'<?php // not executed', 'empty.txt'=>''];
            foreach ($files as $path=>$bytes) { file_put_contents($root.'/source/'.$path,$bytes); }
            $result=$tree->capture($root.'/source',$root.'/archive');
            test_assert_same('captured_private_tree',$result['status']);
            test_assert_same(false,$result['updates_enabled']);
            $restored=$tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/restored');
            test_assert_same('restored_private_tree',$restored['status']);
            test_assert_same('files_only',$restored['restoration_scope']);
            foreach ($files as $path=>$bytes) {
                test_assert_same($bytes,file_get_contents($root.'/restored/'.$path));
                test_assert_same($bytes,file_get_contents($root.'/source/'.$path));
            }
            test_assert_same(['.','..'],scandir($root.'/restored/empty'));
            test_assert_true(!file_exists($root.'/restored/manifest.json'));
            $manifest=json_decode(file_get_contents($root.'/archive/manifest.json'),true,512,JSON_THROW_ON_ERROR);
            $actual=[];
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/restored',FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                $actual[]=str_replace('\\','/',substr($entry->getPathname(),strlen($root.'/restored/')));
            }
            sort($actual); $expected=array_column($manifest['entries'],'path'); sort($expected);
            test_assert_same($expected,$actual);
            test_assert_true(!str_contains(json_encode($restored),'synthetic configuration'));
            test_assert_true(!str_contains(json_encode($result),$root));
        });
    },
    'An empty file tree remains an empty restored tree' => static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            $result=$tree->capture($root.'/source',$root.'/archive');
            $tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/restored');
            test_assert_same(['.','..'],scandir($root.'/restored'));
        });
    },
    'Existing capture and restore destinations are never adopted or overwritten' => static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            file_put_contents($root.'/source/data','original');
            $result=$tree->capture($root.'/source',$root.'/archive');
            $before=file_get_contents($root.'/archive/manifest.json');
            test_assert_throws(static fn()=>$tree->capture($root.'/source',$root.'/archive'),RuntimeException::class);
            mkdir($root.'/restored',0700); file_put_contents($root.'/restored/keep','existing destination');
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/restored'),RuntimeException::class);
            test_assert_same('existing destination',file_get_contents($root.'/restored/keep'));
            test_assert_same($before,file_get_contents($root.'/archive/manifest.json'));
        });
    },
    'Overlapping or noncanonical roots are rejected without mutation' => static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            test_assert_throws(static fn()=>$tree->capture($root.'/source',$root.'/source/archive'),RuntimeException::class);
            test_assert_throws(static fn()=>$tree->capture($root.'/source/../source',$root.'/archive'),RuntimeException::class);
            $result=$tree->capture($root.'/source',$root.'/archive');
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/archive/restored'),RuntimeException::class);
            test_assert_true(!file_exists($root.'/source/archive'));
            test_assert_true(!file_exists($root.'/archive/restored'));
        });
    },
    'Manifest digest corruption blob corruption and extra inventory reject before destination creation' => static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            file_put_contents($root.'/source/data','original');
            $result=$tree->capture($root.'/source',$root.'/archive');
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',str_repeat('0',64),$root.'/wrong-digest'),RuntimeException::class);
            file_put_contents($root.'/archive/blobs/00000000.bin','tampered');
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/wrong-blob'),RuntimeException::class);
            file_put_contents($root.'/archive/blobs/00000000.bin','original');
            file_put_contents($root.'/archive/unexpected','extra');
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/extra-inventory'),RuntimeException::class);
            foreach (['wrong-digest','wrong-blob','extra-inventory'] as $name) { test_assert_true(!file_exists($root.'/'.$name)); }
        });
    },
    'Entry count byte and depth ceilings apply before archive or restore destination creation' => static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            file_put_contents($root.'/source/one','12'); file_put_contents($root.'/source/two','3');
            test_assert_throws(static fn()=>(new RecoveryFileTree(1))->capture($root.'/source',$root.'/count-limit'),RuntimeException::class);
            test_assert_throws(static fn()=>(new RecoveryFileTree(10,1))->capture($root.'/source',$root.'/byte-limit'),RuntimeException::class);
            mkdir($root.'/source/a/b',0700,true);
            test_assert_throws(static fn()=>(new RecoveryFileTree(10,10,1))->capture($root.'/source',$root.'/depth-limit'),RuntimeException::class);
            foreach (['count-limit','byte-limit','depth-limit'] as $name) { test_assert_true(!file_exists($root.'/'.$name)); }
            $result=$tree->capture($root.'/source',$root.'/archive');
            test_assert_throws(static fn()=>(new RecoveryFileTree(1))->restore($root.'/archive',$result['manifest_sha256'],$root.'/restore-limit'),RuntimeException::class);
            test_assert_true(!file_exists($root.'/restore-limit'));
            test_assert_throws(static fn()=>(new RecoveryFileTree(10,1))->restore($root.'/archive',$result['manifest_sha256'],$root.'/restore-byte-limit'),RuntimeException::class);
            test_assert_true(!file_exists($root.'/restore-byte-limit'));
        });
    },
    'Interrupted capture and manifest writes remain incomplete and cannot overwrite on retry' => static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            file_put_contents($root.'/source/data','original bytes');
            $partial=new class extends RecoveryFileTree {
                protected function write($handle,string $bytes): void { parent::write($handle,substr($bytes,0,1)); throw new RuntimeException('Synthetic interrupted write'); }
            };
            test_assert_throws(static fn()=>$partial->capture($root.'/source',$root.'/partial'),RuntimeException::class);
            test_assert_true(is_dir($root.'/partial'));
            test_assert_true(!file_exists($root.'/partial/manifest.json'));
            test_assert_throws(static fn()=>$tree->capture($root.'/source',$root.'/partial'),RuntimeException::class);
            $manifestPartial=new class extends RecoveryFileTree {
                protected function write($handle,string $bytes): void {
                    if (str_ends_with(stream_get_meta_data($handle)['uri'],'manifest.pending')) { parent::write($handle,'{'); throw new RuntimeException('Synthetic manifest interruption'); }
                    parent::write($handle,$bytes);
                }
            };
            test_assert_throws(static fn()=>$manifestPartial->capture($root.'/source',$root.'/broken-manifest'),RuntimeException::class);
            test_assert_same('{',file_get_contents($root.'/broken-manifest/manifest.pending'));
            test_assert_true(!file_exists($root.'/broken-manifest/manifest.json'));
            test_assert_throws(static fn()=>$tree->restore($root.'/broken-manifest',hash('sha256','{'),$root.'/unaccepted'),RuntimeException::class);
            test_assert_true(!file_exists($root.'/unaccepted'));
            test_assert_same('original bytes',file_get_contents($root.'/source/data'));
        });
    },
    'Interrupted restore leaves private partial output unaccepted and refuses retry adoption' => static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            file_put_contents($root.'/source/data','original bytes');
            $result=$tree->capture($root.'/source',$root.'/archive');
            $partial=new class extends RecoveryFileTree {
                protected function write($handle,string $bytes): void { parent::write($handle,substr($bytes,0,1)); throw new RuntimeException('Synthetic restore interruption'); }
            };
            test_assert_throws(static fn()=>$partial->restore($root.'/archive',$result['manifest_sha256'],$root.'/partial'),RuntimeException::class);
            test_assert_true(is_dir($root.'/partial'));
            test_assert_same('o',file_get_contents($root.'/partial/data'));
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/partial'),RuntimeException::class);
            $tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/fresh');
            test_assert_same('original bytes',file_get_contents($root.'/fresh/data'));
        });
    },
];

foreach (['../escape','/absolute','a//b','a/../b','a\\b','C:drive','CON','trailing.','trailing ',' leading',"bad\nname"] as $path) {
    $tests['Structured recovery refuses unsafe path '.json_encode($path)] = static function() use($path): void {
        recovery_tree_fixture(static function($root,$tree) use($path): void {
            $tree->capture($root.'/source',$root.'/archive');
            $digest=recovery_tree_manifest($root,[['path'=>$path,'type'=>'directory']]);
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$digest,$root.'/restored'),RuntimeException::class);
            test_assert_true(!file_exists($root.'/restored'));
        });
    };
}
foreach ([
    [['path'=>'a','type'=>'directory'],['path'=>'a','type'=>'directory']],
    [['path'=>'A','type'=>'directory'],['path'=>'a','type'=>'directory']],
    [['path'=>'a/b','type'=>'directory']],
    [['path'=>'a','type'=>'symlink']],
] as $number=>$entries) {
    $tests['Structured recovery rejects duplicate ambiguous or incomplete inventory '.$number] = static function() use($entries): void {
        recovery_tree_fixture(static function($root,$tree) use($entries): void {
            $tree->capture($root.'/source',$root.'/archive');
            $digest=recovery_tree_manifest($root,$entries);
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$digest,$root.'/restored'),RuntimeException::class);
            test_assert_true(!file_exists($root.'/restored'));
        });
    };
}
if (PHP_OS_FAMILY !== 'Windows') {
    $tests['Unix source mutation during capture prevents a final accepted manifest'] = static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            file_put_contents($root.'/source/data','original bytes');
            $mutating=new class($root.'/source/data') extends RecoveryFileTree {
                private bool $changed=false;
                public function __construct(private readonly string $source) { parent::__construct(); }
                protected function write($handle,string $bytes): void {
                    parent::write($handle,$bytes);
                    if (!$this->changed) { $this->changed=true; file_put_contents($this->source,'modified bytes'); }
                }
            };
            test_assert_throws(static fn()=>$mutating->capture($root.'/source',$root.'/changed'),RuntimeException::class);
            test_assert_true(is_dir($root.'/changed'));
            test_assert_true(!file_exists($root.'/changed/manifest.json'));
        });
    };

    foreach (['symlink','hardlink','fifo'] as $kind) {
        $tests['Unix file recovery rejects '.$kind.' without archive creation'] = static function() use($kind): void {
            recovery_tree_fixture(static function($root,$tree) use($kind): void {
                file_put_contents($root.'/outside','other tenant');
                match ($kind) {
                    'symlink'=>symlink($root.'/outside',$root.'/source/linked'),
                    'hardlink'=>link($root.'/outside',$root.'/source/linked'),
                    default=>posix_mkfifo($root.'/source/pipe',0600),
                };
                test_assert_throws(static fn()=>$tree->capture($root.'/source',$root.'/archive'),RuntimeException::class);
                test_assert_true(!file_exists($root.'/archive'));
                test_assert_same('other tenant',file_get_contents($root.'/outside'));
            });
        };
    }
    $tests['Unix archive links and public modes fail before restore creation and outputs are private'] = static function(): void {
        recovery_tree_fixture(static function($root,$tree): void {
            file_put_contents($root.'/source/data','original'); chmod($root.'/source/data',0640);
            $result=$tree->capture($root.'/source',$root.'/archive');
            $tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/restored');
            test_assert_same(0700,fileperms($root.'/archive') & 0777);
            test_assert_same(0600,fileperms($root.'/archive/blobs/00000000.bin') & 0777);
            test_assert_same(0700,fileperms($root.'/restored') & 0777);
            test_assert_same(0600,fileperms($root.'/restored/data') & 0777);
            test_assert_same(0640,fileperms($root.'/source/data') & 0777);
            chmod($root.'/archive/manifest.json',0644);
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/public-mode'),RuntimeException::class);
            chmod($root.'/archive/manifest.json',0600);
            link($root.'/archive/blobs/00000000.bin',$root.'/alias');
            test_assert_throws(static fn()=>$tree->restore($root.'/archive',$result['manifest_sha256'],$root.'/linked'),RuntimeException::class);
            test_assert_true(!file_exists($root.'/public-mode') && !file_exists($root.'/linked'));
        });
    };
}
return $tests;
