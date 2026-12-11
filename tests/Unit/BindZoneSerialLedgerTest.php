<?php

declare(strict_types=1);

use App\Services\BindZoneRenderer;
use App\Services\BindZoneSerialLedger;

return [
    'BIND reservations advance from disk and survive rollback or a missing zone file' => static function (): void {
        $directory = sys_get_temp_dir().'/sc-managed-serial-'.bin2hex(random_bytes(8));
        mkdir($directory,0700);
        $zone = $directory.'/pilot.invalid.zone';
        $ledger = $zone.'.serial-attempt';
        try {
            $initial = (new BindZoneRenderer())->render('pilot.invalid', [], ['ns.fixture.invalid'], serial:2026120901);
            file_put_contents($zone,$initial);
            test_assert_same(2026120902,BindZoneSerialLedger::reserve($zone));
            test_assert_same("2026120902\n",file_get_contents($ledger));
            clearstatcache(true,$ledger);
            test_assert_same(0600,fileperms($ledger) & 0777);
            test_assert_same($initial,file_get_contents($zone));
            test_assert_same(2026120903,BindZoneSerialLedger::reserve($zone));
            unlink($zone);
            test_assert_same(2026120904,BindZoneSerialLedger::reserve($zone));
            test_assert_same("2026120904\n",file_get_contents($ledger));
            test_assert_same([],glob($directory.'/.soa-*'));
            file_put_contents($zone,"Unexpected SOA\n");
            test_assert_throws(static fn () => BindZoneSerialLedger::reserve($zone),RuntimeException::class,'requires review');
            test_assert_same("2026120904\n",file_get_contents($ledger));
            test_assert_same("Unexpected SOA\n",file_get_contents($zone));
            unlink($zone);
            file_put_contents($ledger,"invalid\n");
            test_assert_throws(static fn () => BindZoneSerialLedger::reserve($zone),RuntimeException::class,'requires review');
            test_assert_same("invalid\n",file_get_contents($ledger));
        } finally {
            foreach ([$zone,$ledger] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($directory);
        }
    },
];
