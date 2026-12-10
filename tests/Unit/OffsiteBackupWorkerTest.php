<?php

declare(strict_types=1);

use App\Application;
use App\Services\BackupEncryptionService;
use App\Services\BackupService;

final class OffsiteBackupWorkerFixture extends BackupService
{
    /** @var list<array{bytes:string,remote:string}> */
    public array $uploads = [];
    public bool $loseResponse = false;
    public ?Closure $duringUpload = null;

    protected function uploadSftp(string $localPath, string $remotePath): void
    {
        $bytes = file_get_contents($localPath);
        test_assert_true(is_string($bytes));
        $this->uploads[] = ['bytes' => $bytes, 'remote' => $remotePath];
        if ($this->duringUpload !== null) {
            ($this->duringUpload)();
        }
        if ($this->loseResponse) {
            throw new RuntimeException('Synthetic transport response lost');
        }
    }
}

/** @return array{PDO,OffsiteBackupWorkerFixture,string,string} */
function offsite_worker_setup(?string $trust = "backup.fixture.test ssh-ed25519 AAAA\n"): array
{
    $directory = sys_get_temp_dir() . '/sc-offsite-worker-' . bin2hex(random_bytes(8));
    mkdir($directory . '/service-1', 0700, true);
    $file = $directory . '/service-1/backup-5.json';
    $bytes = '{"service_id":1,"contents":"synthetic-only"}';
    file_put_contents($file, $bytes);
    if ($trust !== null) { file_put_contents($directory . '/known_hosts', $trust); }
    $app = new Application([
        'db' => ['dsn' => 'sqlite:' . $directory . '/receipt.sqlite', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
        'paths' => ['backups' => $directory],
        'backup' => ['offsite_enabled' => true, 'offsite_encryption_key' => 'synthetic-offsite-key',
            'sftp_host' => 'backup.fixture.test', 'sftp_user' => 'fixture', 'sftp_password' => 'synthetic-password',
            'sftp_known_hosts' => $directory . '/known_hosts'],
    ]);
    $pdo = $app->db()->pdo();
    $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-12-07 02:30:00');
    $pdo->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER,status TEXT,storage_path TEXT,content_summary_json TEXT);
        CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,provider TEXT,status TEXT,
            encrypted INTEGER,started_at TEXT,completed_at TEXT,destination_path TEXT,size_bytes INTEGER,checksum_sha256 TEXT,last_error TEXT,created_at TEXT);
        CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT,attempts INTEGER,max_attempts INTEGER,available_at TEXT,created_at TEXT,updated_at TEXT);
        CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
        INSERT INTO backup_offsite_replications(id,service_id,backup_id,provider,status,encrypted) VALUES
            (8,1,5,'sftp','queued',1),(9,2,5,'sftp','queued',1)");
    $summary = ['integrity' => ['size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)]];
    $pdo->prepare("INSERT INTO backups VALUES(5,1,'completed',?,?)")->execute([$file, json_encode($summary, JSON_THROW_ON_ERROR)]);
    return [$pdo, new OffsiteBackupWorkerFixture($app), $directory, $bytes];
}

function offsite_worker_cleanup(string $directory): void
{
    foreach (['/offsite-queue', '/service-1', '/other'] as $subdir) {
        $path = $directory . $subdir;
        if (!is_dir($path)) {
            continue;
        }
        foreach (new DirectoryIterator($path) as $item) {
            if (!$item->isDot() && ($item->isFile() || $item->isLink())) {
                unlink($item->getPathname());
            }
        }
        rmdir($path);
    }
    unlink($directory . '/receipt.sqlite');
    if (is_file($directory . '/known_hosts')) { unlink($directory . '/known_hosts'); }
    rmdir($directory);
}

/** @return array{payload:array{backup_id:int,replication_id:int}} */
function offsite_worker_job(int $replication = 8): array
{
    return ['payload' => ['backup_id' => 5, 'replication_id' => $replication]];
}

return [
    'A failed job audit does not leave a stranded offsite copy or job' => static function (): void {
        [$pdo, $service, $directory] = offsite_worker_setup();
        try {
            $pdo->exec("DELETE FROM backup_offsite_replications WHERE id=8; DELETE FROM backup_offsite_replications WHERE id=9;
                CREATE TRIGGER fail_job_audit BEFORE INSERT ON audit_logs WHEN NEW.action='job.queued'
                BEGIN SELECT RAISE(ABORT,'synthetic audit failure'); END");
            test_assert_throws(static fn () => $service->queueOffsiteReplication(5, null), RuntimeException::class);
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM backup_offsite_replications')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            $pdo->exec('DROP TRIGGER fail_job_audit');
            $jobId = $service->queueOffsiteReplication(5, null);
            test_assert_true($jobId > 0);
            test_assert_same(0, $service->queueOffsiteReplication(5, null));
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM backup_offsite_replications')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            test_assert_same([], $service->uploads);
        } finally { offsite_worker_cleanup($directory); }
    },
    'An enclosing backup transaction can roll back the offsite row and its exact dispatch together' => static function (): void {
        [$pdo, $service, $directory] = offsite_worker_setup();
        try {
            $pdo->exec('DELETE FROM backup_offsite_replications');
            $pdo->beginTransaction();
            test_assert_true($service->queueOffsiteReplication(5, null) > 0);
            test_assert_same(true, $pdo->inTransaction());
            $witness = new PDO('sqlite:' . $directory . '/receipt.sqlite');
            test_assert_same(0, (int) $witness->query('SELECT COUNT(*) FROM backup_offsite_replications')->fetchColumn());
            test_assert_same(0, (int) $witness->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
            $pdo->rollBack();
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM backup_offsite_replications')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        } finally {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            offsite_worker_cleanup($directory);
        }
    },
    'Missing or mismatched endpoint trust stops the worker before an upload receipt is saved' => static function (): void {
        foreach ([null, '', "other.fixture.test ssh-ed25519 AAAA\n",
            "backup.fixture.test ssh-ed25519 AAAA\nbackup.fixture.test ssh-ed25519 BBBB\n"] as $trust) {
            [$pdo, $service, $directory] = offsite_worker_setup($trust);
            try {
                test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class);
                $row = $pdo->query('SELECT status,destination_path,checksum_sha256 FROM backup_offsite_replications WHERE id=8')->fetch(PDO::FETCH_ASSOC);
                test_assert_same(['status'=>'failed', 'destination_path'=>null, 'checksum_sha256'=>null], $row);
                test_assert_same([], $service->uploads);
                test_assert_same([], glob($directory . '/offsite-queue/.offsite-*'));
            } finally {
                offsite_worker_cleanup($directory);
            }
        }
    },
    'The matching offsite snapshot is copied encrypted and a completed or concurrent job never uploads twice' => static function (): void {
        [$pdo, $service, $directory, $bytes] = offsite_worker_setup();
        try {
            $service->duringUpload = static function () use ($service, $pdo, $directory): void {
                test_assert_same(false, $pdo->inTransaction());
                $witness = new PDO('sqlite:' . $directory . '/receipt.sqlite');
                $receipt = $witness->query('SELECT * FROM backup_offsite_replications WHERE id=8')->fetch(PDO::FETCH_ASSOC);
                $upload = $service->uploads[0];
                test_assert_same('running', $receipt['status']);
                test_assert_same(null, $receipt['completed_at']);
                test_assert_same($upload['remote'], $receipt['destination_path']);
                test_assert_same(strlen($upload['bytes']), (int) $receipt['size_bytes']);
                test_assert_same(hash('sha256', $upload['bytes']), $receipt['checksum_sha256']);
                test_assert_same(null, $witness->query('SELECT destination_path FROM backup_offsite_replications WHERE id=9')->fetchColumn());
                test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class);
            };
            $service->handleOffsiteReplication(offsite_worker_job());
            unlink($directory . '/service-1/backup-5.json');
            $service->handleOffsiteReplication(offsite_worker_job());
            test_assert_same(0, $service->queueOffsiteReplication(5, null));
            test_assert_count(1, $service->uploads);
            $upload = $service->uploads[0];
            test_assert_true(!str_contains($upload['bytes'], 'synthetic-only'));
            test_assert_same($bytes, (new BackupEncryptionService('synthetic-offsite-key'))->decrypt(json_decode($upload['bytes'], true, 64, JSON_THROW_ON_ERROR)));
            test_assert_true(str_ends_with($upload['remote'], '/backup-5-replication-8.enc.json'));
            $stored = $pdo->query('SELECT status,size_bytes,checksum_sha256 FROM backup_offsite_replications WHERE id=8')->fetch(PDO::FETCH_ASSOC);
            test_assert_same('completed', $stored['status']);
            test_assert_same(strlen($upload['bytes']), (int) $stored['size_bytes']);
            test_assert_same(hash('sha256', $upload['bytes']), $stored['checksum_sha256']);
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='backup.offsite.completed'")->fetchColumn());
            test_assert_same([], glob($directory . '/offsite-queue/.offsite-*'));
        } finally {
            offsite_worker_cleanup($directory);
        }
    },
    'Foreign, corrupt or out-of-directory backups do not reach the offsite transport' => static function (): void {
        [$pdo, $service, $directory, $bytes] = offsite_worker_setup();
        try {
            test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job(9)), RuntimeException::class, 'does not match');
            $file = $directory . '/service-1/backup-5.json';
            file_put_contents($file, str_replace('synthetic-only', 'changed-bytes!', $bytes));
            test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class, 'before upload');
            file_put_contents($file, $bytes);
            mkdir($directory . '/other');
            file_put_contents($directory . '/other/backup-5.json', $bytes);
            $pdo->prepare('UPDATE backups SET storage_path=? WHERE id=5')->execute([$directory . '/other/backup-5.json']);
            test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class, 'before upload');
            $summary = (string) $pdo->query('SELECT content_summary_json FROM backups WHERE id=5')->fetchColumn();
            $pdo->prepare("UPDATE backups SET storage_path=?,content_summary_json='{}' WHERE id=5")->execute([$file]);
            test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class, 'before upload');
            test_assert_same([], $service->uploads);
            test_assert_same('failed', $pdo->query('SELECT status FROM backup_offsite_replications WHERE id=8')->fetchColumn());
            test_assert_same('queued', $pdo->query('SELECT status FROM backup_offsite_replications WHERE id=9')->fetchColumn());
            $pdo->prepare('UPDATE backups SET content_summary_json=? WHERE id=5')->execute([$summary]);
            $service->handleOffsiteReplication(offsite_worker_job());
            test_assert_count(1, $service->uploads);
        } finally {
            offsite_worker_cleanup($directory);
        }
    },
    'Indeterminate transfer or completion is held for reconciliation without another upload' => static function (): void {
        foreach ([true, false] as $loseResponse) {
            [$pdo, $service, $directory] = offsite_worker_setup();
            try {
                $service->loseResponse = $loseResponse;
                if (!$loseResponse) {
                    $pdo->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'synthetic private data'); END");
                }
                test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class, 'outcome needs operator review');
                $saved = $pdo->query('SELECT * FROM backup_offsite_replications WHERE id=8')->fetch(PDO::FETCH_ASSOC);
                test_assert_same('needs_review', $saved['status']);
                $upload = $service->uploads[0];
                test_assert_same($upload['remote'], $saved['destination_path']);
                test_assert_same(strlen($upload['bytes']), (int) $saved['size_bytes']);
                test_assert_same(hash('sha256', $upload['bytes']), $saved['checksum_sha256']);
                test_assert_same(null, $saved['completed_at']);
                test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
                test_assert_true(!str_contains($saved['last_error'], 'synthetic private data'));
                test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class, 'requires operator review');
                test_assert_same(0, $service->queueOffsiteReplication(5, null));
                test_assert_count(1, $service->uploads);
            } finally {
                offsite_worker_cleanup($directory);
            }
        }
    },
    'A failed receipt cannot contact storage and can be retried after the local fault clears' => static function (): void {
        [$pdo, $service, $directory] = offsite_worker_setup();
        try {
            $pdo->exec("CREATE TRIGGER stop_receipt BEFORE UPDATE OF destination_path ON backup_offsite_replications
                BEGIN SELECT RAISE(ABORT, 'synthetic receipt write failure'); END");
            test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class, 'before upload');
            test_assert_same([], $service->uploads);
            $row = $pdo->query('SELECT status,destination_path FROM backup_offsite_replications WHERE id=8')->fetch(PDO::FETCH_ASSOC);
            test_assert_same(['status' => 'failed', 'destination_path' => null], $row);
            $pdo->exec('DROP TRIGGER stop_receipt');
            $service->handleOffsiteReplication(offsite_worker_job());
            test_assert_count(1, $service->uploads);
        } finally {
            offsite_worker_cleanup($directory);
        }
    },
    'An interrupted post-transfer status write leaves the durable receipt held on replay' => static function (): void {
        [$pdo, $service, $directory] = offsite_worker_setup();
        try {
            // Lose the transport acknowledgement and the write that would mark review.
            $pdo->exec('DELETE FROM backup_offsite_replications WHERE id=9');
            $service->loseResponse = true;
            $pdo->exec("CREATE TRIGGER stop_review BEFORE UPDATE OF status ON backup_offsite_replications
                WHEN NEW.status = 'needs_review'
                BEGIN SELECT RAISE(ABORT, 'synthetic interrupted status write'); END");
            test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), PDOException::class, 'interrupted status write');
            $row = $pdo->query('SELECT * FROM backup_offsite_replications WHERE id=8')->fetch(PDO::FETCH_ASSOC);
            test_assert_same('running', $row['status']);
            test_assert_same(null, $row['completed_at']);
            test_assert_same(hash('sha256', $service->uploads[0]['bytes']), $row['checksum_sha256']);
            test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class, 'requires operator review');
            test_assert_same(0, $service->queueOffsiteReplication(5, null));
            $pdo->exec("UPDATE backup_offsite_replications SET status='failed' WHERE id=8");
            test_assert_throws(static fn () => $service->handleOffsiteReplication(offsite_worker_job()), RuntimeException::class, 'already claimed');
            test_assert_same(0, $service->queueOffsiteReplication(5, null));
            test_assert_count(1, $service->uploads);
        } finally {
            offsite_worker_cleanup($directory);
        }
    },
];
