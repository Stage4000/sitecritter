<?php

declare(strict_types=1);

use App\Application;
use App\Services\JobQueue;
use App\Services\OffsiteBackupCopyProof;

/** @return array{PDO, JobQueue} */
function interrupted_offsite_fixture(): array
{
    $app = new Application(['db'=>['dsn'=>'sqlite::memory:', 'user'=>'', 'pass'=>'', 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
    $pdo = $app->db()->pdo();
    $now = static fn (): string => '2026-12-09 21:00:00';
    if ($pdo instanceof \Pdo\Sqlite) { $pdo->createFunction('NOW',$now); }
    else { $pdo->sqliteCreateFunction('NOW',$now); }
    $pdo->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER,status TEXT);
        CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,provider TEXT,status TEXT,
            encrypted INTEGER,destination_path TEXT,size_bytes INTEGER,checksum_sha256 TEXT,last_error TEXT);
        CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,payload_json TEXT,status TEXT,attempts INTEGER,
            last_error TEXT,reserved_at TEXT,reserved_by TEXT,updated_at TEXT);
        CREATE TABLE job_attempts(id INTEGER PRIMARY KEY,job_id INTEGER,attempt_number INTEGER,status TEXT,payload_json TEXT,
            finished_at TEXT,error_message TEXT);
        CREATE TABLE audit_logs(actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,context_json TEXT,created_at TEXT);
        INSERT INTO backups VALUES(5,10,'completed'),(6,20,'completed');
        INSERT INTO backup_offsite_replications (id,service_id,backup_id,provider,status,encrypted) VALUES
           (8,10,5,'sftp','running',1),(9,20,6,'sftp','running',1)");
    $pdo->prepare('UPDATE backup_offsite_replications SET destination_path=?,size_bytes=3,checksum_sha256=? WHERE id=8')
        ->execute(['/vault/service-10/2026/12/09/backup-5-replication-8.enc.json',hash('sha256','abc')]);
    $payload = '{"backup_id":5,"replication_id":8}';
    $pdo->prepare("INSERT INTO jobs(id,type,payload_json,status,attempts,reserved_at,reserved_by)
        VALUES(30,'backup.offsite_replicate',?,'running',2,NOW(),'stopped-worker')")->execute([$payload]);
    $pdo->prepare("INSERT INTO job_attempts(id,job_id,attempt_number,status,payload_json) VALUES
        (75,30,1,'requeued',?),(76,30,2,'running',?)")->execute([$payload,$payload]);
    return [$pdo,$app->queue()];
}

return [
    'Quarantining an interrupted exact upload preserves its copy receipt and never schedules another upload' => static function (): void {
        [$pdo,$queue] = interrupted_offsite_fixture();
        test_assert_same(null, OffsiteBackupCopyProof::savedReceipt($pdo,10,5,8));
        $queue->quarantineInterruptedOffsite(30,76,true);
        test_assert_same('needs_review',$pdo->query('SELECT status FROM backup_offsite_replications WHERE id=8')->fetchColumn());
        test_assert_same('failed',$pdo->query('SELECT status FROM jobs WHERE id=30')->fetchColumn());
        test_assert_same('interrupted',$pdo->query('SELECT status FROM job_attempts WHERE id=76')->fetchColumn());
        test_assert_same('requeued',$pdo->query('SELECT status FROM job_attempts WHERE id=75')->fetchColumn());
        test_assert_same(2,(int)$pdo->query('SELECT attempts FROM jobs WHERE id=30')->fetchColumn());
        test_assert_same('running',$pdo->query('SELECT status FROM backup_offsite_replications WHERE id=9')->fetchColumn());
        test_assert_same(null,$pdo->query('SELECT reserved_by FROM jobs WHERE id=30')->fetchColumn());
        test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        test_assert_same('backup.offsite.interrupted',$pdo->query('SELECT action FROM audit_logs')->fetchColumn());
        test_assert_same(hash('sha256','abc'),OffsiteBackupCopyProof::savedReceipt($pdo,10,5,8)['checksum']);
        test_assert_throws(static fn () => $queue->quarantineInterruptedOffsite(30,76,true),DomainException::class);
    },
    'Offsite quarantine refuses unconfirmed stopped workers, stale attempts, and cross-service copies' => static function (): void {
        [$pdo,$queue] = interrupted_offsite_fixture();
        test_assert_throws(static fn () => $queue->quarantineInterruptedOffsite(30,76,false),RuntimeException::class);
        test_assert_throws(static fn () => $queue->quarantineInterruptedOffsite(30,75,true),DomainException::class);
        $pdo->exec('UPDATE backup_offsite_replications SET service_id=20 WHERE id=8');
        test_assert_throws(static fn () => $queue->quarantineInterruptedOffsite(30,76,true),DomainException::class);
        test_assert_same('running',$pdo->query('SELECT status FROM jobs WHERE id=30')->fetchColumn());
        test_assert_same('running',$pdo->query('SELECT status FROM backup_offsite_replications WHERE id=8')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
    },
    'A failed quarantine audit rolls back the copy, current job and exact attempt together' => static function (): void {
        [$pdo,$queue] = interrupted_offsite_fixture();
        $pdo->exec("CREATE TRIGGER forbid_quarantine_audit BEFORE INSERT ON audit_logs
            BEGIN SELECT RAISE(ABORT,'synthetic audit failure'); END");
        test_assert_throws(static fn () => $queue->quarantineInterruptedOffsite(30,76,true),RuntimeException::class);
        test_assert_same('running',$pdo->query('SELECT status FROM jobs WHERE id=30')->fetchColumn());
        test_assert_same('running',$pdo->query('SELECT status FROM job_attempts WHERE id=76')->fetchColumn());
        test_assert_same('running',$pdo->query('SELECT status FROM backup_offsite_replications WHERE id=8')->fetchColumn());
        test_assert_same(hash('sha256','abc'),$pdo->query('SELECT checksum_sha256 FROM backup_offsite_replications WHERE id=8')->fetchColumn());
    },
];
