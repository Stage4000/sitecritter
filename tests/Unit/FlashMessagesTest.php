<?php

declare(strict_types=1);

use App\Support\FlashMessages;

return [
    'flash messages are consumed once in their original order' => static function (): void {
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = ['unrelated' => 'keep'];
            FlashMessages::add('success', 'Saved.');
            FlashMessages::add('info', 'Review next.');
            test_assert_same([
                ['type' => 'success', 'message' => 'Saved.'],
                ['type' => 'info', 'message' => 'Review next.'],
            ], consume_flashes());
            test_assert_same([], FlashMessages::consume());
            test_assert_same(['unrelated' => 'keep'], $_SESSION);
        } finally {
            $_SESSION = $prior;
        }
    },
    'flash reads retain only valid records from older session data' => static function (): void {
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = ['_flashes' => 'old value', 'unrelated' => 7];
            test_assert_same([], FlashMessages::consume());
            $_SESSION['_flashes'] = [
                ['type' => 'info', 'message' => 'Retain this.', 'legacy' => true],
                ['type' => ['unexpected'], 'message' => 'Discard.'],
                ['type' => 'warning'],
                null,
            ];
            test_assert_same([['type' => 'info', 'message' => 'Retain this.']], FlashMessages::consume());
            test_assert_same(['unrelated' => 7], $_SESSION);
        } finally {
            $_SESSION = $prior;
        }
    },
];
