<?php
declare(strict_types=1);

use App\Services\SiteHealthChecklist;
use App\Services\BackupRecoveryScope;

return [
    'Domain setup waits for hosting but saved records stay available' => static function (): void {
        $policy = new SiteHealthChecklist();
        $site = ['service_type' => 'website_hosting'];
        foreach (['pending', 'awaiting_payment', 'queued', 'provisioning', 'failed', 'provisioning_failed',
            'activation_failed', 'suspending', 'suspended', 'reactivating', 'on_hold'] as $status) {
            $service = $site + ['status' => $status];
            test_assert_true($policy->deferDomainSetup($service, false));
            test_assert_true(!$policy->deferDomainSetup($service, true));
        }
        foreach (['active', 'runtime_ready'] as $status) {
            $ready = $site + ['status' => $status];
            test_assert_true(!$policy->deferDomainSetup($ready, false));
            foreach (['parent_hold_service_id' => 11, 'suspension_reason' => 'Review'] as $key => $value) {
                test_assert_true($policy->deferDomainSetup($ready + [$key => $value], false));
                test_assert_true(!$policy->deferDomainSetup($ready + [$key => $value], true));
            }
        }
    },
    'Launch checklist warns from the exact saved primary certificate within thirty days' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $service = ['id'=>11, 'service_type'=>'website_hosting', 'domains'=>[
            ['id'=>2, 'is_primary'=>true, 'domain_name'=>'first.example.test'],
            ['id'=>3, 'is_primary'=>false, 'domain_name'=>'other.example.test'],
        ]];
        $certificate = ['id'=>51, 'domain_id'=>2, 'status'=>'active', 'provider'=>'acme-dns01-certbot',
            'common_name'=>'first.example.test', 'issued_at'=>'2026-10-09 12:00:00', 'expires_at'=>'2026-12-16 12:00:00'];
        $service['certificates'] = [$certificate];
        $https = $policy->checks($service, $now)[1];
        test_assert_same('expiring soon', $https['state']);
        test_assert_same('', $https['verified_at']);
        test_assert_same('2026-10-09 12:00:00 UTC', $https['recorded_at']);
        test_assert_true(str_contains($https['description'], '2026-12-16 12:00 UTC'));
        test_assert_same('Review certificate renewal', $https['action_label']);
        test_assert_same('/services/11#saved-certificate-51', $https['action_url']);
        foreach ([
            [['expires_at'=>'2026-12-16 12:00:01'], 'stale'],
            [['expires_at'=>'2026-11-16 12:00:00'], 'failed'],
            [['expires_at'=>'not a date'], 'unknown'],
            [['issued_at'=>'2026-11-16 12:00:01'], 'unknown'],
            [['common_name'=>'other.example.test'], 'unknown'],
            [['domain_id'=>3], 'unknown'],
            [['provider'=>'internal-simulated'], 'unknown'],
            [['status'=>'pending'], 'pending'],
            [['last_error'=>'internal failure'], 'failed'],
        ] as [$change, $state]) {
            $service['certificates'] = [array_replace($certificate, $change)];
            test_assert_same($state, $policy->checks($service, $now)[1]['state']);
        }
    },
    'HTTPS launch status does not borrow a failure or waiting state from an outdated hostname' => static function (): void {
        $now = new DateTimeImmutable('2026-12-09T07:00:00Z');
        $service = ['id'=>11,'service_type'=>'website_hosting','status'=>'active',
            'domains'=>[['id'=>2,'is_primary'=>true,'domain_name'=>'current.example.test','status'=>'ssl_active']]];
        $policy = new SiteHealthChecklist();
        foreach ([
            ['status'=>'active','expires_at'=>'2026-12-08 07:00:00'],
            ['status'=>'failed','last_error'=>'SYNTHETIC_OLD_CERTIFICATE_DETAIL'],
            ['status'=>'pending'],
        ] as $state) {
            $certificate = $state + ['id'=>51,'domain_id'=>2,'common_name'=>'former.example.test',
                'provider'=>'acme-dns01-certbot','issued_at'=>'2026-12-01 01:00:00'];
            $service['certificates'] = [$certificate];
            $https = $policy->checks($service,$now)[1];
            test_assert_same('unknown',$https['state']);
            test_assert_same('',$https['recorded_at']);
            test_assert_same('/services/11#ssl',$https['action_url']);
            test_assert_true(str_contains($https['description'],'does not match the current primary domain'));
            $service['certificates'][0]['common_name'] = 'current.example.test';
            test_assert_same($state['status'] === 'active' ? 'failed' : $state['status'],$policy->checks($service,$now)[1]['state']);
        }
    },
    'Managed short certificate notice follows the configured policy without assigning a false launch blocker' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $service = ['id'=>11,'service_type'=>'website_hosting','status'=>'active','domains'=>[
            ['id'=>2,'is_primary'=>true,'domain_name'=>'first.example.test','status'=>'ssl_active'],
        ]];
        $certificate = ['id'=>51,'domain_id'=>2,'status'=>'active','provider'=>'acme-dns01-certbot',
            'common_name'=>'first.example.test','issued_at'=>'2026-10-27 12:00:00','expires_at'=>'2026-12-11 12:00:00'];
        $service['certificates'] = [$certificate];
        $auto = $policy->checks($service,$now,'auto')[1];
        test_assert_same('recorded',$auto['state']);
        test_assert_same('View saved certificate',$auto['action_label']);
        test_assert_same('/services/11#saved-certificate-51',$auto['action_url']);
        test_assert_same('',$auto['verified_at']);
        test_assert_true(str_contains($auto['description'],'2026-12-11 12:00 UTC'));
        test_assert_true(str_contains($auto['description'],'has not opened yet'));
        $open = $policy->checks($service,$now,26)[1];
        test_assert_same('recorded',$open['state']);
        test_assert_true(str_contains($open['description'],'window is open'));
        $prepared = $policy->checks(array_replace($service,['status'=>'runtime_ready']),$now,26)[1];
        test_assert_same('recorded',$prepared['state']);
        test_assert_true(str_contains($prepared['description'],'window is open'));
        $fixed = $policy->checks($service,$now,'10')[1];
        test_assert_true(str_contains($fixed['description'],'has not opened yet'));
        test_assert_same('expiring soon',$policy->checks($service,$now)[1]['state']);
        test_assert_same('expiring soon',$policy->checks($service+['parent_hold_service_id'=>100],$now,'auto')[1]['state']);
        $short = array_replace($certificate,['issued_at'=>'2026-11-16 12:00:00','expires_at'=>'2026-12-16 12:00:00']);
        $service['certificates'] = [$short];
        test_assert_true(str_contains($policy->checks($service,$now,'auto')[1]['description'],'has not opened yet'));
        test_assert_true(str_contains($policy->checks($service,$now->modify('+20 days'),'auto')[1]['description'],'window is open'));
        test_assert_same('expiring soon',$policy->checks($service,$now->modify('+29 days'),'auto')[1]['state']);
        test_assert_same('failed',$policy->checks($service,$now->modify('+30 days'),'auto')[1]['state']);
        $service['certificates'] = [$certificate+['last_error'=>'PRIVATE_ACME_OUTPUT']];
        $failed = $policy->checks($service,$now,'auto')[1];
        test_assert_same('failed',$failed['state']);
        test_assert_true(!str_contains($failed['description'],'PRIVATE_ACME_OUTPUT'));
    },
    'A saved delivery hold takes priority over the configured automatic renewal window' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $service = ['id'=>11, 'service_type'=>'website_hosting', 'status'=>'active',
            'domains'=>[['id'=>2,'is_primary'=>true,'domain_name'=>'first.example.test','status'=>'ssl_active']],
            'certificates'=>[['id'=>51,'domain_id'=>2,'status'=>'active','provider'=>'acme-dns01-certbot',
                'common_name'=>'first.example.test','issued_at'=>'2026-10-27 12:00:00','expires_at'=>'2026-12-11 12:00:00']]];
        foreach (['auto', 26] as $window) {
            foreach ([
                ['suspension_reason'=>' PRIVATE_RENEWAL_HOLD '],
                ['parent_hold_service_id'=>10],
                ['status'=>'suspending'], ['status'=>'suspended'], ['status'=>'on_hold'], ['status'=>'reactivating'],
            ] as $change) {
                $https = $policy->checks(array_replace($service, $change), $now, $window)[1];
                test_assert_same('expiring soon', $https['state']);
                test_assert_same('/services/11#saved-certificate-51', $https['action_url']);
                test_assert_same('', $https['verified_at']);
                test_assert_true(str_contains($https['description'], 'Website delivery is on hold'));
                test_assert_true(!str_contains($https['description'], 'renewal window'));
                test_assert_true(!str_contains($https['description'], 'PRIVATE_RENEWAL_HOLD'));
            }
            test_assert_same('recorded', $policy->checks($service + ['suspension_reason'=>"   "], $now, $window)[1]['state']);
        }
    },
    'A saved HTTPS record does not imply automatic renewal while the primary domain is not ready' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $domain = ['id'=>2,'is_primary'=>true,'domain_name'=>'first.example.test'];
        $service = ['id'=>11,'service_type'=>'website_hosting','status'=>'active','domains'=>[$domain],
            'certificates'=>[['id'=>51,'domain_id'=>2,'status'=>'active','provider'=>'acme-dns01-certbot',
                'common_name'=>'first.example.test','issued_at'=>'2026-10-27 12:00:00','expires_at'=>'2026-12-11 12:00:00']]];
        foreach (['pending_dns','active',null] as $status) {
            $service['domains'] = [$domain + ['status'=>$status]];
            $https = $policy->checks($service,$now,26)[1];
            test_assert_same('expiring soon',$https['state']);
            test_assert_same('/services/11#saved-certificate-51',$https['action_url']);
            test_assert_true(str_contains($https['description'],'Review the primary domain setup'));
            test_assert_true(!str_contains($https['description'],'renewal window'));
        }
        $service['domains'] = [$domain + ['status'=>'dns_ready']];
        test_assert_same('recorded',$policy->checks($service,$now,26)[1]['state']);
    },
    'Site health never promotes missing malformed future or unverified data to healthy' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $service = ['id' => 10];
        foreach ($policy->checks($service, $now) as $check) {
            test_assert_same('unknown', $check['state']);
            test_assert_true(str_starts_with($check['action_url'], '/services/10#'));
            test_assert_same('', $check['verified_at']);
        }
        foreach ([null, '', 'tomorrow', '2026-02-30 12:00:00', '2027-01-01 00:00:00'] as $time) {
            $service['domains'] = [['id'=>2,'is_primary'=>1,'status'=>'active','delegation_checked_at'=>$time]];
            $service['certificates'] = [['domain_id'=>2,'status'=>'active','issued_at'=>$time,'provider'=>'internal-simulated']];
            $service['website'] = ['publish_status'=>'published','published_at'=>$time];
            $service['backups'] = [['status'=>'completed','completed_at'=>$time]];
            test_assert_same(['unknown','unknown','unknown','unknown'], array_column($policy->checks($service,$now),'state'));
        }
    },
    'Site health links domain setup directly only when there are no connected domains' => static function (): void {
        $health = new SiteHealthChecklist();
        $service = ['id'=>29, 'domains'=>[]];
        $check = $health->checks($service)[0];
        test_assert_same('unknown', $check['state']);
        test_assert_same('Connect a domain', $check['action_label']);
        test_assert_same('/services/29#primary-domain', $check['action_url']);
        test_assert_true(str_contains($check['description'], 'a domain you already own'));

        $service['domains'] = [['id'=>2, 'is_primary'=>0, 'status'=>'pending_dns']];
        $check = $health->checks($service)[0];
        test_assert_same('/services/29#domains', $check['action_url']);
        test_assert_true(str_contains($check['description'], 'no primary domain is on record'));

        $service['domains'][0]['is_primary'] = 1;
        $check = $health->checks($service)[0];
        test_assert_same('/services/29#domains', $check['action_url']);
        test_assert_same('Review domain setup', $check['action_label']);
    },
    'Site health does not attribute DNS or HTTPS records to an arbitrary primary domain' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $first = ['id'=>2, 'is_primary'=>true, 'status'=>'active', 'delegation_checked_at'=>'2026-11-14 11:00:00'];
        $second = ['id'=>3, 'is_primary'=>'1', 'status'=>'active', 'delegation_checked_at'=>'2026-11-16 11:00:00'];
        $service = ['id'=>21, 'domains'=>[$first,$second], 'certificates'=>[
            ['domain_id'=>2, 'status'=>'failed', 'issued_at'=>'2026-11-14 11:00:00'],
            ['domain_id'=>3, 'status'=>'pending'],
        ]];
        foreach ([[$first,$second],[$second,$first]] as $domains) {
            $service['domains'] = $domains;
            [$dns,$https] = $policy->checks($service,$now);
            test_assert_same('pending',$dns['state']);
            test_assert_same('unknown',$https['state']);
            test_assert_same('',$dns['recorded_at']);
            test_assert_same('',$https['recorded_at']);
            test_assert_same('/services/21#domains',$dns['action_url']);
            test_assert_true(str_contains($dns['description'], 'More than one primary domain'));
        }
        $second['is_primary'] = '0';
        $service['domains'] = [$second,$first];
        [$dns,$https] = $policy->checks($service,$now);
        test_assert_same('stale',$dns['state']);
        test_assert_same('failed',$https['state']);
    },
    'Website HTTPS checklist sends missing primary prerequisites to the same service domain setup' => static function (): void {
        $policy = new SiteHealthChecklist();
        $service = ['id'=>21, 'service_type'=>'website_hosting', 'certificates'=>[
            ['id'=>91, 'domain_id'=>7, 'status'=>'failed'],
        ]];
        $first = ['id'=>7, 'is_primary'=>false, 'domain_name'=>'other.example.test'];
        $second = ['id'=>8, 'is_primary'=>true, 'domain_name'=>'new.example.test'];
        foreach ([[[], 'Set up a domain for HTTPS', '#primary-domain', 'Connect a domain before'],
            [[$first], 'Review the primary domain for HTTPS', '#domains', 'Choose one primary domain before'],
            [[['is_primary'=>true] + $first, $second], 'Review the primary domain for HTTPS', '#domains', 'single primary domain']]
            as [$domains, $label, $anchor, $explanation]) {
            $service['domains'] = $domains;
            $https = $policy->checks($service)[1];
            test_assert_same('unknown', $https['state']);
            test_assert_same('Primary domain needed', $https['summary']);
            test_assert_same('', $https['recorded_at']);
            test_assert_same($label, $https['action_label']);
            test_assert_same('/services/21' . $anchor, $https['action_url']);
            test_assert_true(str_contains($https['description'], $explanation));
            test_assert_true(str_contains($https['description'], 'does not mean HTTPS is down'));
        }
        $service['service_type'] = 'domain';
        $service['domains'] = [];
        $https = $policy->checks($service)[1];
        test_assert_same('Review SSL details', $https['action_label']);
        test_assert_same('/services/21#ssl', $https['action_url']);
    },
    'Website launch actions open only the exact usable records from their current service' => static function (): void {
        $policy = new SiteHealthChecklist();
        $service = ['id'=>21, 'service_type'=>'website_hosting', 'domains'=>[
            ['id'=>7, 'is_primary'=>0], ['id'=>'2', 'is_primary'=>1,'domain_name'=>'current.example.test'],
        ], 'certificates'=>[
            ['id'=>99, 'domain_id'=>7, 'status'=>'active'],
            ['id'=>70, 'domain_id'=>'02x', 'status'=>'pending'],
            ['id'=>'32', 'domain_id'=>2, 'status'=>'failed','common_name'=>'current.example.test'],
        ]];
        [$dns, $cert] = $policy->checks($service);
        test_assert_same('/services/21#connected-domain-2', $dns['action_url']);
        test_assert_same('/services/21#saved-certificate-32', $cert['action_url']);
        $service['certificates'][2]['id'] = '32?x=1';
        test_assert_same('/services/21#ssl', $policy->checks($service)[1]['action_url']);
        $service['domains'][0]['is_primary'] = 1;
        [$dns, $cert] = $policy->checks($service);
        test_assert_same('/services/21#domains', $dns['action_url']);
        test_assert_same('/services/21#domains', $cert['action_url']);
        $service['domains'] = [['id'=>'2x','is_primary'=>1]];
        [$dns, $cert] = $policy->checks($service);
        test_assert_same('/services/21#domains', $dns['action_url']);
        test_assert_same('/services/21#ssl', $cert['action_url']);
    },
    'Site health distinguishes stale records pending work failures and real primary domain selection' => static function (): void {
        $policy = new SiteHealthChecklist();$now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $service = ['id'=>21,'domains'=>[
            ['id'=>7,'is_primary'=>0,'status'=>'active','delegation_checked_at'=>'2026-11-16 11:00:00'],
            ['id'=>2,'is_primary'=>1,'status'=>'active','delegation_checked_at'=>'2026-11-14 11:00:00']],
            'certificates'=>[['domain_id'=>7,'status'=>'active'],['domain_id'=>2,'status'=>'pending']],
            'website'=>['publish_status'=>'failed'], 'backups'=>[['status'=>'running']]];
        $checks=$policy->checks($service,$now);
        test_assert_same(['stale','pending','failed','pending'],array_column($checks,'state'));
        test_assert_same('2026-11-14 11:00:00 UTC',$checks[0]['recorded_at']);
        test_assert_same('Last delegation check',$checks[0]['record_label']);
        test_assert_same('',$checks[0]['verified_at']);
        $service['domains'][1]['delegation_checked_at']='2026-11-16 11:00:00';
        $matched = $policy->checks($service, $now)[0];
        test_assert_same('unknown', $matched['state']);
        test_assert_same('', $matched['verified_at']);
        test_assert_true(str_contains($matched['description'], 'returned the expected nameservers'));
        test_assert_true(str_contains($matched['description'], 'did not verify your registrar settings or check every nameserver directly'));
        $service['domains'][1]['delegation_error']='Provider error: secret diagnostic';
        $service['certificates'][1]=['domain_id'=>2,'status'=>'active','last_error'=>'secret'];
        $service['backups']=[['status'=>'failed','last_error'=>'secret']];
        $checks=$policy->checks($service,$now);
        test_assert_same(['pending','failed','failed','failed'],array_column($checks,'state'));
        test_assert_true(!str_contains(json_encode($checks),'secret'));
        foreach($checks as $check){test_assert_true(str_starts_with($check['action_url'],'/services/21#'));}
    },
    'A custom hosting website does not inherit Builder draft failure or withdrawal statuses' => static function (): void {
        $health = new SiteHealthChecklist();
        $service = ['id'=>23,'service_type'=>'website_hosting','status'=>'active','builder_enabled'=>1,
            'website'=>['id'=>3,'builder_enrolled'=>0,'published_at'=>'2026-11-16 10:00:00'],
            'backups'=>[['status'=>'failed']]];
        foreach (['draft','failed','unpublished','published'] as $staleBuilderState) {
            $service['website']['publish_status'] = $staleBuilderState;
            $checks = $health->checks($service);
            test_assert_same('Website delivery', $checks[2]['title']);
            test_assert_same('unknown', $checks[2]['state']);
            test_assert_same('', $checks[2]['recorded_at']);
            test_assert_same('/services/23#website', $checks[2]['action_url']);
            test_assert_same('Review hosting setup', $checks[2]['action_label']);
            test_assert_true(str_contains($checks[2]['description'], 'do not need to publish in Builder'));
            test_assert_same('failed', $checks[3]['state']);
        }
        // An enrolled website can lose plan access without losing its publication history.
        $service['builder_enabled'] = 0;
        $service['website']['builder_enrolled'] = '1';
        $service['website']['publish_status'] = 'failed';
        $checks = $health->checks($service);
        test_assert_same('Publish state', $checks[2]['title']);
        test_assert_same('failed', $checks[2]['state']);
        test_assert_same('/services/23#website', $checks[2]['action_url']);
    },
    'Prepared prepaid custom hosting is pending without inventing Builder publication or backup coverage' => static function (): void {
        $health = new SiteHealthChecklist();
        $service = ['id'=>39,'service_type'=>'website_hosting','status'=>'runtime_ready','builder_enabled'=>1,
            'events'=>[['event_type'=>'raw_hosting_prepaid']]];
        $checks = $health->checks($service);
        test_assert_same('Website delivery', $checks[2]['title']);
        test_assert_same('pending', $checks[2]['state']);
        test_assert_same('', $checks[2]['verified_at']);
        test_assert_same('/services/39#website', $checks[2]['action_url']);
        test_assert_true(str_contains($checks[2]['description'], 'not public yet'));
        test_assert_same('not covered', $checks[3]['state']);
        test_assert_same(null, $health->savedPublicAddress($service));

        $ordinary = array_replace($service,['events'=>[]]);
        test_assert_same('Publish state', $health->checks($ordinary)[2]['title']);
        $ambiguous = array_replace($service,['events'=>array_merge($service['events'], $service['events'])]);
        test_assert_same('Publish state', $health->checks($ambiguous)[2]['title']);
        $enrolled = array_replace($service,['website'=>['id'=>390,'builder_enrolled'=>1,'publish_status'=>'draft']]);
        test_assert_same('Publish state', $health->checks($enrolled)[2]['title']);
        test_assert_same('/services/39/builder#builder-pages', $health->checks($enrolled)[2]['action_url']);
    },
    'Launch checklist opens saved Builder pages only for actionable publication states and enrolled access' => static function (): void {
        $health = new SiteHealthChecklist();
        $service = ['id'=>29,'service_type'=>'website_hosting','status'=>'active','builder_enabled'=>1,
            'website'=>['id'=>3,'builder_enrolled'=>1,'published_at'=>null]];
        foreach (['draft','failed','unpublished','publishing','queued','published','unrecognized'] as $state) {
            $service['website']['publish_status'] = $state;
            $check = $health->checks($service)[2];
            $actionable = in_array($state, ['draft','failed','unpublished'], true);
            test_assert_same('/services/29' . ($actionable ? '/builder#builder-pages' : '#website'), $check['action_url']);
            test_assert_same($actionable ? 'Review pages in Builder' : 'Review website details', $check['action_label']);
            test_assert_same('', $check['verified_at']);
        }
        $service['website']['publish_status'] = 'failed';
        $service['builder_enabled'] = 0;
        test_assert_same('/services/29#website', $health->checks($service)[2]['action_url']);
        $service['builder_enabled'] = 1;
        $service['website']['builder_enrolled'] = 0;
        $check = $health->checks($service)[2];
        test_assert_same('Website delivery', $check['title']);
        test_assert_same('/services/29#website', $check['action_url']);
    },
    'Site health records DNS checks and withdrawal without implying verified delivery' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $service = ['id' => 10, 'domains' => [[
            'id' => 2, 'is_primary' => 1, 'status' => 'active', 'delegation_error' => 'private diagnostic',
            'delegation_checked_at' => '2026-11-15 11:59:59',
        ]], 'website' => ['publish_status' => 'unpublished', 'published_at' => '2026-11-16 10:00:00']];
        $checks = $policy->checks($service, $now);
        test_assert_same('stale', $checks[0]['state']);
        test_assert_same('', $checks[0]['verified_at']);
        test_assert_true(str_contains($checks[0]['description'], 'did not confirm the expected nameservers'));
        test_assert_true(!str_contains($checks[0]['description'], 'private diagnostic'));
        test_assert_same('withdrawn', $checks[2]['state']);
        test_assert_same('', $checks[2]['verified_at']);
        test_assert_same('2026-11-16 10:00:00 UTC', $checks[2]['recorded_at']);
        test_assert_same('Withdrawal recorded', $checks[2]['record_label']);

        $service['domains'][0]['delegation_checked_at'] = '2026-11-16 10:00:00';
        $service['domains'][0]['delegation_error'] = null;
        $checked = $policy->checks($service, $now)[0];
        test_assert_same('unknown', $checked['state']);
        test_assert_same('2026-11-16 10:00:00 UTC', $checked['recorded_at']);
        test_assert_same('', $checked['verified_at']);
    },
    'A recent Builder backup cannot mark a custom site as covered' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $backup = ['status' => 'completed', 'completed_at' => '2026-11-16 11:00:00', 'created_at'=>'2026-11-13 06:00:00', 'storage_path' => '/private/synthetic', 'size_bytes'=>100,
            'content_summary' => ['has_website' => true, 'coverage' => BackupRecoveryScope::coverage(true),
                'integrity' => ['sha256' => str_repeat('a', 64), 'size_bytes' => 100]]];
        $service = ['id' => 23, 'service_type' => 'website_hosting', 'status' => 'active',
            'website' => ['builder_enrolled' => 0], 'backups' => [$backup]];
        $check = $policy->checks($service, $now)[3];
        test_assert_same('not covered', $check['state']);
        test_assert_true(str_contains($check['description'], 'confirm you have a separate copy and a way to restore it'));
        test_assert_same('2026-11-16 11:00:00 UTC', $check['recorded_at']);
        test_assert_same('/services/23#backups', $check['action_url']);
        test_assert_same('', $check['verified_at']);

        $service['backups'] = [['status' => 'running'], $backup];
        $check = $policy->checks($service, $now)[3];
        test_assert_same('pending', $check['state']);
        test_assert_true(str_contains($check['description'], 'do not protect this custom website'));

        $service['backups'] = [$backup];
        $service['website']['builder_enrolled'] = 1;
        test_assert_same('healthy', $policy->checks($service, $now)[3]['state']);
    },
    'Website health links to the exact backup behind its status without leaking private error detail' => static function (): void {
        $health = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $old = ['id'=>18, 'status'=>'completed', 'completed_at'=>'2026-11-16 10:00:00', 'created_at'=>'2026-11-13 06:00:00'];
        $old['storage_path'] = '/synthetic/earlier-backup';
        $old['size_bytes'] = 123;
        $old['content_summary'] = ['has_website'=>true, 'coverage'=>BackupRecoveryScope::coverage(true),
            'integrity'=>['sha256'=>str_repeat('a', 64), 'size_bytes'=>123]];
        $service = ['id'=>29, 'service_type'=>'website_hosting', 'website'=>['builder_enrolled'=>1], 'backups'=>[$old]];
        foreach ([
            [['id'=>19, 'status'=>'failed', 'last_error'=>'PRIVATE_BACKUP_PATH'], 'failed', 19],
            [['id'=>'20', 'status'=>'running'], 'pending', 20],
            [['id'=>21, 'status'=>'retired'], 'unknown', 21],
            [['id'=>22, 'status'=>'completed', 'completed_at'=>'invalid'], 'unknown', 22],
            [['id'=>'../other', 'status'=>'failed'], 'failed', null],
        ] as [$new, $status, $reference]) {
            $service['backups'] = [$new, $old];
            $check = $health->checks($service, $now)[3];
            test_assert_same($status, $check['state']);
            test_assert_same('2026-11-16 10:00:00 UTC', $check['recorded_at']);
            test_assert_same('', $check['verified_at']);
            test_assert_true(!str_contains($check['description'], 'PRIVATE_BACKUP_PATH'));
            test_assert_same($reference === null ? 'Review backups' : 'Review backup #' . $reference, $check['action_label']);
            test_assert_same($reference === null ? '/services/29#backups'
                : '/services/29?backup_reference=' . $reference . '#backup-record-' . $reference, $check['action_url']);
        }
        $service['backups'] = [$old];
        $check = $health->checks($service, $now)[3];
        test_assert_same('healthy', $check['state']);
        test_assert_same('/services/29?backup_reference=18#backup-record-18', $check['action_url']);
        $service['website']['builder_enrolled'] = 0;
        test_assert_same('/services/29#backups', $health->checks($service, $now)[3]['action_url']);
    },
    'Site health exposes backup age and limited recorded coverage without claiming a verified restore' => static function (): void {
        $policy=new SiteHealthChecklist();$now=new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $backup=['status'=>'completed','completed_at'=>'2026-11-16 10:00:00', 'created_at'=>'2026-11-13 06:00:00','storage_path'=>'/private/synthetic','size_bytes'=>123,
            'content_summary'=>['has_website'=>true,'coverage'=>BackupRecoveryScope::coverage(true),
                'integrity'=>['sha256'=>str_repeat('a',64),'size_bytes'=>123]]];
        $service=['id'=>10,'backups'=>[$backup]];
        $check=$policy->checks($service,$now)[3];test_assert_same('healthy',$check['state']);
        test_assert_same('2026-11-16 10:00:00 UTC',$check['recorded_at']);
        test_assert_true(str_contains($check['description'],BackupRecoveryScope::DESCRIPTION));
        test_assert_true(str_contains($check['description'],'excludes checked releases and their redirect rules'));
        test_assert_true(str_contains($check['description'],'not been reverified'));
        foreach ([null, '  '] as $invalidPath) {
            $service['backups'][0]['storage_path'] = $invalidPath;
            test_assert_same('unknown', $policy->checks($service, $now)[3]['state']);
        }
        $service['backups'][0]=$backup;$service['backups'][0]['completed_at']='2026-11-14 11:59:59';
        test_assert_same('stale',$policy->checks($service,$now)[3]['state']);
        $service['backups']=[['status'=>'queued'], $backup];test_assert_same('pending',$policy->checks($service,$now)[3]['state']);
        test_assert_same('2026-11-16 10:00:00 UTC',$policy->checks($service,$now)[3]['recorded_at']);
    },
    'Site health offers an earlier scoped copy only when its own completion and metadata are usable' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $older = ['id'=>1, 'status'=>'completed', 'completed_at'=>'2026-11-16 10:00:00', 'created_at'=>'2026-11-13 06:00:00', 'storage_path'=>'/private/synthetic','size_bytes'=>123,
            'content_summary'=>['has_website'=>true, 'coverage'=>BackupRecoveryScope::coverage(true),
                'integrity'=>['sha256'=>str_repeat('a',64), 'size_bytes'=>123]]];
        $service = ['id'=>10, 'service_type'=>'website_hosting', 'status'=>'active', 'website'=>['builder_enrolled'=>1],
            'backups'=>[['id'=>3, 'status'=>'failed'], $older]];
        foreach (['failed'=>'failed', 'queued'=>'pending', 'completed'=>'unknown'] as $status => $expected) {
            $service['backups'][0]['status'] = $status;
            $check = $policy->checks($service, $now)[3];
            test_assert_same($expected, $check['state']);
            test_assert_same('/services/10?backup_reference=3#backup-record-3', $check['action_url']);
            test_assert_same('/services/10?backup_reference=1#backup-record-1', $check['earlier_copy_url']);
            test_assert_same('Review earlier completed backup #1', $check['earlier_copy_label']);
        }
        $service['backups'][1]['content_summary'] = [];
        test_assert_true(!isset($policy->checks($service, $now)[3]['earlier_copy_url']));
        $service['backups'] = [$older];
        test_assert_true(!isset($policy->checks($service, $now)[3]['earlier_copy_url']));
        $service['website']['builder_enrolled'] = 0;
        $service['backups'] = [['id'=>3, 'status'=>'failed'], $older];
        test_assert_true(!isset($policy->checks($service, $now)[3]['earlier_copy_url']));
    },
    'Site health rejects a completion that predates its own backup request' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $older = ['id'=>1, 'status'=>'completed', 'created_at'=>'2026-11-16 07:00:00',
            'completed_at'=>'2026-11-16 08:00:00', 'storage_path'=>'/private/old', 'size_bytes'=>123,
            'content_summary'=>['has_website'=>true, 'coverage'=>BackupRecoveryScope::coverage(true),
                'integrity'=>['sha256'=>str_repeat('a', 64), 'size_bytes'=>123]]];
        $newer = array_replace($older, ['id'=>2, 'created_at'=>'2026-11-16 10:00:00',
            'completed_at'=>'2026-11-16 09:00:00']);
        $service = ['id'=>10, 'service_type'=>'website_hosting', 'status'=>'active', 'website'=>['builder_enrolled'=>1],
            'backups'=>[$newer,$older]];
        $check = $policy->checks($service, $now)[3];
        test_assert_same('unknown', $check['state']);
        test_assert_same('2026-11-16 08:00:00 UTC', $check['recorded_at']);
        test_assert_same('/services/10?backup_reference=2#backup-record-2', $check['action_url']);
        test_assert_same('/services/10?backup_reference=1#backup-record-1', $check['earlier_copy_url']);
        test_assert_same('', $check['verified_at']);
        $service['backups'][0]['completed_at'] = '2026-11-16 10:00:00';
        test_assert_same('healthy', $policy->checks($service, $now)[3]['state']);
        $service['backups'][0]['created_at'] = null;
        test_assert_same('unknown', $policy->checks($service, $now)[3]['state']);
    },
    'A completed backup with missing details cannot hide an earlier usable scoped copy' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $older = ['id'=>1, 'status'=>'completed', 'completed_at'=>'2026-11-16 09:00:00', 'created_at'=>'2026-11-13 06:00:00', 'storage_path'=>'/private/earlier','size_bytes'=>123,
            'content_summary'=>['has_website'=>true, 'coverage'=>BackupRecoveryScope::coverage(true),
                'integrity'=>['sha256'=>str_repeat('a', 64), 'size_bytes'=>123]]];
        $corrupt = array_replace($older, ['id'=>2, 'completed_at'=>'2026-11-16 10:00:00', 'last_error'=>'PRIVATE_NEWER_FAILURE']);
        $incomplete = array_replace($older, ['id'=>3, 'completed_at'=>'2026-11-16 11:00:00', 'content_summary'=>[]]);
        $service = ['id'=>10,'service_type'=>'website_hosting','status'=>'active','website'=>['builder_enrolled'=>1],
            'backups'=>[$incomplete,$corrupt,$older]];
        $check = $policy->checks($service, $now)[3];
        test_assert_same('unknown',$check['state']);
        test_assert_same('2026-11-16 11:00:00 UTC',$check['recorded_at']);
        test_assert_same('',$check['verified_at']);
        test_assert_same('/services/10?backup_reference=3#backup-record-3',$check['action_url']);
        test_assert_same('/services/10?backup_reference=1#backup-record-1',$check['earlier_copy_url']);
        test_assert_true(!str_contains(json_encode($check),'PRIVATE_NEWER_FAILURE'));
        $service['backups'] = [['id'=>4,'status'=>'queued'],$incomplete,$corrupt,$older];
        test_assert_same('pending',$policy->checks($service,$now)[3]['state']);
        test_assert_same('Review earlier completed backup #1',$policy->checks($service,$now)[3]['earlier_copy_label']);
        $service['website']['builder_enrolled'] = 0;
        test_assert_true(!isset($policy->checks($service,$now)[3]['earlier_copy_url']));
    },
    'Site health keeps each completed request tied to its own evidence when an older request finishes later' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $older = ['id'=>1, 'status'=>'completed', 'completed_at'=>'2026-11-16 11:00:00', 'created_at'=>'2026-11-13 06:00:00', 'storage_path'=>'/private/earlier','size_bytes'=>123,
            'content_summary'=>['has_website'=>true, 'coverage'=>BackupRecoveryScope::coverage(true),
                'integrity'=>['sha256'=>str_repeat('a', 64), 'size_bytes'=>123]]];
        $newer = array_replace($older, ['id'=>2, 'completed_at'=>'2026-11-16 10:00:00', 'content_summary'=>[]]);
        $service = ['id'=>10, 'service_type'=>'website_hosting', 'status'=>'active', 'website'=>['builder_enrolled'=>1],
            'backups'=>[$newer,$older]];
        $check = $policy->checks($service, $now)[3];
        test_assert_same('unknown', $check['state']);
        test_assert_same('2026-11-16 10:00:00 UTC', $check['recorded_at']);
        test_assert_same('/services/10?backup_reference=2#backup-record-2', $check['action_url']);
        test_assert_same('/services/10?backup_reference=1#backup-record-1', $check['earlier_copy_url']);
        test_assert_same('', $check['verified_at']);
        $service['backups'][0]['content_summary'] = $older['content_summary'];
        $valid = $policy->checks($service, $now)[3];
        test_assert_same('healthy', $valid['state']);
        test_assert_same('/services/10?backup_reference=2#backup-record-2', $valid['action_url']);
        test_assert_true(!isset($valid['earlier_copy_url']));
        test_assert_same('No restore request is recorded for backup #2.', $valid['restore_detail']);
    },
    'Site health requires usable restore metadata on the same completed backup record' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $validIntegrity = ['sha256' => str_repeat('a', 64), 'size_bytes' => 123];
        $summary = ['has_website' => true, 'coverage' => BackupRecoveryScope::coverage(true), 'integrity' => $validIntegrity];
        $completed = ['status' => 'completed', 'completed_at' => '2026-11-16 10:00:00', 'created_at'=>'2026-11-13 06:00:00',
            'storage_path' => '/private/synthetic', 'size_bytes'=>123, 'content_summary' => $summary];
        $earlier = array_replace($completed, ['completed_at' => '2026-11-16 09:00:00']);
        $invalidSummaries = [
            array_diff_key($summary, ['integrity' => true]),
            array_replace($summary, ['integrity' => ['sha256' => 'invalid', 'size_bytes' => 123]]),
            array_replace($summary, ['integrity' => ['sha256' => $validIntegrity['sha256'], 'size_bytes' => '123']]),
            array_diff_key($summary, ['has_website' => true]),
            array_replace($summary, ['has_website' => false]),
            array_replace($summary, ['has_website' => 'true']),
        ];
        foreach ($invalidSummaries as $invalidSummary) {
            $latest = array_replace($completed, ['content_summary' => $invalidSummary]);
            $check = $policy->checks(['id' => 10, 'backups' => [$latest, $earlier]], $now)[3];
            test_assert_same('unknown', $check['state']);
            test_assert_same('2026-11-16 10:00:00 UTC', $check['recorded_at']);
            test_assert_same('', $check['verified_at']);
            test_assert_same('/services/10#backups', $check['action_url']);
            test_assert_true(!str_contains($check['description'], $completed['storage_path']));
            test_assert_true(!str_contains($check['description'], $validIntegrity['sha256']));
        }

        $after48Hours = new DateTimeImmutable('2026-11-18 12:00:00 UTC');
        $incomplete = array_replace($completed, ['content_summary' => $invalidSummaries[0]]);
        test_assert_same('unknown', $policy->checks(['id' => 10, 'backups' => [$incomplete]], $after48Hours)[3]['state']);
    },
    'Site health reports checked release coverage without inferring rollout or restore' => static function (): void {
        $policy = new SiteHealthChecklist();
        $now = new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $summary = [
            'version' => 2, 'has_website' => true,
            'coverage' => ['scope' => \App\Services\CheckedBuilderReleaseBackup::SCOPE, 'checked_release' => true],
            'release_id' => str_repeat('a', 64), 'integrity' => ['sha256' => str_repeat('b', 64), 'size_bytes' => 123],
        ];
        $service = ['id' => 10, 'backups' => [[
            'status' => 'completed', 'completed_at' => '2026-11-16 10:00:00', 'created_at'=>'2026-11-13 06:00:00', 'storage_path' => '/fixture/checked.json', 'size_bytes'=>'123',
            'content_summary' => $summary,
        ]]];
        $health = $policy->checks($service, $now)[3];
        test_assert_same('healthy', $health['state']);
        test_assert_same('', $health['verified_at']);
        test_assert_true(str_contains($health['description'], BackupRecoveryScope::CHECKED_DESCRIPTION));
        test_assert_true(!str_contains($health['description'], $summary['release_id']));
        $service['backups'][0]['content_summary']['release_id'] = 'unknown';
        test_assert_same('unknown', $policy->checks($service, $now)[3]['state']);
    },
    'Site health rejects expired certificates and never borrows another domain certificate' => static function (): void {
        $policy=new SiteHealthChecklist();$now=new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $service=['id'=>10,'domains'=>[['id'=>2,'is_primary'=>1]],'certificates'=>[
            ['domain_id'=>7,'status'=>'active','provider'=>'acme-dns01-certbot','issued_at'=>'2026-11-16 10:00:00'],
            ['domain_id'=>2,'status'=>'active','provider'=>'acme-dns01-certbot','issued_at'=>'2026-09-01 10:00:00','expires_at'=>'2026-11-16 11:00:00']]];
        test_assert_same('failed',$policy->checks($service,$now)[1]['state']);
        $service['certificates']=[$service['certificates'][0]];test_assert_same('unknown',$policy->checks($service,$now)[1]['state']);
    },
    'Manual launch shortcut only yields to fresh DNS or TLS problems on the same primary identity' => static function (): void {
        $service = ['domains'=>[['id'=>'12','is_primary'=>true,'domain_name'=>'live.example.test'],
            ['id'=>13,'is_primary'=>false,'domain_name'=>'alias.example.test']]];
        $policy = new SiteHealthChecklist();
        $base = ['domainId'=>12,'hostname'=>'live.example.test','stale'=>false,
            'dns'=>'failed','tls'=>'not_checked','content'=>'not_checked'];
        test_assert_true($policy->savedAddressHasRecentFailure($service, $base));
        test_assert_true($policy->savedAddressHasRecentFailure($service, array_replace($base, ['dns'=>'passed','tls'=>'failed'])));
        $expired = array_replace($base, ['dns'=>'passed', 'tls'=>'passed', 'observedCertificateExpired'=>true]);
        test_assert_true($policy->savedAddressHasRecentFailure($service, $expired));
        foreach ([['stale'=>true], ['verificationExpired'=>true], ['domainId'=>13],
            ['hostname'=>'former.example.test'], ['tls'=>'not_checked'], ['observedCertificateExpired'=>false]] as $change) {
            test_assert_same(false, $policy->savedAddressHasRecentFailure($service, array_replace($expired, $change)));
        }
        foreach ([
            ['stale'=>true], ['stale'=>0], ['verificationExpired'=>true], ['domainId'=>13], ['hostname'=>'former.example.test'],
            ['dns'=>'passed','tls'=>'passed','content'=>'failed'], ['dns'=>'unavailable','tls'=>'not_checked'],
        ] as $change) {
            test_assert_same(false, $policy->savedAddressHasRecentFailure($service, array_replace($base, $change)));
        }
        test_assert_same(false, $policy->savedAddressHasRecentFailure($service, null));
        $service['domains'][1]['is_primary'] = true;
        test_assert_same(false, $policy->savedAddressHasRecentFailure($service, $base));
    },
    'launch guide offers only a saved primary HTTPS address and works without Builder' => static function (): void {
        $service = ['id'=>10, 'service_type'=>'website_hosting','status'=>'active','website'=>['publish_status'=>'draft'],
            'domains'=>[['id'=>2,'is_primary'=>1,'domain_name'=>'website.example.invalid','status'=>'ssl_active']],
            'certificates'=>[['domain_id'=>7,'status'=>'active','provider'=>'acme-dns01-certbot','issued_at'=>'2026-11-16 10:00:00','expires_at'=>'2099-12-31 11:00:00'],
                ['domain_id'=>2,'status'=>'active','provider'=>'acme-dns01-certbot','common_name'=>'website.example.invalid','issued_at'=>'2026-11-16 10:00:00','expires_at'=>'2099-12-31 11:00:00']]];
        $now=new DateTimeImmutable('2026-11-16 12:00:00 UTC');
        $policy=new SiteHealthChecklist();
        test_assert_same('https://website.example.invalid/',$policy->savedPublicAddress($service,$now));
        foreach ([null, '', '   '] as $blankReason) {
            $unheld = $service + ['suspension_reason' => $blankReason];
            test_assert_same(false, $policy->deliveryHeld($unheld));
            test_assert_same('https://website.example.invalid/', $policy->savedPublicAddress($unheld, $now));
            test_assert_true($policy->checks($unheld, $now)[2]['state'] !== 'on hold');
        }
        foreach (["\t", ' Manual hold '] as $recordedReason) {
            $held = $service + ['suspension_reason' => $recordedReason];
            test_assert_same(true, $policy->deliveryHeld($held));
            test_assert_same(null, $policy->savedPublicAddress($held, $now));
            test_assert_same('on hold', $policy->checks($held, $now)[2]['state']);
        }
        foreach (['internal-simulated', 'legacy-provider', null] as $provider) {
            $altered = $service;
            $altered['certificates'][1]['provider'] = $provider;
            test_assert_same(null, $policy->savedPublicAddress($altered,$now));
            $https = $policy->checks($altered,$now)[1];
            test_assert_same('unknown', $https['state']);
            test_assert_same('', $https['recorded_at']);
            test_assert_true(str_contains($https['description'], $provider === 'internal-simulated' ? 'simulated' : 'supported certificate issuer'));
        }
        foreach (['https://website.example.invalid/','website.example.invalid:443','website.example.invalid/other','website@example.invalid','website.example.invalid..'] as $host) {
            $altered=$service; $altered['domains'][0]['domain_name']=$host;
            test_assert_same(null,$policy->savedPublicAddress($altered,$now));
        }
        $altered=$service; $altered['domains'][]=$altered['domains'][0];
        test_assert_same(null,$policy->savedPublicAddress($altered,$now));
        $altered=$service; $altered['domains'][0]['delegation_error']='pending review';
        test_assert_same(null,$policy->savedPublicAddress($altered,$now));
        $altered=$service; $altered['status']='runtime_ready';
        test_assert_same(null,$policy->savedPublicAddress($altered,$now));
        foreach (['old.example.invalid', '', null] as $savedHostname) {
            $altered = $service;
            $altered['certificates'][1]['common_name'] = $savedHostname;
            $altered['certificates'][] = $service['certificates'][1];
            test_assert_same(null, $policy->savedPublicAddress($altered, $now));
        }
        $altered = $service;
        $altered['domains'][0]['domain_name'] = 'new.example.invalid';
        test_assert_same(null, $policy->savedPublicAddress($altered, $now));
        $altered=$service; $altered['certificates'][1]['expires_at']='2026-11-16 11:00:00';
        test_assert_same(null,$policy->savedPublicAddress($altered,$now));
        $altered=$service; unset($altered['certificates'][1]);
        test_assert_same(null,$policy->savedPublicAddress($altered,$now));
        $altered=$service; $altered['builder_enabled']=true; $altered['website']['builder_enrolled']=1;
        test_assert_same(null,$policy->savedPublicAddress($altered,$now));
        $altered['builder_enabled']=false;
        test_assert_same(null,$policy->savedPublicAddress($altered,$now));
        $altered['website']['publish_status']='published';
        test_assert_same('https://website.example.invalid/',$policy->savedPublicAddress($altered,$now));

        foreach ([null, []] as $noWebsite) {
            $custom = array_replace($service, ['website' => $noWebsite, 'builder_enabled' => true]);
            $delivery = $policy->checks($custom, $now)[2];
            test_assert_same('Website delivery', $delivery['title']);
            test_assert_same('unknown', $delivery['state']);
            test_assert_same('', $delivery['verified_at']);
            test_assert_true(str_contains($delivery['description'], 'has not verified public delivery'));
            test_assert_same('https://website.example.invalid/', $policy->savedPublicAddress($custom, $now));
            $custom['certificates'] = [$service['certificates'][0]];
            test_assert_same(null, $policy->savedPublicAddress($custom, $now));
        }
        ob_start(); require dirname(__DIR__,2).'/views/customer/partials/site-health.php'; $html=(string)ob_get_clean();
        test_assert_true(str_contains($html,'href="https://website.example.invalid/" target="_blank" rel="noopener noreferrer"'));
        test_assert_true(str_contains($html,'Opening this address does not run a SiteCritter check.'));
    },
    'Site health is UTC deterministic escapes content and provides only same-site read links' => static function (): void {
        $old=date_default_timezone_get();date_default_timezone_set('America/Los_Angeles');
        try {
            $service=['id'=>10,'domains'=>[['id'=>2,'is_primary'=>1,'delegation_checked_at'=>'2026-11-16 11:00:00']]];
            $checks=(new SiteHealthChecklist())->checks($service,new DateTimeImmutable('2026-11-16 12:00:00 UTC'));
            test_assert_same('2026-11-16 11:00:00 UTC',$checks[0]['recorded_at']);
            test_assert_same('',$checks[0]['verified_at']);
            $onboarding=['steps'=>[['description'=>'<script>synthetic</script>']]];
            ob_start();require dirname(__DIR__,2).'/views/customer/partials/site-health.php';$html=(string)ob_get_clean();
            test_assert_true(!str_contains($html,'<script>'));test_assert_true(str_contains($html,'&lt;script&gt;'));
            test_assert_same(0,preg_match('/<form|<button|method="post"/i',$html));
            preg_match_all('/href="([^"]+)"/',$html,$links);
            test_assert_same(array_merge(['/services/10#domains'],
                array_map(static fn(int $index):string=>'#site-health-check-'.$index,range(0,3)),
                array_map(static fn(string $anchor):string=>'/services/10#'.$anchor,
                    ['domains','ssl','website','backups']),
                ['/services/10#domains','/services/10#domains','#site-health-check-index',
                    '/services/10#ssl','#site-health-check-index','/services/10#website','#site-health-check-index',
                    '/services/10#backups','#site-health-check-index','/services/10#website']),$links[1]);
            foreach($links[1] as $link){
                if(str_starts_with($link,'#')){
                    test_assert_same(1,substr_count($html,'id="'.substr($link,1).'"'));
                }else{
                    test_assert_true(str_starts_with($link,'/services/10#'));
                }
            }
            test_assert_true(str_contains($html,'Last verification: Not verified here'));
            test_assert_same(1,substr_count($html,'<summary class="health-manual-summary">Help: read your DNS check</summary>'));
        } finally {date_default_timezone_set($old);}
    },
];
