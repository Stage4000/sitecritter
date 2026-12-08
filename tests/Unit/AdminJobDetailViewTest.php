<?php

declare(strict_types=1);

return [
    'admin job detail renders provisioning step timeline when available' => static function (): void {
        $_SESSION = [];

        $job = [
            'id' => 77,
            'type' => 'service.provision',
            'status' => 'completed',
            'attempts' => 1,
            'max_attempts' => 5,
            'reserved_by' => 'node-worker-1',
            'updated_at' => '2026-04-24 08:00:00',
            'saved_references' => ['Service' => 33],
            'payload' => ['private' => 'PRIVATE_LEGACY_INPUT'],
            'attempts_log' => [
                [
                    'attempt_number' => 1,
                    'worker_name' => 'node-worker-1',
                    'status' => 'completed',
                    'started_at' => '2026-04-24 07:59:00',
                    'finished_at' => '2026-04-24 08:00:00',
                    'diagnostic' => null,
                    'error_message' => 'PRIVATE_LEGACY_ERROR',
                ],
            ],
            'provisioning_steps' => [
                [
                    'step_key' => 'filesystem.ensure_site_structure',
                    'status' => 'completed',
                    'message' => 'Website root directories are ready.',
                    'started_at' => '2026-04-24 07:59:05',
                    'completed_at' => '2026-04-24 07:59:06',
                ],
            ],
        ];

        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/job-detail.php';
        $output = (string) ob_get_clean();

        test_assert_true(str_contains($output, 'Provisioning step timeline'));
        test_assert_true(str_contains($output, 'filesystem.ensure_site_structure'));
        test_assert_true(str_contains($output, '<dt>Service</dt><dd>#33</dd>'));
        test_assert_true(str_contains($output, '2026-04-24 07:59:05'));
        test_assert_true(!str_contains($output, 'Website root directories are ready.'));
        test_assert_true(!str_contains($output, 'PRIVATE_LEGACY_'));
    },
];
