<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Read one still-current reviewed restore intent; never authorizes effects.
 * The protected caller also needs independently verified capture and target
 * evidence, an effect fence, and an installed runtime outside this reader.
 * @psalm-api Private broker integration contract.
 */
final class RawRestoreCurrentIntent
{
    public const JOB_TYPE = 'backup.restore_native_raw';
    private const CAPTURE_JOB_TYPE = 'backup.capture_native_raw';
    // Keep the single-file operator reader independent of the writer.
    // This ceiling matches the protected RawCaptureReceiptLedger writer's envelope.
    private const MAX_CAPTURE_RECEIPT_BYTES = 28 * 1024 * 1024;

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @return array{restore_request_id:int,job_id:int,attempt_id:int,customer_id:int,source_service_id:int,
     * source_capture_job_id:int,source_capture_attempt_id:int,source_receipt_sha256:string,destination_service_id:int,
     * destination_intent_epoch:int,destination_authority_sha256:string,reviewed_sha256:string,restore_authorized:false}
     */
    public function read(int $job, int $attempt): array
    {
        if ($job < 1 || $attempt < 1 || $this->pdo->inTransaction()
            || $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $this->pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            self::refuse();
        }
        try {
            // One primary statement: a control-plane epoch, owner review,
            // same-customer sites, a committed capture receipt and current
            // queue ownership agree together.
            $statement = $this->pdo->prepare("SELECT q.id,q.customer_id,q.source_service_id,q.source_capture_job_id,
                q.source_capture_attempt_id,q.source_receipt_sha256,q.destination_service_id,q.destination_intent_epoch,
                q.destination_authority_sha256,q.reviewed_sha256,j.payload_json,captured.payload_json AS capture_payload,
                receipt.payload_sha256 AS receipt_payload_sha256,receipt.size_bytes AS receipt_size_bytes
                FROM native_raw_restore_intents q
                JOIN jobs j ON j.id=q.restore_job_id
                JOIN job_attempts a ON a.job_id=j.id AND a.id=q.restore_attempt_id AND a.id=:attempt
                JOIN jobs captured ON captured.id=q.source_capture_job_id
                JOIN job_attempts capture_attempt ON capture_attempt.job_id=captured.id AND capture_attempt.id=q.source_capture_attempt_id
                JOIN raw_capture_receipts receipt ON receipt.job_id=captured.id AND receipt.attempt_id=capture_attempt.id
                  AND receipt.customer_id=q.customer_id AND receipt.service_id=q.source_service_id
                  AND BINARY receipt.receipt_sha256=BINARY q.source_receipt_sha256
                JOIN services source ON source.id=q.source_service_id AND source.customer_id=q.customer_id
                JOIN services destination ON destination.id=q.destination_service_id AND destination.customer_id=q.customer_id
                JOIN plans p ON p.id=destination.plan_id AND p.raw_hosting_pilot=1
                JOIN hosting_admission_fences f ON f.service_id=destination.id AND f.intent_epoch=q.destination_intent_epoch
                JOIN customers c ON c.id=q.customer_id AND c.status='active'
                JOIN platform_owner owner ON owner.singleton=1 AND owner.user_id=q.approved_by_user_id
                JOIN users approver ON approver.id=owner.user_id AND approver.is_active=1
                WHERE j.id=:job AND BINARY j.type=BINARY :job_type AND j.status='running' AND a.status='running'
                  AND j.completed_at IS NULL AND a.finished_at IS NULL AND j.reserved_at IS NOT NULL
                  AND a.attempt_number=j.attempts AND a.id=(SELECT MAX(fresh.id) FROM job_attempts fresh WHERE fresh.job_id=j.id)
                  AND (SELECT COUNT(*) FROM job_attempts pending WHERE pending.job_id=j.id
                       AND pending.status='running' AND pending.finished_at IS NULL)=1
                  AND j.reserved_by IS NOT NULL AND j.reserved_by<>'' AND BINARY a.worker_name=BINARY j.reserved_by
                  AND BINARY a.payload_json=BINARY j.payload_json
                  AND captured.id<>j.id AND BINARY captured.type=BINARY :capture_type AND captured.status='completed'
                  AND capture_attempt.status='completed' AND captured.completed_at IS NOT NULL AND capture_attempt.finished_at IS NOT NULL
                  AND capture_attempt.attempt_number=captured.attempts
                  AND capture_attempt.id=(SELECT MAX(old.id) FROM job_attempts old WHERE old.job_id=captured.id)
                  AND BINARY capture_attempt.payload_json=BINARY captured.payload_json
                  AND BINARY q.status=BINARY 'held' AND q.approved_at_utc<=UTC_TIMESTAMP() AND q.expires_at_utc>UTC_TIMESTAMP()
                  AND TIMESTAMPDIFF(SECOND,q.approved_at_utc,q.expires_at_utc) BETWEEN 1 AND 900
                  AND source.service_type='website_hosting' AND destination.service_type='website_hosting'
                  AND source.id<>destination.id AND destination.status='runtime_ready'
                  AND destination.billing_status IN ('paid','current')
                  AND destination.parent_hold_service_id IS NULL
                  AND (destination.suspension_reason IS NULL OR destination.suspension_reason='')");
            if (!$statement instanceof PDOStatement) { self::refuse(); }
            $statement->execute(['job'=>$job,'attempt'=>$attempt,'job_type'=>self::JOB_TYPE,'capture_type'=>self::CAPTURE_JOB_TYPE]);
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) { self::refuse(); }
            $row = $rows[0];
            $request = self::id($row['id'] ?? null);
            $customer = self::id($row['customer_id'] ?? null);
            $source = self::id($row['source_service_id'] ?? null);
            self::digest($row['receipt_payload_sha256'] ?? null);
            if (self::id($row['receipt_size_bytes'] ?? null) > self::MAX_CAPTURE_RECEIPT_BYTES) {
                self::refuse();
            }
            if (($row['payload_json'] ?? null) !== json_encode(['raw_restore_intent_id'=>$request], JSON_THROW_ON_ERROR)
                || ($row['capture_payload'] ?? null) !== json_encode(
                    ['service_id'=>$source, 'expected_customer_id'=>$customer], JSON_THROW_ON_ERROR
                )) {
                self::refuse();
            }
            $intent = [
                'restore_request_id'=>$request, 'job_id'=>$job, 'attempt_id'=>$attempt,
                'customer_id'=>$customer,
                'source_service_id'=>$source,
                'source_capture_job_id'=>self::id($row['source_capture_job_id'] ?? null),
                'source_capture_attempt_id'=>self::id($row['source_capture_attempt_id'] ?? null),
                'source_receipt_sha256'=>self::digest($row['source_receipt_sha256'] ?? null),
                'destination_service_id'=>self::id($row['destination_service_id'] ?? null),
                'destination_intent_epoch'=>self::id($row['destination_intent_epoch'] ?? null),
                'destination_authority_sha256'=>self::digest($row['destination_authority_sha256'] ?? null),
                'reviewed_sha256'=>self::digest($row['reviewed_sha256'] ?? null),
                'restore_authorized'=>false,
            ];
            // A well-formed digest is not proof it describes this exact plan.
            // Verify using the same canonical fingerprint as the private review CLI.
            RawSiteRestoreReview::assertUnchanged([
                'backup'=>[
                    'customer_id'=>$customer, 'service_id'=>$source,
                    'job_id'=>$intent['source_capture_job_id'], 'attempt_id'=>$intent['source_capture_attempt_id'],
                ],
                'backup_receipt_sha256'=>$intent['source_receipt_sha256'],
                'destination'=>[
                    'customer_id'=>$customer, 'service_id'=>$intent['destination_service_id'],
                    'authority_sha256'=>$intent['destination_authority_sha256'],
                ],
                'restore_request_id'=>$request,
            ], $intent['reviewed_sha256']);
            return $intent;
        } catch (Throwable) {
            self::refuse();
        }
    }

    private static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D', (string) $value) !== 1) {
            self::refuse();
        }
        $valid = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!is_int($valid)) { self::refuse(); }
        return $valid;
    }

    private static function digest(mixed $value): string
    {
        if (!is_string($value) || preg_match('/\A[0-9a-f]{64}\z/D', $value) !== 1
            || $value === str_repeat('0', 64)) {
            self::refuse();
        }
        return $value;
    }

    private static function refuse(): never
    {
        throw new RuntimeException('The current raw restore intent could not be confirmed.');
    }
}
