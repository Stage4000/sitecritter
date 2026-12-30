<?php

declare(strict_types=1);

use App\Services\CustomerSupportGrants;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'Only a direct customer gets website content links inside Builder' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        $session = $_SESSION ?? [];
        try {
            $context = $fixture->application()->builder()->pageForCustomerService(1, 10, $fixture->contactPageId);
            $render = static function (array $context, array $authUser): string {
                $mode = 'edit';
                extract($context, EXTR_SKIP);
                ob_start();
                try {
                    require dirname(__DIR__, 2) . '/views/customer/builder-page-form.php';
                    return (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
            };
            $customer = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
            $_SESSION = [];
            $direct = $render($context, $customer);
            test_assert_true(str_contains($direct, 'data-website-tools'));
            test_assert_true(str_contains($direct, 'data-inquiry-tools'));
            foreach (['forms', 'articles', 'store/products', 'forum', 'paid-access'] as $path) {
                test_assert_true(str_contains($direct, 'href="/services/10/' . $path . '" target="_blank" rel="noopener"'));
            }
            foreach ([
                [$customer + ['support_mode' => 'admin_switch'], []],
                [$customer, [CustomerSupportGrants::SESSION_KEY => ['customer_id' => 1]]],
                [$customer, ['admin_customer_preview' => ['customer_id' => 1]]],
                [['roles' => ['customer', 'admin']], []],
                [['roles' => ['customer', 'support_agent']], []],
                [['roles' => ['support']], []],
            ] as [$actor, $state]) {
                $_SESSION = $state;
                $html = $render($context, $actor);
                test_assert_true(str_contains($html, 'id="builder-page-identity"'));
                // The preview marker suppresses website destinations even if a
                // customer-shaped view still contains the canvas template.
                test_assert_same(isset($state['admin_customer_preview']), str_contains($html, 'data-canvas-dialog'));
                test_assert_true(!str_contains($html, 'data-website-tools'));
                test_assert_true(!str_contains($html, 'data-inquiry-tools'));
                test_assert_true(!str_contains($html, 'visual-content-note'));
            }
        } finally {
            $_SESSION = $session;
            $fixture->cleanup();
        }
    },
];
