<?php

declare(strict_types=1);

use App\Services\OnboardingService;

$launchDomain = [
    'id' => 42, 'is_primary' => 1, 'domain_name' => 'orchard.example.test', 'status' => 'ssl_active',
    'dns_target' => '192.0.2.8', 'delegation_checked_at' => null, 'delegation_error' => null,
    'registrar_provider' => null, 'registrar_status' => null, 'expires_at' => null,
];
$renderLaunch = static function (array $changes, bool $showServiceInvoices = true, ?array $connectedDomains = null, mixed $publicContact = null) use ($launchDomain): DOMXPath {
    $publicSupportContact = \App\Services\PublicSupportContact::fromConfiguration($publicContact);
    $service = $changes + [
        'id' => 71, 'customer_id' => 7, 'name' => 'Orchard', 'service_type' => 'website_hosting',
        'product_name' => 'Website hosting', 'status' => 'active', 'billing_status' => 'paid',
        'storage_gb' => 5, 'email_accounts' => 0, 'builder_enabled' => 1, 'connection_workspace_available' => true,
        'website' => ['builder_enrolled' => 0, 'publish_status' => 'draft', 'pages' => [], 'site_path' => '/fixture/site'],
        'domains' => [$launchDomain], 'certificates' => [[
            'id' => 9, 'domain_id' => 42, 'common_name' => $launchDomain['domain_name'], 'status' => 'active',
            'provider' => 'acme-dns01-certbot', 'issued_at' => gmdate('Y-m-d H:i:s', time() - 3600),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 60 * 86400), 'last_error' => null,
        ]],
        'events' => [], 'backups' => [], 'child_services' => [], 'dns_nameservers' => [],
        'dns_records' => [], 'mailboxes' => [], 'mail_forwarders' => [],
    ];
    $onboarding = (new OnboardingService())->serviceChecklist($service);
    $domainSearch = $connectedDomains !== null ? 'other' : '';
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/customer/service-detail.php';
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . ob_get_contents(), LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    } finally {
        ob_end_clean();
    }
};

