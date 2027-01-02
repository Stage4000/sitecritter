<?php

declare(strict_types=1);

use App\Services\OnboardingService;

return [
    'a queued website does not bury another service that needs attention' => static function (): void {
        $policy = new OnboardingService();
        $site = static function (int $id, string $status) use ($policy): array {
            $service = ['id'=>$id, 'name'=>'Site ' . $id, 'status'=>$status, 'service_type'=>'website_hosting',
                'billing_status'=>'paid', 'domains'=>[], 'website'=>null];
            return $service + ['onboarding'=>$policy->serviceChecklist($service)];
        };
        $queued = $site(6, 'provisioning');
        $failed = $site(5, 'provisioning_failed');
        $second = $site(4, 'activation_failed');
        foreach ([[$queued, $failed, $second], [$failed, $queued]] as $services) {
            $next = $policy->dashboardSummary($services);
            test_assert_same('Website setup needs attention', $next['title']);
            test_assert_same('Site 5', $next['service_name']);
            test_assert_same('/services/5#website', $next['action_url']);
        }
        $optional = ['id'=>3, 'onboarding'=>['next_step'=>['optional'=>true, 'status'=>'action']]];
        test_assert_same('/services/6#website', $policy->dashboardSummary([$optional, $queued, $site(2, 'queued')])['action_url']);
        test_assert_same('/services/3', $policy->dashboardSummary([$optional])['action_url']);
    },
    'offer a homepage only for a known empty, enrolled site without displacing domain setup' => static function (): void {
        $guide = new OnboardingService();
        $site = ['builder_enrolled'=>1, 'pages'=>[], 'import_jobs'=>[], 'publish_status'=>'draft'];
        $service = ['id'=>22, 'status'=>'active', 'service_type'=>'website_hosting', 'builder_enabled'=>1,
            'billing_status'=>'not_required', 'website'=>$site, 'domains'=>[]];
        $intro = $guide->serviceChecklist($service);
        test_assert_same(22, $intro['next_step']['homepage_service_id']);
        test_assert_same('/services/22#primary-domain', $intro['next_step']['action_url']);
        test_assert_same(22, $guide->dashboardSummary([['onboarding'=>$intro] + $service])['homepage_service_id']);
        foreach (['22', 0, -1] as $invalidId) {
            $badIntro = $intro;
            $badIntro['next_step']['homepage_service_id'] = $invalidId;
            test_assert_true(!isset($guide->dashboardSummary([['onboarding'=>$badIntro] + $service])['homepage_service_id']));
        }
        foreach ([['status'=>'suspended'], ['parent_hold_service_id'=>8], ['builder_enabled'=>0],
            ['domains'=>[['is_primary'=>1]]], ['website'=>['builder_enrolled'=>1]],
            ['website'=>['pages'=>[['id'=>80]]] + $site], ['website'=>['import_jobs'=>[['status'=>'queued']]] + $site],
            ['website'=>['published_at'=>'2026-01-01 12:00:00'] + $site], ['website'=>['builder_enrolled'=>0] + $site]] as $change) {
            test_assert_true(!isset($guide->serviceChecklist($change + $service)['next_step']['homepage_service_id']));
        }
    },
    'website onboarding distinguishes paid setup, runtime hold and failure without suggesting another order' => static function (): void {
        $onboarding = new OnboardingService();
        $base = ['id' => 93, 'name' => 'Existing website', 'service_type' => 'website_hosting', 'builder_enabled' => 0, 'billing_status' => 'paid'];
        foreach ([
            'queued' => ['Website setup is in progress', 'waiting', '#website'],
            'provisioning' => ['Website setup is in progress', 'waiting', '#website'],
            'runtime_ready' => ['Public delivery is still on hold', 'waiting', '#site-health'],
            'failed' => ['Website setup needs attention', 'blocked', '#website'],
        ] as $state => [$title, $status, $fragment]) {
            $service = ['status' => $state, 'last_error' => 'private provider diagnostic'] + $base;
            $service['onboarding'] = $onboarding->serviceChecklist($service);
            $step = $service['onboarding']['next_step'];
            test_assert_same([$title, $status, '/services/93' . $fragment], [$step['title'], $step['status'], $step['action_url']]);
            test_assert_same($step['action_url'], $onboarding->dashboardSummary([$service])['action_url']);
            test_assert_true(!str_contains($step['description'], 'private provider diagnostic'));
        }
        $waived = $onboarding->serviceChecklist(array_replace($base, ['status' => 'queued', 'billing_status' => 'current']));
        test_assert_same('Website setup is in progress', $waived['next_step']['title']);
        test_assert_true(!str_contains($waived['next_step']['description'], 'payment recorded'));
    },
    'held website onboarding opens the service hold instead of suggesting setup or another order' => static function (): void {
        $onboarding = new OnboardingService();
        $base = ['id'=>93, 'name'=>'Existing website', 'service_type'=>'website_hosting',
            'billing_status'=>'paid', 'builder_enabled'=>0, 'domains'=>[], 'status'=>'active'];
        foreach ([
            [['status'=>'on_hold'], 'Website delivery is on hold', 'blocked'],
            [['status'=>'suspended'], 'Website delivery is on hold', 'blocked'],
            [['status'=>'suspending'], 'Website delivery is on hold', 'blocked'],
            [['parent_hold_service_id'=>76], 'Website delivery is on hold', 'blocked'],
            [['suspension_reason'=>'Internal operator reason'], 'Website delivery is on hold', 'blocked'],
            [['status'=>'reactivating'], 'Website reactivation is in progress', 'waiting'],
        ] as [$change, $title, $status]) {
            $service = $change + $base;
            $service['onboarding'] = $onboarding->serviceChecklist($service);
            $step = $service['onboarding']['next_step'];
            test_assert_same([$title, $status, '/services/93#service-hold'], [$step['title'], $step['status'], $step['action_url']]);
            $summary = $onboarding->dashboardSummary([$service]);
            test_assert_same($step['action_url'], $summary['action_url']);
            test_assert_true(!str_contains($summary['description'], 'Internal operator reason'));
        }
        $released = $onboarding->serviceChecklist(['suspension_reason'=>'   '] + $base);
        test_assert_same('/services/93#primary-domain', $released['next_step']['action_url']);
    },
    'email setup distinguishes unpaid, queued, and failed service records without retrying or exposing errors' => static function (): void {
        $onboarding = new OnboardingService();
        $base = ['id'=>77, 'service_type'=>'email_service', 'billing_status'=>'current', 'parent_service'=>['id'=>44],
            'last_error'=>'private mail filesystem failure', 'suspension_reason'=>'synthetic private value'];
        foreach (['queued'=>'waiting', 'provisioning'=>'waiting', 'failed'=>'blocked'] as $state=>$status) {
            $service = $base + ['status'=>$state];
            $service['onboarding'] = $onboarding->serviceChecklist($service);
            $step = $service['onboarding']['next_step'];
            test_assert_same($status, $step['status']);
            test_assert_same('/services/77#service-activity', $step['action_url']);
            test_assert_same($step['action_url'], $onboarding->dashboardSummary([$service])['action_url']);
            test_assert_true(!str_contains($step['description'], 'private'));
            test_assert_true(!str_contains($step['description'], 'payment recorded'));
            test_assert_same('blocked', $service['onboarding']['steps'][2]['status']);
        }
        $unpaid = $onboarding->serviceChecklist(array_replace($base, ['status'=>'awaiting_payment', 'billing_status'=>'unpaid']));
        test_assert_same('/dashboard?invoice_status=needs_payment&invoice_service=77#invoices', $unpaid['next_step']['action_url']);
        $held = $onboarding->serviceChecklist(array_replace($base, ['status'=>'suspended']));
        test_assert_same('/services/77#service-hold', $held['next_step']['action_url']);
        test_assert_true(!str_contains(json_encode($held, JSON_THROW_ON_ERROR), 'synthetic private value'));
    },
    'hosting-only onboarding does not require builder enrollment' => static function (): void {
        $service = ['id'=>1,'service_type'=>'website_hosting','status'=>'active','builder_enabled'=>0,
            'website'=>['publish_status'=>'published'],'domains'=>[],'certificates'=>[],'child_services'=>[]];
        $checklist = (new OnboardingService())->serviceChecklist($service);
        $steps = json_encode($checklist, JSON_THROW_ON_ERROR);
        test_assert_true(!str_contains($steps, '/builder'));
        test_assert_true(!str_contains($steps, 'Build and publish'));
        test_assert_true(str_contains($steps, 'Review your website'));
    },
    'onboarding service highlights domain setup for active hosting without a domain' => static function (): void {
        $service = [
            'id' => 44,
            'service_type' => 'website_hosting',
            'status' => 'active',
            'suspension_reason' => null,
            'website' => [
                'publish_status' => 'draft',
                'import_jobs' => [],
            ],
            'domains' => [],
            'certificates' => [],
            'child_services' => [],
        ];

        $checklist = (new OnboardingService())->serviceChecklist($service);

        test_assert_same(4, $checklist['total']);
        test_assert_same('Connect your domain', $checklist['next_step']['title']);
        test_assert_same('action', $checklist['next_step']['status']);
        test_assert_true(str_contains((string) $checklist['next_step']['action_url'], '#primary-domain'));
    },
    'onboarding service marks mailbox creation as the next action for active email services' => static function (): void {
        $service = [
            'id' => 77,
            'service_type' => 'email_service',
            'status' => 'active',
            'suspension_reason' => null,
            'parent_service' => [
                'id' => 12,
                'name' => 'Starter Hosting',
            ],
            'domains' => [[
                'id' => 1,
                'is_primary' => 1,
                'status' => 'dns_ready',
            ]],
            'mailboxes' => [],
            'mail_forwarders' => [],
        ];

        $checklist = (new OnboardingService())->serviceChecklist($service);

        test_assert_same('Create your first mailbox', $checklist['next_step']['title']);
        test_assert_same('/services/77#business-email', $checklist['next_step']['action_url']);

        $service['mailbox_allowance_unconfirmed'] = true;
        $review = (new OnboardingService())->serviceChecklist($service)['next_step'];
        test_assert_same('Check the inbox count', $review['title']);
        test_assert_same('blocked', $review['status']);
        test_assert_same('/services/77#inbox-plan-review', $review['action_url']);

        $service['mailbox_allowance_unconfirmed'] = false;
        $service['mailboxes_incomplete'] = true;
        $review = (new OnboardingService())->serviceChecklist($service)['next_step'];
        test_assert_same('Check mailbox domains', $review['title']);
        test_assert_same('blocked', $review['status']);
        test_assert_same('/services/77#inbox-plan-review', $review['action_url']);
    },
    'the dashboard moves past DNS and SSL for the saved primary domain' => static function (): void {
        $onboarding = new OnboardingService();
        $service = ['id' => 44, 'name' => 'Website', 'service_type' => 'website_hosting',
            'status' => 'active', 'builder_enabled' => 0,
            'domains' => [['id' => 23, 'is_primary' => 0, 'status' => 'pending_dns'],
                ['id' => 12, 'is_primary' => '1', 'status' => 'ssl_active', 'domain_name' => 'current.example.invalid']],
            'certificates' => [['domain_id' => 23, 'status' => 'pending'],
                ['domain_id' => '12', 'status' => 'active', 'provider' => 'acme-dns01-certbot', 'common_name' => 'current.example.invalid', 'issued_at' => '2026-01-01 00:00:00', 'expires_at' => '2099-12-31 00:00:00']]];
        $service['onboarding'] = $checklist = $onboarding->serviceChecklist($service);
        test_assert_same('complete', $checklist['steps'][1]['status']);
        test_assert_same('complete', $checklist['steps'][2]['status']);
        test_assert_same('/services/44#website', $onboarding->dashboardSummary([$service])['action_url']);
    },
    'existing websites finish setup with a connection check without an optional builder or email purchase' => static function (): void {
        $policy = new OnboardingService();
        $service = ['id'=>44, 'name'=>'Existing site', 'service_type'=>'website_hosting', 'status'=>'active', 'builder_enabled'=>1,
            'website'=>['id'=>6,'builder_enrolled'=>0,'publish_status'=>'published'],
            'domains'=>[['id'=>12,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'current.example.invalid']],
            'certificates'=>[['domain_id'=>12,'status'=>'active','provider'=>'acme-dns01-certbot','common_name'=>'current.example.invalid','issued_at'=>'2026-01-01 00:00:00','expires_at'=>'2099-12-31 00:00:00']]];
        $service['onboarding'] = $policy->serviceChecklist(array_replace($service, ['connection_workspace_available'=>true]));
        test_assert_same('Check your existing website', $service['onboarding']['next_step']['title']);
        test_assert_same(75, $service['onboarding']['progress']);
        test_assert_same('/services/44/connection', $policy->dashboardSummary([$service])['action_url']);
        test_assert_same(true, $service['onboarding']['steps'][4]['optional']);
        test_assert_same('/services/44#website', $policy->serviceChecklist($service)['next_step']['action_url']);
        $service['builder_enabled'] = 0;
        test_assert_same('/services/44/connection', $policy->serviceChecklist(array_replace($service, ['connection_workspace_available'=>true]))['next_step']['action_url']);
        $service['website'] = null;
        test_assert_same('/services/44#website', $policy->serviceChecklist(array_replace($service, ['connection_workspace_available'=>true]))['next_step']['action_url']);
    },
    'ambiguous domains, payment and held service take precedence over connection checks' => static function (): void {
        $policy = new OnboardingService();
        $service = ['id'=>44,'service_type'=>'website_hosting','status'=>'active','website'=>['id'=>8],
            'domains'=>[['id'=>12,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'current.example.invalid'],['id'=>13,'is_primary'=>true,'status'=>'dns_ready']],
            'certificates'=>[['domain_id'=>12,'status'=>'active','provider'=>'acme-dns01-certbot','common_name'=>'current.example.invalid','issued_at'=>'2026-01-01 00:00:00','expires_at'=>'2099-12-31 00:00:00']]];
        $list = $policy->serviceChecklist(array_replace($service, ['connection_workspace_available'=>true]));
        test_assert_same('Choose one primary domain', $list['next_step']['title']);
        test_assert_same('blocked', $list['steps'][2]['status']);
        $service['status'] = 'awaiting_payment';
        test_assert_same('/dashboard?invoice_status=needs_payment&invoice_service=44#invoices',
            $policy->serviceChecklist(array_replace($service, ['connection_workspace_available'=>true]))['next_step']['action_url']);
        $service['status'] = 'runtime_ready';
        test_assert_same('/services/44#site-health', $policy->serviceChecklist(array_replace($service, ['connection_workspace_available'=>true]))['next_step']['action_url']);
        $service['status'] = 'suspended';
        test_assert_same('blocked', $policy->serviceChecklist(array_replace($service, ['connection_workspace_available'=>true]))['next_step']['status']);
    },
    'linked email setup does not silently pick a primary when the hosting service has two' => static function (): void {
        $policy = new OnboardingService();
        $mail = ['id'=>77,'service_type'=>'email_service','status'=>'active','parent_service'=>['id'=>44],
            'domains'=>[
                ['id'=>12,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'first.example.invalid'],
                ['id'=>13,'is_primary'=>'1','status'=>'ssl_active','domain_name'=>'second.example.invalid'],
            ],'mailboxes'=>[]];
        $result = $policy->serviceChecklist($mail);
        test_assert_same('action',$result['steps'][1]['status']);
        test_assert_same('Review the website’s primary domain',$result['next_step']['title']);
        test_assert_same('/services/44#primary-domain',$result['next_step']['action_url']);
        $mail['domains'][1]['is_primary'] = 0;
        test_assert_same('complete',$policy->serviceChecklist($mail)['steps'][1]['status']);
    },
    'optional forwarders never reduce completed email setup progress' => static function (): void {
        $policy = new OnboardingService();
        $service = ['id'=>77,'service_type'=>'email_service','status'=>'active','parent_service'=>['id'=>44],
            'domains'=>[['id'=>12,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'current.example.invalid']], 'mailboxes'=>[['status'=>'active']]];
        $service['onboarding'] = $policy->serviceChecklist($service);
        test_assert_same(100, $service['onboarding']['progress']);
        test_assert_same(3, $service['onboarding']['total']);
        test_assert_same('Setup recorded', $service['onboarding']['status_label']);
        test_assert_same(true, $policy->dashboardSummary([$service])['optional']);
    },
    'a failed saved delegation check overrides older DNS-ready statuses in onboarding' => static function (): void {
        $policy = new OnboardingService();
        $domain = ['id'=>12,'is_primary'=>1,'status'=>'ssl_active','domain_name'=>'current.example.invalid',
            'delegation_error'=>'SYNTHETIC_PRIVATE_DELEGATION_DETAIL'];
        $site = ['id'=>44,'service_type'=>'website_hosting','status'=>'active','domains'=>[$domain]];
        $list = $policy->serviceChecklist($site);
        test_assert_same('action',$list['steps'][1]['status']);
        test_assert_same('blocked',$list['steps'][2]['status']);
        test_assert_same('/services/44#connected-domain-12',$list['next_step']['action_url']);
        test_assert_true(!str_contains(json_encode($list, JSON_THROW_ON_ERROR),'SYNTHETIC_PRIVATE_DELEGATION_DETAIL'));
        $email = ['id'=>47,'service_type'=>'email_service','status'=>'active','domains'=>[$domain],'parent_service'=>['id'=>44]];
        test_assert_same('action',$policy->serviceChecklist($email)['steps'][1]['status']);
        $site['domains'][0]['delegation_error'] = null;
        test_assert_same('complete',$policy->serviceChecklist($site)['steps'][1]['status']);
    },
    'hosting does not count pending or active certificates on other domains' => static function (): void {
        $onboarding = new OnboardingService();
        $service = ['id' => 44, 'service_type' => 'website_hosting', 'status' => 'active',
            'domains' => [['id' => 23, 'is_primary' => 0, 'status' => 'ssl_active'],
                ['id' => 12, 'is_primary' => 1, 'status' => 'dns_ready', 'domain_name' => 'current.example.invalid']],
            'certificates' => [['domain_id' => 23, 'status' => 'active'],
                ['domain_id' => 23, 'status' => 'pending'], ['status' => 'active']]];
        test_assert_same('/services/44#ssl', $onboarding->serviceChecklist($service)['next_step']['action_url']);
        $service['certificates'][] = ['domain_id' => 12, 'status' => 'pending', 'common_name' => 'current.example.invalid'];
        test_assert_same('waiting', $onboarding->serviceChecklist($service)['steps'][2]['status']);
        $service['domains'][1]['status'] = 'pending_dns';
        test_assert_same('/services/44#domains', $onboarding->serviceChecklist($service)['next_step']['action_url']);
        test_assert_same('blocked', $onboarding->serviceChecklist($service)['steps'][2]['status']);
    },
    'website onboarding does not complete on expired, missing or malformed saved certificate dates' => static function (): void {
        $service = ['id' => 44, 'service_type' => 'website_hosting', 'status' => 'active',
            'domains' => [['id' => 12, 'is_primary' => 1, 'status' => 'dns_ready', 'domain_name' => 'current.example.invalid']]];
        foreach ([
            ['2000-01-01T00:00:00+01:00', 'has expired'],
            [null, 'no usable expiration date'],
            ['2099-02-30 00:00:00', 'no usable expiration date'],
            ['tomorrow', 'no usable expiration date'],
        ] as [$date, $message]) {
            $service['certificates'] = [['domain_id' => 12, 'status' => 'active', 'provider' => 'acme-dns01-certbot', 'common_name' => 'current.example.invalid', 'issued_at' => '1999-01-01 00:00:00', 'expires_at' => $date]];
            $step = (new OnboardingService())->serviceChecklist($service)['steps'][2];
            test_assert_same('action', $step['status']);
            test_assert_same('/services/44#ssl', $step['action_url']);
            test_assert_same('Review HTTPS details', $step['action_label']);
            test_assert_true(str_contains($step['description'], $message));
        }
    },
    'website onboarding requires a saved issuance date before crediting HTTPS setup' => static function (): void {
        $onboarding = new OnboardingService();
        $service = ['id'=>44,'service_type'=>'website_hosting','status'=>'active',
            'domains'=>[['id'=>12,'is_primary'=>1,'status'=>'dns_ready','domain_name'=>'current.example.invalid']]];
        $certificate = ['domain_id'=>12,'status'=>'active','provider'=>'acme-dns01-certbot',
            'common_name'=>'current.example.invalid','issued_at'=>'2026-01-01 00:00:00','expires_at'=>'2099-12-31 00:00:00'];
        foreach ([null,'now','2099-01-01 00:00:00','2099-12-31T01:00:00+01:00'] as $issuedAt) {
            $service['certificates'] = [array_replace($certificate,['issued_at'=>$issuedAt]),$certificate];
            $list = $onboarding->serviceChecklist($service);
            test_assert_same('action', $list['steps'][2]['status']);
            test_assert_same('/services/44#ssl', $list['next_step']['action_url']);
            test_assert_true(str_contains($list['steps'][2]['description'], 'certificate dates need review'));
        }
        $service['certificates'] = [$certificate];
        $step = $onboarding->serviceChecklist($service)['steps'][2];
        test_assert_same('complete', $step['status']);
        test_assert_true(str_contains($step['description'], 'Live HTTPS has not been verified'));
    },
    'HTTPS setup remains incomplete for simulator and unsupported issuer records' => static function (): void {
        $service = ['id' => 44, 'service_type' => 'website_hosting', 'status' => 'active',
            'domains' => [['id' => 12, 'is_primary' => 1, 'status' => 'ssl_active', 'domain_name' => 'current.example.invalid']]];
        foreach (['internal-simulated', 'unknown-provider', null] as $provider) {
            $service['certificates'] = [['domain_id' => 12, 'status' => 'active',
                'provider' => $provider, 'common_name' => 'current.example.invalid', 'issued_at' => '2026-01-01 00:00:00', 'expires_at' => '2099-12-31 00:00:00']];
            $step = (new OnboardingService())->serviceChecklist($service)['steps'][2];
            test_assert_same('action', $step['status']);
            test_assert_same('/services/44#ssl', $step['action_url']);
            test_assert_true(str_contains($step['description'], $provider === 'internal-simulated' ? 'simulated' : 'supported certificate issuer'));
        }
    },
    'an older active certificate does not hide a newer failed or pending certificate' => static function (): void {
        $service = ['id' => 44, 'service_type' => 'website_hosting', 'status' => 'active',
            'domains' => [['id' => 12, 'is_primary' => 1, 'status' => 'dns_ready', 'domain_name' => 'current.example.invalid']]];
        $valid = ['domain_id' => 12, 'status' => 'active', 'provider' => 'acme-dns01-certbot', 'common_name' => 'current.example.invalid', 'issued_at' => '2026-01-01 00:00:00', 'expires_at' => '2099-12-31 00:00:00'];
        foreach ([
            [['status'=>'failed', 'last_error'=>'private renewal diagnostic'], 'action'],
            [['status'=>'pending'], 'waiting'],
            [['status'=>'active', 'last_error'=>'private renewal diagnostic'], 'action'],
            [['common_name'=>'former.example.invalid'], 'action'],
            [['common_name'=>null], 'action'],
            [['status'=>'pending','common_name'=>'former.example.invalid'], 'action'],
            [['status'=>'failed','common_name'=>'former.example.invalid','last_error'=>'private renewal diagnostic'], 'action'],
        ] as [$changes, $status]) {
            $service['certificates'] = [array_replace($valid, $changes), $valid];
            $step = (new OnboardingService())->serviceChecklist($service)['steps'][2];
            test_assert_same($status, $step['status']);
            test_assert_true(!str_contains($step['description'], 'private renewal diagnostic'));
            if (array_key_exists('common_name', $changes)) {
                test_assert_true(str_contains($step['description'], 'does not match the current primary domain'));
                test_assert_true(!str_contains($step['description'], 'former.example.invalid'));
                test_assert_same('/services/44#ssl', $step['action_url']);
            }
        }
        $service['certificates'] = [$valid];
        $step = (new OnboardingService())->serviceChecklist($service)['steps'][2];
        test_assert_same('complete', $step['status']);
        test_assert_true(str_contains($step['description'], 'Live HTTPS has not been verified'));
    },
    'email setup uses the primary hosting domain and does not repeat finished DNS' => static function (): void {
        $onboarding = new OnboardingService();
        $service = ['id' => 77, 'service_type' => 'email_service', 'status' => 'active',
            'parent_service' => ['id' => 44],
            'domains' => [['id' => 23, 'is_primary' => 0, 'status' => 'pending_dns'],
                ['id' => 12, 'is_primary' => 1, 'status' => 'ssl_active']]];
        test_assert_same('/services/77#business-email', $onboarding->serviceChecklist($service)['next_step']['action_url']);
        $service['domains'][0]['status'] = 'ssl_active';
        $service['domains'][1]['status'] = 'pending_dns';
        test_assert_same('/services/44#domains', $onboarding->serviceChecklist($service)['next_step']['action_url']);
        $service['domains'][1]['is_primary'] = 0;
        test_assert_same('/services/44#primary-domain', $onboarding->serviceChecklist($service)['next_step']['action_url']);
    },
    'existing services do not get a prompt to buy a plan when there is no next setup step' => static function (): void {
        $onboarding = new OnboardingService();
        $service = ['id' => 77, 'service_type' => 'email_service', 'status' => 'active',
            'parent_service' => ['id' => 44], 'domains' => [['id' => 12, 'is_primary' => 1, 'status' => 'ssl_active']],
            'mailboxes' => [['id' => 1, 'status' => 'active']], 'mail_forwarders' => [['id' => 1, 'status' => 'active']]];
        $service['onboarding'] = $onboarding->serviceChecklist($service);
        test_assert_same(null, $service['onboarding']['next_step']);
        test_assert_same('Setup recorded', $service['onboarding']['status_label']);
        test_assert_true(str_contains($service['onboarding']['steps'][2]['description'], 'does not verify sign-in or mail delivery'));
        test_assert_same('#services', $onboarding->dashboardSummary([$service])['action_url']);
        test_assert_same('#services', $onboarding->dashboardSummary([['id' => 99]])['action_url']);
        test_assert_same('/catalog', $onboarding->dashboardSummary([])['action_url']);
    },
    'required hosting setup takes precedence over an optional forwarder suggestion' => static function (): void {
        $onboarding = new OnboardingService();
        $email = ['id' => 77, 'service_type' => 'email_service', 'status' => 'active',
            'parent_service' => ['id' => 44], 'domains' => [['id' => 12, 'is_primary' => 1, 'status' => 'ssl_active']],
            'mailboxes' => [['id' => 1, 'status' => 'active']]];
        $hosting = ['id' => 44, 'service_type' => 'website_hosting', 'status' => 'active'];
        $email['onboarding'] = $onboarding->serviceChecklist($email);
        $hosting['onboarding'] = $onboarding->serviceChecklist($hosting);
        test_assert_same('/services/44#primary-domain', $onboarding->dashboardSummary([$email, $hosting])['action_url']);
        test_assert_same('/services/77#forwarders', $onboarding->dashboardSummary([$email])['action_url']);
    },
    'mailbox setup follows the saved lifecycle without suggesting a duplicate' => static function (): void {
        $policy = new OnboardingService();
        $service = ['id' => 77, 'service_type' => 'email_service', 'status' => 'active', 'email_accounts' => 2,
            'parent_service' => ['id' => 44], 'domains' => [['id' => 12, 'is_primary' => 1, 'status' => 'ssl_active']]];
        foreach ([
            [['queued'], 'waiting', 'Check mailbox status'],
            [['failed', 'queued'], 'waiting', 'Check mailbox status'],
            [['provisioning'], 'waiting', 'Check mailbox status'],
            [['failed'], 'blocked', 'Review mailboxes'],
            [['suspended'], 'blocked', 'Review mailboxes'],
            [['other'], 'waiting', 'Check mailbox status'],
            [['failed', 'active'], 'complete', null],
        ] as [$statuses, $expected, $label]) {
            $service['mailboxes'] = array_map(static fn (string $status): array => ['status' => $status], $statuses);
            $step = $policy->serviceChecklist($service)['steps'][2];
            test_assert_same($expected, $step['status']);
            test_assert_same($label, $step['action_label']);
            test_assert_same($label === null ? null : '/services/77#business-email', $step['action_url']);
        }
        $service['mailboxes'] = [];
        $service['email_accounts'] = 0;
        test_assert_same('blocked', $policy->serviceChecklist($service)['steps'][2]['status']);
        $service['email_accounts'] = 2;
        $service['status'] = 'queued';
        test_assert_same('blocked', $policy->serviceChecklist($service)['steps'][2]['status']);
    },
    'the website setup checklist carries the originating website into email plans' => static function (): void {
        $service = ['id' => 44, 'service_type' => 'website_hosting', 'status' => 'active'];
        $checklist = (new OnboardingService())->serviceChecklist($service);
        test_assert_same('/catalog?website=44', $checklist['steps'][4]['action_url']);
    },
];
