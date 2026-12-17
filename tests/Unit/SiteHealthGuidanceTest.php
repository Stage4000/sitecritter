<?php
declare(strict_types=1);

use App\Services\SiteHealthChecklist;

return [
    'Launch guidance follows setup and targets only one primary domain' => static function (): void {
        $policy = new SiteHealthChecklist();
        $service = ['id' => 24, 'service_type' => 'website_hosting', 'status' => 'runtime_ready'];
        $domain = ['id' => 52, 'domain_name' => 'shop.example.test', 'is_primary' => true, 'status' => 'dns_ready'];
        foreach ([
            [['id' => '24-invalid'], null],
            [['service_type' => 'email'], null],
            [['status' => 'suspended'], null],
            [['status' => 'active', 'parent_hold_service_id' => 5], null],
            [['status' => 'awaiting_payment'], '/services/24#website'],
            [[], '/services/24#primary-domain'],
            [['domains' => [['is_primary' => false]]], '/services/24#domains'],
            [['domains' => [$domain, $domain]], '/services/24#domains'],
            [['domains' => [['id' => '52-extra'] + $domain]], '/services/24#domains'],
            [['domains' => [['domain_name' => 'shop.example.test/path'] + $domain]], '/services/24#domains'],
            [['domains' => [['status' => 'pending'] + $domain]], '/services/24#connected-domain-52'],
            [['domains' => [$domain]], '/services/24#website'],
            [['domains' => [$domain], 'status' => 'active'], '/services/24#ssl'],
        ] as [$change, $target]) {
            $step = $policy->suggestedStep($change + $service, null);
            test_assert_same($target, $step['action_url'] ?? null);
        }
    },
    'Launch guidance distinguishes absent, partial, old and expired checks for an authorized owner' => static function (): void {
        $policy = new SiteHealthChecklist();
        $service = ['id' => 24, 'service_type' => 'website_hosting', 'status' => 'active',
            'connection_workspace_available' => true, 'domains' => [[
                'id' => 52, 'is_primary' => true, 'domain_name' => 'shop.example.test', 'status' => 'active',
            ]]];
        $check = ['domainId' => 52, 'hostname' => 'shop.example.test', 'stale' => false,
            'dns' => 'passed', 'tls' => 'passed', 'content' => 'not_checked'];
        foreach ([
            [null, 'Check public access', 'verification file'],
            [['domainId' => 77] + $check, 'Check public access', 'verification file'],
            [['hostname' => 'old.example.test'] + $check, 'Check public access', 'verification file'],
            [$check, 'Refresh the connection check', 'verification file did not pass'],
            [['dns' => 'unavailable', 'tls' => 'not_checked'] + $check, 'Refresh the connection check', 'Public DNS did not pass'],
            [['tls' => 'unavailable'] + $check, 'Refresh the connection check', 'HTTPS did not pass'],
            [['stale' => true] + $check, 'Refresh the connection check', '15 minutes'],
            [['verificationExpired' => true] + $check, 'Refresh the connection check', 'new verification file'],
            [['tlsExpiryAttention' => true] + $check, 'Refresh the connection check', 'certificate'],
        ] as [$observation, $title, $reason]) {
            $step = $policy->suggestedStep($service, $observation);
            test_assert_same($title, $step['title']);
            test_assert_true(str_contains($step['description'], $reason));
            test_assert_same('/services/24/connection', $step['action_url']);
        }
        $service['connection_workspace_available'] = false;
        test_assert_same('/services/24#ssl', $policy->suggestedStep($service, $check)['action_url']);
    },
    'A mismatched certificate or failed delegation never produces a visitor shortcut' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-12-14T00:00:00Z');
        $service = ['id' => 24, 'service_type' => 'website_hosting', 'status' => 'active',
            'domains' => [['id' => 52, 'is_primary' => true, 'domain_name' => 'shop.example.test',
                'status' => 'ssl_active', 'delegation_checked_at' => '2026-12-13 23:40:00']],
            'certificates' => [['domain_id' => '52x', 'status' => 'active', 'common_name' => 'shop.example.test',
                'issued_at' => '2026-12-13 20:00:00', 'expires_at' => '2027-02-15 12:00:00', 'provider' => 'acme-dns01-certbot']]];
        test_assert_same(null, $policy->savedPublicAddress($service, $now));
        test_assert_same('No saved certificate', $policy->checks($service, $now)[1]['summary']);
        $service['certificates'][0]['domain_id'] = '52';
        test_assert_same('https://shop.example.test/', $policy->savedPublicAddress($service, $now));
        $service['domains'][0]['delegation_error'] = '0';
        test_assert_same(null, $policy->savedPublicAddress($service, $now));
        test_assert_same('pending', $policy->checks($service, $now)[0]['state']);
        test_assert_same('/services/24#connected-domain-52', $policy->suggestedStep($service, null)['action_url']);
    },
    'Launch summaries separate record age from live verification or current recovery coverage' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-12-14T00:00:00Z');
        $service = ['id' => 24, 'service_type' => 'website_hosting', 'status' => 'active',
            'website' => ['builder_enrolled' => 1, 'publish_status' => 'published', 'published_at' => '2026-12-13 23:00:00']];
        $checks = $policy->checks($service, $now);
        test_assert_same(['No connected domain', 'Primary domain needed', 'Saved 1 hour ago', 'No backup on record'],
            array_column($checks, 'summary'));
        test_assert_same(['', '', '', ''], array_column($checks, 'verified_at'));
        test_assert_same('unknown', $checks[2]['state']);
        test_assert_true(str_contains($checks[2]['description'], 'whether visitors see your selected release'));
        foreach (['failed' => 'failed', 'queued' => 'pending'] as $status => $state) {
            $service['backups'] = [['id' => 32, 'status' => $status],
                ['id' => 31, 'status' => 'completed', 'created_at' => '2026-12-13 22:55:00', 'completed_at' => '2026-12-13 23:00:00']];
            $check = $policy->checks($service, $now)[3];
            test_assert_same('Earlier completion 1 hour ago', $check['summary']);
            test_assert_same($state, $check['state']);
            test_assert_true(!isset($check['coverage_notice']));
            $custom = $policy->checks(['website' => null] + $service, $now)[3];
            test_assert_same($state, $custom['state']);
            test_assert_same('Separate copy needed', $custom['summary']);
            test_assert_true(str_contains($custom['coverage_notice'], 'files, uploads, or application database'));
            test_assert_same('/services/24?backup_reference=32#backup-record-32', $custom['action_url']);
        }
    },
];
