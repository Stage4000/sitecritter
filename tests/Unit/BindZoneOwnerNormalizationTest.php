<?php

declare(strict_types=1);

use App\Services\BindZoneRenderer;

return [
    'BIND preserves absolute in-zone record owners without appending the origin twice' => static function (): void {
        $zone = (new BindZoneRenderer())->render('pilot.invalid', [
            ['type'=>'A','host'=>' WWW.Pilot.Invalid. ','value'=>'10.1.1.1'],
            ['type'=>'A','host'=>'pilot.invalid.','value'=>'10.1.1.2'],
            ['type'=>'TXT','host'=>'default._domainkey','value'=>'public text'],
            ['type'=>'A','host'=>'*.pilot.invalid.','value'=>'10.1.1.3'],
        ], ['ns.fixture.internal'], serial: 2026120901);
        test_assert_true(str_contains($zone, "www.pilot.invalid. 3600 IN A 10.1.1.1\n"));
        test_assert_true(str_contains($zone, "@ 3600 IN A 10.1.1.2\n"));
        test_assert_true(str_contains($zone, "default._domainkey 3600 IN TXT \"public text\"\n"));
        test_assert_true(str_contains($zone, "*.pilot.invalid. 3600 IN A 10.1.1.3\n"));
    },
    'BIND refuses out-of-zone and malformed owners before constructing any usable zone result' => static function (): void {
        $r = new BindZoneRenderer();
        foreach (['other.invalid.', 'notpilot.invalid.', 'customer.pilot.invalid.example.', 'www..pilot.invalid.', '/', "broken\nname"] as $owner) {
            test_assert_throws(static fn () => $r->render('pilot.invalid', [['type'=>'A','host'=>$owner,'value'=>'10.1.1.1']],
                ['ns.fixture.internal'], serial: 2026120901), RuntimeException::class, 'record owner');
        }
    },
];
