<?php

declare(strict_types=1);

use App\Services\BindZoneRenderer;

return [
    'Generated DNS SOA serial fits the unsigned 32-bit protocol field' => static function (): void {
        $renderer = new BindZoneRenderer();
        $before = time() % 4294967296;
        $zone = $renderer->render('pilot.invalid', [], ['ns.fixture.invalid']);
        $after = time() % 4294967296;
        test_assert_same(1, preg_match('/^    ([0-9]+) ; serial$/m', $zone, $parts));
        test_assert_true(in_array((int) $parts[1], [$before, $after], true)
            || ((int) $parts[1] > $before && (int) $parts[1] < $after));
        test_assert_true((int) $parts[1] <= 4294967295);
    },
    'Explicit DNS SOA serial preserves legal boundary values and rejects invalid ones' => static function (): void {
        $renderer = new BindZoneRenderer();
        foreach ([0, 2147483648, 4294967295] as $serial) {
            $zone = $renderer->render('pilot.invalid', [], ['ns.fixture.invalid'], serial: $serial);
            test_assert_true(str_contains($zone, '    ' . $serial . ' ; serial'));
        }
        foreach ([-1, 4294967296, 202612092205] as $serial) {
            test_assert_throws(static fn () => $renderer->render('pilot.invalid', [], ['ns.fixture.invalid'], serial: $serial),
                InvalidArgumentException::class, 'unsigned 32-bit');
        }
    },
];
