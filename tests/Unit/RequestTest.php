<?php

declare(strict_types=1);

use App\Http\Request;

return [
    'request ip prefers the first forwarded-for address' => static function (): void {
        $request = new Request(
            'GET',
            '/',
            [],
            [],
            '',
            [
                'HTTP_X_FORWARDED_FOR' => '198.51.100.40, 203.0.113.2',
                'REMOTE_ADDR' => '10.0.0.1',
            ]
        );

        test_assert_same('198.51.100.40', $request->ip());
    },

    'request ip falls back to x-real-ip when forwarded-for is missing' => static function (): void {
        $request = new Request(
            'GET',
            '/',
            [],
            [],
            '',
            [
                'HTTP_X_REAL_IP' => '198.51.100.50',
                'REMOTE_ADDR' => '10.0.0.1',
            ]
        );

        test_assert_same('198.51.100.50', $request->ip());
    },

    'request ip falls back to remote address and unknown sentinel' => static function (): void {
        $request = new Request(
            'GET',
            '/',
            [],
            [],
            '',
            [
                'REMOTE_ADDR' => '203.0.113.10',
            ]
        );
        test_assert_same('203.0.113.10', $request->ip());

        $emptyRequest = new Request('GET', '/', [], [], '', []);
        test_assert_same('unknown', $emptyRequest->ip());
    },
];
