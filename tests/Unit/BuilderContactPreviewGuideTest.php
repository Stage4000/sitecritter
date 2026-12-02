<?php

declare(strict_types=1);

use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'Builder contact preview guide is optional and separate from both editor modes' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $builder = $fixture->application()->builder();
            foreach ([
                ['create', null, true],
                ['edit', null, true],
                ['edit', [], false],
                ['edit', [['id' => 'missing-layout']], false],
            ] as [$mode, $overridePresets, $hasTarget]) {
                $context = $mode === 'edit'
                    ? $builder->pageForCustomerService(1, 10, $fixture->contactPageId)
                    : $builder->createPageDraftForCustomerService(1, 10);
                if ($overridePresets !== null) {
                    $context['preview_viewports'] = $overridePresets;
                }
                $render = static function (array $context, string $mode): string {
                    extract($context, EXTR_SKIP);
                    ob_start();
                    try {
                        require dirname(__DIR__, 2) . '/views/customer/builder-page-form.php';
                        return (string) ob_get_contents();
                    } finally {
                        ob_end_clean();
                    }
                };
                $html = $render($context, $mode);
                test_assert_same(1, substr_count($html, 'data-contact-preview-guide'));
                test_assert_true(preg_match('~<details[^>]+data-contact-preview-guide>(.*?)</details>~s', $html, $section) === 1);
                test_assert_true(str_contains($section[1], 'do not create a Messages inbox record or send an email alert'));
                test_assert_true(str_contains($section[1], 'does not change the live page until you publish'));
                test_assert_same($hasTarget, str_contains($section[1], 'href="#section-preview"'));
                test_assert_same(!$hasTarget, str_contains($section[1], 'Preview at the top of this page'));
                test_assert_true(str_contains($section[1], 'sitecritter-guide-mascot.webp" width="48" height="48" alt=""'));
                test_assert_true(!str_contains($section[1], '<button') && !str_contains($section[1], '<input'));
                test_assert_same($hasTarget, str_contains($html, 'id="section-preview"'));
                test_assert_true(str_contains($html, 'id="builder-save-button"'));
            }
        } finally {
            $fixture->cleanup();
        }
    },
];
