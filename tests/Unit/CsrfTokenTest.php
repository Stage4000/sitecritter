<?php

declare(strict_types=1);

use App\Support\CsrfToken;

return [
    'Raw CSRF input rejects other types without changing an existing session token' => static function (): void {
        $session = $_SESSION ?? [];
        try {
            $_SESSION = [];
            test_assert_same(false, CsrfToken::verifyInput('proof'));
            test_assert_same([], $_SESSION);
            $_SESSION = ['_csrf_token' => 'proof'];
            foreach ([null, ['proof'], 1, true, '', 'wrong', new stdClass()] as $value) {
                test_assert_same(false, CsrfToken::verifyInput($value));
            }
            test_assert_same(true, CsrfToken::verifyInput('proof'));
            test_assert_same(['_csrf_token' => 'proof'], $_SESSION);
        } finally {
            $_SESSION = $session;
        }
    },
    'the typed CSRF verifier shares the legacy helper’s exact session token and never creates one on verification' => static function (): void {
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = [];
            test_assert_same(false, CsrfToken::verify('missing'));
            test_assert_true(!array_key_exists('_csrf_token', $_SESSION));
            $token = csrf_token();
            test_assert_same(true, CsrfToken::verify($token));
            test_assert_same(true, verify_csrf($token));
            test_assert_same(false, CsrfToken::verify('not-the-session-token'));
            test_assert_same(false, CsrfToken::verify(null));
            $_SESSION['_csrf_token'] = ['invalid fixture value'];
            test_assert_same(false, verify_csrf($token));
            test_assert_same(['invalid fixture value'], $_SESSION['_csrf_token']);
        } finally {
            $_SESSION = $prior;
        }
    },
];
