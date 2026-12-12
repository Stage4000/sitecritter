<?php

declare(strict_types=1);

use App\Services\BuilderFormEndpoint;

return [
    'builder form action and retry script share the validated platform base' => static function (): void {
        test_assert_same([
            'action' => 'https://platform.example.test:8443/base/forms/submit/20/74',
            'script' => 'https://platform.example.test:8443/base/assets/builder-form-attempt.js',
        ], BuilderFormEndpoint::fromPlatformUrl('https://platform.example.test:8443/base/', 20, '74'));
        test_assert_same(
            'http://localhost:8000/forms/submit/20/74',
            BuilderFormEndpoint::fromPlatformUrl('http://localhost:8000', '20', 74)['action'] ?? null,
        );
    },
    'builder form rejects incomplete platform configuration and noncanonical IDs' => static function (): void {
        foreach (['', '/local', 'platform.example.test', 'https://platform.example.test/?setup=1'] as $config) {
            test_assert_same(null, BuilderFormEndpoint::fromPlatformUrl($config, 20, 74));
        }
        foreach ([0, -1, null, '20/74', '074', '92233720368547758080'] as $id) {
            test_assert_same(null, BuilderFormEndpoint::fromPlatformUrl('https://platform.example.test', $id, 74));
            test_assert_same(null, BuilderFormEndpoint::fromPlatformUrl('https://platform.example.test', 20, $id));
        }
    },
    'builder form renders a non-submitting notice when a saved identifier is invalid' => static function (): void {
        require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
        $fixture = new Tests\Support\BuilderSocialLinksFixture();
        try {
            $service = new App\Services\BuilderService($fixture->application());
            $render = new ReflectionMethod($service, 'renderFormSectionHtml');
            $section = ['type' => 'form', 'enabled' => true, 'heading' => 'Synthetic contact'];
            $html = (string) $render->invoke($service, $section, ['id' => null], ['id' => 20], false);
            test_assert_true(str_contains($html, 'This contact form is not available right now.'));
            test_assert_true(str_contains($html, 'type="button" disabled'));
            test_assert_true(!str_contains($html, '<form ') && !str_contains($html, '<script '));
        } finally {
            $fixture->cleanup();
        }
    },
];
