<?php

declare(strict_types=1);

return [
    'admin service detail renders provisioning steps when present' => static function (): void {
        $_SESSION = [];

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
            'events' => [],
            'provisioning_steps' => [
                [
                    'step_key' => 'website.ensure_baseline_content',
                    'status' => 'completed',
                    'message' => 'Starter homepage revision created.',
                    'started_at' => '2026-04-24 07:58:00',
                    'completed_at' => '2026-04-24 07:58:05',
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

        test_assert_true(str_contains($output, 'Provisioning steps'));
        test_assert_true(str_contains($output, 'website.ensure_baseline_content'));
        test_assert_true(str_contains($output, 'Starter homepage revision created.'));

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
        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/service-detail.php';
        $output = (string) ob_get_clean();
        test_assert_true(str_contains($output, 'Restore is unavailable for this website'));
        test_assert_true(str_contains($output, 'Website snapshot'));
        test_assert_true(!str_contains($output, '/backups/1/restore'));
    },
];
