<?php

declare(strict_types=1);

use App\Services\BindAuthoritativeDnsService;

return [
    'Managed DNS evidence is exact, refuses busy publication, and is cleared on reload failure' => static function (): void {
        $directory = sys_get_temp_dir().'/sc-dns-receipt-'.bin2hex(random_bytes(8));
        $domain = 'managed.fixture.invalid';
        $zone = $directory.'/'.$domain.'.zone';
        $records = [
            ['type'=>'A','host'=>'@','value'=>'203.0.113.10','ttl'=>600],
            ['type'=>'CNAME','host'=>'www','value'=>$domain,'ttl'=>600],
        ];
        $changed = $records;
        $changed[0]['ttl'] = 900;
        $config = ['runtime_mode'=>'bind','bind_zone_dir'=>$directory,
            'bind_reload_command'=>'isolated-fixture','nameservers'=>['ns1.fixture.invalid','ns2.fixture.invalid']];
        $ok = true;
        $provider = new BindAuthoritativeDnsService($config, null, static function () use (&$ok): array {
            return ['exit_code'=>$ok ? 0 : 1,'stdout'=>'','stderr'=>$ok ? '' : 'synthetic reload refused'];
        });
        try {
            test_assert_same(false,$provider->hasPublishedRecords($domain,$records));
            test_assert_same(true,$provider->syncZone($domain,$records)['publication_confirmed']);
            test_assert_same(true,$provider->hasPublishedRecords($domain,array_reverse($records)));
            test_assert_same(false,$provider->hasPublishedRecords($domain,$changed));
            $lock=fopen($directory,'r');
            test_assert_true(is_resource($lock) && flock($lock,LOCK_EX));
            try { test_assert_same(false,$provider->hasPublishedRecords($domain,$records)); }
            finally { flock($lock,LOCK_UN); fclose($lock); }

            file_put_contents($zone,"\n; outside edit\n",FILE_APPEND);
            test_assert_same(false,$provider->hasPublishedRecords($domain,$records));
            $provider->syncZone($domain,$records);
            $ok=false;
            test_assert_throws(fn()=>$provider->syncZone($domain,$records),RuntimeException::class);
            test_assert_same(false,$provider->hasPublishedRecords($domain,$records));
            test_assert_same(false,$provider->hasPublishedRecords($domain,$changed));
            $withoutReload=new BindAuthoritativeDnsService(['bind_reload_command'=>'']+$config);
            try {
                test_assert_same(false,$withoutReload->syncZone($domain,$records)['publication_confirmed']);
            } catch (RuntimeException $error) {
                test_assert_true(str_contains($error->getMessage(),'Configure the BIND reload command'));
            }
            test_assert_same(false,$withoutReload->hasPublishedRecords($domain,$records));
        } finally {
            foreach ([$zone,$zone.'.publication',$zone.'.lock',$zone.'.serial-attempt'] as $path) {
                if (is_file($path)) { unlink($path); }
            }
            if (is_dir($directory)) { rmdir($directory); }
        }
    },
];
