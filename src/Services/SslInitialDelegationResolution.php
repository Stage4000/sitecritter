<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Releases a pending initial request only when every recorded attempt stopped before the issuer.
 * @psalm-api Reached from the CLI worker through JobQueue::fail.
 */
final class SslInitialDelegationResolution
{
    public static function isBeforeIssuer(mixed $reason): bool
    {
        return in_array($reason, [SslInitialDelegationHeld::DESCRIPTION, SslInitialHostingHeld::BEFORE_ISSUER], true);
    }

    /** @return array{service:int,domain:int,certificate:int,payload:string}|null */
    public function lockServiceForJob(PDO $pdo, int $jobId): ?array
    {
        $read = $pdo->prepare("SELECT payload_json FROM jobs WHERE id=? AND type='ssl.request' AND status='running'");
        $read->execute([$jobId]);
        $payloadJson = $read->fetchColumn();
        if (!is_string($payloadJson)) {
            return null;
        }
        /** @var mixed $payload */
        $payload = json_decode($payloadJson, true, 16);
        if (!is_array($payload)) {
            return null;
        }
        $service = CustomerSupportGrants::id($payload['service_id'] ?? null);
        $domain = CustomerSupportGrants::id($payload['domain_id'] ?? null);
        $certificate = CustomerSupportGrants::id($payload['certificate_id'] ?? null);
        if ($service === null || $domain === null || $certificate === null) {
            return null;
        }
        // Match the request's lock order: service before domain/certificate/job.
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $reserve = $pdo->prepare('UPDATE services SET id=id WHERE id=?');
            $reserve->execute([$service]);
        }
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $row = $pdo->prepare("SELECT id FROM services WHERE id=? AND service_type='website_hosting'" . $lock);
        $row->execute([$service]);
        return $row->fetchColumn() === false ? null : [
            'service'=>$service, 'domain'=>$domain, 'certificate'=>$certificate, 'payload'=>$payloadJson,
        ];
    }

    /** @param array{service:int,domain:int,certificate:int,payload:string} $target */
    public function finalize(PDO $pdo, int $jobId, int $attempts, array $target): void
    {
        if ($attempts < 1 || $attempts > 64) { return; }
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $proof = $pdo->prepare('SELECT attempt_number,status,error_message,payload_json
            FROM job_attempts WHERE job_id=? ORDER BY attempt_number,id LIMIT ' . ($attempts + 1) . $lock);
        $proof->execute([$jobId]);
        $history = $proof->fetchAll(PDO::FETCH_ASSOC);
        if (count($history) !== $attempts) { return; }
        $finalReason = SslInitialDelegationHeld::DESCRIPTION;
        foreach ($history as $index => $row) {
            if ((int)$row['attempt_number'] !== $index + 1
                || $row['status'] !== ($index + 1 === $attempts ? 'failed' : 'requeued')
                || !is_string($row['error_message']) || !self::isBeforeIssuer($row['error_message']) || $row['payload_json'] !== $target['payload']) {
                return;
            }
            $finalReason = $row['error_message'];
        }
        // A second job that could target the same receipt makes earlier effects ambiguous.
        $savedCertificateId = $lock !== ''
            ? "JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.certificate_id'))"
            : "CAST(JSON_EXTRACT(payload_json, '$.certificate_id') AS TEXT)";
        $other = $pdo->prepare("SELECT id FROM jobs WHERE type='ssl.request' AND id<>:job
            AND CASE WHEN JSON_VALID(payload_json) THEN " . $savedCertificateId . "=:certificate ELSE 0 END LIMIT 1");
        $other->bindValue('job',$jobId,PDO::PARAM_INT);
        $other->bindValue('certificate',(string)$target['certificate'],PDO::PARAM_STR);
        $other->execute();
        if ($other->fetchColumn() !== false) { return; }

        $match = $pdo->prepare("SELECT c.id FROM certificates c
            JOIN domains d ON d.id=c.domain_id AND d.service_id=c.service_id AND HEX(d.domain_name)=HEX(c.common_name)
            JOIN services s ON s.id=d.service_id AND s.customer_id=d.customer_id
            WHERE c.id=? AND c.domain_id=? AND c.service_id=? AND c.status='pending'
              AND c.issued_at IS NULL AND c.expires_at IS NULL LIMIT 1" . $lock);
        $match->execute([$target['certificate'],$target['domain'],$target['service']]);
        if ($match->fetchColumn() === false) { return; }
        $save = $pdo->prepare("UPDATE certificates SET status='failed',last_error=?,updated_at=NOW()
            WHERE id=? AND domain_id=? AND service_id=? AND status='pending'");
        $save->execute([$finalReason,$target['certificate'],$target['domain'],$target['service']]);
    }
}
