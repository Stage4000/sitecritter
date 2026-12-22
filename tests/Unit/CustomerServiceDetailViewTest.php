<?php

declare(strict_types=1);

return [
    'customer service detail shows platform nameserver delegation guidance' => static function (): void {
        $_SESSION = [];

        $service = [
            'id' => 10,
            'product_name' => 'Website Hosting',
            'name' => 'Starter Site',
            'service_type' => 'website_hosting',
            'status' => 'active',
            'billing_status' => 'paid',
            'storage_gb' => 5,
            'email_accounts' => 0,
            'suspension_reason' => null,
            'suspended_at' => null,
            'parent_service' => null,
            'website' => null,
            'backups' => [],
            'events' => [],
            'domains' => [],
            'dns_records' => [],
            'certificates' => [],
            'child_services' => [],
            'mailboxes' => [],
            'mail_forwarders' => [],
            'mail_settings' => [
                'hostname' => 'mail.example.test',
                'imap_port' => 993,
                'pop_port' => 995,
                'smtp_port' => 465,
                'security' => 'SSL/TLS',
            ],
            'dns_nameservers' => ['ns1.platform.test', 'ns2.platform.test'],
        ];
        $onboarding = [
            'completed' => 1,
            'total' => 4,
            'progress' => 25,
            'status_label' => 'Next step',
            'steps' => [
                [
                    'title' => 'Connect your domain',
                    'status' => 'action',
                    'description' => 'Attach your primary domain so visitors can reach the site.',
                    'action_label' => 'Attach domain',
                    'action_url' => '/services/10#primary-domain',
                ],
            ],
        ];

        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
        $output = (string) ob_get_clean();

        test_assert_true(str_contains($output, 'Launch checklist'));
        test_assert_true(str_contains($output, 'Delegation instructions'));
        test_assert_true(str_contains($output, 'ns1.platform.test'));
        test_assert_true(str_contains($output, 'ns2.platform.test'));
        test_assert_true(str_contains($output, 'A successful check lets you review SSL setup.'));
        test_assert_true(str_contains($output, 'Comparing lists here never requests a certificate.'));
        test_assert_true(str_contains($output, 'href="#ssl">Go to HTTPS'));
        test_assert_true(!str_contains($output, 'unlock SSL issuance automatically'));
        test_assert_same(true, str_contains($output, 'aria-label="Website navigation"'));
        foreach (['#primary-domain', '#domains', '#dns-records', '#ssl', '#backups', '#business-email'] as $section) {
            test_assert_true(str_contains($output, 'href="/services/10' . $section . '"'));
        }
        test_assert_same(false, str_contains($output, 'href="/services/10/builder"'));
        test_assert_same(false, str_contains($output, 'href="/services/10/forms"'));

        // An owner can keep an existing custom deployment on an active Builder-capable plan.
        $service['builder_enabled'] = 1;
        $service['domains'] = [['id'=>211,'is_primary'=>1,'domain_name'=>'owned.example.test','status'=>'active',
            'dns_target'=>'192.0.2.20','delegation_checked_at'=>null,'delegation_error'=>null,
            'registrar_provider'=>null,'registrar_status'=>null,'expires_at'=>null]];
        $service['connection_workspace_available'] = true;
        $renderCustom = static function (array $service) use ($onboarding): string {
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
            return (string) ob_get_clean();
        };
        $rawOutput = $renderCustom($service);
        test_assert_true(str_contains($rawOutput,'id="custom-website-operations-heading"'));
        test_assert_true(str_contains($rawOutput,'href="/services/10/connection">Check public website access'));
        test_assert_true(str_contains($rawOutput,'does not run checks or change your site'));
        test_assert_true(!str_contains($rawOutput,'/services/10/enroll-builder'));
        foreach ([['connection_workspace_available'=>false], ['parent_hold_service_id'=>9], ['domains'=>[]]] as $restriction) {
            $restricted = $renderCustom(array_replace($service,$restriction));
            test_assert_true(!str_contains($restricted,'>Check public website access'));
            test_assert_true(str_contains($restricted,'Review backup coverage'));
        }
        $service['website'] = ['builder_enrolled'=>0,'publish_status'=>'draft','site_path'=>'/fixture/existing','pages'=>[]];
        $savedWebsite = $renderCustom($service);
        test_assert_true(str_contains($savedWebsite, 'href="/services/10/connection">Check public website access'));
        test_assert_true(strpos($savedWebsite, 'id="custom-website-operations-heading"') < strpos($savedWebsite, 'Optional: use Builder'));
        test_assert_true(!str_contains($renderCustom(array_replace($service, ['parent_hold_service_id'=>9])), '/services/10/enroll-builder'));
        foreach (['awaiting_payment'=>'Payment is needed', 'runtime_ready'=>'Your website is not public yet'] as $status => $message) {
            $unfinished = $renderCustom(array_replace($service, ['status'=>$status]));
            test_assert_true(str_contains($unfinished, $message));
            test_assert_true(!str_contains($unfinished, 'id="custom-website-operations-heading"'));
            test_assert_true(!str_contains($unfinished, '/services/10/enroll-builder'));
        }
        $preparedEmail = $renderCustom(array_replace($service, ['service_type'=>'email_service', 'status'=>'runtime_ready']));
        test_assert_true(str_contains($preparedEmail, 'Your email service is not active yet.'));
        test_assert_true(str_contains($preparedEmail, 'mail delivery has not been confirmed'));
        test_assert_true(!str_contains($preparedEmail, 'Your website is not public yet.'));
        test_assert_true(!str_contains($preparedEmail, 'Hosting is prepared'));
        $service['domains'] = [];
        unset($service['connection_workspace_available']);
        $service['website'] = ['publish_status'=>'published','site_path'=>'/fixture/public','pages'=>[]];
        foreach ([[0, 1], [0, 0], [1, 1], [1, 0], [1, null]] as [$enabled, $enrolled]) {
            $service['builder_enabled'] = $enabled;
            unset($service['website']['builder_enrolled']);
            if ($enrolled !== null) {
                $service['website']['builder_enrolled'] = $enrolled;
            }
            ob_start();
            require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
            $output = (string) ob_get_clean();
            test_assert_same(1, preg_match('/<nav class="site-navigation"[^>]*>(.*?)<\/nav>/s', $output, $navigation));
            test_assert_same(2, substr_count($navigation[1], 'href="/services/10" aria-current="page"'));
            test_assert_true(str_contains($navigation[1], '<strong>Overview</strong>'));
            test_assert_true(str_contains($navigation[1], 'href="/services/10/forms"'));
            test_assert_true(str_contains($navigation[1], 'href="/services/10/forms/email-settings"'));
            foreach (['articles', 'forum', 'store/products', 'paid-access'] as $workspace) {
                test_assert_same(
                    $enabled === 1 && $enrolled === 1,
                    str_contains($navigation[1], 'href="/services/10/' . $workspace . '"')
                );
            }
            test_assert_same($enabled === 1 && $enrolled === 1, str_contains($output, '/services/10/builder'));
            test_assert_same($enrolled !== 1, str_contains($output, 'id="custom-website-operations-heading"'));
            if ($enrolled !== 1) {
                test_assert_true(str_contains($output, 'Builder isn’t required for a custom website.'));
                test_assert_true(str_contains($output, 'Review backup coverage'));
                test_assert_true(str_contains($output, 'does not provide file uploads or a database editor.'));
            }
            test_assert_same($enabled === 0 && $enrolled === 1, str_contains($output, 'Builder editing isn’t available on this plan.'));
            test_assert_same($enabled === 1 && $enrolled !== 1, str_contains($output, '/services/10/enroll-builder'));
            if ($enabled === 1 && $enrolled !== 1) {
                test_assert_true(str_contains($output, 'name="confirm_builder_enrollment"'));
                test_assert_true(str_contains($output, 'name="_csrf"'));
                test_assert_true(str_contains($output, 'not converted automatically'));
            }
        }
    },
    'saved DNS records preserve values, show explicit metadata and do not invent priority' => static function (): void {
        $parentId = 0;
        $service = ['id'=>10, 'dns_records' => [
            ['zone_name' => 'example.invalid', 'type' => 'TXT', 'host' => '_fixture',
                'value' => '<script>value  here</script>', 'ttl' => 300, 'priority' => null],
            ['zone_name' => 'example.invalid', 'type' => 'MX', 'host' => '@',
                'value' => 'mail.example.invalid', 'ttl' => null, 'priority' => 0],
        ]];
        ob_start();
        require dirname(__DIR__, 2) . '/views/customer/partials/saved-dns-records.php';
        $output = (string) ob_get_clean();
        test_assert_true(str_contains($output, '&lt;script&gt;value  here&lt;/script&gt;'));
        test_assert_true(!str_contains($output, '<script>'));
        test_assert_same(1, substr_count($output, '<dt>TTL</dt>'));
        test_assert_true(str_contains($output, '300 seconds'));
        test_assert_same(1, substr_count($output, '<dt>Priority</dt>'));
        test_assert_true(str_contains($output, '<dd class="mb-0">0</dd>'));
        test_assert_same(1, substr_count($output, '<form method="get"'));
        test_assert_true(!str_contains($output, 'method="post"'));
    },
];
