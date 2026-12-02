<?php
declare(strict_types=1);
return [
    'Forwarder directory only shows for multiple records and escapes both addresses' => static function (): void {
        $render = static function (array $forwarders): string {
            $service = ['mail_forwarders' => $forwarders];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/partials/forwarder-directory.php';
            return (string) ob_get_clean();
        };
        $first = ['id'=>7, 'source_address'=>'sales@example.test', 'destination_address'=>'<owner>@example.test'];
        $second = ['id'=>8, 'source_address'=>'<help>@example.test', 'destination_address'=>'staff@example.test'];
        test_assert_true(str_contains($render([]), 'No forwarders configured.'));
        test_assert_true(!str_contains($render([$first]), 'Forwarder directory'));
        $html = $render([$first, $second]);
        test_assert_true(str_contains($html, 'aria-label="Forwarder directory"'));
        test_assert_true(str_contains($html, 'href="#forwarder-address-8"'));
        test_assert_true(str_contains($html, 'id="forwarder-address-8" tabindex="-1"'));
        test_assert_true(str_contains($html, '&lt;help&gt;@example.test'));
        test_assert_true(str_contains($html, '&lt;owner&gt;@example.test'));
        test_assert_true(!str_contains($html, '<form') && !str_contains($html, 'mailto:'));
    },
];
