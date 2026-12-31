<?php

declare(strict_types=1);

namespace App\Services;

use App\Hosting\ClaimedJobAttempt;
use DateTimeImmutable;
use PDO;
use PDOException;
use RuntimeException;

/** Durable held intents, never paid-operation authority or a registrar dispatcher. */
final class RegistrarOperationLedger
{
    public function __construct(private readonly PDO $pdo) {}

    /** Read-only allowlisted projection; never an authorization to dispatch.
     * @return array{availability:'available',operation_id:int,job_id:int,service_id:int,customer_id:int,domain_name:string,revision:int,state:string}|array{availability:'absent'|'unavailable'|'inconsistent'}|null
     */
    public function summaryForJob(int $jobId): ?array
    {
        $job = $this->readSummaryRow('SELECT id,type,payload_json FROM jobs WHERE id=:id', ['id' => $jobId]);
        if ($job === false || !in_array($job['type'], ['domain.register', 'domain.renew'], true)) { return null; }
        $jobPayload = json_decode((string) $job['payload_json'], true);
        $expectsNameSilo = is_array($jobPayload) && ($jobPayload['expected_provider'] ?? null) === 'namesilo';
        try {
            $row = $this->readSummaryRow('SELECT * FROM domain_registrar_operations WHERE job_id=:id', ['id' => $jobId]);
        } catch (PDOException $error) {
            // Only the optional ledger table being absent is a compatibility case.
            $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if (($driver === 'mysql' && ($error->errorInfo[1] ?? null) === 1146)
                || ($driver === 'sqlite' && str_ends_with($error->getMessage(), 'no such table: domain_registrar_operations'))) {
                return $expectsNameSilo ? ['availability' => 'unavailable'] : null;
            }
            throw $error;
        }
        if ($row === false) { return $expectsNameSilo ? ['availability' => 'absent'] : null; }
        $service = $this->readSummaryRow('SELECT id,customer_id FROM services WHERE id=:id', ['id' => $row['service_id']]);
        $customer = $this->readSummaryRow('SELECT id FROM customers WHERE id=:id', ['id' => $row['customer_id']]);
        try {
            $this->assertRecord($row);
            $this->assertOperationJobBinding($row, $job, $jobId);
            if ($service === false || $customer === false || (int) $row['id'] < 1
                || (int) $service['customer_id'] !== (int) $row['customer_id']
                || !in_array($row['state'], ['held', 'uncertain', 'cancelled'], true)
                || ($row['state'] === 'cancelled'
                    ? ($row['active_domain'] !== null || $row['dispatch_fenced_at'] !== null)
                    : $row['active_domain'] !== $row['domain_name'])
                || ($row['state'] === 'held' && $row['dispatch_fenced_at'] !== null)) {
                return ['availability' => 'inconsistent'];
            }
        } catch (\JsonException|RuntimeException $error) {
            return ['availability' => 'inconsistent'];
        }
        return ['availability' => 'available', 'operation_id' => (int) $row['id'],
            'job_id' => $jobId, 'service_id' => (int) $row['service_id'],
            'customer_id' => (int) $row['customer_id'], 'domain_name' => (string) $row['domain_name'],
            'revision' => (int) $row['revision'], 'state' => (string) $row['state']];
    }

    /**
     * Refuse a repeat from an old form before lookup or queueing. This is
     * advisory across concurrent submissions. The worker still needs its
     * transactional, global active-domain fence before any dispatch.
     */
    public function requireNoOpenRequest(int $customerId, int $serviceId, string $name): void
    {
        try {
            $query = $this->pdo->prepare(
                "SELECT 1 FROM domain_registrar_operations
                  WHERE customer_id = ? AND service_id = ?
                    AND (active_domain = ? OR (domain_name = ? AND state IN ('held','uncertain')))
                  LIMIT 1"
            );
            $query->execute([$customerId, $serviceId, $name, $name]);
            $open = $query->fetchColumn() !== false;
        } catch (PDOException $exception) {
            throw new RuntimeException('Previous domain requests could not be checked. Contact support before trying again.', 0, $exception);
        }
        if ($open) {
            throw new RuntimeException('A request for this domain is already open. Check Domains or contact support before trying again.');
        }
    }

