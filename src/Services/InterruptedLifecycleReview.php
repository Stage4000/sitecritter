<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Hosting\ClaimedJobAttempt;
use App\Hosting\HostingIntentChanged;
use PDO;
use RuntimeException;

/** A review never inspects provider state or grants permission to replay. */
final class InterruptedLifecycleReview
{
    public const TYPES = ['service.provision', 'service.suspend', 'service.reactivate'];

    /** @return array{job_id:int,attempt_id:int,attempt_number:int,remaining:int,service_id:int,
     *   service_status:string,operation:string,current:bool,held:bool,worker_sha256:string,review_sha256:string} */
    public static function read(Application $app, int $jobId, ?int $attemptId = null, bool $locked = false): array
    {
        $pdo = $app->db()->pdo();
        $lock = $locked && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $query = $pdo->prepare('SELECT j.type, j.status, j.payload_json, j.attempts, j.max_attempts, j.reserved_by,
            a.id AS attempt_id, a.attempt_number, a.status AS attempt_status, a.worker_name, a.payload_json AS attempt_payload
            FROM jobs j JOIN job_attempts a ON a.job_id=j.id WHERE j.id=? ORDER BY a.id DESC LIMIT 1' . $lock);
        $query->execute([$jobId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if ($row === false || $row === [] || $jobId < 1 || !in_array($row['type'], self::TYPES, true) || $row['status'] !== 'running'
            || !in_array($row['attempt_status'], ['running', 'held'], true) || (int) $row['attempt_id'] < 1
            || ($attemptId !== null && $attemptId !== (int) $row['attempt_id'])
            || (int) $row['attempt_number'] !== (int) $row['attempts'] || (int) $row['attempts'] < 1
            || $row['reserved_by'] !== $row['worker_name'] || trim((string) $row['reserved_by']) === ''
            || $row['payload_json'] !== $row['attempt_payload']) {
            throw new RuntimeException('No matching running lifecycle attempt.');
        }
        $payload = json_decode((string) $row['payload_json'], true);
        $id = is_array($payload) ? ($payload['service_id'] ?? null) : null;
        if (!is_array($payload) || !isset($payload['expected_customer_id'])
            || (!is_int($id) && !(is_string($id) && ctype_digit($id)))
            || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new RuntimeException('Unbound lifecycle attempt.');
        }
        $query = $pdo->prepare('SELECT * FROM services WHERE id=?' . $lock);
        $query->execute([(int) $id]);
        $service = $query->fetch(PDO::FETCH_ASSOC);
        if ($service === false || $service === []) { throw new RuntimeException('Service unavailable.'); }
        LifecycleJobBinding::assertMatches(['payload' => $payload], $service);
        $operation = substr($row['type'], 8);
        $current = true;
        try {
            $app->hostingRuntime()->assertRecoveryIntent($service, $operation, $jobId, $locked,
                new ClaimedJobAttempt($jobId, (int) $row['attempt_id']));
        } catch (HostingIntentChanged) {
            $current = false;
        }
        $review = [
            'job_id' => $jobId, 'attempt_id' => (int) $row['attempt_id'], 'attempt_number' => (int) $row['attempts'],
            'remaining' => max(0, (int) $row['max_attempts'] - (int) $row['attempts']),
            'service_id' => (int) $id, 'service_status' => (string) $service['status'],
            'operation' => $operation, 'current' => $current, 'held' => $row['attempt_status'] === 'held',
            'worker_sha256' => hash('sha256', (string) $row['worker_name']),
        ];
        // Also bind the review to private fields without exposing them to the UI or logs.
        $review['review_sha256'] = hash('sha256', json_encode([$review, (int) $service['customer_id'],
            $service['service_type'], $service['billing_status'] ?? null, $service['suspension_reason'] ?? null,
            $service['parent_hold_service_id'] ?? null, hash('sha256', (string) $row['payload_json'])], JSON_THROW_ON_ERROR));
        return $review;
    }
}
