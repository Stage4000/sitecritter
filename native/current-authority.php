<?php
declare(strict_types=1);

namespace SiteCritter\Native;

use PDO;
use RuntimeException;

/** Standalone PDO reader. Never loads the application, its .env or autoloader. */
final class CurrentPreparationAuthority
{
    /** Trial policy opt-in is trusted composition, never a request field. */
    public function __construct(private readonly PDO $pdo, private readonly bool $trialEntitlements = false) {}

    private function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D', (string) $value) !== 1) {
            throw new RuntimeException('authority_refused');
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) { throw new RuntimeException('authority_refused'); }
        return $id;
    }

    /**
     * @param array<mixed> $request
     * @return array<string, int|string|null>
     */
    public function current(array $request): array
    {
        $keys = array_keys($request); sort($keys);
        if ($keys !== ['attempt_id','job_id','operation','version'] || ($request['version'] ?? null) !== 1
            || ($request['operation'] ?? null) !== 'prepare' || !is_int($request['job_id']) || !is_int($request['attempt_id'])) {
            throw new RuntimeException('authority_refused');
        }
        $jobId = $this->id($request['job_id']); $attemptId = $this->id($request['attempt_id']);
        if ($this->pdo->inTransaction()) { throw new RuntimeException('authority_requires_fresh_reads'); }
        // One statement on the primary: attempt, job, service, customer and latest
        // lifecycle intent share one committed statement snapshot. No host I/O or
        // SQL transaction is held. Repeated checks never use an application cache.
        $query = $this->pdo->prepare("SELECT j.id AS job_id,j.type,j.status AS job_status,j.payload_json,j.attempts,j.reserved_by,
            a.id AS attempt_id,a.status AS attempt_status,a.attempt_number,a.worker_name,a.payload_json AS attempt_payload,
            s.id AS service_id,s.customer_id,s.service_type,s.status AS service_status,s.billing_status,s.parent_hold_service_id,s.suspension_reason,
            c.status AS customer_status,w.site_path AS website_path".
            ($this->trialEntitlements ? TrialEntitlement::projectionSql() : '')."
            FROM jobs j INNER JOIN job_attempts a ON a.job_id=j.id
            INNER JOIN services s ON CAST(JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) AS UNSIGNED)=s.id
            INNER JOIN customers c ON c.id=s.customer_id LEFT JOIN websites w ON w.service_id=s.id
            WHERE j.id=:job AND a.id=:attempt
            AND a.id=(SELECT MAX(a2.id) FROM job_attempts a2 WHERE a2.job_id=j.id)
            AND j.id=(SELECT MAX(j2.id) FROM jobs j2 WHERE j2.type IN ('service.provision','service.suspend','service.reactivate')
              AND CAST(JSON_UNQUOTE(JSON_EXTRACT(j2.payload_json,'$.service_id')) AS UNSIGNED)=s.id)");
        $query->execute(['job' => $jobId, 'attempt' => $attemptId]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) { throw new RuntimeException('authority_refused'); }
        $row = $rows[0];
        $payload = json_decode((string) $row['payload_json'], true, 16, JSON_THROW_ON_ERROR);
        $billingAllowed = in_array($row['billing_status'], ['paid','current'], true)
            || ($this->trialEntitlements && $row['billing_status']==='trialing' && is_array($payload)
                && TrialEntitlement::allows($row['trial_entitlement_json'] ?? null,$this->id($row['service_id']),
                    $this->id($row['customer_id']),$jobId,$payload['trial_terms_sha256'] ?? null));
        if (!is_array($payload) || !array_key_exists('expected_customer_id', $payload)
            || $row['payload_json'] !== json_encode($payload, JSON_THROW_ON_ERROR)
            || $this->id($payload['expected_customer_id']) !== $this->id($row['customer_id'])
            || $this->id($payload['service_id'] ?? null) !== $this->id($row['service_id'])
            || $row['type'] !== 'service.provision' || $row['job_status'] !== 'running' || $row['attempt_status'] !== 'running'
            || $this->id($row['attempt_number']) !== $this->id($row['attempts'])
            || $row['attempt_payload'] !== $row['payload_json'] || !is_string($row['reserved_by']) || $row['reserved_by'] === ''
            || $row['worker_name'] !== $row['reserved_by'] || $row['service_type'] !== 'website_hosting'
            || !in_array($row['service_status'], ['queued','provisioning','failed'], true)
            || !$billingAllowed || $row['parent_hold_service_id'] !== null
            || ($row['suspension_reason'] !== null && $row['suspension_reason'] !== '')
            || $row['customer_status'] !== 'active' || ($row['website_path'] !== null && !is_string($row['website_path']))) {
            throw new RuntimeException('authority_refused');
        }
        return ['job_id' => $jobId, 'attempt_id' => $attemptId, 'service_id' => $this->id($row['service_id']),
            'customer_id' => $this->id($row['customer_id']), 'website_path' => $row['website_path']];
    }
}

/** Root-only entry configuration. Tests instantiate the PDO reader above only. */
/** @return array<mixed> */
function trusted_json(string $path): array
{
    $parts = explode('/', trim($path, '/')); $current = '';
    foreach ($parts as $index => $part) {
        $current .= '/' . $part; $info = lstat($current);
        if (!$info || $info['uid'] !== 0 || ($info['mode'] & 0022) !== 0 || is_link($current)
            || ($index === count($parts) - 1 && (($info['mode'] & 0170000) !== 0100000 || ($info['mode'] & 0777) !== 0600 || $info['nlink'] !== 1 || $info['size'] > 16384))) {
            throw new RuntimeException('execution_disabled');
        }
    }
    $data = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($data)) { throw new RuntimeException('execution_disabled'); }
    return $data;
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    try {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) { throw new RuntimeException('execution_disabled'); }
        $config = trusted_json('/etc/sitecritter/preparation.json');
        $accepted = trusted_json('/etc/sitecritter/preparation.accepted.json');
        if (($config['enabled'] ?? null) !== true || ($config['version'] ?? null) !== 1 || ($config['mode'] ?? null) !== 'unpublished-preparation-only'
            || ($accepted['version'] ?? null) !== 1 || ($accepted['operations'] ?? null) !== ['prepare'] || ($accepted['files']['authority'] ?? null) !== hash_file('sha256', __FILE__)
            || ($accepted['config_sha256'] ?? null) !== hash_file('sha256', '/etc/sitecritter/preparation.json')) {
            throw new RuntimeException('execution_disabled');
        }
        $db = trusted_json('/etc/sitecritter/preparation-db.json');
        $keys = array_keys($db); sort($keys);
        if ($keys !== ['database','password','user'] || !is_string($db['database']) || !is_string($db['user']) || !is_string($db['password'])
            || preg_match('/\A[a-zA-Z0-9_]{1,64}\z/D', $db['database']) !== 1 || $db['user'] === '' || $db['password'] === '') {
            throw new RuntimeException('execution_disabled');
        }
        $raw = stream_get_contents(STDIN, 4097);
        if (!is_string($raw) || strlen($raw) > 4096) { throw new RuntimeException('invalid_request'); }
        $request = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($request)) { throw new RuntimeException('invalid_request'); }
        $pdo = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=' . $db['database'] . ';charset=utf8mb4', $db['user'], $db['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 3]);
        echo json_encode((new CurrentPreparationAuthority($pdo))->current($request), JSON_THROW_ON_ERROR);
    } catch (\Throwable) {
        fwrite(STDERR, "Native authority unavailable.\n"); exit(78);
    }
}
