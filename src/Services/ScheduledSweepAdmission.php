<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Serialize the pending-job check with dispatch across scheduler processes.
 * @psalm-api CLI entry point in bin/schedule.php.
 */
final class ScheduledSweepAdmission
{
    public function __construct(private readonly Application $app)
    {
    }

    /** @return list<array{type:string,id:int}>|null Null means another scheduler holds admission. */
    public function queueMissing(): ?array
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction()) {
            throw new RuntimeException('Scheduled sweeps require a dedicated MySQL or MariaDB session.');
        }
        $statement = $pdo->query('SELECT DATABASE()');
        $database = $statement === false ? null : $statement->fetchColumn();
        if (!is_string($database) || $database === '') {
            throw new RuntimeException('Scheduled sweeps require a selected database.');
        }
        // Advisory locks share a server namespace, so separate installations must not contend.
        $key = 'sc:sweeps:' . substr(hash('sha256', $database), 0, 48);
        $acquired = $this->lockStatus($pdo, 'SELECT GET_LOCK(?, 0)', $key);
        if ($acquired === 0 || $acquired === '0') {
            return null;
        }
        if ($acquired !== 1 && $acquired !== '1') {
            throw new RuntimeException('Could not confirm scheduled sweep admission.');
        }
        try {
            $pdo->beginTransaction();
            try {
                $policy = new AutomationSchedulePolicy();
                $queue = $this->app->queue();
                $queued = [];
                foreach ($policy->definitionsToQueue($queue->pendingTypes($policy->jobTypes())) as $definition) {
                    $type = $definition['type'];
                    $queued[] = ['type' => $type, 'id' => $queue->dispatch($type, $definition['payload'])];
                }
                $pdo->commit();
            } catch (Throwable $failure) {
                self::rollBackOpenTransaction($pdo);
                throw $failure;
            }

            return $queued;
        } finally {
            $this->lockStatus($pdo, 'SELECT RELEASE_LOCK(?)', $key);
        }
    }

    private static function rollBackOpenTransaction(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    private function lockStatus(PDO $pdo, string $sql, string $key): mixed
    {
        $statement = $pdo->prepare($sql);
        if ($statement === false || !$statement->execute([$key])) {
            throw new RuntimeException('Could not verify scheduled sweep lock state.');
        }

        return $statement->fetchColumn();
    }
}
