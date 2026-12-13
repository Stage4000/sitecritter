<?php

declare(strict_types=1);

return [
    'account entry keeps labeled fields and the same CSRF-protected form actions' => static function (): void {
        $_SESSION = [];
        foreach (['login' => 'current-password', 'register' => 'new-password'] as $route => $passwordHint) {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/auth/' . $route . '.php';
                $html = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            test_assert_true(str_contains($html, 'class="site-auth-form" method="post" action="/' . $route . '"'));
            test_assert_true(str_contains($html, 'name="_csrf"'));
            test_assert_true(str_contains($html, 'for="' . $route . '-email"'));
            test_assert_true(str_contains($html, 'id="' . $route . '-email" name="email"'));
            test_assert_true(str_contains($html, 'for="' . $route . '-password"'));
            test_assert_true(str_contains($html, 'id="' . $route . '-password" name="password" autocomplete="' . $passwordHint . '"'));
            if ($route === 'register') {
                test_assert_true(str_contains($html, 'aria-describedby="register-password-hint"'));
                test_assert_true(str_contains($html, 'id="register-password-hint">Use at least 10 characters.'));
            }
        }
    },
    'plan picker explains a blocked email add-on while leaving the hosting plan available' => static function (): void {
        $_SESSION = [];
        $plans = [
            ['id' => 1, 'name' => 'Starter Hosting', 'product_name' => 'Hosting', 'service_type' => 'website_hosting', 'price_monthly' => 12, 'storage_gb' => 5, 'builder_enabled' => 1],
            ['id' => 2, 'name' => 'Business Email', 'product_name' => 'Email', 'service_type' => 'email_service', 'price_monthly' => 5, 'storage_gb' => 2, 'email_accounts' => 1],
        ];
        $email_parent_services = [];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/catalog.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html, 'for="plan-2-hosting"'));
        test_assert_true(str_contains($html, 'id="plan-2-hosting" name="parent_service_id" aria-describedby="plan-2-help" disabled'));
        test_assert_true(str_contains($html, 'href="#plan-1">View a hosting plan'));
        test_assert_true(str_contains($html, 'href="/dashboard#services">check your existing services'));
        test_assert_same(1, preg_match_all('/<button\b[^>]*\btype="submit"[^>]*\sdisabled(?=\s|>)[^>]*>/i', $html));
        test_assert_true(str_contains($html, 'aria-describedby="plan-2-order-help" disabled'));
        test_assert_true(str_contains($html, 'aria-describedby="plan-1-order-help">'));
        test_assert_same(2, substr_count($html, 'method="post" action="/orders"'));
    },
    'plan picker preserves the eligible hosting ID and order form contract' => static function (): void {
        $_SESSION = [];
        $plans = [
            ['id' => 2, 'name' => 'Business Email', 'product_name' => 'Email', 'service_type' => 'email_service', 'price_monthly' => 5, 'storage_gb' => 2, 'email_accounts' => 1],
        ];
        $email_parent_services = [['id' => 19, 'name' => 'First & Second', 'plan_name' => 'Starter']];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/catalog.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html, 'for="plan-2-hosting"'));
        test_assert_true(str_contains($html, 'aria-describedby="plan-2-help"'));
        test_assert_true(str_contains($html, 'name="plan_id" value="2"'));
        test_assert_true(str_contains($html, 'name="_csrf"'));
        test_assert_true(str_contains($html, '<option value="19" selected>'));
        test_assert_true(str_contains($html, 'First &amp; Second'));
        test_assert_true(str_contains($html, 'Choose the website that should use this email add-on.'));
        test_assert_true(!str_contains($html, ' disabled'));
    },
];
