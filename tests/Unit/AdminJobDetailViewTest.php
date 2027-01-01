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

/** Give the private job dispatcher a mix of scheduled, manual and delayed work. */
function adminMaintenanceReviewFixture(): Tests\Support\SiteConnectionFixture
{
    $fixture = adminJobInspectionFixture();
    $write = $fixture->pdo->prepare("UPDATE jobs SET type=?,status=?,attempts=?,max_attempts=3,
        updated_at=?,available_at=?,reserved_at=?,payload_json=? WHERE id=?");
    $then = '2001-01-01 00:00:00';
    $scheduled = '{"trigger":"system-scheduler","other":"PRIVATE_SCHEDULER_DETAIL"}';
    $fixture->pdo->exec("INSERT INTO job_attempts VALUES
        (5,56,3,'requeued','worker-02','PRIVATE_WORKER_DETAILS','2001-01-01 00:00:00','2001-01-01 00:00:02')");
    $write->execute(['backup.daily_sweep','queued',3,$then,$then,null,$scheduled,56]);
    $write->execute(['billing.renewal_sweep','completed',1,$then,$then,null,$scheduled,55]);
    $write->execute(['ssl.renewal_sweep','running',3,$then,$then,$then,$scheduled,54]);
    $write->execute(['dns.reconcile_sweep','queued',0,$then,'2099-12-07 10:00:00',null,$scheduled,53]);
    $write->execute(['backup.daily_sweep','completed',1,$then,$then,null,'{"trigger":"staff-manual"}',57]);
    return $fixture;
}

/** Real admin routes with repeated tasks, incomplete evidence and deliberately private diagnostics. */
function adminJobInspectionFixture(): Tests\Support\SiteConnectionFixture
{
    $fixture = adminJobsReviewFixture();
    $pdo = $fixture->pdo;
    $pdo->exec("CREATE TABLE job_attempts(id INTEGER, job_id INTEGER, attempt_number INTEGER,
            status TEXT, worker_name TEXT, error_message TEXT, started_at TEXT, finished_at TEXT);
        CREATE TABLE provisioning_steps(id INTEGER, job_id INTEGER, service_id INTEGER,
            step_key TEXT, status TEXT, started_at TEXT, completed_at TEXT);
        UPDATE jobs SET type='backup.create' WHERE id>1;
        UPDATE jobs SET type='service.provision', attempts=3, status='failed' WHERE id IN (60,58);
        UPDATE jobs SET status='failed' WHERE id=59;
        UPDATE jobs SET status='running',reserved_by='worker-02' WHERE id=57;
        UPDATE jobs SET status='queued',attempts=0 WHERE id=56;
        INSERT INTO job_attempts VALUES
            (1,60,1,'interrupted','worker-01','PRIVATE_WORKER_DETAILS','2026-12-07 09:18:10','2026-12-07 09:18:14'),
            (2,60,2,'requeued','worker-02','PRIVATE_LEGACY_ATTEMPT','2026-12-07 09:20:00','2026-12-07 09:20:05'),
            (3,60,3,'failed','worker-01','A database operation failed while processing this job.','2026-12-07 09:24:00','2026-12-07 09:25:29'),
            (4,59,1,'failed','worker-03','PRIVATE_LAST_ERROR','2026-12-07 09:20:00','2026-12-07 09:20:05');
        INSERT INTO provisioning_steps VALUES
            (1,60,17,'filesystem.ensure_site_structure','completed','2026-12-07 09:24:00','2026-12-07 09:24:06'),
            (2,60,17,'runtime.ensure_active','failed','2026-12-07 09:24:25',NULL),
            (3,60,18,'PRIVATE_STEP','failed','2026-12-07 09:24:47',NULL);");
    $pdo->prepare('UPDATE jobs SET id=9223372036854775807, type=?, reserved_by=? WHERE id=2')
        ->execute([str_repeat('legacy.', 14) . '<b>sample</b>', str_repeat('worker-', 30)]);
    $pdo->prepare('UPDATE jobs SET payload_json=? WHERE id=60')
        ->execute(['{"service_id":17,"website_id":24,"private":"PRIVATE_PAYLOAD"}']);
    return $fixture;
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
    'Scheduled maintenance separates exhausted attempts from running or deliberately delayed work' => static function (): void {
        $fixture = adminMaintenanceReviewFixture();
        try {
            $fixture->pdo->exec('PRAGMA query_only=ON');
            $before = $fixture->rows('jobs');
            $sweeps = (new App\Services\ScheduledSweepStatus())->recent($fixture->pdo);
            test_assert_same(56, $sweeps[0]['id']);
            test_assert_same('Queued', $sweeps[0]['status']);
            test_assert_same(true, $sweeps[0]['review']);
            test_assert_true(!str_contains($sweeps[0]['note'], 'Eligible'));
            $records = array_column($sweeps, null, 'id');
            test_assert_same(false, $records[53]['review']);
            test_assert_same('Running', $records[54]['status']);
            test_assert_true(str_contains($records[54]['note'], 'Running for at least'));
            test_assert_true(str_contains($records[55]['note'], 'Last completion'));
            test_assert_same(['backup.daily_sweep'], $fixture->app->queue()->pendingTypes(['backup.daily_sweep']));
            foreach (['/admin/jobs', '/admin/jobs/56'] as $path) {
                [$status, $headers, $html] = $fixture->dispatch('GET', $path);
                test_assert_same(200, $status);
                test_assert_true(str_contains($headers['Cache-Control'], 'private, no-store'));
                test_assert_true(str_contains($html, 'Attempt limit reached'));
                test_assert_true(!str_contains($html, 'PRIVATE_'));
            }
            [, , $filtered] = $fixture->dispatch('GET', '/admin/jobs', query: ['job_status'=>'queued']);
            test_assert_true(str_contains($filtered, 'Attempt limit reached'));
            test_assert_true(!str_contains($filtered, 'Scheduled maintenance'));
            [, , $running] = $fixture->dispatch('GET', '/admin/jobs/54');
            test_assert_true(!str_contains($running, 'Attempt limit reached'));
            foreach ([null, 1, 5] as $actor) {
                $fixture->actor = $actor;
                foreach (['/admin/jobs', '/admin/jobs/56'] as $path) {
                    [$status, , $denied] = $fixture->dispatch('GET', $path);
                    test_assert_same($actor === null ? 302 : 403, $status);
                    test_assert_true(!str_contains($denied, 'Attempt limit reached'));
                }
            }
            test_assert_same($before, $fixture->rows('jobs'));
        } finally { $fixture->close(); }
    },
    'A queued job without retained attempts links to alert history instead of an empty log' => static function (): void {
        $fixture = adminJobInspectionFixture();
        try {
            $fixture->pdo->exec('UPDATE jobs SET attempts=max_attempts WHERE id=56');
            $fixture->pdo->exec('PRAGMA query_only=ON');
            [$status, , $html] = $fixture->dispatch('GET', '/admin/jobs/56');
            test_assert_same(200, $status);
            test_assert_true(str_contains($html, 'Review recent alerts'));
            test_assert_true(str_contains($html, 'individual entries are unavailable'));
            test_assert_true(!str_contains($html, 'Review attempts'));
        } finally { $fixture->close(); }
    },
    'Unavailable scheduled evidence keeps ordinary searches usable without implying zero runs' => static function (): void {
        $fixture = adminJobsReviewFixture();
        try {
            $fixture->pdo->exec('ALTER TABLE jobs DROP COLUMN reserved_at');
            $fixture->pdo->exec('PRAGMA query_only=ON');
            [$status, , $html] = $fixture->dispatch('GET', '/admin/jobs');
            test_assert_same(200, $status);
            test_assert_true(str_contains($html, 'Scheduled maintenance unavailable'));
            test_assert_true(!str_contains($html, 'tasks with a queue record'));
            test_assert_true(str_contains($html, 'Job #60'));
            [, , $filtered] = $fixture->dispatch('GET', '/admin/jobs', query: ['job'=>'#1']);
            test_assert_true(str_contains($filtered, 'Job #1'));
            test_assert_true(!str_contains($filtered, 'Scheduled maintenance unavailable'));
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
    'Admin jobs show only the current failure and keep older evidence in the timeline' => static function (): void {
        $fixture = adminJobInspectionFixture();
        try {
            $pdo = $fixture->pdo;
            $before = $pdo->query('SELECT total_changes()')->fetchColumn();
            [$status, $headers, $view] = $fixture->dispatch('GET', '/admin/jobs/60', query:['from'=>'failed-task']);
            test_assert_same(200, $status);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(str_contains($view, 'href="#job-step-1"'));
            test_assert_true(str_contains($view, 'Only failures and requeues (2)'));
            test_assert_true(str_contains($view, 'Only failed steps (1)'));
            test_assert_true(str_contains($view, '1m 29s'));
            test_assert_true(!str_contains($view, 'PRIVATE_'));
            test_assert_true(!str_contains($view, '09:24:47'));
            test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());

            // A failed step from a previous attempt must not displace the latest evidence.
            $pdo->exec("UPDATE provisioning_steps SET started_at='2026-12-07 09:20:01' WHERE id=2");
            [, , $stale] = $fixture->dispatch('GET', '/admin/jobs/60');
            test_assert_true(!str_contains($stale, 'href="#job-step-1"'));
            test_assert_true(str_contains($stale, 'href="#job-attempt-1"'));
            test_assert_true(str_contains($stale, 'Prepare website runtime'));
            $pdo->exec("UPDATE jobs SET status='completed' WHERE id=60");
            [, , $recovered] = $fixture->dispatch('GET', '/admin/jobs/60');
            test_assert_true(!str_contains($recovered, 'class="job-next-check"'));
            test_assert_true(str_contains($recovered, 'Prepare website runtime'));
            [, , $redacted] = $fixture->dispatch('GET', '/admin/jobs/59');
            test_assert_true(!str_contains($redacted, 'PRIVATE_'));
            test_assert_true(str_contains($redacted, 'This attempt recorded an error. Private details are withheld.'));
            [, , $unknown] = $fixture->dispatch('GET', '/admin/jobs/58');
            test_assert_true(str_contains($unknown, 'No attempts have been recorded.'));
            test_assert_true(!str_contains($unknown, 'href="#job-attempt-1"'));
        } finally {
            $fixture->close();
        }
    },
    'Admin failure hint needs a matching attempt and consistent step dates' => static function (): void {
        $attempt = ['status'=>'failed', 'attempt_number'=>'3', 'started_at'=>'2026-12-07 08:00:00',
            'finished_at'=>'2026-12-07 08:05:00'];
        $step = ['status'=>'Failed', 'started_at'=>'2026-12-07 08:04:00', 'completed_at'=>'2026-12-07 08:04:30'];
        test_assert_same('step', \App\Services\JobPresentation::failureTarget(3, $attempt, $step));
        test_assert_same(null, \App\Services\JobPresentation::failureTarget(4, $attempt, $step));
        test_assert_same(null, \App\Services\JobPresentation::failureTarget(3, ['status'=>'completed'] + $attempt, $step));
        foreach ([['started_at'=>'yesterday'], ['completed_at'=>'2026-12-07 07:59:59'],
            ['completed_at'=>'2026-12-07 08:05:01'], ['status'=>'Completed']] as $changed) {
            test_assert_same('attempt', \App\Services\JobPresentation::failureTarget(3, $attempt, $changed + $step));
        }
    },
    'Administrator job duration requires a valid ordered pair of saved timestamps' => static function (): void {
        $start = '2026-12-07 09:00:00';
        test_assert_same('0s', \App\Services\JobPresentation::elapsed($start, $start));
        test_assert_same('26h 1m 3s', \App\Services\JobPresentation::elapsed($start, '2026-12-08T12:01:03+01:00'));
        foreach ([null, '', 'yesterday', '2026-02-30 12:00:00', '2026-12-07 08:59:59'] as $end) {
            test_assert_same(null, \App\Services\JobPresentation::elapsed($start, $end));
        }
    },
];
