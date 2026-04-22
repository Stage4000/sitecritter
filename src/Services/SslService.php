<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use PDO;
use RuntimeException;

class SslService
{
    public function __construct(private readonly Application $app)
    {
    }

    public function queueCertificateRequest(int $serviceId, int $domainId, ?int $actorUserId): int
    {
        $pdo = $this->app->db()->pdo();
        $serviceStatement = $pdo->prepare(
            'SELECT service_type FROM services WHERE id = :id LIMIT 1'
        );
        $serviceStatement->execute(['id' => $serviceId]);
        $serviceType = $serviceStatement->fetchColumn();

        if ($serviceType !== 'website_hosting') {
            throw new RuntimeException('SSL can only be requested by the parent website hosting service.');
        }

        $domainStatement = $pdo->prepare(
            'SELECT * FROM domains WHERE id = :id AND service_id = :service_id LIMIT 1'
        );
        $domainStatement->execute([
            'id' => $domainId,
            'service_id' => $serviceId,
        ]);
        $domain = $domainStatement->fetch(PDO::FETCH_ASSOC);

        if (!$domain) {
            throw new RuntimeException('Domain not found.');
        }

        if ($domain['status'] !== 'dns_ready' && $domain['status'] !== 'ssl_active') {
            throw new RuntimeException('The domain must be DNS-ready before requesting SSL.');
        }

        $certificateLookup = $pdo->prepare(
            'SELECT id FROM certificates WHERE domain_id = :domain_id AND status IN (:pending, :active)'
        );
        $certificateLookup->execute([
            'domain_id' => $domainId,
            'pending' => 'pending',
            'active' => 'active',
        ]);

        if ($certificateLookup->fetchColumn()) {
            throw new RuntimeException('An SSL request already exists for this domain.');
        }

        $insert = $pdo->prepare(
            'INSERT INTO certificates
                (service_id, domain_id, common_name, status, provider, created_at, updated_at)
             VALUES
                (:service_id, :domain_id, :common_name, :status, :provider, NOW(), NOW())'
        );
        $insert->execute([
            'service_id' => $serviceId,
            'domain_id' => $domainId,
            'common_name' => $domain['domain_name'],
            'status' => 'pending',
            'provider' => 'internal-simulated',
        ]);

        $certificateId = (int) $pdo->lastInsertId();

        $event = $pdo->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $serviceId,
            'event_type' => 'ssl_requested',
            'message' => 'SSL request queued for ' . $domain['domain_name'],
        ]);

        $this->app->audit()->log($actorUserId, 'ssl.requested', 'certificate', $certificateId, [
            'service_id' => $serviceId,
            'domain_id' => $domainId,
        ]);

        return $this->app->queue()->dispatch('ssl.request', [
            'service_id' => $serviceId,
            'domain_id' => $domainId,
            'certificate_id' => $certificateId,
        ], $actorUserId);
    }

    public function queueRenewalSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('ssl.renewal_sweep', [], $actorUserId);
    }

    public function handle(array $job): void
    {
        $payload = $job['payload'] ?? [];
        $certificateId = (int) ($payload['certificate_id'] ?? 0);

        if ($certificateId < 1) {
            throw new RuntimeException('SSL job is missing a certificate_id.');
        }

        $pdo = $this->app->db()->pdo();
        $statement = $pdo->prepare(
            'SELECT cert.*, d.domain_name
             FROM certificates cert
             INNER JOIN domains d ON d.id = cert.domain_id
             WHERE cert.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $certificateId]);
        $certificate = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$certificate) {
            throw new RuntimeException('Certificate record not found.');
        }

        $this->activateCertificate($certificate, false);
    }

    public function handleRenewalSweep(array $job): void
    {
        $pdo = $this->app->db()->pdo();
        $statement = $pdo->query(
            "SELECT cert.*, d.domain_name, d.status AS domain_status
             FROM certificates cert
             INNER JOIN domains d ON d.id = cert.domain_id
             WHERE cert.status = 'active'"
        );
        $certificates = $statement->fetchAll(PDO::FETCH_ASSOC);
        $policy = new CertificateRenewalPolicy();
        $windowDays = max(1, (int) $this->app->config('ssl.renewal_window_days', 30));
        $now = new DateTimeImmutable();

        foreach ($certificates as $certificate) {
            if (!$policy->shouldQueueRenewal($certificate, $now, $windowDays)) {
                continue;
            }

            if ($this->hasQueuedRenewalJob((int) $certificate['id'])) {
                continue;
            }

            $this->recordRenewalQueued((int) $certificate['service_id'], (int) $certificate['id'], (string) $certificate['domain_name']);

            $this->app->queue()->dispatch('ssl.renew_certificate', [
                'certificate_id' => (int) $certificate['id'],
            ], null);
        }
    }

    public function handleRenewCertificate(array $job): void
    {
        $payload = $job['payload'] ?? [];
        $certificateId = (int) ($payload['certificate_id'] ?? 0);

        if ($certificateId < 1) {
            throw new RuntimeException('SSL renewal job is missing a certificate_id.');
        }

        $pdo = $this->app->db()->pdo();
        $statement = $pdo->prepare(
            'SELECT cert.*, d.domain_name
             FROM certificates cert
             INNER JOIN domains d ON d.id = cert.domain_id
             WHERE cert.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $certificateId]);
        $certificate = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$certificate) {
            throw new RuntimeException('Certificate record not found.');
        }

        $this->activateCertificate($certificate, true);
    }

    private function activateCertificate(array $certificate, bool $renewal): void
    {
        $certificateId = (int) $certificate['id'];
        $pdo = $this->app->db()->pdo();
        $policy = new CertificateRenewalPolicy();

        $pdo->beginTransaction();

        try {
            $updateCertificate = $pdo->prepare(
                'UPDATE certificates
                 SET status = :status,
                     issued_at = NOW(),
                     expires_at = DATE_ADD(NOW(), INTERVAL 90 DAY),
                     last_error = NULL,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $updateCertificate->execute([
                'status' => 'active',
                'id' => $certificateId,
            ]);

            $updateDomain = $pdo->prepare(
                'UPDATE domains SET status = :status, updated_at = NOW() WHERE id = :id'
            );
            $updateDomain->execute([
                'status' => 'ssl_active',
                'id' => $certificate['domain_id'],
            ]);

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $certificate['service_id'],
                'event_type' => $renewal ? 'ssl_renewed' : 'ssl_issued',
                'message' => ($renewal ? 'SSL renewed for ' : 'SSL issued for ') . $certificate['domain_name'],
            ]);

            $this->app->audit()->log(null, $renewal ? 'ssl.renewed' : 'ssl.issued', 'certificate', $certificateId, [
                'service_id' => $certificate['service_id'],
                'domain_id' => $certificate['domain_id'],
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();

            $error = $pdo->prepare(
                'UPDATE certificates SET status = :status, last_error = :last_error, updated_at = NOW() WHERE id = :id'
            );
            $error->execute([
                'status' => $policy->failureStatusForAttempt($renewal, (string) ($certificate['status'] ?? 'failed')),
                'last_error' => $throwable->getMessage(),
                'id' => $certificateId,
            ]);

            throw $throwable;
        }
    }

    private function hasQueuedRenewalJob(int $certificateId): bool
    {
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT id
             FROM jobs
             WHERE type = 'ssl.renew_certificate'
               AND status IN ('queued', 'running')
               AND JSON_EXTRACT(payload_json, '$.certificate_id') = :certificate_id
             LIMIT 1"
        );
        $statement->execute(['certificate_id' => $certificateId]);

        return (bool) $statement->fetchColumn();
    }

    private function recordRenewalQueued(int $serviceId, int $certificateId, string $domainName): void
    {
        $event = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $serviceId,
            'event_type' => 'ssl_renewal_queued',
            'message' => 'SSL renewal queued for ' . $domainName,
        ]);

        $this->app->audit()->log(null, 'ssl.renewal_queued', 'certificate', $certificateId, [
            'service_id' => $serviceId,
            'domain_name' => $domainName,
        ]);
    }
}