return [
    'assisted overview keeps domain and backup history without identity previews or unavailable actions' => static function () use ($renderLaunch): void {
        $record = ['website' => [
            'builder_enrolled' => 1, 'publish_status' => 'draft', 'pages' => [], 'site_path' => '/fixture/site',
            'recent_submissions' => [[
                'id' => 8, 'submitted_name' => 'Orchid fixture sender',
                'created_at' => '2026-12-12 12:00:00', 'page_title' => 'Private inquiry',
            ]],
        ]];
        $previous = $_SESSION ?? [];
        try {
            foreach ([false, true] as $assisted) {
                $_SESSION = $assisted ? [\App\Services\CustomerSupportGrants::SESSION_KEY => ['synthetic' => true]] : [];
                $view = $renderLaunch($record, !$assisted);
                test_assert_same(1, $view->query('//*[@id="backups"]')->length);
                test_assert_same(1, $view->query('//*[@id="domains"]')->length);
                test_assert_same(!$assisted, str_contains($view->evaluate('string(.)'), 'Orchid fixture sender'));
                test_assert_same(!$assisted, str_contains($view->evaluate('string(.)'), 'Private inquiry'));
                foreach (['domains', 'domains/search', 'domains/register', 'backups'] as $path) {
                    test_assert_same($assisted ? 0 : 1, $view->query('//form[@action="/services/71/' . $path . '"]')->length);
                }
                if ($assisted) {
                    test_assert_same(0, $view->query('//form[@method="post"]')->length);
                }
            }
        } finally {
            $_SESSION = $previous;
        }
    },
    'failed website setup offers a service reference without sending or suggesting a DNS switch' => static function () use ($renderLaunch): void {
        $session = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $service = ['domains' => [], 'dns_nameservers' => ['ns1.example.test'], 'name' => 'Private account name'];
            foreach (['failed', 'activation_failed', 'provisioning_failed'] as $status) {
                $view = $renderLaunch(['status' => $status] + $service);
                test_assert_same('Please check website service #71. Setup could not finish. What should I do next?',
                    $view->evaluate('string(//*[@id="website-setup-note"]//textarea[@readonly and not(@name)])'));
                test_assert_same(0, $view->query('//*[@id="website"]//form | //*[@id="site-dns-nameservers"]')->length);
                test_assert_same('/services/71', $view->evaluate('string(//*[@id="website"]//a[.="Check status"]/@href)'));
                test_assert_same(1, $view->query('//*[@id="primary-domain"]//details[not(@open)]//input[@id="attach-domain-name"]')->length);
                test_assert_same(1, $view->query('//*[@id="domain-registration"]')->length);
                $connected = $renderLaunch(['status' => $status, 'dns_nameservers' => ['ns1.example.test']]);
                test_assert_same(1, $connected->query('//*[@id="site-dns-nameservers"]')->length);
                test_assert_same(1, $connected->query('//*[@id="connected-domain-42"]')->length);
            }
            foreach (['pending', 'queued', 'provisioning', 'awaiting_payment', 'suspending', 'suspended', 'on_hold', 'reactivating'] as $status) {
                $waiting = $renderLaunch(['status' => $status] + $service);
                test_assert_same(0, $waiting->query('//*[@id="website-setup-note"] | //*[@id="site-dns-nameservers"]')->length);
                test_assert_same(1, $waiting->query('//*[@id="primary-domain"]//a[@href="#website"]')->length);
            }
            foreach (['active', 'runtime_ready'] as $status) {
                $ready = $renderLaunch(['status' => $status] + $service);
                test_assert_same(0, $ready->query('//*[@id="website-setup-note"]')->length);
                test_assert_same(1, $ready->query('//*[@id="site-dns-nameservers"]')->length);
            }
            $held = $renderLaunch(['status' => 'failed', 'parent_hold_service_id' => 9] + $service);
            test_assert_same(0, $held->query('//*[@id="website-setup-note"]')->length);
            foreach (['customer_support_session', 'admin_customer_preview'] as $key) {
                $_SESSION = [$key => ['id' => 19]];
                $view = $renderLaunch(['status' => 'failed'] + $service, false);
                test_assert_same(0, $view->query('//*[@id="website-setup-note"] | //*[@id="website"]//a[@href="/services/71"]')->length);
            }
        } finally {
            $_SESSION = $session;
        }
    },
    'failed setup exposes only an explicitly published address in the direct customer recovery flow' => static function () use ($renderLaunch): void {
        $previous = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $service = ['status' => 'provisioning_failed', 'domains' => [], 'name' => 'Private owner account'];
            $view = $renderLaunch($service, true, null, 'help+setup@example.invalid');
            test_assert_same(1, $view->query('//*[@id="website"]//a[@href="mailto:help%2Bsetup@example.invalid"]')->length);
            test_assert_same(0, $view->query('//*[@id="website"]//a[contains(@href,"?subject=") or contains(@href,"Private owner account") or contains(@href,"%2371")]')->length);
            test_assert_true(str_contains($view->evaluate('string(//*[@id="website"])'), 'Share the message below only if you choose to contact support.'));
            foreach ([null, 'help@example.invalid?subject=SYNTHETIC-PRIVATE'] as $bad) {
                $missing = $renderLaunch($service, true, null, $bad);
                test_assert_same(0, $missing->query('//*[@id="website"]//a[starts-with(@href,"mailto:")]')->length);
                test_assert_true(str_contains($missing->evaluate('string(//*[@id="website"])'), 'No public support email is listed here.'));
            }
            $held = $renderLaunch(['parent_hold_service_id' => 9] + $service, true, null, 'help+setup@example.invalid');
            test_assert_same(0, $held->query('//*[@id="website"]//a[starts-with(@href,"mailto:")]')->length);
            foreach (['customer_support_session', 'admin_customer_preview'] as $key) {
                $_SESSION = [$key => ['id' => 19]];
                $assisted = $renderLaunch($service, false, null, 'help+setup@example.invalid');
                test_assert_same(0, $assisted->query('//*[@id="website"]//a[starts-with(@href,"mailto:")]')->length);
            }
        } finally { $_SESSION = $previous; }
    },
    'website setup leads with one actionable status before the service facts and saved checklist' => static function () use ($renderLaunch): void {
        foreach ([
            'awaiting_payment' => ['Payment is needed', '/dashboard?invoice_service=71#invoices'],
            'queued' => ['Your website is being prepared', '/services/71'],
            'provisioning' => ['Your website is being prepared', '/services/71'],
            'runtime_ready' => ['Your website is not public yet', '#site-health'],
            'activation_failed' => ['Website setup needs attention', '#service-activity'],
        ] as $status => [$title, $href]) {
            $view = $renderLaunch(['status' => $status, 'billing_status' => $status === 'awaiting_payment' ? 'unpaid' : 'paid']);
            test_assert_same($title, $view->evaluate('string((//h2)[1])'));
            test_assert_same($href, $view->evaluate('string((//*[@id="website"]//a)[1]/@href)'));
            if (in_array($status, ['queued', 'provisioning'], true)) {
                test_assert_same('Check progress', $view->evaluate('string((//*[@id="website"]//a)[1])'));
                test_assert_same('#service-activity', $view->evaluate('string((//*[@id="website"]//a)[2]/@href)'));
            }
            test_assert_same(1, $view->query('//*[@id="website"]/following::dl[@aria-label="Service summary"]')->length);
            test_assert_same(1, $view->query('//*[@id="website"]/following::*[@id="site-health"]/ancestor::details[not(@open)]')->length);
            test_assert_same(0, $view->query('//*[@id="website"]//form | //*[@id="service-next-step-heading"]')->length);
            test_assert_same(0, $view->query('//*[@role="status"][contains(.,"not public yet")]')->length);
        }
        $support = $renderLaunch(['status' => 'awaiting_payment', 'billing_status' => 'unpaid'], false);
        test_assert_same(0, $support->query('//a[contains(@href,"invoice_service=")]')->length);
    },
    'website overview restores the exact primary domain through a filter and avoids duplicate attachment' => static function () use ($renderLaunch, $launchDomain): void {
        $other = array_replace($launchDomain, ['id' => 49, 'domain_name' => 'other.example.test', 'is_primary' => 0]);
        $primary = array_replace($launchDomain, ['delegation_error' => 'Expected nameservers not found.']);
        $view = $renderLaunch(['domains' => [$primary, $other]], true, [$other]);
        test_assert_same(0, $view->query('//*[@id="connected-domain-42"]')->length);
        foreach (['//header', '//*[@id="website"]', '//*[@id="primary-domain"]'] as $area) {
            test_assert_same(1, $view->query($area . '//a[@href="/services/71#connected-domain-42"]')->length);
        }
        test_assert_true(str_contains($view->evaluate('string(//*[@id="attach-domain-help"])'), 'makes it primary'));
        test_assert_same('attach-domain-help', $view->evaluate('string(//*[@id="attach-domain-name"]/@aria-describedby)'));
        foreach ([[$other], [$primary, array_replace($other, ['is_primary' => 1])]] as $domains) {
            $review = $renderLaunch(['domains' => $domains]);
            test_assert_same('/services/71#domains', $review->evaluate('string((//*[@id="website"]//a)[1]/@href)'));
            test_assert_same(0, $review->query('//*[@id="website"]//a[@href="#primary-domain" or contains(@href,"/connection")]')->length);
        }
    },
    'domain and HTTPS guidance survives a plan with unavailable Builder editing' => static function () use ($renderLaunch, $launchDomain): void {
        $disabled = ['builder_enabled' => 0, 'website' => ['builder_enrolled' => 1, 'publish_status' => 'draft']];
        $dns = $renderLaunch($disabled + ['domains' => [array_replace($launchDomain, ['status' => 'pending_dns'])]]);
        test_assert_same('/services/71#connected-domain-42', $dns->evaluate('string((//*[@id="website"]//a)[1]/@href)'));
        test_assert_same(0, $dns->query('//a[contains(@href, "/builder")]')->length);
        $https = $renderLaunch($disabled + ['certificates' => []]);
        test_assert_same('/services/71#ssl', $https->evaluate('string((//*[@id="website"]//a)[1]/@href)'));
        test_assert_same(0, $https->query('//*[@id="website"]//form')->length);
    },
    'website holds override earlier publication and onboarding actions without exposing the reason' => static function () use ($renderLaunch): void {
        $published = ['builder_enrolled' => 1, 'publish_status' => 'published', 'pages' => [], 'site_path' => '/fixture/site'];
        foreach ([
            ['status' => 'on_hold'], ['status' => 'suspending'], ['status' => 'reactivating'],
            ['suspension_reason' => 'PRIVATE_STAFF_NOTE'], ['suspension_reason' => "\t"],
            ['parent_hold_service_id' => 9, 'website' => $published],
        ] as $changes) {
            $view = $renderLaunch($changes);
            test_assert_same('#service-hold', $view->evaluate('string((//*[@id="website"]//a)[1]/@href)'));
            test_assert_same(1, $view->query('//*[@id="service-hold"][@tabindex="-1"]')->length);
            test_assert_same(0, $view->query('//*[@id="website"]//a[contains(@href,"/connection") or contains(@href,"/catalog")] | //*[@id="website"]//form')->length);
            test_assert_true(!str_contains($view->evaluate('string(/)'), 'PRIVATE_STAFF_NOTE'));
            test_assert_true(!str_contains($view->evaluate('string(//*[@id="site-health"])'), 'ready for launch tasks'));
            test_assert_same(0, $view->query('//*[@id="site-health"]//a[@href="/services/71/connection"]')->length);
            test_assert_same(1, $view->query('//*[@id="site-health"]//a[@href="/services/71/connection?history=1"]')->length);
        }
    },
    'active websites keep owner checks separate from saved hosting and optional email' => static function () use ($renderLaunch): void {
        $published = ['builder_enrolled' => 1, 'publish_status' => 'published', 'pages' => [], 'site_path' => '/fixture/site'];
        foreach ([[], ['website' => $published]] as $changes) {
            $view = $renderLaunch($changes);
            test_assert_same('/services/71/connection', $view->evaluate('string((//*[@id="website"]//a)[1]/@href)'));
            test_assert_same(0, $view->query('//*[@id="website"]//a[starts-with(@href,"https://")]')->length);
            $restricted = $renderLaunch($changes + ['connection_workspace_available' => false], false);
            test_assert_same(0, $restricted->query('//*[@id="website"]//a[contains(@href,"/connection")]')->length);
        }
        $view = $renderLaunch(['website' => $published]);
        test_assert_same(1, $view->query('//*[@id="website"]//details[not(@open)]//a[@href="/catalog?website=71"]')->length);
        $pending = $renderLaunch(['website' => $published, 'status' => 'runtime_ready']);
        test_assert_same('Your website is not public yet', $pending->evaluate('string((//h2)[1])'));
        test_assert_same(0, $pending->query('//*[@id="website"]//a[contains(@href,"/connection")]')->length);
    },
];