    /**
     * The direct customer sees only their unresolved requests. Read the job,
     * service and operation together so a reassignment cannot mix snapshots.
     * An unavailable record must never look like an empty history.
     *
     * @return array{items:list<array{name:string,renewal:bool,years:int,uncertain:bool}>,nextBefore:?int}|null
     */
    public function customerRequests(int $customerId, int $serviceId, ?int $before = null): ?array
    {
        if ($customerId < 1 || $serviceId < 1 || ($before !== null && $before < 1)) {
            return null;
        }
        try {
            $query = $this->pdo->prepare(
                "SELECT o.id, o.job_id, o.customer_id, o.service_id, o.state, o.revision,
                        o.domain_name, o.active_domain, o.context_json, o.context_sha256, o.dispatch_fenced_at,
                        j.id AS source_job, j.type AS source_type, j.payload_json AS source_payload
                   FROM domain_registrar_operations o
                   JOIN services s ON s.id=o.service_id AND s.customer_id=o.customer_id
                   JOIN customers c ON c.id=s.customer_id
                   LEFT JOIN jobs j ON j.id=o.job_id
                  WHERE s.customer_id=:customer AND s.id=:service AND s.service_type='website_hosting'
                    AND o.state IN ('held','uncertain')"
                . ($before === null ? '' : ' AND o.id < :before')
                . ' ORDER BY o.id DESC LIMIT 6'
            );
            $query->bindValue('customer', $customerId, PDO::PARAM_INT);
            $query->bindValue('service', $serviceId, PDO::PARAM_INT);
            if ($before !== null) {
                $query->bindValue('before', $before, PDO::PARAM_INT);
            }
            $query->execute();
            $lastId = null;
            $items = [];
            while (is_array($row = $query->fetch(PDO::FETCH_ASSOC))) {
                if (count($items) === 5) {
                    return ['items' => $items, 'nextBefore' => $lastId];
                }
                $lastId = CustomerSupportGrants::id($row['id']);
                if ($lastId === null || !in_array($row['state'], ['held','uncertain'], true)) {
                    return null;
                }
                $this->assertRecord($row);
                [$context, $payload] = $this->assertOperationJobBinding($row, [
                    'id' => $row['source_job'], 'type' => $row['source_type'], 'payload_json' => $row['source_payload'],
                ], (int) $row['job_id']);
                $renewal = $row['source_type'] === 'domain.renew';
                if (!is_int($context['years'] ?? null)
                    || $context['years'] !== ($payload['years'] ?? null)
                    || $row['domain_name'] !== ($payload[$renewal ? 'expected_domain_name' : 'domain_name'] ?? null)
                    || $row['active_domain'] !== $row['domain_name']
                    || ($row['state'] === 'held' && $row['dispatch_fenced_at'] !== null)
                    || ($renewal && (($payload['domain_id'] ?? null) !== $context['domain_id']
                        || ($payload['expected_expires_at'] ?? null) !== $context['expected_expires_at']))) {
                    return null;
                }
                $items[] = [
                    'name' => (string) $row['domain_name'], 'renewal' => $renewal,
                    'years' => $context['years'], 'uncertain' => $row['state'] === 'uncertain',
                ];
            }
            return ['items' => $items, 'nextBefore' => null];
        } catch (\JsonException|RuntimeException) {
            return null;
        }
    }

