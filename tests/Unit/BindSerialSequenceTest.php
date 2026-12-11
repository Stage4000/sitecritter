<?php

declare(strict_types=1);

use App\Services\BindSerialSequence;

return [
    'SOA serial uses the prior or attempted sequence instead of a stalled or backward clock' => static function (): void {
        test_assert_same(101, BindSerialSequence::next(100, null, 20));
        test_assert_same(102, BindSerialSequence::next(100, 101, 20));
        test_assert_same(105, BindSerialSequence::next(104, 101, 100000));
        test_assert_same(103, BindSerialSequence::next(null, 102, 1));
        test_assert_same(8, BindSerialSequence::next(null, null, 4294967304));
    },
    'SOA serial advances across uint32 wrap without reusing an attempted value' => static function (): void {
        test_assert_same(0, BindSerialSequence::next(4294967295, 4294967295, 0));
        test_assert_same(1, BindSerialSequence::next(4294967295, 0, 0));
        test_assert_same(2, BindSerialSequence::next(1, 4294967295, 0));
    },
    'Ambiguous or invalid SOA serial pairs require recovery before publishing' => static function (): void {
        foreach ([[1,2147483649],[1,2147483648]] as [$a, $b]) {
            test_assert_throws(static fn () => BindSerialSequence::next($a, $b, 0), RuntimeException::class, 'require reconciliation');
        }
        test_assert_throws(static fn () => BindSerialSequence::next(4294967296, null, 0), RuntimeException::class, 'outside');
    },
];
