<?php

declare(strict_types=1);

/** @param array<string, string> $errors */
function render_admin_customer_create_view(array $errors): string
{
    $name = '<script>Fixture & Sons</script>';
    $billingEmail = 'billing@example.test';
    $customerFormNonce = 'synthetic-nonce';
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/admin/customer-new.php';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

return [
    'customer creation keeps entered fields and focuses the first invalid control' => static function (): void {
        $html = render_admin_customer_create_view(['name' => 'Check the name.', 'billing_email' => 'Check the address.']);
        test_assert_same(1, substr_count($html, 'autofocus'));
        test_assert_true(preg_match('/<input id="customer-name"[^>]*autofocus aria-invalid="true" aria-describedby="customer-name-error"/', $html) === 1);
        test_assert_true(preg_match('/<input id="customer-billing-email"[^>]*aria-invalid="true" aria-describedby="customer-email-error"/', $html) === 1);
        test_assert_true(str_contains($html, 'value="&lt;script&gt;Fixture &amp; Sons&lt;/script&gt;"'));
        test_assert_true(!str_contains($html, '<script>Fixture & Sons</script>'));
        test_assert_true(str_contains($html, 'Your entered values are still here.'));
    },
    'customer creation focuses billing email when it is the only invalid control' => static function (): void {
        $html = render_admin_customer_create_view(['billing_email' => 'Check the address.']);
        test_assert_same(1, substr_count($html, 'autofocus'));
        test_assert_true(preg_match('/<input id="customer-billing-email"[^>]*autofocus aria-invalid="true" aria-describedby="customer-email-error"/', $html) === 1);
        test_assert_true(str_contains($html, 'No sign-in is created and no email is sent.'));
        test_assert_true(str_contains($html, 'This form does not order a plan, provision a service, or take payment.'));
    },
];
