<?php

declare(strict_types=1);

function adminJobsReviewFixture(): Tests\Support\SiteConnectionFixture
{
    require_once dirname(__DIR__) . '/Support/SiteConnectionFixture.php';
    $fixture = new Tests\Support\SiteConnectionFixture();
    $fixture->actor = 4;
    $fixture->pdo->exec("CREATE TABLE platform_owner(singleton INTEGER, user_id INTEGER);
        INSERT INTO platform_owner VALUES (1,4);
        ALTER TABLE jobs ADD COLUMN status TEXT DEFAULT 'queued';
        ALTER TABLE jobs ADD COLUMN attempts INTEGER DEFAULT 1;
        ALTER TABLE jobs ADD COLUMN max_attempts INTEGER DEFAULT 5;
        ALTER TABLE jobs ADD COLUMN reserved_by TEXT;
        ALTER TABLE jobs ADD COLUMN updated_at TEXT;
        ALTER TABLE jobs ADD COLUMN available_at TEXT;
        ALTER TABLE jobs ADD COLUMN reserved_at TEXT;
        ALTER TABLE jobs ADD COLUMN last_error TEXT DEFAULT 'PRIVATE_LEGACY_JOB_ERROR';
        UPDATE jobs SET status='failed' WHERE id=1;");
    $insert = $fixture->pdo->prepare("INSERT INTO jobs(id,type,status,payload_json,updated_at)
        VALUES (?,'synthetic.new','completed','PRIVATE_JOB_PAYLOAD','2026-12-07 10:00:00')");
    for ($id = 2; $id <= 60; $id++) { $insert->execute([$id]); }
    return $fixture;
}

function adminMaintenanceSweepFixture(Tests\Support\SiteConnectionFixture $fixture): void
{
    $write = $fixture->pdo->prepare("UPDATE jobs SET type=?,status=?,payload_json=?,updated_at=?,available_at=?,reserved_at=? WHERE id=?");
    $then = '2026-12-07 09:30:00';
    $write->execute(['backup.daily_sweep','queued','{"trigger":"system-scheduler","private":"PRIVATE_SCHEDULER_DETAIL"}',$then,$then,null,2]);
    $write->execute(['backup.daily_sweep','completed','{"trigger":"staff-manual"}',$then,$then,null,59]);
    $write->execute(['backup.daily_sweep','running','not-json PRIVATE_INVALID_PAYLOAD',$then,$then,$then,60]);
    $write->execute(['ssl.renewal_sweep','running','{"trigger":"system-scheduler"}',$then,$then,$then,3]);
    $write->execute(['dns.reconcile_sweep','queued','{"trigger":"system-scheduler"}',$then,'2099-12-09 10:00:00',null,4]);
}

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
    'Maintenance jobs report exact bounded scheduled evidence without manual or private details' => static function (): void {
        $fixture = adminJobsReviewFixture();
        try {
            adminMaintenanceSweepFixture($fixture);
            $before = $fixture->rows('jobs');
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $sweeps = (new App\Services\ScheduledSweepStatus())->recent($fixture->pdo,new DateTimeImmutable('2026-12-07T10:00:00Z'));
            test_assert_same(8,count($sweeps));
            $rows = array_column($sweeps,null,'label');
            test_assert_same(2,$rows['Daily backups']['id']);
            test_assert_true(str_contains((string) $rows['Daily backups']['note'],'Eligible for at least 15 minutes'));
            test_assert_same('Running',$rows['Certificate renewal']['status']);
            test_assert_true(str_contains((string) $rows['Certificate renewal']['note'],'Running for at least 15 minutes'));
            test_assert_same(null,$rows['DNS reconciliation']['note']);
            test_assert_same(null,$rows['Registrar status']['id']);
            test_assert_same('Not recorded',$rows['Registrar status']['status']);
            [$status,$headers,$html] = $fixture->dispatch('GET','/admin/jobs');
            test_assert_same(200,$status);
            test_assert_true(str_contains($headers['Cache-Control'],'private, no-store'));
            test_assert_true(str_contains($html,'Inspect sweep #2'));
            test_assert_true(!str_contains($html,'Inspect sweep #59'));
            test_assert_true(!str_contains($html,'PRIVATE_SCHEDULER_DETAIL'));
            test_assert_true(!str_contains($html,'PRIVATE_INVALID_PAYLOAD'));
            test_assert_same($before,$fixture->rows('jobs'));
        } finally { $fixture->close(); }
    },
    'Admin jobs find older exact references and show only bounded safe metadata' => static function (): void {
        $fixture = adminJobsReviewFixture();
        try {
            $before = $fixture->rows('jobs');
            $fixture->pdo->exec('PRAGMA query_only=ON');
            [$status, $headers, $recent] = $fixture->dispatch('GET','/admin/jobs');
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'private, no-store'));
            test_assert_same(50, substr_count($recent, '>Job #'));
            test_assert_true(!str_contains($recent, '>Job #1</a>'));
            [$status, , $exact] = $fixture->dispatch('GET','/admin/jobs',query:['job'=>'#1','job_status'=>'failed']);
            test_assert_same(200,$status);
            test_assert_same(1,substr_count($exact,'>Job #'));
            test_assert_true(str_contains($exact,'href="/admin/jobs/1">Job #1</a>'));
            test_assert_true(!str_contains($exact,'PRIVATE_LEGACY_JOB_ERROR'));
            test_assert_true(!str_contains($exact,'PRIVATE_EXISTING_JOB'));
            [$status, , $failed] = $fixture->dispatch('GET','/admin/jobs',query:['job_status'=>'failed']);
            test_assert_same(200,$status);
            test_assert_same(1,substr_count($failed,'>Job #'));
            [$status, , $none] = $fixture->dispatch('GET','/admin/jobs',query:['job'=>'1','job_status'=>'running']);
            test_assert_same(200,$status);
            test_assert_true(str_contains($none,'No jobs match these filters.'));
            foreach ([['job'=>['1']],['job'=>'9223372036854775808'],['job'=>'1 OR 1=1'],['job_status'=>['failed']],['job_status'=>'requeued']] as $query) {
                [$status, , $invalid] = $fixture->dispatch('GET','/admin/jobs',query:$query);
                test_assert_same(422,$status);
                test_assert_same(0,substr_count($invalid,'>Job #'));
            }
            foreach ([null,1,5] as $actor) {
                $fixture->actor = $actor;
                [$status, , $denied] = $fixture->dispatch('GET','/admin/jobs',query:['job'=>'#1']);
                test_assert_same($actor === null ? 302 : 403,$status);
                test_assert_true(!str_contains($denied,'synthetic.existing'));
            }
            test_assert_same($before,$fixture->rows('jobs'));
        } finally { $fixture->close(); }
    },
];
