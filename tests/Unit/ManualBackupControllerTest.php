<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/Support/ManualBackupFixture.php';

return [
    'Manual backup customer controller refreshes auth validates CSRF and service id then reports queue state accurately' => static function(): void {
        $real=manual_backup_fixture();$pdo=$real->db()->pdo();
        $auth=new class extends App\Services\AuthService {
            public ?array $current=['id'=>1,'customer_id'=>1,'roles'=>['customer']]; public int $refreshes=0;
            public function __construct(){} public function refreshUser():?array{$this->refreshes++;return $this->current;}
        };
        $app=new class($auth,$real->backups()) extends App\Application {
            public string $destination='';
            public function __construct(private readonly App\Services\AuthService $fakeAuth,private readonly App\Services\BackupService $realBackups){parent::__construct([]);}
            public function auth():App\Services\AuthService{return $this->fakeAuth;}
            public function backups():App\Services\BackupService{return $this->realBackups;}
            public function redirect(string $url,int $status=302):App\Http\Response{$this->destination=$url;return new App\Http\Response('',$status);}
        };
        $controller=new App\Controllers\CustomerController($app);$old=$_SESSION??[];
        try {
            $_SESSION['_csrf_token']='synthetic';consume_flashes();
            $request=static fn(mixed $id='10',mixed $token='synthetic')=>new App\Http\Request('POST','/services/10/backups',[],['_csrf'=>$token],'',[],[],['id'=>$id]);
            foreach ([null,[], 'wrong'] as $token) {$controller->createBackup($request('10',$token));test_assert_same(0,manual_backup_counts($pdo)['backups']);test_assert_same('/services/10#backups',$app->destination);consume_flashes();}
            foreach (['10oops','0','-1',[],str_repeat('9',30)] as $id) {$controller->createBackup($request($id));test_assert_same('/dashboard',$app->destination);test_assert_same(0,manual_backup_counts($pdo)['backups']);consume_flashes();}
            $auth->current=null;$controller->createBackup($request());test_assert_same('/login',$app->destination);
            $auth->current=['id'=>1,'customer_id'=>1,'roles'=>['admin']];$controller->createBackup($request());test_assert_same('/admin',$app->destination);
            $auth->current=['id'=>1,'customer_id'=>1,'roles'=>['customer']];$controller->createBackup($request('20'));test_assert_same('/dashboard',$app->destination);test_assert_same(0,manual_backup_counts($pdo)['backups']);consume_flashes();
            $pdo->exec("CREATE TRIGGER fail_queue BEFORE INSERT ON jobs WHEN NEW.type='backup.create' BEGIN SELECT RAISE(ABORT,'secret internal diagnostic'); END;");
            $controller->createBackup($request());$flashes=consume_flashes();test_assert_same('warning',$flashes[0]['type']);test_assert_true(str_contains($flashes[0]['message'],'could not confirm'));test_assert_true(!str_contains($flashes[0]['message'],'secret'));test_assert_same(0,manual_backup_counts($pdo)['backups']);
            $pdo->exec('DROP TRIGGER fail_queue');$controller->createBackup($request());test_assert_same('/services/10?backup_reference=1#backup-record-1',$app->destination);$flashes=consume_flashes();test_assert_same('success',$flashes[0]['type']);test_assert_true(str_contains($flashes[0]['message'],'queued, not finished'));test_assert_same(1,manual_backup_counts($pdo)['backups']);
            // New history and another tenant's job cannot replace the active manual reference.
            $real->backups()->queueManualBackupForCustomer(2,20,2);
            $pdo->exec("INSERT INTO backups(service_id,backup_type,status,created_at) VALUES(10,'daily','completed',NOW())");
            $beforeRepeat = manual_backup_counts($pdo);
            $controller->createBackup($request());
            test_assert_same('/services/10?backup_reference=1#backup-record-1',$app->destination);
            $flashes=consume_flashes();test_assert_same('info',$flashes[0]['type']);
            test_assert_same($beforeRepeat,manual_backup_counts($pdo));test_assert_true($auth->refreshes>=14);
        } finally {$_SESSION=$old;}
    },
    'Backup status help keeps request controls, progress and scope visible when closed' => static function (): void {
        $service = ['id' => 10, 'website' => ['id' => 11], 'backups' => [[
            'id' => 42, 'status' => 'completed', 'backup_type' => 'manual', 'storage_path' => '/private/fixture/site.backup',
            'created_at' => '2026-12-02 00:00:00', 'size_bytes' => 123, 'last_error' => null,
        ]]];
        $manual_backup_pending = true;
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/partials/service-backups.php';
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        test_assert_true(preg_match('~<details class="site-backup-record rounded px-3 mb-3">\s*<summary[^>]*>Help: read your backup status</summary>~', $html) === 1);
        [$before, $tail] = explode('<details', $html, 2);
        [$guide, $after] = explode('</details>', $tail, 2);
        test_assert_true(str_contains($before, 'action="/services/10/backups"'));
        test_assert_true(str_contains($before, 'id="backup-request-status"'));
        test_assert_true(str_contains($before, \App\Services\BackupRecoveryScope::DESCRIPTION));
        test_assert_true(str_contains($after, 'Backup reference #42'));
        test_assert_true(!str_contains($html, '/private/fixture/site.backup'));
        test_assert_true(str_contains($guide, 'contact support with the backup reference'));
        test_assert_true(str_contains($guide, 'This page does not perform restores.'));
        test_assert_true(str_contains($guide, 'src="/assets/scenes/sitecritter-workshop-red-v2-512.webp"'));
        test_assert_true(str_contains($guide, 'width="1536" height="1024" alt="" loading="lazy" decoding="async"'));
        test_assert_true(str_contains($guide, '1536.webp 1536w" sizes="180px"'));
        test_assert_true(!str_contains($guide, '<form') && !str_contains($guide, 'href='));
    },

    'Manual backup panel shows pending state without changing the limited recovery scope' => static function(): void {
        $render=static function(array $backups, bool $manual_backup_pending = false, ?array $website = ['id' => 11]):string {
            $service=['id'=>10,'backups'=>$backups,'website'=>$website];ob_start();try{require dirname(__DIR__,2).'/views/customer/partials/service-backups.php';return (string)ob_get_contents();}finally{ob_end_clean();}
        };
        $row=['id'=>1,'backup_type'=>'manual','status'=>'queued','created_at'=>'2026-10-31','storage_path'=>null,'size_bytes'=>null,'last_error'=>null];
        $html=$render([$row],true);test_assert_true(str_contains($html,'id="backups"')&&str_contains($html,'aria-describedby="backup-request-coverage backup-request-status" disabled'));test_assert_true(str_contains($html,'role="status"')&&str_contains($html,'queued or running'));
        test_assert_true(str_contains($html,e(App\Services\BackupRecoveryScope::DESCRIPTION)));test_assert_true(str_contains($html,'Back up builder content and settings'));
        foreach(['failed','completed'] as $status){$row['status']=$status;$html=$render([$row]);test_assert_true(!str_contains($html,'backup-request-coverage backup-request-status'));}
        $row['status']='running';$row['backup_type']='daily';test_assert_true(!str_contains($render([$row]),'backup-request-coverage backup-request-status'));
        test_assert_true(str_contains($render([]),'No backups yet.'));
        $recordOnly = $render([], false, null);
        test_assert_true(str_contains($recordOnly, 'Back up service information'));
        test_assert_true(str_contains($recordOnly, \App\Services\BackupRecoveryScope::SERVICE_ONLY_DESCRIPTION));
        test_assert_true(!str_contains($recordOnly, 'Back up builder content and settings'));

        $row['last_error']='SQL error at /var/private/backup.sql <script>bad</script>';
        $row['storage_path']='/var/private/backup.sql';$row['id']=42;
        $html=$render([$row]);
        test_assert_true(str_contains($html,'Backup reference #42'));
        test_assert_true(str_contains($html,'This backup failed. Contact support with its backup reference.'));
        test_assert_true(!str_contains($html,'/var/private/') && !str_contains($html,'SQL error') && !str_contains($html,'<script>'));
    },
    'backup activity distinguishes a newer failure from the latest recorded completion' => static function (): void {
        $row = ['backup_type' => 'manual', 'storage_path' => null, 'size_bytes' => null, 'last_error' => null];
        $failure = ['status' => 'failed', 'created_at' => '2026-12-02 06:00:00', 'last_error' => 'Fixture error'] + $row;
        $completion = ['status' => 'completed', 'created_at' => '2026-12-01 05:15:00', 'completed_at' => '2026-12-01 05:16:00'] + $row;
        $render = static function (array $backups): string {
            $service = ['id' => 10, 'backups' => $backups];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/partials/service-backups.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        };
        $html = $render([$failure, $completion]);
        test_assert_true(str_contains($html, 'Recorded 2026-12-02 06:00:00 UTC'));
        test_assert_true(str_contains($html, 'Use the backup reference below when asking for help.'));
        test_assert_true(str_contains($html, 'Completed 2026-12-01 05:16:00 UTC'));
        test_assert_true(str_contains($html, 'A completed entry does not verify that a restore will work.'));
        test_assert_true(!str_contains($html, 'No completed backup is recorded.'));
        $malformed = $render([['created_at' => '<today>'] + $failure, $completion]);
        test_assert_true(str_contains($malformed, 'Record time unavailable.'));
        test_assert_true(str_contains($malformed, 'Completed 2026-12-01 05:16:00 UTC'));
        test_assert_true(!str_contains($malformed, '&lt;today&gt;') && !str_contains($malformed, 'Fixture error'));
        unset($completion['completed_at']);
        test_assert_true(str_contains($render([$completion]), 'Recorded 2026-12-01 05:15:00 UTC; completion time not recorded.'));
        $completion['created_at'] = '2026-12-01';
        $dateOnly = $render([$completion]);
        test_assert_true(str_contains($dateOnly, 'Record and completion times unavailable.'));
        test_assert_true(!str_contains($dateOnly, '2026-12-01 00:00:00') && !str_contains($dateOnly, 'Recorded 2026-12-01'));
        test_assert_true(str_contains($render([$failure]), 'No completed backup is recorded.'));
        test_assert_true(!str_contains($render([]), 'id="backup-summary-heading"'));
    },
];
