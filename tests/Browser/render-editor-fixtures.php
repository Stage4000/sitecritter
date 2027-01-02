<?php

declare(strict_types=1);

use Tests\Support\BuilderSocialLinksFixture;

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderMediaFixture.php';

$directory = $argv[1] ?? '';
if ($directory === '' || (!is_dir($directory) && !mkdir($directory, 0700, true))) {
    throw new RuntimeException('Provide a writable disposable fixture output directory.');
}

$fixture = new BuilderSocialLinksFixture();
try {
    $builder = $fixture->application()->builder();
    foreach (['edit', 'create'] as $mode) {
        $context = $mode === 'edit'
            ? $builder->pageForCustomerService(1, 10, $fixture->homePageId)
            : $builder->createPageDraftForCustomerService(1, 10);
        // Exercise the selected-template query parameter without any provider call.
        $context['selected_template_page_id'] = $mode === 'create' ? 17 : 0;
        $context['selected_template_page'] = null;
        $html = (static function (array $context, string $mode): string {
            extract($context, EXTR_SKIP);
            $_SESSION = ['_csrf_token' => 'synthetic-browser-token'];
            $pixabay = ['enabled' => true, 'query' => '', 'error' => null, 'results' => [[
                'url' => 'https://images.example.test/synthetic.jpg',
                'preview_url' => 'https://images.example.test/preview.jpg',
                'tags' => 'Synthetic fixture', 'user' => 'Fixture',
                'page_url' => 'https://images.example.test/photo',
            ]]];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/builder-page-form.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        })($context, $mode);
        if (file_put_contents($directory . '/' . $mode . '.html', '<!doctype html><meta charset="utf-8">' . $html) === false) {
            throw new RuntimeException('Could not write rendered editor fixture.');
        }
    }
    $app = builder_draft_controller_application($fixture);
    file_put_contents($directory . '/settings.html', '<!doctype html><meta charset="utf-8">' . $fixture->settingsHtml($builder->websiteForCustomerService(1, 10)));
    $pageFilterContext = $builder->websiteForCustomerService(1, 10);
    $pageFilterContext['website']['pages'] = array_map(static fn (array $page): array => $page + [
        'current_revision_id' => 100 + $page['id'], 'published_revision_id' => null,
        'is_homepage' => 0, 'is_published' => 0, 'updated_at' => '2026-12-01 01:02:03',
    ], [
        ['id' => 21, 'title' => 'Home gallery', 'slug' => 'home', 'quality_report' => ['errors' => ['Missing heading'], 'warnings' => ['Shorten <strong>title</strong>']]],
        ['id' => 22, 'title' => 'Photo gallery', 'slug' => 'photos', 'quality_report' => ['errors' => [], 'warnings' => ['Image crop']]],
        ['id' => 23, 'title' => 'Contact', 'slug' => 'contact', 'quality_report' => ['errors' => [], 'warnings' => []]],
    ]);
    $pageFilterContext['website']['quality_summary'] = ['blocking_pages' => 1, 'errors' => 1, 'warnings' => 2];
    file_put_contents($directory . '/builder-page-filters.html', '<!doctype html><meta charset="utf-8">' . $fixture->settingsHtml($pageFilterContext));
    foreach (['settings-failed', 'settings-storage-failed'] as $failure) {
        if ($failure === 'settings-storage-failed') {
            $app->db()->pdo()->exec("CREATE TRIGGER reject_settings BEFORE UPDATE ON websites BEGIN SELECT RAISE(ABORT, 'PRIVATE-STORAGE-DETAIL'); END");
        }
        $response = builder_draft_request($app, '/services/10/builder/settings', [
            '_csrf' => 'synthetic-browser-token', 'website_name' => $failure === 'settings-failed' ? '' : 'Unconfirmed settings',
            'footer_text' => '</textarea><script>window.settingsLeaked=true</script>',
            'default_seo_description' => 'Retained settings SEO.', 'business_address' => 'Retained settings address.',
            'business_name' => '', 'social_links' => 'Public | https://social.example.test/profile', 'smtp_password' => 'SECRET-SMTP',
        ]);
        test_assert_same($failure === 'settings-failed' ? 422 : 503, $response['status']);
        file_put_contents($directory . '/' . $failure . '.html', $response['body']);
        if ($failure === 'settings-storage-failed') {
            $app->db()->pdo()->exec('DROP TRIGGER reject_settings');
        }
    }
    foreach (['edit', 'create'] as $mode) {
        foreach (['failed', 'storage-failed'] as $failure) {
            $path = '/services/10/builder/pages' . ($mode === 'edit' ? '/' . $fixture->contactPageId : '');
            if ($failure === 'storage-failed') {
                $app->db()->pdo()->exec("CREATE TRIGGER reject_revision BEFORE INSERT ON website_page_revisions BEGIN SELECT RAISE(ABORT, 'PRIVATE-SQL-DETAILS'); END");
            }
            $response = builder_draft_request($app, $path, [
                '_csrf' => 'synthetic-browser-token', 'title' => 'Retained ' . $mode,
                'slug' => $failure === 'failed' ? '/' : '/storage-failure',
                'hero_heading' => 'Retained hero', 'hero_body' => '</textarea><script>window.leaked=true</script>',
                'seo_title' => 'Retained SEO', 'form_heading' => 'Retained contact heading',
            ]);
            test_assert_same($failure === 'failed' ? 422 : 503, $response['status']);
            file_put_contents($directory . '/' . $mode . '-' . $failure . '.html', $response['body']);
            if ($failure === 'storage-failed') {
                $app->db()->pdo()->exec('DROP TRIGGER reject_revision');
            }
        }
    }
} finally {
    $fixture->cleanup();
}
with_builder_media_fixture(static function ($fixture) use ($directory): void {
    $outputs = builder_media_outputs($fixture);
    file_put_contents($directory . '/media-preview.html', $outputs['preview']);
    file_put_contents($directory . '/media-published.html', $outputs['published']);
});
echo 'Rendered synthetic editor and media fixtures from the real builder views.' . PHP_EOL;
foreach (['profile', 'profile-failed'] as $mode) {
    $html = (static function(string $mode): string {
        $_SESSION = ['_csrf_token' => 'synthetic-profile-browser-token'];
        $profile = ['user_id' => 1, 'customer_id' => 1, 'full_name' => 'Synthetic Owner', 'company_name' => 'Synthetic Business',
            'email' => 'owner@example.invalid', 'billing_email' => 'billing@example.invalid'];
        $values = ['full_name' => 'Synthetic Owner', 'company_name' => 'Synthetic Business'];
        $form_version = str_repeat('a', 64); $errors = [];
        $unsaved = $mode === 'profile-failed'; $message = $unsaved ? 'Saving could not be confirmed.' : '';
        ob_start();
        try { require dirname(__DIR__, 2) . '/views/customer/profile.php'; return (string) ob_get_contents(); }
        finally { ob_end_clean(); }
    })($mode);
    file_put_contents($directory . '/' . $mode . '.html', $html);
}

$billingHtml = (static function (): string {
    $_SESSION = ['_csrf_token' => 'synthetic-billing-browser-token'];
    $services = $subscriptions = $notifications = [];
    $stripe_checkout_enabled = true;
    $invoices = [
        ['id' => 201, 'status' => 'unpaid', 'order_type' => 'initial', 'total_amount' => '19.00',
            'due_at' => '2026-12-02', 'billed_service_id' => 10, 'billed_service_name' => 'Studio <North>'],
        ['id' => 202, 'status' => 'paid', 'order_type' => 'renewal', 'total_amount' => '39.00',
            'due_at' => '2026-12-02', 'paid_at' => '2026-12-01', 'billed_service_id' => 11, 'billed_service_name' => 'Workshop mail'],
        ['id' => 203, 'status' => 'unpaid', 'order_type' => 'renewal', 'total_amount' => '29.00',
            'due_at' => '2026-12-02', 'billed_service_id' => null, 'billed_service_name' => null],
    ];
    ob_start();
    try { require dirname(__DIR__, 2) . '/views/customer/dashboard.php'; return (string) ob_get_contents(); }
    finally { ob_end_clean(); }
})();
file_put_contents($directory . '/billing-context.html', $billingHtml);
