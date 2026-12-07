<?php

declare(strict_types=1);

use App\Services\BusinessEmailAddress;

return [
    'business inbox names preserve spelling and allow harmless casing and spaces' => static function (): void {
        foreach ([' A '=>'a', 'Support.Team-2'=>'support.team-2', 'a_b'=>'a_b',
            str_repeat('a', 64)=>str_repeat('a', 64)] as $input => $output) {
            test_assert_same($output, BusinessEmailAddress::localPart($input));
        }
    },
    'business inbox names refuse forms the native mail service cannot admit' => static function (): void {
        foreach (['', '  ', '.help', 'help.', '_help', 'help-', 'a..b', 'sales+help', 'ab cd', 'sam@example.test',
            "help\n", "help\0", "a\u{00A0}b", 'équipe', str_repeat('a', 65), ['help']] as $invalid) {
            test_assert_same(null, BusinessEmailAddress::localPart($invalid));
        }
    },
    'business email addresses require the exact managed ASCII host and bound the whole address' => static function (): void {
        test_assert_same('up-to.date@xn--caf-dma.example', BusinessEmailAddress::localAddress('up-to.date', 'xn--caf-dma.example'));
        foreach (['', 'local', 'EXAMPLE.test', 'foo..test', 'foo.test.', '-foo.test', str_repeat('x', 64) . '.example',
            implode('.', array_fill(0, 4, str_repeat('x', 62)))] as $invalid) {
            test_assert_same(null, BusinessEmailAddress::localAddress('help', $invalid));
        }
    },
];
