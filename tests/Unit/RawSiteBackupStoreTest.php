<?php
declare(strict_types=1);
use App\Services\BackupEncryptionService;
use App\Services\RawSiteBackupStore;

/** @return array{array<string,int>,string} */
function raw_store_fixture(string $suffix = 'original'): array
{
    $crypto = new BackupEncryptionService(str_repeat('a',64));
    return [
        ['customer_id'=>7,'service_id'=>13,'job_id'=>21,'attempt_id'=>34],
        json_encode([
            'format'=>'native-raw-site-recovery-v1','nonce'=>str_repeat('c',32),
            'files'=>$crypto->encrypt('private fake file capture ' . $suffix),
            'database'=>$crypto->encrypt('private fake database capture ' . $suffix),
        ],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),
    ];
}

function raw_store_temp(callable $test): void
{
    $root = sys_get_temp_dir().'/raw-recovery-store-test-'.bin2hex(random_bytes(8));
    mkdir($root,0700);
    try { $test($root); }
    finally {
        $delete=static function (string $path) use (&$delete): void {
            if (is_dir($path) && !is_link($path)) {
                foreach (scandir($path) ?: [] as $name) {
                    if ($name!=='.' && $name!=='..') { $delete($path.'/'.$name); }
                }
                rmdir($path);
            } elseif (file_exists($path) || is_link($path)) { unlink($path); }
        };
        $delete($root);
    }
}

function raw_store_subpath(string $root): string { return $root.'/customer-7-service-13-job-21-attempt-34'; }