    /**
     * Read-only triage for retained holds, including operations whose job or site disappeared.
     * @return array{rows:list<array{operationId:int,state:string,jobId:?int,domain:?string}>,nextBefore:?int}
     */
    public function unresolvedPage(?int $before, ?int $holdId = null): array
    {
        $sql = "SELECT id,job_id FROM domain_registrar_operations WHERE state IN ('held','uncertain')";
        if ($holdId !== null) {
            $sql .= ' AND id = :hold';
        } elseif ($before !== null) {
            $sql .= ' AND id < :before';
        }
        $query = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT 13');
        if ($holdId !== null) {
            $query->bindValue('hold', $holdId, PDO::PARAM_INT);
        } elseif ($before !== null) {
            $query->bindValue('before', $before, PDO::PARAM_INT);
        }
        $query->execute();
        $rows = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $operationId = CustomerSupportGrants::id($row['id'] ?? null);
            if ($operationId === null) {
                throw new RuntimeException('A saved hold has an invalid reference.');
            }
            if (count($rows) === 12) {
                return ['rows'=>$rows,'nextBefore'=>$rows[11]['operationId']];
            }
            $jobId = CustomerSupportGrants::id($row['job_id'] ?? null);
            $summary = $jobId === null ? null : $this->summaryForJob($jobId);
            if ($summary === null || $summary['availability'] !== 'available' || $summary['operation_id'] !== $operationId
                || !in_array($summary['state'], ['held','uncertain'], true)) {
                $rows[] = ['operationId'=>$operationId,'state'=>'unverified','jobId'=>null,'domain'=>null];
                continue;
            }
            $rows[] = ['operationId'=>$operationId,'state'=>$summary['state'],
                'jobId'=>$summary['job_id'],'domain'=>$summary['domain_name']];
        }
        return ['rows'=>$rows,'nextBefore'=>null];
    }

    /** @param array<string,int|string> $parameters
     * @return array<mixed>|false
     */
    private function readSummaryRow(string $sql, array $parameters): array|false
    {
        $query = $this->pdo->prepare($sql);
        $query->execute($parameters);
        return $query->fetch(PDO::FETCH_ASSOC);
    }

    /** @param array<mixed> $job
     * @return array{operation_id:int,revision:int,state:string}
     */
    public function hold(array $job): array
    {
        $claim = ClaimedJobAttempt::fromJob($job);
        if ($claim === null || !is_array($job['payload'] ?? null)) { throw new RuntimeException('Registrar operation requires an exact claimed job.'); }
        $serviceId = $this->id($job['payload']['service_id'] ?? null);
        try {
            return ServiceLifecycleTransaction::run($this->pdo, $serviceId, function (array $service) use ($job, $claim): array {
                $this->assertTransactional();
                $current = $this->row('SELECT * FROM jobs WHERE id=:id', ['id' => $claim->jobId]);
                $attempt = $this->row('SELECT * FROM job_attempts WHERE job_id=:id ORDER BY id DESC LIMIT 1', ['id' => $claim->jobId]);
                if ($current === false || $attempt === false || $current['status'] !== 'running' || $attempt['status'] !== 'running'
                    || (int) $attempt['id'] !== $claim->attemptId || (int) $attempt['attempt_number'] !== (int) $current['attempts']
                    || $attempt['payload_json'] !== $current['payload_json'] || $attempt['worker_name'] !== $current['reserved_by']
                    || !is_string($current['reserved_by']) || $current['reserved_by'] === '' || ($job['reserved_by'] ?? null) !== $current['reserved_by']
                    || ($job['payload_json'] ?? null) !== $current['payload_json'] || ($job['type'] ?? null) !== $current['type']
                    || ($job['status'] ?? null) !== 'running' || !is_int($job['attempts'] ?? null) || $job['attempts'] !== (int) $current['attempts']) {
                    throw new RuntimeException('Registrar operation claim changed.');
                }
                $payload = json_decode((string) $current['payload_json'], true, 16, JSON_THROW_ON_ERROR);
                if (!is_array($payload) || $payload !== $job['payload']) { throw new RuntimeException('Registrar operation payload changed.'); }
                $context = $this->context($service, (string) $current['type'], $payload, (string) $current['payload_json'], $claim->jobId);
                $json = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);$digest = hash('sha256', $json);
                $existing = $this->row('SELECT * FROM domain_registrar_operations WHERE job_id=:id', ['id' => $claim->jobId]);
                if ($existing !== false) {
                    $this->assertRecord($existing);
                    if (!is_string($existing['context_json']) || !hash_equals($existing['context_json'], $json)
                        || !is_string($existing['context_sha256']) || !hash_equals($existing['context_sha256'], $digest)
                        || $existing['state'] !== 'held' || $existing['dispatch_fenced_at'] !== null
                        || $existing['active_domain'] !== $context['domain_name']) {
                        throw new RuntimeException('Registrar operation requires reconciliation; automatic replay is blocked.');
                    }
                    $operationId = (int) $existing['id'];
                } else {
                    $q = $this->pdo->prepare('INSERT INTO domain_registrar_operations
                        (job_id,service_id,customer_id,domain_name,active_domain,context_json,context_sha256,state,revision,latest_attempt_id,created_at,updated_at)
                        VALUES(:job,:service,:customer,:domain,:active,:context,:digest,\'held\',1,:attempt,NOW(),NOW())');
                    $q->execute(['job' => $claim->jobId, 'service' => $context['service_id'], 'customer' => $context['customer_id'],
                        'domain' => $context['domain_name'], 'active' => $context['domain_name'], 'context' => $json, 'digest' => $digest, 'attempt' => $claim->attemptId]);
                    $operationId = (int) $this->pdo->lastInsertId();
                }
                $recorded = $this->row('SELECT * FROM domain_registrar_operation_attempts WHERE attempt_id=:id', ['id' => $claim->attemptId]);
                if ($recorded === false) {
                    $q = $this->pdo->prepare('INSERT INTO domain_registrar_operation_attempts(attempt_id,operation_id,attempt_number,worker_name,payload_sha256,created_at) VALUES(:attempt,:operation,:number,:worker,:payload,NOW())');
                    $q->execute(['attempt' => $claim->attemptId, 'operation' => $operationId, 'number' => (int) $current['attempts'], 'worker' => $current['reserved_by'], 'payload' => hash('sha256', (string) $current['payload_json'])]);
                } elseif ((int) $recorded['operation_id'] !== $operationId || (int) $recorded['attempt_number'] !== (int) $current['attempts'] || $recorded['worker_name'] !== $current['reserved_by']
                    || !is_string($recorded['payload_sha256'])
                    || !hash_equals($recorded['payload_sha256'], hash('sha256', (string) $current['payload_json']))) {
                    throw new RuntimeException('Registrar operation attempt changed.');
                }
                $q = $this->pdo->prepare('UPDATE domain_registrar_operations SET latest_attempt_id=:attempt,updated_at=NOW() WHERE id=:id');
                $q->execute(['attempt' => $claim->attemptId, 'id' => $operationId]);
                return ['operation_id' => $operationId, 'revision' => $existing !== false ? (int) $existing['revision'] : 1, 'state' => 'held'];
            });
        } catch (PDOException) {
            throw new RuntimeException('Registrar operation ledger unavailable or domain already held.');
        }
    }

    /** A review digest identifies operator records and carries no dispatch authority.
     * Job-detail requests also supply the job identity shown to the administrator.
     * @return array{operation_id:int,revision:int,state:string}
     */
    public function review(int $operationId, int $expectedRevision, int $actorUserId, string $action, string $evidenceSha256, ?int $expectedJobId = null): array
    {
        if ($this->pdo->inTransaction() || $operationId < 1 || $expectedRevision < 1 || $expectedRevision >= PHP_INT_MAX || $actorUserId < 1
            || ($expectedJobId !== null && $expectedJobId < 1)
            || !in_array($action, ['quarantine', 'cancel-unexecuted'], true) || preg_match('/\A[0-9a-f]{64}\z/D', $evidenceSha256) !== 1) {
            throw new RuntimeException('Registrar operation review is invalid.');
        }
        $q = $this->pdo->prepare('SELECT service_id FROM domain_registrar_operations WHERE id=:id');$q->execute(['id' => $operationId]);$serviceId = $q->fetchColumn();
        if ($serviceId === false) { throw new RuntimeException('Registrar operation is missing.'); }
        return ServiceLifecycleTransaction::run($this->pdo, (int) $serviceId, function (array $service) use ($operationId, $expectedRevision, $actorUserId, $action, $evidenceSha256, $expectedJobId): array {
            $this->assertTransactional();
            // Match the hold path's service -> job -> operation lock order.
            $job = $expectedJobId === null ? false : $this->row('SELECT id,type,payload_json FROM jobs WHERE id=:id', ['id' => $expectedJobId]);
            $operation = $this->row('SELECT * FROM domain_registrar_operations WHERE id=:id', ['id' => $operationId]);
            if ($operation === false || (int) $operation['revision'] !== $expectedRevision || (int) $operation['service_id'] !== (int) $service['id']
                || (int) $operation['customer_id'] !== (int) $service['customer_id']
                || !in_array($operation['state'], ['held', 'uncertain'], true) || $operation['active_domain'] !== $operation['domain_name']) {
                throw new RuntimeException('Registrar operation review changed.');
            }
            $this->assertRecord($operation);
            if ($expectedJobId !== null) {
                $this->assertOperationJobBinding($operation, $job, $expectedJobId);
            }
            $admin = $this->row("SELECT u.id FROM users u INNER JOIN user_roles ur ON ur.user_id=u.id INNER JOIN roles r ON r.id=ur.role_id WHERE u.id=:id AND u.is_active=1 AND r.name='admin'", ['id' => $actorUserId]);
            if ($admin === false) { throw new RuntimeException('Registrar operation review requires an active administrator.'); }
            if ($action === 'cancel-unexecuted' && ($operation['state'] !== 'held' || $operation['dispatch_fenced_at'] !== null)) {
                throw new RuntimeException('Registrar uncertainty cannot be cleared by an assertion; reconciliation is required.');
            }
            $state = $action === 'quarantine' ? 'uncertain' : 'cancelled';$revision = $expectedRevision + 1;
            $q = $this->pdo->prepare('UPDATE domain_registrar_operations SET state=:state,revision=:next,active_domain=:active,updated_at=NOW() WHERE id=:id AND revision=:before');
            $q->execute(['state' => $state, 'next' => $revision, 'active' => $state === 'cancelled' ? null : $operation['domain_name'], 'id' => $operationId, 'before' => $expectedRevision]);
            if ($q->rowCount() !== 1) { throw new RuntimeException('Registrar operation review changed.'); }
            $q = $this->pdo->prepare('INSERT INTO domain_registrar_operation_reviews(operation_id,revision,actor_user_id,action,evidence_sha256,created_at) VALUES(:operation,:revision,:actor,:action,:evidence,NOW())');
            $q->execute(['operation' => $operationId, 'revision' => $revision, 'actor' => $actorUserId, 'action' => $action, 'evidence' => $evidenceSha256]);
            return ['operation_id' => $operationId, 'revision' => $revision, 'state' => $state];
        });
    }

    /** @param array<mixed> $operation
     * @param array<mixed>|false $job
     * @return array{array<mixed>,array<mixed>} Validated context and its immutable job payload.
     */
    private function assertOperationJobBinding(array $operation, array|false $job, int $jobId): array
    {
        if ($job === false || (int) $job['id'] !== $jobId || (int) $operation['job_id'] !== $jobId
            || !in_array($job['type'], ['domain.register', 'domain.renew'], true)) {
            throw new RuntimeException('Registrar operation is no longer bound to this job.');
        }
        $context = json_decode((string) $operation['context_json'], true, 16, JSON_THROW_ON_ERROR);
        $payload = json_decode((string) $job['payload_json'], true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($context) || !is_array($payload)
            || ($payload['service_id'] ?? null) !== (int) $operation['service_id']
            || ($payload['expected_customer_id'] ?? null) !== (int) $operation['customer_id']
            || ($payload['expected_provider'] ?? null) !== 'namesilo'
            || ($context['operation'] ?? null) !== ($job['type'] === 'domain.register' ? 'register' : 'renew')
            || !is_string($context['payload_sha256'] ?? null)
            || !hash_equals($context['payload_sha256'], hash('sha256', (string) $job['payload_json']))) {
            throw new RuntimeException('Registrar operation is no longer bound to this job.');
        }
        return [$context, $payload];
    }

    /** @param array<mixed> $service
     * @param array<mixed> $payload
     * @return array{version:int,job_id:int,provider:string,operation:string,service_id:int,customer_id:int,domain_id:int,domain_name:string,expected_expires_at:?string,years:int,payload_sha256:string}
     */
    private function context(array $service, string $type, array $payload, string $raw, int $jobId): array
    {
        $keys = array_keys($payload);sort($keys);
        $register = $type === 'domain.register';
        $expected = $register ? ['domain_name','expected_customer_id','expected_provider','service_id','years']
            : ['domain_id','expected_customer_id','expected_domain_name','expected_expires_at','expected_provider','service_id','years'];sort($expected);
        if (!in_array($type, ['domain.register','domain.renew'], true) || $keys !== $expected || $payload['expected_provider'] !== 'namesilo'
            || $this->id($payload['expected_customer_id']) !== (int) $service['customer_id'] || $this->id($payload['service_id']) !== (int) $service['id']
            || $service['service_type'] !== 'website_hosting' || !in_array($service['status'], ['active','runtime_ready'], true)
            || ($service['billing_status'] ?? null) !== 'paid' || !is_int($payload['years']) || $payload['years'] < 1 || $payload['years'] > 10) {
            throw new RuntimeException('Registrar operation binding is invalid or revoked.');
        }
        $customer = $this->row('SELECT status FROM customers WHERE id=:id', ['id' => (int) $service['customer_id']]);
        if ($customer === false || $customer['status'] !== 'active') { throw new RuntimeException('Registrar operation customer is revoked.'); }
        $name = $register ? $payload['domain_name'] : $payload['expected_domain_name'];
        if (!is_string($name) || preg_match('/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $name) !== 1) {
            throw new RuntimeException('Registrar operation domain is invalid.');
        }
        $domainId = 0;$expectedExpiry = null;
        if (!$register) {
            $domainId = $this->id($payload['domain_id']);$domain = $this->row('SELECT * FROM domains WHERE id=:id', ['id' => $domainId]);
            if ($domain === false || (int) $domain['service_id'] !== (int) $service['id'] || (int) $domain['customer_id'] !== (int) $service['customer_id']
                || $domain['domain_name'] !== $name || $domain['registrar_provider'] !== 'namesilo' || !is_string($payload['expected_expires_at'])
                || $domain['expires_at'] !== $payload['expected_expires_at'] || !$this->validExpiry($payload['expected_expires_at'])) { throw new RuntimeException('Registrar renewal domain changed.'); }
            $expectedExpiry = $payload['expected_expires_at'];
        } else {
            $domain = $this->row('SELECT * FROM domains WHERE domain_name=:name', ['name' => $name]);
            if ($domain !== false && ((int) $domain['service_id'] !== (int) $service['id'] || (int) $domain['customer_id'] !== (int) $service['customer_id'] || trim((string) ($domain['registrar_provider'] ?? '')) !== '')) {
                throw new RuntimeException('Registrar registration domain is already managed or foreign.');
            }
        }
        return ['version' => 1, 'job_id' => $jobId, 'provider' => 'namesilo', 'operation' => $register ? 'register' : 'renew', 'service_id' => (int) $service['id'],
            'customer_id' => (int) $service['customer_id'], 'domain_id' => $domainId, 'domain_name' => $name, 'expected_expires_at' => $expectedExpiry, 'years' => $payload['years'], 'payload_sha256' => hash('sha256', $raw)];
    }

    /** @param array<mixed> $row */
    private function assertRecord(array $row): void
    {
        $raw = (string) $row['context_json'];$context = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($context) || array_keys($context) !== ['version','job_id','provider','operation','service_id','customer_id','domain_id','domain_name','expected_expires_at','years','payload_sha256']
            || $context['version'] !== 1 || $context['provider'] !== 'namesilo' || !in_array($context['operation'], ['register','renew'], true)
            || !is_int($context['job_id']) || $context['job_id'] < 1 || !is_int($context['service_id']) || $context['service_id'] < 1
            || !is_int($context['customer_id']) || $context['customer_id'] < 1 || !is_int($context['domain_id'])
            || ($context['operation'] === 'register' ? $context['domain_id'] !== 0 : $context['domain_id'] < 1)
            || ($context['operation'] === 'register' ? $context['expected_expires_at'] !== null : (!is_string($context['expected_expires_at']) || !$this->validExpiry($context['expected_expires_at'])))
            || !is_int($context['years']) || $context['years'] < 1 || $context['years'] > 10
            || !is_string($context['domain_name']) || preg_match('/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $context['domain_name']) !== 1
            || !is_string($context['payload_sha256']) || preg_match('/\A[0-9a-f]{64}\z/D', $context['payload_sha256']) !== 1
            || $context['job_id'] !== (int) $row['job_id'] || $context['service_id'] !== (int) $row['service_id']
            || $context['customer_id'] !== (int) $row['customer_id'] || $context['domain_name'] !== $row['domain_name']
            || !is_string($row['context_sha256']) || !hash_equals($row['context_sha256'], hash('sha256', $raw))
            || !hash_equals($raw, json_encode($context, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))
            || (int) $row['revision'] < 1 || (int) $row['revision'] >= PHP_INT_MAX) {
            throw new RuntimeException('Registrar operation record is inconsistent; reconciliation is required.');
        }
    }

    /** Hold metadata locks before inspecting engines; never mutate a nontransactional table. */
    private function assertTransactional(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') { $this->assertUniqueIndexes(false);return; }
        $tables = ['services','customers','domains','jobs','job_attempts','domain_registrar_operations',
            'domain_registrar_operation_attempts','domain_registrar_operation_reviews','users','roles','user_roles'];
        foreach ($tables as $table) {
            $q = $this->pdo->query('SELECT * FROM `' . $table . '` LIMIT 0');
            if ($q === false) { throw new RuntimeException('Registrar ledger table unavailable.'); }$q->closeCursor();
        }
        $q = $this->pdo->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'");
        if ($q === false) { throw new RuntimeException('Registrar ledger engines unavailable.'); }
        $engines = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($tables as $table) {
            if (($engines[$table] ?? null) !== 'InnoDB') { throw new RuntimeException('Registrar ledger requires transactional InnoDB tables.'); }
        }
        $this->assertUniqueIndexes(true);
    }

    /** Required complete unique keys are part of the durable fence, not an assumed migration side effect. */
    private function assertUniqueIndexes(bool $mysql): void
    {
        $required = ['domain_registrar_operations' => [['id'],['job_id'],['active_domain']],
            'domain_registrar_operation_attempts' => [['attempt_id'],['operation_id','attempt_number']],
            'domain_registrar_operation_reviews' => [['id'],['operation_id','revision']]];
        foreach ($required as $table => $keys) {
            $indexes = [];
            if ($mysql) {
                $q = $this->pdo->prepare('SELECT INDEX_NAME,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND NON_UNIQUE=0 ORDER BY INDEX_NAME,SEQ_IN_INDEX');
                $q->execute(['table' => $table]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $name = (string) $row['INDEX_NAME'];$indexes[$name][] = $row['SUB_PART'] === null ? (string) $row['COLUMN_NAME'] : 'partial-index-refused';
                }
            } else {
                $q = $this->pdo->query("PRAGMA table_info('" . $table . "')");$primary = [];
                $info = $q === false ? [] : $q->fetchAll(PDO::FETCH_ASSOC);
                if ($info === []) { throw new RuntimeException('Registrar ledger table unavailable.'); }
                foreach ($info as $row) {
                    if ((int) $row['pk'] > 0) { $primary[(int) $row['pk']] = (string) $row['name']; }
                }
                if ($primary !== []) { ksort($primary);$indexes['primary'] = array_values($primary); }
                $q = $this->pdo->query("PRAGMA index_list('" . $table . "')");
                foreach ($q === false ? [] : $q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if ((int) $row['unique'] !== 1 || (int) ($row['partial'] ?? 0) !== 0) { continue; }
                    $name = (string) $row['name'];
                    $detail = $this->pdo->query('PRAGMA index_info(' . $this->pdo->quote($name) . ')');$columns = [];
                    foreach ($detail === false ? [] : $detail->fetchAll(PDO::FETCH_ASSOC) as $column) { $columns[] = (string) $column['name']; }
                    $indexes[$name] = $columns;
                }
            }
            foreach ($keys as $key) {
                if (!in_array($key, $indexes, true)) { throw new RuntimeException('Registrar ledger requires complete unique identity and domain fences.'); }
            }
        }
    }

    private function validExpiry(string $value): bool
    {
        $format = strlen($value) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
        return $date !== false && $date->format($format) === $value;
    }

    private function id(mixed $value): int
    {
        if (!is_int($value) || $value < 1) { throw new RuntimeException('Registrar operation identifier is invalid.'); }return $value;
    }

    /** @param array<string,int|string> $parameters
     * @return array<mixed>|false
     */
    private function row(string $sql, array $parameters): array|false
    {
        $q = $this->pdo->prepare($sql . ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''));
        $q->execute($parameters);return $q->fetch(PDO::FETCH_ASSOC);
    }
}
