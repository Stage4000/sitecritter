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
                    'label' => 'Prepare website storage',
                    'status' => 'Completed',
                    'next_check' => 'Ask an operator to check website storage availability and permissions.',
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
        test_assert_true(str_contains($output, 'Prepare website storage'));
        test_assert_true(str_contains($output, '<dt>Service</dt><dd>#33</dd>'));
        test_assert_true(str_contains($output, '2026-04-24 07:59:05'));
        test_assert_true(!str_contains($output, 'Website root directories are ready.'));
        test_assert_true(!str_contains($output, 'PRIVATE_LEGACY_'));
    },
    'Admin job route shows only exact service steps and explains their limits' => static function (): void {
        $fixture = adminJobsReviewFixture();
        try {
            $pdo = $fixture->pdo;
            $pdo->exec("CREATE TABLE job_attempts(id INTEGER, job_id INTEGER, attempt_number INTEGER,
                status TEXT, worker_name TEXT, error_message TEXT, started_at TEXT, finished_at TEXT);
                CREATE TABLE provisioning_steps(id INTEGER, job_id INTEGER, service_id INTEGER,
                step_key TEXT, status TEXT, started_at TEXT, completed_at TEXT);
                UPDATE jobs SET type='service.provision' WHERE id=1;
                INSERT INTO provisioning_steps VALUES
                (1,1,17,'runtime.ensure_active','failed','2026-12-07 09:24:00',NULL),
                (2,1,18,'filesystem.ensure_mail_storage','completed','2026-12-07 09:25:00',NULL),
                (3,2,17,'native.runtime_ready_held','completed','2026-12-07 09:26:00',NULL),
                (4,1,17,'PRIVATE_PROVIDER_STEP','PRIVATE_BAD_STATUS','2026-12-07 09:27:00',NULL);");
            $payload = $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=1');
            $payload->execute(['{"service_id":17}']);
            $before = $pdo->query('SELECT * FROM provisioning_steps ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            [$status, $headers, $html] = $fixture->dispatch('GET','/admin/jobs/1');
            test_assert_same(200,$status);
            test_assert_true(str_contains($headers['Cache-Control'],'private, no-store'));
            test_assert_true(str_contains($html,'Prepare website runtime'));
            test_assert_true(str_contains($html,'Ask an operator to check whether the website runtime is available.'));
            test_assert_true(str_contains($html,'not confirmation that the service is live'));
            test_assert_true(str_contains($html,'Other provisioning step'));
            foreach (['Prepare mail storage','Prepare isolated runtime','2026-12-07 09:25:00',
                '2026-12-07 09:26:00','PRIVATE_PROVIDER_STEP','PRIVATE_BAD_STATUS'] as $hidden) {
                test_assert_true(!str_contains($html,$hidden));
            }
            foreach (['{"service_id":"017"}','{}','not json'] as $unbound) {
                $payload->execute([$unbound]);
                [$status, , $html] = $fixture->dispatch('GET','/admin/jobs/1');
                test_assert_same(200,$status);
                test_assert_true(str_contains($html,'No saved provisioning steps match this job and its service.'));
                test_assert_true(!str_contains($html,'Prepare website runtime'));
            }
            test_assert_same($before,$pdo->query('SELECT * FROM provisioning_steps ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        } finally { $fixture->close(); }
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
