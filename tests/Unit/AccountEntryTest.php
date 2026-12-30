<?php
declare(strict_types=1);

use App\View\ViewScope;

// Render the native fallback with the same named inputs used by the application.
$accountEntry = static function (string $template, array $input): array {
    $scope = new ViewScope($template, $input);
    $session = $_SESSION ?? [];
    $_SESSION = ['_csrf_token' => 'synthetic-account-entry'];
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/' . $template . '.php';
        $html = (string) ob_get_contents();
    } finally {
        ob_end_clean();
        $_SESSION = $session;
    }
    $document = new DOMDocument();
    $before = libxml_use_internal_errors(true);
    try {
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($before);
    }
    return [$html, new DOMXPath($document)];
};

return [
    'Unavailable email recovery offers sign-in and support with no form or implied delivery' => static function () use ($accountEntry): void {
        [$html, $xpath] = $accountEntry('auth/forgot-password', ['recovery_available' => false]);
        test_assert_same(0, $xpath->query('//form | //input')->length);
        test_assert_same(1, $xpath->query('//a[@href="/login"]')->length);
        test_assert_true(str_contains($html, 'Email recovery is unavailable'));
        test_assert_true(!str_contains($html, 'Send reset link'));
    },
    'Published support contact remains accessible in the unavailable recovery state without a form or reset link' => static function () use ($accountEntry): void {
        $contact = \App\Services\PublicSupportContact::fromConfiguration('help+access@example.invalid');
        [$html, $xpath] = $accountEntry('auth/forgot-password', ['recovery_available' => false, 'publicSupportContact' => $contact]);
        test_assert_same(1, $xpath->query('//a[@href="mailto:help%2Baccess@example.invalid"]')->length);
        test_assert_same(0, $xpath->query('//form | //input')->length);
        test_assert_true(str_contains($html, 'Don’t share your password or reset link.'));
        test_assert_true(!str_contains($html, '?subject='));
    },
    'Unavailable reset offers the configured help address without exposing the supplied reset token' => static function () use ($accountEntry): void {
        $contact = \App\Services\PublicSupportContact::fromConfiguration('help+access@example.invalid');
        [$html, $xpath] = $accountEntry('auth/reset-password', [
            'reset_valid' => false,
            'reset_unavailable' => true,
            'reset_token' => 'SYNTHETIC-UNAVAILABLE-TOKEN',
            'publicSupportContact' => $contact,
        ]);
        test_assert_same(1, $xpath->query('//a[@href="mailto:help%2Baccess@example.invalid"]')->length);
        test_assert_same(0, $xpath->query('//form | //input')->length);
        test_assert_same(1, $xpath->query('//a[@href="/login"]')->length);
        test_assert_true(!str_contains($html, 'SYNTHETIC-UNAVAILABLE-TOKEN'));
        test_assert_true(!str_contains($html, '?subject='));
        [$missing] = $accountEntry('auth/reset-password', ['reset_valid' => false, 'reset_unavailable' => true]);
        test_assert_true(str_contains($missing, 'No public support email is listed here.'));
    },
    'Expired reset removes all credential inputs, discards the reset token and escapes server errors' => static function () use ($accountEntry): void {
        [$html, $xpath] = $accountEntry('auth/reset-password', [
            'reset_valid' => false,
            'reset_token' => 'SYNTHETIC-EXPIRED-TOKEN',
            'reset_error' => 'Expired <em>reset</em> link',
        ]);
        test_assert_same(0, $xpath->query('//form | //input | //em | //*[@data-auth-password-toggle]')->length);
        test_assert_true(!str_contains($html, 'SYNTHETIC-EXPIRED-TOKEN'));
        test_assert_same('Expired <em>reset</em> link', trim($xpath->evaluate('string(//*[@role="alert"])')));
        test_assert_same(1, $xpath->query('//a[@href="/forgot-password"]')->length);
        test_assert_same(1, $xpath->query('//a[@href="/login"]')->length);
    },
    'A retryable reset keeps the one-time token only in the form and never refills credentials' => static function () use ($accountEntry): void {
        [$html, $xpath] = $accountEntry('auth/reset-password', [
            'reset_valid' => true,
            'reset_token' => 'SYNTHETIC-VALID-TOKEN',
            'reset_error' => 'Try again.',
        ]);
        test_assert_same(1, substr_count($html, 'SYNTHETIC-VALID-TOKEN'));
        $form = '//form[@method="post" and @action="/reset-password"]';
        test_assert_same(1, $xpath->query($form . '//input[@type="hidden" and @name="token" and @value="SYNTHETIC-VALID-TOKEN"]')->length);
        test_assert_same(1, $xpath->query($form . '//input[@name="_csrf"]')->length);
        test_assert_same(2, $xpath->query($form . '//input[@type="password" and @required and @autocomplete="new-password" and @minlength="12" and not(@value)]')->length);
        test_assert_same(2, $xpath->query($form . '//button[@type="button" and @hidden and @data-auth-password-toggle]')->length);
        test_assert_same(1, $xpath->query($form . '//button[@type="submit"]')->length);
    },
];
