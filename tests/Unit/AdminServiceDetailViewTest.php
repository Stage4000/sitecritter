<?php

declare(strict_types=1);

return [
    'admin service detail renders provisioning steps when present' => static function (): void {
        $_SESSION = [];

        $app = new \App\Application(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
            'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]);
        $app->db()->pdo()->exec('CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY, user_id INTEGER);
            INSERT INTO platform_owner VALUES (1,1);
            CREATE TABLE users (id INTEGER PRIMARY KEY, is_active INTEGER);
            INSERT INTO users VALUES (1,1);');
        $authUser = ['id' => 1, 'roles' => ['admin']];

        $service = [
            'id' => 21,
            'customer_name' => 'Bright Oak Services',
            'name' => 'Bright Oak Website',
            'product_name' => 'Website Hosting',
            'plan_name' => 'Starter',
            'status' => 'active',
            'billing_status' => 'paid',
            'builder_enabled' => 1,
            'suspension_reason' => null,
            'suspended_at' => null,
            'website' => null,
            'domains' => [],
            'dns_records' => [],
            'events' => [
                ['event_type'=>'backup_completed','message'=>'Backup created at /srv/private/SYNTHETIC_STAFF_BACKUP_PATH','created_at'=>'2026-12-09'],
                ['event_type'=>'backup_completed','message'=>'Backup #19 completed.','created_at'=>'2026-12-09'],
            ],
            'provisioning_steps' => [
                [
                    'step_key' => 'website.ensure_baseline_content', 'service_id' => '21', 'job_id' => '39',
                    'status' => 'completed',
                    'message' => 'synthetic-old-success-detail',
                    'started_at' => '2026-04-24 07:58:00',
                    'completed_at' => '2026-04-24 07:58:05',
                ],
                [
                    'step_key' => 'filesystem.ensure_mail_storage', 'service_id' => 21, 'job_id' => 40,
                    'status' => 'failed', 'message' => 'synthetic-private-provider-error',
                    'context' => ['details' => 'synthetic-private-worker-context'],
                    'started_at' => '2026-04-24 07:58:10', 'completed_at' => '2026-04-24 07:58:15',
                ],
                [
                    'step_key' => 'synthetic-private-unknown-key', 'service_id' => 22, 'job_id' => 41,
                    'status' => 'synthetic-private-unknown-status', 'message' => null,
                    'started_at' => '2026-04-24 07:58:20', 'completed_at' => null,
                ],
                [
                    'step_key' => 'lifecycle.mark_active', 'service_id' => 21, 'job_id' => '42not-a-job',
                    'status' => 'running', 'message' => null,
                    'started_at' => '2026-04-24 07:58:25', 'completed_at' => null,
                ],
            ],
            'certificates' => [],
            'backups' => [],
            'backup_restores' => [],
            'mailboxes' => [],
            'email_accounts' => 5,
            'mail_settings' => [
                'hostname' => 'mail.example.test',
                'security' => 'SSL/TLS',
            ],
            'mail_forwarders' => [],
        ];

        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/service-detail.php';
        $output = (string) ob_get_clean();

        test_assert_true(str_contains($output, '/admin/jobs/39#provisioning-step-timeline'));
        test_assert_true(str_contains($output, '/admin/jobs/40#provisioning-step-timeline'));
        test_assert_true(!str_contains($output, '/admin/jobs/41'));
        test_assert_true(!str_contains($output, '/admin/jobs/42'));
        test_assert_true(str_contains($output, 'Provisioning steps'));
        test_assert_true(!str_contains($output,'SYNTHETIC_STAFF_BACKUP_PATH'));
        test_assert_true(str_contains($output,'Backup #19 completed.'));
        test_assert_true(str_contains($output, 'href="#service-step-1"'));
        test_assert_true(str_contains($output, 'Failure 1 of 1'));
        test_assert_true(!str_contains($output, 'Next failed step'));
        $originalSteps = $service['provisioning_steps'];
        $service['provisioning_steps'][2]['status'] = 'failed'; // Foreign service.
        $service['provisioning_steps'][] = $service['provisioning_steps'][1];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/admin/service-detail.php';
            $multiple = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            $service['provisioning_steps'] = $originalSteps;
        }
        test_assert_true(str_contains($multiple, 'Failure 2 of 2'));
        test_assert_true(str_contains($multiple, '>2 failed steps</a>'));
        test_assert_true(str_contains($multiple, 'href="#service-step-4">Next failed step'));
        test_assert_same(1, substr_count($multiple, 'id="service-step-4"'));
        test_assert_true(!str_contains($multiple, 'id="service-step-2"'));
        test_assert_true(!str_contains($multiple, 'synthetic-private-'));
        $preparedService = array_replace($service, ['status'=>'runtime_ready', 'service_type'=>'website_hosting']);
        ob_start();
        try { $service = $preparedService; require dirname(__DIR__, 2) . '/views/admin/service-detail.php'; $preparedWebsite = (string) ob_get_contents(); }
        finally { ob_end_clean(); }
        test_assert_true(str_contains($preparedWebsite, 'Public delivery is held pending frontend acceptance.'));
        test_assert_true(str_contains($preparedWebsite, '>Runtime ready</span>'));
        test_assert_true(!str_contains($preparedWebsite, '>runtime_ready</span>'));
        $service['service_type'] = 'email_service';
        ob_start();
        try { require dirname(__DIR__, 2) . '/views/admin/service-detail.php'; $preparedEmail = (string) ob_get_contents(); }
        finally { ob_end_clean(); }
        test_assert_true(str_contains($preparedEmail, 'Verify its delivery state before treating it as active.'));
        test_assert_true(!str_contains($preparedEmail, 'Public delivery is held pending frontend acceptance.'));
        $service = array_replace($service, ['status'=>'active', 'service_type'=>'website_hosting']);
        $fixtureExpiry = gmdate('Y-m-d H:i:s', time()+86400*89);
        $service['certificates'] = [
            ['id'=>27,'common_name'=>'fixture.example.test','provider'=>'acme-dns01-certbot',
                'status'=>'active','issued_at'=>'2026-11-01 08:00:00','expires_at'=>$fixtureExpiry,
                'last_error'=>'PRIVATE_CERTBOT_COMMAND dns-token=PRIVATE_SECRET'],
            ['id'=>28,'common_name'=>'invalid.example.test','provider'=>'PRIVATE_PROVIDER',
                'status'=>'failed','issued_at'=>'PRIVATE_TIMESTAMP','expires_at'=>null,
                'last_error'=>'Certbot certificate validity could not be verified.'],
            ['id'=>29,'common_name'=>'old.example.test','provider'=>'acme-dns01-certbot',
                'status'=>'active','issued_at'=>'2020-01-01 08:00:00','expires_at'=>'2020-04-01 08:00:00','last_error'=>null],
        ];
        ob_start();
        require dirname(__DIR__,2).'/views/admin/service-detail.php';
        $certificateHtml=(string)ob_get_clean();
        foreach (['id="certificate-27" tabindex="-1"', 'Certificate #27', 'Recorded active',
            'Saved expiry: '.substr($fixtureExpiry,0,16).' UTC', 'Expired on record', 'Latest certificate update needs review.',
            'Certificate validity was not confirmed.', 'Saved records do not verify live HTTPS.'] as $expected) {
            test_assert_true(str_contains($certificateHtml,$expected));
        }
        foreach (['PRIVATE_CERTBOT_COMMAND','PRIVATE_SECRET','PRIVATE_PROVIDER','PRIVATE_TIMESTAMP'] as $secret) {
            test_assert_true(!str_contains($certificateHtml,$secret));
        }
        $service['certificates']=[];

        foreach([false,true] as $verifiable) {
            $summary=['has_website'=>true];
            if($verifiable) { $summary['integrity']=['sha256'=>str_repeat('a',64),'size_bytes'=>2]; }
            $service['backups']=[['id'=>1,'backup_type'=>'manual','created_at'=>'2026-10-19','status'=>'completed',
                'content_summary'=>$summary,'storage_path'=>'/fixture/backup.json','last_error'=>null]];
            ob_start();
            require dirname(__DIR__,2).'/views/admin/service-detail.php';
            $output=(string)ob_get_clean();
            test_assert_same($verifiable,str_contains($output,'/backups/1/restore'));
            test_assert_same(!$verifiable,str_contains($output,'Create a new backup before restoring.'));
        }

        $legacyBackupRestoreBlocked = true;
        $checkedReleaseBinding = true;
        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/service-detail.php';
        $output = (string) ob_get_clean();
        test_assert_true(str_contains($output, 'Use a checked release backup to repair saved release data'));
        test_assert_true(str_contains($output, 'Website snapshot'));
        test_assert_true(!str_contains($output, '/backups/1/restore'));

        $releaseId = str_repeat('c', 64);
        $service['backups'][0]['content_summary'] = [
            'version' => 2, 'has_website' => true,
            'coverage' => ['scope' => \App\Services\CheckedBuilderReleaseBackup::SCOPE, 'checked_release' => true],
            'release_id' => $releaseId, 'integrity' => ['sha256' => str_repeat('a', 64), 'size_bytes' => 2],
        ];
        foreach ([null, $releaseId] as $selectedCheckedRelease) {
            ob_start();
            require dirname(__DIR__, 2) . '/views/admin/service-detail.php';
            $output = (string) ob_get_clean();
            test_assert_true(str_contains($output, 'Checked release backup'));
            test_assert_same($selectedCheckedRelease === null, str_contains($output, 'Repair saved release data'));
            test_assert_same($selectedCheckedRelease === $releaseId, str_contains($output, 'withdraw this release or select another one'));
        }

        foreach (['queued', 'running'] as $status) {
            $service['backup_restores'] = [[
                'id' => 4, 'status' => $status, 'backup_id' => 1, 'created_at' => '2026-10-19',
                'requested_by_name' => 'Admin', 'started_at' => null, 'completed_at' => null, 'last_error' => null, 'notes' => null,
            ]];
            $selectedCheckedRelease = null;
            ob_start();
            require dirname(__DIR__, 2) . '/views/admin/service-detail.php';
            $output = (string) ob_get_clean();
            test_assert_true(str_contains($output, 'Check restore history'));
            test_assert_true(!str_contains($output, '/backups/1/restore'));
        }
        $service['backup_restores'] = [];
        $checkedReleaseBinding = false;
        $selectedCheckedRelease = null;
        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/service-detail.php';
        $output = (string) ob_get_clean();
        test_assert_true(str_contains($output, 'Release repair unavailable'));
        test_assert_true(str_contains($output, 'original website, owner and primary address'));
        test_assert_true(!str_contains($output, 'withdraw this release'));
        test_assert_true(!str_contains($output, '/backups/1/restore'));
        test_assert_true(!str_contains($output, \App\Services\BackupRecoveryScope::DESCRIPTION));
        $checkedReleaseBinding = true;

        $app->db()->pdo()->exec("INSERT INTO users VALUES(2,1);
            CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);INSERT INTO roles VALUES(1,'admin');
            CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);INSERT INTO user_roles VALUES(2,1);
            CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY)");
        $authUser = ['id'=>2,'roles'=>['admin']];
        ob_start();
        try { require dirname(__DIR__, 2) . '/views/admin/service-detail.php'; $output = (string)ob_get_contents(); }
        finally { ob_end_clean(); }
        test_assert_true(str_contains($output, 'Provisioning steps'));
        test_assert_true(!str_contains($output, '/backups/1/restore'));
        test_assert_true(!str_contains($output, '/admin/services/21/suspend'));
        foreach (['Prepare website metadata', 'Completed', '2026-04-24 07:58:05', 'Prepare mail storage', 'Failed',
            'Ask an operator to check mail storage availability and permissions.', 'Other provisioning step',
            'Unknown', 'Running'] as $visible) {
            test_assert_true(str_contains($output, $visible), $visible);
        }
        foreach (['synthetic-old-success-detail', 'synthetic-private-', '/admin/jobs/41', '/admin/jobs/42'] as $hidden) {
            test_assert_true(!str_contains($output, $hidden), $hidden);
        }

        test_assert_true(str_contains($output, 'Provisioning job reference: #40'));
        test_assert_true(!str_contains($output, '/admin/jobs/40'));
        $service['mailboxes'] = [['id'=>81,'email_address'=>'synthetic@example.invalid','display_name'=>'Fixture',
            'status'=>'failed','quota_mb'=>1024,'provisioned_at'=>null,'responder_enabled'=>0,
            'last_error'=>'PRIVATE_MAILBOX_PATH and SQL text']];
        ob_start();
        try { require dirname(__DIR__, 2) . '/views/admin/service-detail.php'; $output = (string)ob_get_contents(); }
        finally { ob_end_clean(); }
        test_assert_true(str_contains($output,'id="staff-mailbox-81"'));
        test_assert_true(str_contains($output,'Mailbox needs review.'));
        test_assert_true(str_contains($output,'href="/admin/jobs?job_status=failed"'));
        test_assert_true(!str_contains($output,'PRIVATE_MAILBOX_PATH'));

    },
];
