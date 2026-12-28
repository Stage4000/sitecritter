<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';

$scenario = $argv[1] ?? '';
if ($scenario === 'manual-post') {
    require dirname(__DIR__) . '/Support/ManualBackupFixture.php';
    $_SESSION = ['_csrf_token'=>'synthetic-backup-summary'];
    $fixture = manual_backup_fixture();
    $pdo = $fixture->db()->pdo();
    $pdo->exec("INSERT INTO backups(id,service_id,backup_type,status,created_at) VALUES(41,10,'manual','failed',NOW())");
    if (($argv[2] ?? '') === 'repeat') {
        $fixture->backups()->queueManualBackupForCustomer(1, 10, 1);
        $pdo->exec("INSERT INTO backups(id,service_id,backup_type,status,created_at) VALUES(43,10,'daily','completed',NOW())");
    }
    $app = new class ($fixture->backups()) extends App\Application {
        public function __construct(private readonly App\Services\BackupService $fixture) { parent::__construct([]); }
        public function backups(): App\Services\BackupService { return $this->fixture; }
        public function auth(): App\Services\AuthService
        {
            return new class ($this) extends App\Services\AuthService {
                public function refreshUser(): ?array { return ['id'=>1, 'customer_id'=>1, 'roles'=>['customer']]; }
            };
        }
    };
    parse_str($argv[3] ?? '', $body);
    $request = new App\Http\Request('POST', '/services/10/backups', [], $body, '', [], [], ['id'=>'10']);
    $response = (new App\Controllers\CustomerController($app))->createBackup($request);
    $headers = (new ReflectionProperty($response, 'headers'))->getValue($response);
    echo json_encode(['location'=>$headers['Location'], 'flashes'=>consume_flashes(),
        'manualCount'=>(int) $pdo->query("SELECT COUNT(*) FROM backups WHERE id>41 AND backup_type='manual'")->fetchColumn()], JSON_THROW_ON_ERROR);
    exit;
}
$backupReferenceInput = $argv[2] ?? null;
$restoreReferenceInput = $argv[3] ?? null;
$backupPageInput = $argv[4] ?? null;
$backupStatusInput = $argv[5] ?? null;
if (!in_array($scenario, ['failure', 'failure-no-completion', 'unstarted', 'pending', 'completed', 'custom', 'email', 'paged', 'withdrawn', 'counts', 'counts-order', 'manual-receipt', 'completion-order', 'completion-unrecorded', 'restore-chronology'], true)) { exit(1); }

$_SESSION = ['_csrf_token' => 'synthetic-backup-summary'];
$base = ['backup_type' => 'manual', 'storage_path' => null, 'size_bytes' => null, 'last_error' => null];
$older = ['id' => 41, 'status' => 'completed', 'created_at' => '2026-12-01 05:00:00',
    'completed_at' => '2026-12-01 05:16:00', 'storage_path' => '/private/fixture/site.backup'] + $base;
$failed = ['id' => 42, 'status' => 'failed', 'created_at' => '2026-12-02 05:00:00', 'last_error' => 'SQL error: /private/fixture/site.backup'] + $base;
$queued = ['status' => 'queued', 'created_at' => '2026-12-02 05:00:00'] + $base;
$manual_backup_pending = $scenario === 'pending';
$showSavedBackupDownloads = $scenario !== 'email';
$older['content_summary'] = ['coverage' => \App\Services\BackupRecoveryScope::coverage(true)];
$serviceOnly = ['id' => 40, 'content_summary' => ['coverage' => \App\Services\BackupRecoveryScope::coverage(false)]] + $older;
$unknown = ['id' => 39, 'content_summary' => []] + $older;
$checked = ['id' => 38, 'content_summary' => ['coverage' => ['scope' => \App\Services\CheckedBuilderReleaseBackup::SCOPE]]] + $older;
$recordOnly = in_array($scenario, ['custom', 'email'], true);
$checked['content_summary'] = [
    'version'=>2,'has_website'=>true,
    'coverage'=>['scope'=>\App\Services\CheckedBuilderReleaseBackup::SCOPE,'checked_release'=>true],
    'release_id'=>str_repeat('a',64),'integrity'=>['sha256'=>str_repeat('b',64),'size_bytes'=>123],
] + $checked['content_summary'];
$unknown['content_summary'] = ['release_id'=>'unverified'] + $checked['content_summary'];
$service = ['id' => 10, 'website' => $recordOnly ? null : ['id' => 11],
    'service_type' => $scenario === 'email' ? 'email_service' : 'website_hosting', 'backups' => $manual_backup_pending ? [$queued] : ($recordOnly ? [] : [$failed, $older, $serviceOnly, $unknown, $checked]),
    'backup_restores' => ($manual_backup_pending || $recordOnly) ? [] : [
        ['id' => 7, 'backup_id' => 41, 'status' => match ($scenario) {'completed'=>'completed', 'withdrawn'=>'cancelled', default=>'failed'}, 'created_at' => '2026-12-01 06:00:00',
            'started_at' => in_array($scenario, ['withdrawn', 'unstarted'], true) ? null : '2026-12-01 06:15:00',
            'completed_at' => in_array($scenario, ['completed', 'failure', 'withdrawn'], true) ? '2026-12-01 06:18:21' : null,
         'execution_claim' => $scenario === 'unstarted' ? null : str_repeat('c',64),
         'last_error' => $scenario === 'unstarted' ? \App\Services\RestoreExecutionClaims::NOT_STARTED : 'SQL error: /private/fixture/site.backup', 'notes' => 'private operator notes'],
        ['id' => 8, 'backup_id' => 999, 'status' => 'completed', 'created_at' => '2026-12-01 08:00:00'],
        ['id' => 6, 'backup_id' => 38, 'status' => 'completed', 'created_at' => '2026-11-30 08:00:00'],
    ]];
