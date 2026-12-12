<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Support\SavedTimestamp;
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
        $this->requireCertificateTransactionTables($pdo, $mysql);
        return ServiceLifecycleTransaction::run($pdo, $serviceId, function (array $service) use ($pdo, $mysql, $serviceId, $domainId, $actorUserId): int {
            if (($service['service_type'] ?? null) !== 'website_hosting') {
                throw new RuntimeException('SSL can only be requested by the parent website hosting service.');
            }
            if (self::hasInitialDeliveryHold($service['parent_hold_service_id'] ?? null, $service['suspension_reason'] ?? null)
                || in_array($service['status'] ?? null, ['suspending','suspended','terminated'], true)) {
                throw new SslInitialHostingHeld(false);
            }
            $domainStatement = $pdo->prepare(
                'SELECT domain_name, status, delegation_error FROM domains WHERE id = :id AND service_id = :service_id AND customer_id = :customer_id'
                . ($mysql ? ' FOR UPDATE' : '')
            );
            $domainStatement->execute(['id' => $domainId, 'service_id' => $serviceId, 'customer_id' => $service['customer_id']]);
            $domain = $domainStatement->fetch(PDO::FETCH_ASSOC);
            if (is_array($domain) && is_string($domain['domain_name'] ?? null)
                && !$this->app->dns()->managedRecordsPublished($serviceId,$domainId,$domain['domain_name'])) {
                throw new RuntimeException('SiteCritter has not confirmed publication of this managed DNS zone. Check again after the managed records are published.');
            }
            if (!is_array($domain) || !is_string($domain['domain_name'] ?? null)) {
                throw new RuntimeException('Domain not found.');
            }
            if (!in_array($domain['status'], ['dns_ready', 'ssl_active'], true)
                || DomainDelegationPolicy::savedCheckFailed($domain['delegation_error'] ?? null)) {
                throw new RuntimeException('The domain must be DNS-ready before requesting SSL. Review DNS and run the delegation check again.');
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
     * @psalm-api Initial certificate worker entry point in bin/worker.php.
     * @param array<mixed> $job
     */
    public function handle(array $job): void
    {
        $payload = $job['payload'] ?? null;
        if (!is_array($payload)) {
            throw new RuntimeException('SSL job is missing its certificate target.');
        }
        $certificateId = CustomerSupportGrants::id($payload['certificate_id'] ?? null);
        $domainId = CustomerSupportGrants::id($payload['domain_id'] ?? null);
        $serviceId = CustomerSupportGrants::id($payload['service_id'] ?? null);
        if ($certificateId === null || $domainId === null || $serviceId === null) {
            throw new RuntimeException('SSL job is missing its certificate target.');
        }

        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !in_array($pdo->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Initial SSL jobs require an independent database connection.');
        }
        $certificate = $this->initialTarget($pdo, $certificateId, $domainId, $serviceId);
        if ($certificate['status'] === 'active') {
            return; // Worker completion can be retried after publication committed.
        }
        if (!$this->app->dns()->managedRecordsPublished($serviceId,$domainId,$certificate['domain_name'])) {
            throw new RuntimeException('The SSL request target is not ready for issuance: managed DNS publication has not been confirmed.');
        }
        $this->activateCertificate($certificate, false);
    }

    /** @return array{id:int,domain_id:int,service_id:int,domain_name:string,common_name:string,status:'pending'|'active'} */
    private function initialTarget(PDO $pdo, int $certificateId, int $domainId, int $serviceId, bool $lock = false): array
    {
        $statement = $pdo->prepare(
            'SELECT cert.status, cert.common_name, d.domain_name, d.status AS domain_status, d.delegation_error, s.status AS service_status,
                    s.parent_hold_service_id, s.suspension_reason
             FROM certificates cert
             JOIN domains d ON d.id = cert.domain_id AND d.service_id = cert.service_id
             JOIN services s ON s.id = d.service_id AND s.customer_id = d.customer_id
             WHERE cert.id = ? AND cert.domain_id = ? AND cert.service_id = ? AND s.service_type = ?'
            . ($lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
        );
        $statement->execute([$certificateId, $domainId, $serviceId, 'website_hosting']);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $status = is_array($row) ? ($row['status'] ?? null) : null;
        if (!is_array($row) || !is_string($row['domain_name'] ?? null) || $row['domain_name'] === ''
            || ($row['common_name'] ?? null) !== $row['domain_name']
            || ($status !== 'pending' && $status !== 'active')) {
            throw new RuntimeException('The SSL request no longer matches its saved website and domain.');
        }
        if ($status === 'pending' && (self::hasInitialDeliveryHold($row['parent_hold_service_id'] ?? null, $row['suspension_reason'] ?? null)
                || in_array($row['service_status'], ['suspending', 'suspended', 'terminated'], true))) {
            throw new SslInitialHostingHeld($lock);
        }
        if ($status === 'pending' && !in_array($row['domain_status'], ['dns_ready', 'ssl_active'], true)) {
            throw new RuntimeException('The SSL request target is not ready for issuance.');
        }
        if (!$lock && $status === 'pending' && is_string($row['delegation_error'] ?? null)
            && trim($row['delegation_error']) !== '') {
            // This exception proves only that the current attempt never reached the issuer.
            throw new SslInitialDelegationHeld();
        }
        return [
            'id' => $certificateId, 'domain_id' => $domainId, 'service_id' => $serviceId,
            'domain_name' => $row['domain_name'], 'common_name' => $row['domain_name'], 'status' => $status,
        ];
    }

    private static function hasInitialDeliveryHold(mixed $parent, mixed $reason): bool
    {
        return $parent !== null || (is_string($reason) && trim($reason) !== '');
    }

    /**
     * @psalm-api JobQueue dispatches this scheduled worker entry point.
     * @param array<mixed> $job
     */
    public function handleRenewalSweep(array $job): void
    {
        $pdo = $this->app->db()->pdo();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $this->requireCertificateTransactionTables($pdo, $mysql);
        $statement = $pdo->query(
            "SELECT c.id, c.service_id, c.status, c.issued_at, c.expires_at
             FROM certificates c
             JOIN domains d ON d.id=c.domain_id AND d.service_id=c.service_id
             JOIN services s ON s.id=c.service_id AND s.customer_id=d.customer_id
             WHERE c.status='active' AND s.service_type='website_hosting'
               AND s.status IN ('active','runtime_ready') AND s.parent_hold_service_id IS NULL"
        );
        if ($statement === false) {
            throw new RuntimeException('Certificate renewal candidates are unavailable.');
        }
        $certificates = $statement->fetchAll(PDO::FETCH_ASSOC);
        $policy = new CertificateRenewalPolicy();
        /** @var mixed $configuredWindow */
        $configuredWindow = $this->app->config('ssl.renewal_window_days', 'auto');
        $windowDays = is_string($configuredWindow) || is_int($configuredWindow) ? $configuredWindow : 'auto';
        $now = new DateTimeImmutable();

        foreach ($certificates as $certificate) {
            $serviceId = CustomerSupportGrants::id($certificate['service_id'] ?? null);
            $id = CustomerSupportGrants::id($certificate['id'] ?? null);
            if ($serviceId === null || $id === null || !$policy->shouldQueueRenewal($certificate, $now, $windowDays)) {
                continue;
            }
            ServiceLifecycleTransaction::run($pdo, $serviceId, function (array $service) use (
                $pdo, $mysql, $serviceId, $id, $policy, $windowDays, $now
            ): void {
                if (($service['service_type'] ?? null) !== 'website_hosting'
                    || !in_array($service['status'] ?? null, ['active','runtime_ready'], true)
                    || ($service['parent_hold_service_id'] ?? null) !== null
                    || self::hasRecordedRenewalHold($service['suspension_reason'] ?? null)) {
                    return;
                }
                // The service mutex fences another sweep and rechecks the current
                // domain, owner, provider and recorded issuance before enqueuing.
                $query = $pdo->prepare(
                    "SELECT c.domain_id,c.status,c.issued_at,c.expires_at,c.provider,c.common_name,d.domain_name
                     FROM certificates c JOIN domains d ON d.id=c.domain_id AND d.service_id=c.service_id
                     WHERE c.id=? AND c.service_id=? AND d.customer_id=?
                       AND d.status IN ('dns_ready','ssl_active')" . ($mysql ? ' FOR UPDATE' : '')
                );
                $query->execute([$id, $serviceId, $service['customer_id']]);
                $current = $query->fetch(PDO::FETCH_ASSOC);
                if (!is_array($current) || !is_string($current['domain_name'] ?? null) || $current['domain_name'] === ''
                    || ($current['provider'] ?? null) !== $this->certificateProvider()
                    || ($current['common_name'] ?? null) !== $current['domain_name']
                    || !$policy->shouldQueueRenewal($current, $now, $windowDays)) {
                    return;
                }
                $domainId = CustomerSupportGrants::id($current['domain_id'] ?? null);
                if ($domainId === null) {
                    throw new RuntimeException('The saved renewal domain is invalid.');
                }
                $validity = self::renewalValidityVersion($current);
                if ($this->hasQueuedRenewalJob($id, $serviceId, $domainId, $validity, $mysql)) {
                    return;
                }
                $jobId = $this->app->queue()->dispatch('ssl.renew_certificate', [
                    'certificate_id' => $id, 'service_id' => $serviceId, 'domain_id' => $domainId,
                    'saved_validity' => $validity,
                ], null);
                if ($jobId < 1) {
                    throw new RuntimeException('Certificate renewal could not be queued.');
                }
                $this->recordRenewalQueued($serviceId, $id, $current['domain_name']);
            });
        }
    }

    private function requireCertificateTransactionTables(PDO $pdo, bool $mysql): void
    {
        if (!$mysql) {
            return;
        }
        $query = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('services','domains','certificates','jobs','service_events','audit_logs')");
        $engines = $query === false ? [] : $query->fetchAll(PDO::FETCH_COLUMN);
        if (count($engines) !== 6 || array_filter($engines, static fn ($engine): bool => strtoupper((string) $engine) !== 'INNODB') !== []) {
            throw new RuntimeException('Certificate requests require transactional InnoDB tables.');
        }
    }

    /**
     * @param array<mixed> $job
     */
    public function handleRenewCertificate(array $job): void
    {
        $payload = $job['payload'] ?? null;
        $certificateId = is_array($payload) ? CustomerSupportGrants::id($payload['certificate_id'] ?? null) : null;
        if (!is_array($payload) || $certificateId === null) {
            throw new RuntimeException('SSL renewal job is missing a valid certificate_id.');
        }

        // Legacy jobs had only a certificate ID; they still have to pass all
        // current ownership, provider, DNS and service-readiness checks.
        $bound = array_key_exists('service_id', $payload) || array_key_exists('domain_id', $payload);
        $serviceId = CustomerSupportGrants::id($payload['service_id'] ?? null);
        $domainId = CustomerSupportGrants::id($payload['domain_id'] ?? null);
        if ($bound && ($serviceId === null || $domainId === null)) {
            throw new RuntimeException('SSL renewal job has an incomplete website or domain target.');
        }

        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction()) {
            throw new RuntimeException('SSL renewal jobs require an independent database connection.');
        }
        $certificate = $this->renewalTarget($pdo, $certificateId);
        if (!is_array($certificate) || !is_string($certificate['domain_name'] ?? null) || $certificate['domain_name'] === ''
            || ($certificate['common_name'] ?? null) !== $certificate['domain_name']
            || ($certificate['provider'] ?? null) !== $this->certificateProvider()
            || ($bound && ($serviceId !== CustomerSupportGrants::id($certificate['service_id'] ?? null)
                || $domainId !== CustomerSupportGrants::id($certificate['domain_id'] ?? null)))) {
            throw new RuntimeException('The SSL renewal target is no longer eligible for issuance.');
        }
        if (array_key_exists('saved_validity', $payload)) {
            if (!$bound || !is_string($payload['saved_validity'])
                || preg_match('/\A[a-f0-9]{64}\z/D', $payload['saved_validity']) !== 1) {
                throw new RuntimeException('SSL renewal job has an invalid saved certificate version.');
            }
            if (!hash_equals(self::renewalValidityVersion($certificate), $payload['saved_validity'])) {
                // A different validity record is already saved. A stale job must
                // not use an issuer request or rewrite that certificate's evidence.
                return;
            }
        }
        $this->activateCertificate($certificate, true);
    }

    /** @param array<mixed> $certificate */
    private static function renewalValidityVersion(array $certificate): string
    {
        return hash('sha256', json_encode([$certificate['issued_at'] ?? null, $certificate['expires_at'] ?? null], JSON_THROW_ON_ERROR));
    }

    /** @return array<mixed>|null */
    private function renewalTarget(PDO $pdo, int $certificateId, bool $lock = false): ?array
    {
        $statement = $pdo->prepare(
            "SELECT cert.*, d.domain_name, d.customer_id AS target_customer_id, s.suspension_reason AS service_suspension_reason
             FROM certificates cert
             JOIN domains d ON d.id = cert.domain_id AND d.service_id = cert.service_id
             JOIN services s ON s.id = d.service_id AND s.customer_id = d.customer_id
             WHERE cert.id = ? AND cert.status = 'active'
               AND s.service_type = 'website_hosting' AND s.status IN ('active', 'runtime_ready')
               AND s.parent_hold_service_id IS NULL AND d.status IN ('dns_ready', 'ssl_active')"
            . ($lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '')
        );
        $statement->execute([$certificateId]);
        $certificate = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($certificate) && !self::hasRecordedRenewalHold($certificate['service_suspension_reason'] ?? null)
            ? $certificate : null;
    }

    private static function hasRecordedRenewalHold(mixed $reason): bool
    {
        return is_string($reason) && trim($reason) !== '';
    }

    /** @param array<mixed> $previous
     * @param array<mixed> $current
     */
    private function sameRenewalTarget(array $previous, array $current): bool
    {
        foreach (['id', 'service_id', 'domain_id', 'target_customer_id', 'common_name',
            'domain_name', 'provider', 'issued_at', 'expires_at', 'status'] as $key) {
            if (($previous[$key] ?? null) !== ($current[$key] ?? null)) { return false; }
        }
        return true;
    }

    /**
     * @param array<mixed> $certificate
     */
    private function activateCertificate(array $certificate, bool $renewal): void
    {
        $certificateId = (int) $certificate['id'];
        /** @var mixed $domainName */
        $domainName = $certificate['domain_name'] ?? null;
        if (!is_string($domainName) || $domainName === '') {
            throw new RuntimeException('The saved SSL certificate has no hostname.');
        }
        $pdo = $this->app->db()->pdo();
        $policy = new CertificateRenewalPolicy();
        try {
            $material = $this->issueCertificateMaterial($certificate, $renewal);
            /** @var mixed $issuedAt */
            $issuedAt = $material['issued_at'] ?? null;
            /** @var mixed $expiresAt */
            $expiresAt = $material['expires_at'] ?? null;
            $provider = $this->certificateProvider();
            $issuedTime = SavedTimestamp::parse($issuedAt);
            $expiryTime = SavedTimestamp::parse($expiresAt);
            if (($material['provider'] ?? null) !== $provider || $issuedTime === null || $expiryTime === null
                || $expiryTime <= $issuedTime || !is_string($issuedAt) || !is_string($expiresAt)) {
                throw new RuntimeException('Certificate validity evidence is missing or invalid.');
            }
        } catch (\Throwable $failure) {
            if ($renewal) {
                try {
                    $this->recordRenewalMaterialFailure($pdo, $certificate);
                } catch (\Throwable) {
                    throw new RuntimeException('SSL renewal failed and its audit entry could not be recorded.', 0, $failure);
                }
            }
            throw $failure;
        }

        if (!$pdo->beginTransaction()) {
            throw new RuntimeException('Certificate publication could not start.');
        }
        $canRecordFailure = false;
        $requiresServedReview = false;
        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                // Reserve the writer before revalidating the target snapshot.
                $reserve = $pdo->prepare('UPDATE certificates SET id=id WHERE id=?');
                $reserve->execute([$certificateId]);
            }
            if ($renewal) {
                $current = $this->renewalTarget($pdo, $certificateId, true);
                if ($current === null || !$this->sameRenewalTarget($certificate, $current)) {
                    // A successful Certbot command can advance the live lineage
                    // before the application rejects these saved dates.
                    $requiresServedReview = $provider === 'acme-dns01-certbot';
                    throw new RuntimeException('The SSL target or saved certificate changed during renewal.'
                        . ($requiresServedReview ? ' Verify the served certificate before retrying.' : ''));
                }
                $canRecordFailure = true;
            } else {
                $current = $this->initialTarget($pdo, $certificateId, (int) $certificate['domain_id'], (int) $certificate['service_id'], true);
                if ($current['domain_name'] !== $domainName) {
                    throw new RuntimeException('The SSL request domain changed during issuance.');
                }
                if ($current['status'] === 'active') {
                    $pdo->rollBack();
                    return;
                }
                $canRecordFailure = true;
            }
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
                'message' => ($renewal ? 'SSL renewed for ' : 'SSL issued for ') . $domainName,
            ]);

            $this->app->audit()->log(null, $renewal ? 'ssl.renewed' : 'ssl.issued', 'certificate', $certificateId, [
                'service_id' => $certificate['service_id'],
                'domain_id' => $certificate['domain_id'],
                'provider' => $provider,
            ]);

            if (!$pdo->commit()) {
                throw new RuntimeException('Certificate publication could not be confirmed.');
            }
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($requiresServedReview) {
                // This is a platform audit entry, not an error on the newer
                // certificate or a customer-facing service event.
                try {
                    $this->app->audit()->log(null, 'ssl.renewal_publication_rejected', 'certificate', $certificateId, [
                        'service_id'=>(int) $certificate['service_id'],
                        'domain_id'=>(int) $certificate['domain_id'],
                        'reason'=>'renewal_target_changed',
                        'served_state'=>'unverified',
                    ]);
                } catch (\Throwable) {
                    throw new RuntimeException('SSL publication was rejected and its audit entry could not be recorded. Verify the served certificate.', 0, $throwable);
                }
            }
            if (!$canRecordFailure) {
                throw $throwable;
            }

            $where = ' WHERE id = :id AND status = :previous_status';
            $parameters = [
                'status' => $policy->failureStatusForAttempt($renewal, (string) ($certificate['status'] ?? 'failed')),
                'last_error' => $throwable->getMessage(),
                'previous_status' => $certificate['status'],
                'id' => $certificateId,
            ];
            if ($renewal) {
                // A competitor can publish a newer certificate after rollback.
                // Never put the earlier failure on that newer result.
                $where .= ' AND service_id=:service AND domain_id=:domain AND common_name=:name AND provider=:provider';
                $parameters += ['service'=>$certificate['service_id'], 'domain'=>$certificate['domain_id'],
                    'name'=>$certificate['common_name'], 'provider'=>$certificate['provider']];
                foreach (['issued_at', 'expires_at'] as $timeKey) {
                    /** @var mixed $savedTime */
                    $savedTime = $certificate[$timeKey] ?? null;
                    if ($savedTime === null) {
                        $where .= ' AND ' . $timeKey . ' IS NULL';
                    } elseif (is_string($savedTime)) {
                        $where .= ' AND ' . $timeKey . ' = :' . $timeKey;
                        $parameters[$timeKey] = $savedTime;
                    } else {
                        // Unrecognized old data cannot authorize a failure write.
                        throw $throwable;
                    }
                }
            }
            $error = $pdo->prepare('UPDATE certificates SET status=:status, last_error=:last_error, updated_at=NOW()' . $where);
            $error->execute($parameters);

            throw $throwable;
        }
    }

    /**
     * Record an operator-visible attempt without changing the saved certificate.
     * @param array<mixed> $certificate
     */
    private function recordRenewalMaterialFailure(PDO $pdo, array $certificate): void
    {
        $serviceId = (int) $certificate['service_id'];
        $certificateId = (int) $certificate['id'];
        ServiceLifecycleTransaction::run($pdo, $serviceId, function () use ($pdo, $certificate, $certificateId, $serviceId): void {
            $current = $this->renewalTarget($pdo, $certificateId, true);
            if ($current === null || !$this->sameRenewalTarget($certificate, $current)) { return; }
            $this->app->audit()->log(null, 'ssl.renewal_material_failed', 'certificate', $certificateId, [
                'service_id' => $serviceId,
                'domain_id' => (int) $certificate['domain_id'],
                'reason' => 'renewal_material_unavailable',
            ]);
        });
    }

    private function hasQueuedRenewalJob(int $certificateId, int $serviceId, int $domainId, string $validity, bool $mysql): bool
    {
        $certificate = "JSON_EXTRACT(payload_json, '$.certificate_id')";
        if ($mysql) { $certificate = "JSON_UNQUOTE($certificate)"; }
        $statement = $this->app->db()->pdo()->prepare(
            "SELECT payload_json
             FROM jobs
             WHERE type = 'ssl.renew_certificate'
               AND status IN ('queued', 'running')
               AND CASE WHEN JSON_VALID(payload_json)
                    THEN HEX($certificate) = HEX(CAST(:certificate_id AS CHAR)) ELSE 0 END"
        );
        $statement->bindValue('certificate_id', $certificateId, PDO::PARAM_INT);
        $statement->execute();
        try {
            while (true) {
                /** @var mixed $encoded */
                $encoded = $statement->fetchColumn();
                if ($encoded === false) { return false; }
                /** @var mixed $payload */
                $payload = is_string($encoded) ? json_decode($encoded, true) : null;
                if (!is_array($payload) || CustomerSupportGrants::id($payload['certificate_id'] ?? null) !== $certificateId) {
                    continue;
                }
                $legacy = !array_key_exists('service_id', $payload) && !array_key_exists('domain_id', $payload);
                $bound = CustomerSupportGrants::id($payload['service_id'] ?? null) === $serviceId
                    && CustomerSupportGrants::id($payload['domain_id'] ?? null) === $domainId;
                if (!array_key_exists('saved_validity', $payload)) {
                    // Unversioned legacy jobs still pass the existing worker checks.
                    if ($legacy || $bound) { return true; }
                    continue;
                }
                // A versioned job must also match this saved issuance. Older
                // jobs remain untouched and will be skipped by the worker.
                if ($bound && is_string($payload['saved_validity']) && hash_equals($validity, $payload['saved_validity'])) {
                    return true;
                }
            }
        } finally {
            $statement->closeCursor();
        }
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
        return CertificateEvidence::configuredIssuer($this->app->config('ssl.provider', 'simulated'));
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
