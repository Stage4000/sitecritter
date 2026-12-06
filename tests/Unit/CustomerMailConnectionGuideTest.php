<?php

declare(strict_types=1);

return [
    'mail connection guide reuses the approved asset and leaves settings visible while collapsed' => static function (): void {
        $_SESSION = [];
        $service = ['id' => 12, 'customer_id' => 2, 'name' => 'Fixture email', 'service_type' => 'email_service',
            'product_name' => 'Email', 'status' => 'active', 'billing_status' => 'paid', 'storage_gb' => 1,
            'email_accounts' => 2, 'suspension_reason' => null, 'suspended_at' => null, 'website' => null,
            'mail_settings' => ['hostname' => 'mail.example.invalid', 'imap_port' => 993, 'pop_port' => 995,
                'smtp_port' => 465, 'security' => 'Synthetic TLS'], 'domains' => []];
        foreach (['backup_restores', 'backups', 'certificates', 'child_services', 'dns_nameservers',
            'dns_records', 'events', 'mailboxes', 'mail_forwarders', 'provisioning_steps'] as $key) {
            $service[$key] = [];
        }
        $onboarding = ['completed' => 0, 'total' => 1, 'progress' => 0, 'status_label' => 'Fixture', 'steps' => []];
        $render = static function (array $service, array $onboarding): string {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $html = $render($service, $onboarding);
        test_assert_true(preg_match('/<section[^>]+id="mail-connection"[^>]*>(.*?)<\/section>/s', $html, $section) === 1);
        test_assert_true(preg_match('/<details\s+class="border rounded bg-body text-body px-3 mt-3">\s*<summary[^>]*>Help: choose settings in your mail app<\/summary>/', $section[1]) === 1);
        [$settings, $guide] = explode('<details class="border rounded bg-body text-body px-3 mt-3">', $section[1], 2);
        test_assert_true(str_contains($settings, 'mail.example.invalid:993'));
        test_assert_true(str_contains($settings, 'mail.example.invalid:465'));
        test_assert_true(str_contains($settings, 'Synthetic TLS'));
        test_assert_true(str_contains($guide, 'src="/assets/scenes/sitecritter-workshop-red-v2-512.webp"'));
        test_assert_true(str_contains($guide, 'not your SiteCritter sign-in'));
        test_assert_true(str_contains($guide, 'Do not turn off security or share your password.'));
        test_assert_true(str_contains($guide, 'width="1536" height="1024" alt="" loading="lazy" decoding="async"'));
        test_assert_true(str_contains($guide, '1536.webp 1536w" sizes="180px"'));
        test_assert_true(!str_contains($guide, '<form') && !str_contains($guide, '<script'));
        test_assert_same(1, substr_count($html, 'Help: choose settings in your mail app'));
        $service['email_accounts'] = 0;
        test_assert_true(!str_contains($render($service, $onboarding), 'Help: choose settings in your mail app'));
    },
];
