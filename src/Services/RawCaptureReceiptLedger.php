<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Records the protected broker's completed ciphertext receipt once, for one
 * currently owned capture attempt. Only trusted local worker composition may
 * call this; it is not an archive intake, capture or restore endpoint.
 * @psalm-api Native raw capture integration contract.
 */
final class RawCaptureReceiptLedger
{
    public const JOB_TYPE = 'backup.capture_native_raw';
    private const MAX_RAW_ENVELOPE = 28 * 1024 * 1024;

    public function __construct(private readonly PDO $pdo)
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            self::refuse();
        }
    }

    /** @param array<mixed> $receipt Read from the accepted protected broker result, not the queue payload. */
    public function record(int $customer, int $service, int $job, int $attempt, string $worker, array $receipt): void
    {
        if (min($customer,$service,$job,$attempt) < 1
            || preg_match('/\A[A-Za-z0-9_.:-]{1,96}\z/D', $worker) !== 1
            || $this->pdo->inTransaction()) {
            self::refuse();
        }
        $pins = self::receipt($receipt);
        $payload = json_encode(['service_id'=>$service, 'expected_customer_id'=>$customer], JSON_THROW_ON_ERROR);
        try {
            // An owned transaction and read locks prevent a changed worker or
            // service from being checked separately from the ledger insert.
            if (!$this->pdo->beginTransaction()) { self::refuse(); }
            $tables = ['services','customers','plans','jobs','job_attempts','raw_capture_receipts'];
            foreach ($tables as $table) {
                $check = $this->pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
                if (!$check instanceof PDOStatement) { self::refuse(); }
                $check->closeCursor();
            }
            $names = "'" . implode("','",$tables) . "'";
            $engines = $this->pdo->query('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (' . $names . ')');
            if (!$engines instanceof PDOStatement) { self::refuse(); }
            $seen = $engines->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($tables as $table) {
                if (strtolower((string) ($seen[$table] ?? '')) !== 'innodb') { self::refuse(); }
            }
            // Lock source before queue rows, matching the queue's service-first policy.
            $source = $this->prepare("SELECT s.id FROM services s JOIN customers c ON c.id=s.customer_id JOIN plans p ON p.id=s.plan_id
                WHERE s.id=:service AND c.id=:customer AND s.service_type='website_hosting'
                AND p.raw_hosting_pilot=1 AND s.status='active' AND s.billing_status IN ('paid','current') AND s.parent_hold_service_id IS NULL
                AND (s.suspension_reason IS NULL OR s.suspension_reason='') AND c.status='active' FOR UPDATE");
            $source->execute(['service'=>$service,'customer'=>$customer]);
            if ($source->fetchColumn() === false) { self::refuse(); }
            $active = $this->prepare("SELECT a.id FROM jobs j INNER JOIN job_attempts a ON a.job_id=j.id
                WHERE j.id=:job AND a.id=:attempt AND BINARY j.type=BINARY :job_type AND a.status='running' AND j.status='running'
                AND j.reserved_at IS NOT NULL AND j.completed_at IS NULL
                AND BINARY j.reserved_by=BINARY :job_worker
                AND BINARY a.worker_name=BINARY j.reserved_by AND a.attempt_number=j.attempts AND a.finished_at IS NULL
                AND a.id=(SELECT MAX(current_attempt.id) FROM job_attempts current_attempt WHERE current_attempt.job_id=j.id)
                AND BINARY j.payload_json=BINARY :payload AND BINARY a.payload_json=BINARY j.payload_json FOR UPDATE");
            $active->execute(['job'=>$job,'attempt'=>$attempt,'job_type'=>self::JOB_TYPE,
                'job_worker'=>$worker,'payload'=>$payload]);
            if ($active->fetchColumn() === false) { self::refuse(); }
            $insert = $this->prepare("INSERT INTO raw_capture_receipts
                (job_id,attempt_id,customer_id,service_id,receipt_sha256,payload_sha256,size_bytes,recorded_at)
                VALUES (:job,:attempt,:customer,:service,:receipt,:payload,:size,UTC_TIMESTAMP())");
            $insert->execute(['job'=>$job,'attempt'=>$attempt,'customer'=>$customer,'service'=>$service,
                'receipt'=>$pins['receipt_sha256'],'payload'=>$pins['payload_sha256'],'size'=>$pins['size_bytes']]);
            if ($insert->rowCount() !== 1 || !$this->pdo->commit()) { self::refuse(); }
        } catch (Throwable) {
            // Unique-key collision, uncertain commit or stale reservation cannot
            // replace the prior value. Check the exact saved receipt read-only.
            try {
                self::rollback($this->pdo);
            } catch (Throwable) {}
            self::refuse();
        }
    }

    /** @return array{receipt_sha256:string,payload_sha256:string,size_bytes:int}|null */
    public function read(int $customer, int $service, int $job, int $attempt): ?array
    {
        if (min($customer,$service,$job,$attempt) < 1 || $this->pdo->inTransaction()) { self::refuse(); }
        try {
            // History remains intact after ownership changes, but cannot be
            // reused for a new owner or read by the former owner through here.
            $query = $this->prepare('SELECT r.receipt_sha256, r.payload_sha256, r.size_bytes
                FROM raw_capture_receipts r INNER JOIN services s ON s.id=r.service_id AND s.customer_id=r.customer_id
                INNER JOIN customers c ON c.id=r.customer_id
                WHERE r.customer_id=:customer AND r.service_id=:service AND r.job_id=:job AND r.attempt_id=:attempt
                AND s.service_type=\'website_hosting\' AND c.status=\'active\'');
            $query->execute(['customer'=>$customer,'service'=>$service,'job'=>$job,'attempt'=>$attempt]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if ($row === false) { return null; }
            if (is_array($row)) {
                $size = $row['size_bytes'] ?? null;
                if (is_string($size) && preg_match('/\A[1-9][0-9]{0,8}\z/D', $size) === 1) {
                    $row['size_bytes'] = (int) $size;
                }
                return self::receipt($row);
            }
        } catch (Throwable) {
            self::refuse();
        }
        self::refuse();
    }

    private function prepare(string $sql): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        if (!$statement instanceof PDOStatement) { self::refuse(); }
        return $statement;
    }

    private static function rollback(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }

    /**
     * @param array<mixed> $values
     * @return array{receipt_sha256:string,payload_sha256:string,size_bytes:int}
     */
    private static function receipt(array $values): array
    {
        $keys = array_keys($values); sort($keys);
        if ($keys !== ['payload_sha256','receipt_sha256','size_bytes']) { self::refuse(); }
        $receipt = $values['receipt_sha256'];
        $payload = $values['payload_sha256'];
        $size = $values['size_bytes'];
        if (!is_string($receipt) || !is_string($payload) || !is_int($size)
            || $size < 1 || $size > self::MAX_RAW_ENVELOPE) { self::refuse(); }
        foreach ([$receipt,$payload] as $pin) {
            if (preg_match('/\A[0-9a-f]{64}\z/D', $pin) !== 1 || $pin === str_repeat('0',64)) { self::refuse(); }
        }
        return ['receipt_sha256'=>$receipt,'payload_sha256'=>$payload,'size_bytes'=>$size];
    }

    private static function refuse(): never
    {
        throw new RuntimeException('The private backup receipt could not be confirmed for this exact capture attempt.');
    }
}
