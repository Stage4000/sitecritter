<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Cancels only an unclaimed, canonically bound Builder import.
 * @psalm-api Invoked from the authenticated Builder import cancellation route.
 */
final class BuilderImportCancellation
{
    public function __construct(private readonly Application $app) {}

    /** False means the owned import can no longer be cancelled. */
    public function cancel(int $customer, int $service, int $actor, int $importId): bool
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true) || $pdo->inTransaction()
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Import cancellation needs transactional storage.');
        }
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Import cancellation could not begin.');
        }
        try {
            $this->verifyTables($pdo, $driver === 'mysql');
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, $lock);
            $import = $pdo->prepare('SELECT i.status, i.started_at, s.service_type, p.builder_enabled, w.builder_enrolled'
                . ' FROM import_jobs i INNER JOIN services s ON s.id=i.service_id'
                . ' INNER JOIN websites w ON w.id=i.website_id AND w.service_id=s.id'
                . ' INNER JOIN plans p ON p.id=s.plan_id'
                . ' WHERE i.id=:import AND s.id=:service AND s.customer_id=:customer' . $lock);
            $import->execute(['import' => $importId, 'service' => $service, 'customer' => $customer]);
            $bound = $import->fetch(PDO::FETCH_ASSOC);
            if (!is_array($bound) || !BuilderEnrollmentPolicy::allows(['service_type' => $bound['service_type'] ?? null,
                'builder_enabled' => $bound['builder_enabled'] ?? null,
                'website' => ['builder_enrolled' => $bound['builder_enrolled'] ?? null]])) {
                throw new DomainException('Import unavailable.');
            }
            if (($bound['status'] ?? null) !== 'queued' || ($bound['started_at'] ?? null) !== null) {
                $pdo->rollBack();
                return false;
            }

            // Discover a candidate without locking unrelated queue rows during a JSON scan.
            // The exact associated primary key is then locked and rechecked against claimNext.
            $payload = json_encode(['import_job_id' => $importId], JSON_THROW_ON_ERROR);
            $candidate = $pdo->prepare("SELECT id FROM jobs"
                . " WHERE type='site_import.process' AND payload_json=:payload ORDER BY id LIMIT 2");
            $candidate->execute(['payload' => $payload]);
            $matches = $candidate->fetchAll(PDO::FETCH_COLUMN);
            $jobId = count($matches) === 1 ? filter_var($matches[0], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($jobId === false) {
                $pdo->rollBack();
                return false;
            }
            $job = $pdo->prepare('SELECT type, status, payload_json, attempts, reserved_at, reserved_by FROM jobs WHERE id=:id' . $lock);
            $job->execute(['id' => $jobId]);
            $entry = $job->fetch(PDO::FETCH_ASSOC);
            if (!is_array($entry) || ($entry['type'] ?? null) !== 'site_import.process'
                || ($entry['payload_json'] ?? null) !== $payload || ($entry['status'] ?? null) !== 'queued'
                || !in_array($entry['attempts'] ?? null, [0, '0'], true)
                || ($entry['reserved_at'] ?? null) !== null || ($entry['reserved_by'] ?? null) !== null) {
                $pdo->rollBack();
                return false;
            }
            $queueUpdate = $pdo->prepare("UPDATE jobs SET status='cancelled', completed_at=NOW(), updated_at=NOW()"
                . " WHERE id=:id AND status='queued' AND attempts=0 AND reserved_at IS NULL AND reserved_by IS NULL");
            $queueUpdate->execute(['id' => $jobId]);
            $importUpdate = $pdo->prepare("UPDATE import_jobs SET status='cancelled', stage='cancelled', completed_at=NOW(), updated_at=NOW()"
                . " WHERE id=:id AND service_id=:service AND status='queued' AND started_at IS NULL");
            $importUpdate->execute(['id' => $importId, 'service' => $service]);
            if ($queueUpdate->rowCount() !== 1 || $importUpdate->rowCount() !== 1) {
                throw new RuntimeException('Import cancellation lost the queue claim.');
            }
            $history = $pdo->prepare("INSERT INTO service_events (service_id, event_type, message, created_at)"
                . " VALUES (:service, 'site_import_cancelled', 'A queued Builder import was cancelled.', NOW())");
            $history->execute(['service' => $service]);
            $this->app->audit()->log($actor, 'site_import.cancelled', 'import_job', $importId,
                ['service_id' => $service, 'worker_job_id' => $jobId]);
            if (!$pdo->commit()) { throw new RuntimeException('Import cancellation could not be confirmed.'); }
            return true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $exception;
        }
    }

    private function verifyTables(PDO $pdo, bool $mysql): void
    {
        if (!$mysql) { return; }
        $tables = ['users', 'roles', 'user_roles', 'services', 'plans', 'websites',
            'import_jobs', 'jobs', 'service_events', 'audit_logs'];
        $probe = $pdo->prepare('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME IN (' . implode(',', array_fill(0, count($tables), '?')) . ')');
        $probe->execute($tables);
        $engines = $probe->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($tables as $table) {
            if (!is_string($engines[$table] ?? null) || strcasecmp($engines[$table], 'InnoDB') !== 0) {
                throw new RuntimeException('Import cancellation needs transactional tables.');
            }
        }
    }
}