if ($scenario === 'failure-no-completion') {
    $service['backups'] = [$failed];
    $service['backup_restores'] = [];
}
if ($scenario === 'manual-receipt') {
    $manual_backup_pending = true;
    $service['backups'] = [['id'=>43, 'backup_type'=>'daily'] + $older, ['id'=>42] + $queued, ['id'=>41] + $failed];
    $service['backup_restores'] = [];
}
if ($scenario === 'completion-order' || $scenario === 'completion-unrecorded') {
    $service['backups'] = [
        ['id'=>45, 'completed_at'=>'9999-01-01 00:00:00'] + $failed,
        ['id'=>44, 'created_at'=>'2026-12-03 05:00:00', 'completed_at'=>'2026-02-30 05:16:00',
            'content_summary'=>$unknown['content_summary']] + $older,
        ['id'=>43, 'created_at'=>'2026-12-02 06:30:00', 'completed_at'=>'2026-12-02 06:20:00'] + $older,
        ['id'=>42, 'completed_at'=>$scenario === 'completion-order' ? '2026-12-02 05:16:00' : null] + $older,
        ['id'=>41, 'created_at'=>'2026-12-01 04:30:00', 'completed_at'=>$scenario === 'completion-order' ? '2026-12-02 06:15:00' : null,
            'content_summary'=>$serviceOnly['content_summary']] + $older,
        ['id'=>40, 'created_at'=>'2026-12-01 03:00:00', 'completed_at'=>'9999-12-31 12:00:00'] + $older,
        ['id'=>39, 'created_at'=>'private diagnostic /not-a-date', 'completed_at'=>'2026-12-01 07:00:00'] + $older,
    ];
    $service['backup_restores'] = [];
}
if ($scenario === 'restore-chronology') {
    $template = ['backup_id'=>41, 'status'=>'completed', 'created_at'=>'2026-12-11 05:16:00'];
    $service['backup_restores'] = [
        ['id'=>7, 'started_at'=>'2026-12-11 05:17:00', 'completed_at'=>'2026-12-11 05:15:59'] + $template,
        ['id'=>6, 'started_at'=>'2026-12-11T08:17:00+03:00', 'completed_at'=>'2026-12-11T09:21:02+04:00'] + $template,
        ['id'=>5, 'status'=>'queued', 'completed_at'=>'2026-12-11 05:27:00'] + $template,
        ['id'=>4, 'status'=>'failed', 'completed_at'=>'2026-02-31 05:21:00'] + $template,
        ['id'=>3, 'status'=>'cancelled', 'started_at'=>null, 'completed_at'=>'2099-12-11 05:21:00'] + $template,
    ];
}
if (in_array($scenario, ['counts', 'counts-order'], true)) {
    $integrity = ['sha256'=>str_repeat('b',64),'size_bytes'=>21];
    $withCount = ['version'=>1,'has_website'=>true,'coverage'=>\App\Services\BackupRecoveryScope::coverage(true),'integrity'=>$integrity];
    $service['backups'][1]['content_summary'] = $withCount + ['page_count'=>4];
    $service['backups'][3]['content_summary'] = $withCount + ['page_count'=>0];
    $service['backups'][4]['content_summary'] = ['version'=>2,'has_website'=>true,'page_count'=>6,
        'release_id'=>str_repeat('c',64),'integrity'=>$integrity,
        'coverage'=>['scope'=>\App\Services\CheckedBuilderReleaseBackup::SCOPE,'checked_release'=>true]];
    if ($scenario === 'counts-order') {
        $service['backups'][1]['created_at'] = '2026-12-01 05:10:00';
        $service['backups'][3]['completed_at'] = '2026-12-01 05:20:00';
        $service['backups'] = [
            ['id'=>45,'completed_at'=>'9999-12-30 00:00:00','content_summary'=>$withCount + ['page_count'=>99]] + $older,
            ['id'=>44,'created_at'=>'2026-12-02 06:00:00','completed_at'=>'2026-12-02 05:00:00',
                'content_summary'=>$withCount + ['page_count'=>98]] + $older,
            ...$service['backups'],
        ];
    }
}
if ($scenario === 'paged') {
    $service['backup_restores'][] = ['id'=>5, 'backup_id'=>38, 'status'=>'failed', 'created_at'=>'2026-11-30 07:00:00'];
    $recentFailures = [];
    foreach (range(65, 48) as $reference) {
        $recentFailures[] = ['id' => $reference] + $failed;
    }
    $service['backups'] = [...$recentFailures, ...$service['backups']];
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Backup summary fixture</title>
<link rel="stylesheet" href="/test-bootstrap.css">
<link rel="stylesheet" href="/assets/app.css">
<link rel="stylesheet" href="/assets/panel-product.css">
</head>
<body class="site-product-panel"><main id="sitecritter-app-main"><div class="container site-service-overview py-3">
<?php require dirname(__DIR__, 2) . '/views/customer/partials/service-backups.php'; ?>
</div></main></body></html>
