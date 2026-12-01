<?php

declare(strict_types=1);

return [
    'website menus link to the same site launch checklist at both widths and do not claim live health' => static function (): void {
        $render = static function (string $file, string $serviceType): string {
            $service = ['id' => 317, 'service_type' => $serviceType];
            $authUser = ['roles' => ['customer']];
            $canEdit = false;
            $workspaceSection = 'messages';
            $onboarding = ['steps' => []];
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/partials/' . $file . '.php';
            return (string) ob_get_clean();
        };

        $link = 'href="/services/317#site-health">Launch checklist</a>';
        $hosting = $render('site-navigation', 'website_hosting');
        test_assert_same(2, substr_count($hosting, $link), 'Both the desktop and compact menus should link to the checklist.');
        test_assert_true(str_contains($hosting, 'href="/services/317/forms" aria-current="page">Messages</a>'));
        test_assert_true(!str_contains($hosting, 'href="/services/317/builder"'));
        test_assert_true(!str_contains($render('site-navigation', 'email_service'), '#site-health'));

        $health = $render('site-health', 'website_hosting');
        test_assert_true(str_contains($health, 'aria-labelledby="site-health-heading" id="site-health" tabindex="-1"'));
        test_assert_true(str_contains($health, '<h2 class="h5" id="site-health-heading">Launch checklist</h2>'));
        test_assert_true(str_contains($health, 'does not test your live site'));
        test_assert_true(str_contains($health, '/services/317#domains'));
        test_assert_true(str_contains($health, '/services/317#backups'));
    },
];