return [
    'A complete commit is exact private ciphertext with an independent receipt and 0600 files' => static function (): void {
        raw_store_temp(static function(string $root):void {
            [$ids,$sealed]=raw_store_fixture();$store=new RawSiteBackupStore($root);
            $rec=$store->commit($ids,$sealed,hash('sha256',$sealed));
            test_assert_same($sealed,$store->read($ids,$rec['receipt_sha256']));
            test_assert_same(hash('sha256',$sealed),$rec['payload_sha256']);
            test_assert_same(strlen($sealed),$rec['size_bytes']);
            $path=raw_store_subpath($root);
            test_assert_same(['.','..','receipt.json','sealed.json'],scandir($path));
            test_assert_same(0700, fileperms($path)&0777);
            foreach (['sealed.json','receipt.json'] as $name) {
                test_assert_same(0600,fileperms($path.'/'.$name)&0777);
            }
            test_assert_same(false,str_contains(file_get_contents($path.'/sealed.json'),'private fake'));
        });
    },
    'Private verifier reads a large ciphertext under a small memory limit and exposes only its saved proof' => static function (): void {
        raw_store_temp(static function (string $root): void {
            [$ids,$sealed] = raw_store_fixture(str_repeat('x', 5 * 1024 * 1024));
            $store = new RawSiteBackupStore($root);
            $receipt = $store->commit($ids, $sealed, hash('sha256', $sealed));
            unset($sealed);
            test_assert_true($receipt['size_bytes'] > 8 * 1024 * 1024);
            test_assert_same($receipt, $store->verifyStored($ids, $receipt['receipt_sha256']));
            $invoke = static function (array $args, bool $enabled = true) use ($root): array {
                $cmd = [PHP_BINARY, '-d', 'memory_limit=8M', dirname(__DIR__, 2) . '/bin/raw-site-backup-verify.php', ...$args];
                $process = proc_open($cmd, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, [
                    'SITECRITTER_PRIVATE_RAW_BACKUP_VERIFY'=>$enabled ? '1' : '0',
                    'SITECRITTER_RAW_BACKUP_VERIFY_ROOT'=>$root,
                ]);
                test_assert_true(is_resource($process));
                fclose($pipes[0]);
                $out = (string) stream_get_contents($pipes[1]); fclose($pipes[1]);
                $err = (string) stream_get_contents($pipes[2]); fclose($pipes[2]);
                return [proc_close($process),$out,$err];
            };
            $args = ['7','13','21','34',$receipt['receipt_sha256']];
            [$exit,$out,$err] = $invoke($args);
            test_assert_same(0,$exit,$err);
            test_assert_same('', $err);
            test_assert_same(['mode'=>'stored_ciphertext_only','restore_authorized'=>false] + $receipt,
                json_decode($out,true,8,JSON_THROW_ON_ERROR));
            foreach ([
                [78,$args,false], [64,['07','13','21','34',$args[4]],true],
                [65,['7','13','21','35',$args[4]],true], [65,['7','13','21','34',str_repeat('f',64)],true],
            ] as [$code,$arguments,$enabled]) {
                [$exit,$out,$err] = $invoke($arguments,$enabled);
                test_assert_same($code,$exit,$err);
                test_assert_same('', $out);
                test_assert_true(!str_contains($err,$root) && !str_contains($err,$args[4]));
            }
            $path = raw_store_subpath($root);
            file_put_contents($path.'/receipt.pending','partial operation');
            test_assert_same(65, $invoke($args)[0]);
            unlink($path.'/receipt.pending');
            $file = fopen($path.'/sealed.json','r+b');
            if (!is_resource($file)) { throw new RuntimeException('Fixture not readable.'); }
            fwrite($file,'x');
            fclose($file);
            [$exit,$out,$err] = $invoke($args);
            test_assert_same(65,$exit,$err);
            test_assert_same('', $out);
            test_assert_same(['.','..','receipt.json','sealed.json'],scandir($path));
        });
    },
    'Complete or interrupted reservations cannot be overwritten or replayed' => static function (): void {
        raw_store_temp(static function(string $root):void {
            [$ids,$sealed]=raw_store_fixture();$store=new RawSiteBackupStore($root);
            $path=raw_store_subpath($root);
            mkdir($path,0700);file_put_contents($path.'/sealed.json','uncertain');chmod($path.'/sealed.json',0600);
            test_assert_throws(static fn()=> $store->commit($ids,$sealed,hash('sha256',$sealed)),RuntimeException::class,'already reserved');
            test_assert_throws(static fn()=> $store->read($ids,str_repeat('f',64)),RuntimeException::class,'could not be verified');
            test_assert_same('uncertain',file_get_contents($path.'/sealed.json'));
            $next=$ids;$next['attempt_id']=35;
            $received=$store->commit($next,$sealed,hash('sha256',$sealed));
            [, $other]=raw_store_fixture('later');
            test_assert_throws(static fn()=> $store->commit($next,$other,hash('sha256',$other)),RuntimeException::class,'already reserved');
            test_assert_same($sealed,$store->read($next,$received['receipt_sha256']));
        });
    },
    'Source digest and encrypted shape are required before any private path is reserved' => static function (): void {
        raw_store_temp(static function(string $root):void {
            [$ids,$sealed]=raw_store_fixture();$store=new RawSiteBackupStore($root);
            test_assert_throws(static fn()=> $store->commit($ids,'plaintext',hash('sha256','plaintext')),RuntimeException::class,'could not be verified');
            test_assert_throws(static fn()=> $store->commit($ids,$sealed,str_repeat('f',64)),RuntimeException::class,'could not be verified');
            $malformed=json_decode($sealed,true,12,JSON_THROW_ON_ERROR);
            foreach (['====','A===','AB=='] as $cipher) {
                $malformed['files']['ciphertext']=$cipher;
                $bad=json_encode($malformed,JSON_THROW_ON_ERROR);
                test_assert_throws(static fn()=> $store->commit($ids,$bad,hash('sha256',$bad)),RuntimeException::class,'could not be verified');
            }
            test_assert_same(['.','..'],scandir($root));
        });
    },
    'Tampered payload, extra pending marker, wrong receipt or other tenant cannot read bytes' => static function (): void {
        raw_store_temp(static function(string $root):void {
            [$ids,$sealed]=raw_store_fixture();$store=new RawSiteBackupStore($root);
            $path=raw_store_subpath($root);$rec=$store->commit($ids,$sealed,hash('sha256',$sealed));
            $foreign=$ids;$foreign['customer_id']=9;
            test_assert_throws(static fn()=> $store->read($foreign,$rec['receipt_sha256']),RuntimeException::class,'could not be verified');
            test_assert_throws(static fn()=> $store->read($ids,str_repeat('f',64)),RuntimeException::class,'could not be verified');
            file_put_contents($path.'/receipt.pending','partial');
            test_assert_throws(static fn()=> $store->read($ids,$rec['receipt_sha256']),RuntimeException::class,'could not be verified');
            unlink($path.'/receipt.pending');
            $mutated='x'.substr($sealed,1);file_put_contents($path.'/sealed.json',$mutated);
            test_assert_throws(static fn()=> $store->read($ids,$rec['receipt_sha256']),RuntimeException::class,'could not be verified');
        });
    },
    'Writable roots, symlink roots and symlink payloads are refused' => static function (): void {
        raw_store_temp(static function(string $root):void {
            chmod($root,0755);
            test_assert_throws(static fn()=>new RawSiteBackupStore($root),RuntimeException::class,'could not be verified');
            chmod($root,0700);
            symlink($root,$root.'/alias');
            test_assert_throws(static fn()=>new RawSiteBackupStore($root.'/alias'),RuntimeException::class,'could not be verified');
            [$ids,$sealed]=raw_store_fixture();$store=new RawSiteBackupStore($root);
            $rec=$store->commit($ids,$sealed,hash('sha256',$sealed));
            $file=raw_store_subpath($root).'/sealed.json';
            file_put_contents($root.'/neighbor',$sealed);chmod($root.'/neighbor',0600);
            unlink($file);symlink($root.'/neighbor',$file);
            test_assert_throws(static fn()=> $store->read($ids,$rec['receipt_sha256']),RuntimeException::class,'could not be verified');
        });
    },
];
