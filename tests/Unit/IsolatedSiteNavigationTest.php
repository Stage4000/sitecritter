<?php

declare(strict_types=1);

return [
    'isolated site navigation renders only its inputs without changing the caller' => static function (): void {
        $views = dirname(__DIR__, 2) . '/views/customer/partials';
        $service = ['id' => 17, 'service_type' => 'website_hosting', 'private_note' => 'not for navigation'];
        $canEdit = true;
        $authUser = ['roles' => ['customer'], 'name' => 'Private display name'];
        $workspaceSection = 'messages';
        $isolatedSiteNavigationSection = 'builder';
        $workspaceBuilderEditor = true;
        $message = ['id' => 23, 'body' => 'private message body'];
        $siteNavigationCurrent = 'caller value';
        ob_start();
        try {
            require $views . '/site-navigation-isolated.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(str_contains($html, 'href="/services/17/builder" aria-current="location"'));
        test_assert_true(str_contains($html, 'href="/services/17/forms"'));
        test_assert_true(!str_contains($html, 'private message body'));
        test_assert_true(!str_contains($html, 'Private display name'));
        test_assert_same('caller value', $siteNavigationCurrent);
        test_assert_same('messages', $workspaceSection);
    },
];
