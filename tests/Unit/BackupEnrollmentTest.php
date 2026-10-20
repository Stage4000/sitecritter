<?php

declare(strict_types=1);

use App\Services\BackupService;
use App\Services\BackupSnapshotIntegrity;
use App\Services\BuilderService;
use App\Services\ServiceQueryService;
use Tests\Support\BackupSnapshotApplication;
use Tests\Support\FakeServiceQueryService;

require_once dirname(__DIR__) . '/Support/BackupSnapshotFakes.php';

function backup_enrollment_fixture(callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-restore-enrollment-' . bin2hex(random_bytes(8));
    mkdir($root . '/service-1/public', 0700, true);
    foreach (['index.html' => 'Custom homepage', 'index.php' => '<?php echo "Custom";', '.htaccess' => 'DirectoryIndex index.php'] as $name => $bytes) {
        file_put_contents($root . '/service-1/public/' . $name, $bytes);
    }
    try {
        $app = new class($root) extends BackupSnapshotApplication {
            public function services(): ServiceQueryService
            {
                $query = new FakeServiceQueryService();
                $query->servicesById[1] = [
                    'id' => 1, 'name' => 'Fixture', 'customer_name' => 'Fixture',
                    'service_type' => 'website_hosting', 'builder_enabled' => 1,
                    'status' => 'active', 'suspension_reason' => null,
                    'website' => $this->db()->pdo()->query('SELECT * FROM websites WHERE service_id = 1')->fetch() ?: null,
                ];
                return $query;
            }

            public function builder(): BuilderService { return new BuilderService($this); }
        };
        $test($app, $root);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

function backup_enrollment_snapshot(BackupSnapshotApplication $app, int $snapshotEnrollment): BackupService
{
    $pdo = $app->db()->pdo();
    $pdo->exec("INSERT INTO backups (id,service_id,status) VALUES (1,1,'queued')");
    $service = new BackupService($app);
    $service->handle(['payload' => ['backup_id' => 1]]);
    $backup = $pdo->query('SELECT * FROM backups WHERE id = 1')->fetch();
    $summary = json_decode($backup['content_summary_json'], true, 512, JSON_THROW_ON_ERROR);
    $snapshot = json_decode(BackupSnapshotIntegrity::read($backup['storage_path'], $summary['integrity']), true, 512, JSON_THROW_ON_ERROR);
    // Even a valid, verified snapshot cannot decide destination enrollment.
    $snapshot['website']['builder_enrolled'] = $snapshotEnrollment;
    $snapshot['website']['theme']['builder_enrolled'] = $snapshotEnrollment;
    $summary['integrity'] = BackupSnapshotIntegrity::write($backup['storage_path'], json_encode($snapshot, JSON_THROW_ON_ERROR));
    $update = $pdo->prepare('UPDATE backups SET content_summary_json = :summary WHERE id = 1');
    $update->execute(['summary' => json_encode($summary, JSON_THROW_ON_ERROR)]);
    return $service;
}

$tests = [];
foreach ([false, true] as $removeDestination) {
    $tests['Verified restore cannot enroll ' . ($removeDestination ? 'a new' : 'an existing') . ' destination or overwrite custom output'] = static function () use ($removeDestination): void {
        backup_enrollment_fixture(static function ($app, $root) use ($removeDestination): void {
            $service = backup_enrollment_snapshot($app, 1);
            $pdo = $app->db()->pdo();
            if ($removeDestination) { $pdo->exec('DELETE FROM websites WHERE service_id = 1'); }
            $service->queueRestore(1, 1, null);
            $service->handleRestore(['payload' => ['backup_restore_id' => 1, 'backup_id' => 1]]);
            test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites WHERE service_id = 1')->fetchColumn());
            test_assert_same('completed', $pdo->query('SELECT status FROM backup_restores')->fetchColumn());
            foreach (['index.html' => 'Custom homepage', 'index.php' => '<?php echo "Custom";', '.htaccess' => 'DirectoryIndex index.php'] as $name => $bytes) {
                test_assert_same($bytes, file_get_contents($root . '/service-1/public/' . $name));
            }
        });
    };
}
$tests['Snapshot enrollment cannot revoke current destination enrollment'] = static function (): void {
    $root = sys_get_temp_dir() . '/sitecritter-restore-current-' . bin2hex(random_bytes(8));
    mkdir($root . '/service-1/public', 0700, true);
    try {
        $app = new BackupSnapshotApplication($root);
        $app->db()->pdo()->exec('UPDATE websites SET builder_enrolled = 1');
        $service = backup_enrollment_snapshot($app, 0);
        $service->queueRestore(1, 1, null);
        $service->handleRestore(['payload' => ['backup_restore_id' => 1, 'backup_id' => 1]]);
        test_assert_same(1, (int) $app->db()->pdo()->query('SELECT builder_enrolled FROM websites')->fetchColumn());
        test_assert_same([1], $app->output->synced);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) { if ($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
        rmdir($root);
    }
};
return $tests;
