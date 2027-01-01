<?php

declare(strict_types=1);

use App\Services\PublicSupportContact;

return [
    'Public support uses only a deliberately published validated email and a bare mailto target' => static function (): void {
        $actual = PublicSupportContact::fromConfiguration('help+access@example.invalid');
        test_assert_same(['address' => 'help+access@example.invalid', 'href' => 'mailto:help%2Baccess@example.invalid'], $actual);
        foreach ([null, false, [], '', 'not an email', 'help@example.invalid?subject=secret',
            'help@example.invalid,other@example.invalid', "help@example.invalid\r\nBcc:other@example.invalid",
            ' help@example.invalid', 'help@example.invalid ', 'help%0d@example.invalid', 'javascript:alert(1)',
            str_repeat('a', 255) . '@example.invalid'] as $invalid) {
            test_assert_same(null, PublicSupportContact::fromConfiguration($invalid));
        }
    },
];
