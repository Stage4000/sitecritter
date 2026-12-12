<?php

declare(strict_types=1);

return [
    'launch checklist keeps manual steps read-only and links to the selected site' => static function (): void {
        $service = ['id' => 317, 'service_type' => 'website_hosting'];
        $onboarding = ['steps' => []];
        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/partials/site-health.php';
        $markup = (string) ob_get_clean();

        test_assert_same(1, preg_match('~<details\b[^>]*>\s*(<summary class="health-manual-summary">Check your site before sharing it</summary>.*?)</details>~s', $markup, $match));
        $manual = $match[1];
        test_assert_true(str_contains($manual, '<summary class="health-manual-summary">Check your site before sharing it</summary>'));
        test_assert_true(str_contains($manual, 'SiteCritter does not run them or record the results here.'));
        test_assert_true(str_contains($manual, 'private browser window'));
        test_assert_true(str_contains($manual, 'security warning'));
        test_assert_true(str_contains($manual, 'not proof that a restore will work'));
        test_assert_true(!str_contains($manual, '<form') && !str_contains($manual, '<button'));
        preg_match_all('/href="([^"]+)"/', $manual, $links);
        test_assert_same(['/services/317#domains', '/services/317#ssl', '/services/317#website', '/services/317#backups'], $links[1]);
        test_assert_true(str_contains($markup, 'does not test your live site'));
        test_assert_true(str_contains($markup, 'Not verified here'));
    },
];
