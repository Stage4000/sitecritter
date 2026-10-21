<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/** Serialize database lifecycle mutations only; never hold this across host I/O. */
final class ServiceLifecycleTransaction
{
    /**
     * @template T
     * @param callable(array<mixed>): T $change
     * @return T
     */
    public static function run(PDO $pdo, int $serviceId, callable $change, bool $joinExisting = false): mixed
    {
        if ($serviceId < 1) { throw new RuntimeException('Lifecycle transaction requires a valid service.'); }
        $ambient = $pdo->inTransaction();
        if ($ambient && !$joinExisting) {
            throw new RuntimeException('Lifecycle publication cannot run inside an ambient transaction.');
        }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Lifecycle transaction requires MySQL/MariaDB or SQLite.');
        }
        if (!$ambient && !$pdo->beginTransaction()) { throw new RuntimeException('Cannot begin lifecycle transaction.'); }
        try {
            if ($driver === 'sqlite') {
                // Reserve the writer before reading. A deferred read followed by
                // an update would leave a read-snapshot upgrade race.
                $reserve = $pdo->prepare('UPDATE services SET id = id WHERE id = :id');
                $reserve->execute(['id' => $serviceId]);
            }
            $query = $pdo->prepare('SELECT * FROM services WHERE id = :id' . ($driver === 'mysql' ? ' FOR UPDATE' : ''));
            $query->execute(['id' => $serviceId]);
            $service = $query->fetch(PDO::FETCH_ASSOC);
            if (!$service) { throw new RuntimeException('Service not found for lifecycle transaction.'); }
            $result = $change($service);
            if (!$ambient) { $pdo->commit(); }
            return $result;
        } catch (\Throwable $throwable) {
            // A joined billing transaction remains entirely the caller's unit of
            // work. Propagate errors; never commit or roll back unrelated work.
            if (!$ambient && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $throwable;
        }
    }
}
