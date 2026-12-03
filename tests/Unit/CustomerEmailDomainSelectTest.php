<?php

declare(strict_types=1);

return [
    'mail address forms preselect only a unique saved primary and escape labels' => static function (): void {
        $render = static function (array $domains): string {
            $service = ['domains' => $domains];
            $emailDomainField = 'new-forwarder-domain';
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/partials/email-domain-select.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $older = ['id' => 21, 'domain_name' => 'older<fixture>.invalid', 'is_primary' => '1'];
        $newer = ['id' => 22, 'domain_name' => 'newer.example.invalid', 'is_primary' => 0];
        $html = $render([$newer, $older]);
        test_assert_true(str_contains($html, 'name="domain_id" required'));
        test_assert_true(str_contains($html, 'value="21" selected>older&lt;fixture&gt;.invalid (primary)'));
        test_assert_true(!str_contains($html, '<fixture>'));
        test_assert_same(1, substr_count($html, ' selected'));
        foreach ([[$newer], [array_replace($newer, ['is_primary' => true]), $older]] as $ambiguous) {
            $html = $render($ambiguous);
            test_assert_true(str_contains($html, 'value="" selected disabled>Choose a domain'));
            test_assert_same(1, substr_count($html, ' selected'));
        }
    },
];
