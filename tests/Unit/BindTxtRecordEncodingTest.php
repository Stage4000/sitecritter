<?php

declare(strict_types=1);

use App\Services\BindZoneRenderer;
use App\Services\DnsRecordTemplatePolicy;

return [
    'BIND long DKIM is one TXT record with correctly sized concatenated segments' => static function (): void {
        $key = str_repeat('ABCdef012345+/==', 25);
        $records = (new DnsRecordTemplatePolicy())->requiredMailRecords('pilot.invalid', 'mail.fixture.invalid', '10.19.1.9', $key);
        $zone = (new BindZoneRenderer())->render('pilot.invalid', $records, ['ns.fixture.invalid'], serial: 2026120901);
        test_assert_same(1, preg_match_all('/^default\._domainkey 3600 IN TXT (.+)$/m', $zone, $rr));
        $expected = 'v=DKIM1; k=rsa; p=' . $key;
        test_assert_same('"' . substr($expected, 0, 255) . '" "' . substr($expected, 255) . '"', $rr[1][0]);
    },
    'BIND TXT chunking counts decoded bytes and escapes special octets without cutting an escaped literal' => static function (): void {
        $value = str_repeat('a', 254) . "\\\"\n\x00\x7f\xc3\xa9";
        $zone = (new BindZoneRenderer())->render('pilot.invalid', [['type'=>'TXT','host'=>'proof','value'=>$value]],
            ['ns.fixture.invalid'], serial: 2026120901);
        $expected = 'proof 3600 IN TXT "' . str_repeat('a',254) . "\\\\" . '" '
            . '"' . '\\"\\010\\000\\127\\195\\169' . '"';
        test_assert_true(str_contains($zone, $expected . "\n"));
    },
    'BIND TXT length boundaries preserve short records and avoid empty trailing segments' => static function (): void {
        $renderer = new BindZoneRenderer();
        foreach ([254,255,256,510] as $n) {
            $value = str_repeat('a', $n);
            $zone = $renderer->render('pilot.invalid', [['type'=>'TXT','host'=>'@','value'=>$value]], ['ns.fixture.invalid'], serial: 2026120901);
            $expected = implode(' ', array_map(static fn (string $s): string => '"' . $s . '"', str_split($value,255)));
            test_assert_true(str_contains($zone, "@ 3600 IN TXT " . $expected . "\n"));
        }
    },
];
