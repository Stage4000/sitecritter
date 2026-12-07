<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use PDO;
use RuntimeException;

class SslService
{
    private ?AcmeDnsCertificateService $acme = null;

    public function __construct(private readonly Application $app, ?AcmeDnsCertificateService $acme = null)
    {
        $this->acme = $acme;
    }

    /** @psalm-api Called by the authorized customer HTTPS request route. */
    public function queueCertificateRequest(int $serviceId, int $domainId, ?int $actorUserId): int
    {
        $pdo = $this->app->db()->pdo();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($mysql) {
            $query = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('services','domains','certificates','jobs','service_events','audit_logs')");
            $engines = $query === false ? [] : $query->fetchAll(PDO::FETCH_COLUMN);
            if (count($engines) !== 6 || array_filter($engines, static fn ($engine): bool => strtoupper((string) $engine) !== 'INNODB') !== []) {
                throw new RuntimeException('Certificate requests require transactional InnoDB tables.');
            }
        }
        return ServiceLifecycleTransaction::run($pdo, $serviceId, function (array $service) use ($pdo, $mysql, $serviceId, $domainId, $actorUserId): int {
            if (($service['service_type'] ?? null) !== 'website_hosting') {
                throw new RuntimeException('SSL can only be requested by the parent website hosting service.');
            }
            $domainStatement = $pdo->prepare(
                'SELECT domain_name, status FROM domains WHERE id = :id AND service_id = :service_id AND customer_id = :customer_id'
                . ($mysql ? ' FOR UPDATE' : '')
            );
            $domainStatement->execute(['id' => $domainId, 'service_id' => $serviceId, 'customer_id' => $service['customer_id']]);
            $domain = $domainStatement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($domain) || !is_string($domain['domain_name'] ?? null)) {
                throw new RuntimeException('Domain not found.');
            }
            if (!in_array($domain['status'], ['dns_ready', 'ssl_active'], true)) {
                throw new RuntimeException('The domain must be DNS-ready before requesting SSL.');
            }
            $certificateLookup = $pdo->prepare("SELECT id, service_id, common_name, status FROM certificates
                WHERE domain_id = ? AND status IN ('pending','active') ORDER BY id LIMIT 2");
            $certificateLookup->execute([$domainId]);
            $existing = $certificateLookup->fetchAll(PDO::FETCH_ASSOC);
            if ($existing !== []) {
                if (count($existing) === 1 && $existing[0]['status'] === 'pending'
                    && CustomerSupportGrants::id($existing[0]['service_id']) === $serviceId
                    && $existing[0]['common_name'] === $domain['domain_name']) {
                    $certificateId = CustomerSupportGrants::id($existing[0]['id']);
                    if ($certificateId !== null) {
                        $jobId = $this->existingCertificateRequestJob($pdo, $serviceId, $domainId, $certificateId);
                        if ($jobId !== null) {
                            return $jobId;
                        }
                    }
                }
                throw new RuntimeException('An SSL request already exists for this domain.');
            }

            $insert = $pdo->prepare("INSERT INTO certificates
                (service_id, domain_id, common_name, status, provider, created_at, updated_at)
                VALUES (?, ?, ?, 'pending', ?, NOW(), NOW())");
            $insert->execute([$serviceId, $domainId, $domain['domain_name'], $this->certificateProvider()]);
            $certificateId = CustomerSupportGrants::id($pdo->lastInsertId());
            if ($certificateId === null) {
                throw new RuntimeException('Certificate request could not be saved.');
            }

            $event = $pdo->prepare("INSERT INTO service_events (service_id, event_type, message, created_at)
                VALUES (?, 'ssl_requested', ?, NOW())");
            $event->execute([$serviceId, 'SSL request queued for ' . $domain['domain_name']]);
            $this->app->audit()->log($actorUserId, 'ssl.requested', 'certificate', $certificateId, [
                'service_id' => $serviceId, 'domain_id' => $domainId,
            ]);
            $jobId = $this->app->queue()->dispatch('ssl.request', [
                'service_id' => $serviceId, 'domain_id' => $domainId, 'certificate_id' => $certificateId,
            ], $actorUserId);
            if ($jobId < 1) {
                throw new RuntimeException('Certificate request could not be queued.');
            }
            return $jobId;
        });
    }

    private function existingCertificateRequestJob(PDO $pdo, int $serviceId, int $domainId, int $certificateId): ?int
    {
        // Treat malformed historical payloads as non-matches without interrupting an otherwise valid retry.
        $query = $pdo->prepare("SELECT id FROM jobs WHERE type='ssl.request' AND status IN ('queued','running')
            AND CASE WHEN JSON_VALID(payload_json) THEN
                JSON_EXTRACT(payload_json, '$.service_id')=:service_id
                AND JSON_EXTRACT(payload_json, '$.domain_id')=:domain_id
                AND JSON_EXTRACT(payload_json, '$.certificate_id')=:certificate_id
                ELSE 0 END
            ORDER BY id LIMIT 1");
        $query->bindValue('service_id', $serviceId, PDO::PARAM_INT);
        $query->bindValue('domain_id', $domainId, PDO::PARAM_INT);
        $query->bindValue('certificate_id', $certificateId, PDO::PARAM_INT);
        $query->execute();
        return CustomerSupportGrants::id($query->fetchColumn());
    }

    public function queueRenewalSweep(?int $actorUserId): int
    {
        return $this->app->queue()->dispatch('ssl.renewal_sweep', [], $actorUserId);
    }

    /**
     * @param array<mixed> $job
     */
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

    /**
     * @param array<mixed> $job
     */
    public function handleRenewalSweep(array $job): void
    {
        $statement = $this->app->db()->query(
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

    /**
     * @param array<mixed> $job
     */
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

    /**
     * @param array<mixed> $certificate
     */
    private function activateCertificate(array $certificate, bool $renewal): void
    {
        $certificateId = (int) $certificate['id'];
        $pdo = $this->app->db()->pdo();
        $policy = new CertificateRenewalPolicy();
        $material = $this->issueCertificateMaterial($certificate, $renewal);
        $issuedAt = (string) ($material['issued_at'] ?? date('Y-m-d H:i:s'));
        $expiresAt = (string) ($material['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+90 days')));
        $provider = (string) ($material['provider'] ?? $this->certificateProvider());

        $pdo->beginTransaction();

        try {
            $updateCertificate = $pdo->prepare(
                'UPDATE certificates
                 SET status = :status,
                     provider = :provider,
                     issued_at = :issued_at,
                     expires_at = :expires_at,
                     last_error = NULL,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $updateCertificate->execute([
                'status' => 'active',
                'provider' => $provider,
                'issued_at' => $issuedAt,
                'expires_at' => $expiresAt,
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
                'provider' => $provider,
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

    private function certificateProvider(): string
    {
        $provider = strtolower(trim((string) $this->app->config('ssl.provider', 'simulated')));

        return match ($provider) {
            'acme_dns01', 'acme-dns01', 'certbot', 'certbot_dns01', 'certbot-dns01' => 'acme-dns01-certbot',
            default => 'internal-simulated',
        };
    }

    /**
     * @param array<mixed> $certificate
     * @return array<mixed>
     */
    private function issueCertificateMaterial(array $certificate, bool $renewal): array
    {
        $provider = $this->certificateProvider();

        if ($provider === 'internal-simulated') {
            $now = new DateTimeImmutable('now');

            return [
                'provider' => $provider,
                'issued_at' => $now->format('Y-m-d H:i:s'),
                'expires_at' => $now->modify('+90 days')->format('Y-m-d H:i:s'),
            ];
        }

        $domainName = strtolower(trim((string) ($certificate['domain_name'] ?? $certificate['common_name'] ?? '')));
        $commonName = strtolower(trim((string) ($certificate['common_name'] ?? $domainName)));

        if ($domainName === '') {
            throw new RuntimeException('Certificate domain is missing from the SSL record.');
        }

        $domains = [$domainName];
        if ($this->app->config('ssl.wildcard_enabled', true)) {
            $domains[] = '*.' . $domainName;
        }

        if ($renewal) {
            return $this->acme()->renew($commonName, $domains);
        }

        return $this->acme()->issue($domainName, (bool) $this->app->config('ssl.wildcard_enabled', true));
    }

    private function acme(): AcmeDnsCertificateService
    {
        if ($this->acme === null) {
            $this->acme = new AcmeDnsCertificateService(
                (array) $this->app->config('ssl', [])
            );
        }

        return $this->acme;
    }
}
