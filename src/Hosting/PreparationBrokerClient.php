<?php
declare(strict_types=1);

namespace App\Hosting;

use Closure;
use RuntimeException;

/** Preparation receipt only. Never a HostingRuntimeAdapter or activation switch. */
final class PreparationBrokerClient
{
    private const SOCKET = '/run/sitecritter-preparation/control.sock';
    private readonly ?Closure $transport;

    /** @param (callable(string): string)|null $transport Controlled tests/trusted composition only. */
    public function __construct(private readonly bool $enabled = false, ?callable $transport = null)
    {
        $this->transport = $transport === null ? null : Closure::fromCallable($transport);
    }

    /** @return array<string, int|string> */
    public function prepare(int $jobId, int $attemptId): array
    {
        if (!$this->enabled || $jobId < 1 || $attemptId < 1) { throw new RuntimeException('Native preparation is unavailable.'); }
        $request = json_encode(['version' => 1, 'operation' => 'prepare', 'job_id' => $jobId, 'attempt_id' => $attemptId], JSON_THROW_ON_ERROR);
        try {
            $raw = $this->transport !== null ? ($this->transport)($request . "\n") : $this->exchange($request . "\n");
            if (strlen($raw) > 4096 || !str_ends_with($raw, "\n") || substr_count($raw, "\n") !== 1) { throw new RuntimeException(); }
            $result = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($result)) { throw new RuntimeException(); }
            $keys = array_keys($result); sort($keys);
            if ($keys !== ['attempt_id','customer_id','job_id','plan_hash','policy_revision','service_id','status','target_fingerprint','version']
                || rtrim($raw, "\n") !== json_encode($result, JSON_THROW_ON_ERROR)
                || $result['version'] !== 1 || $result['status'] !== 'prepared_unpublished' || $result['job_id'] !== $jobId || $result['attempt_id'] !== $attemptId
                || $result['policy_revision'] !== 1 || !is_int($result['service_id']) || $result['service_id'] < 1
                || !is_int($result['customer_id']) || $result['customer_id'] < 1
                || !is_string($result['plan_hash']) || preg_match('/\A[a-f0-9]{64}\z/D', $result['plan_hash']) !== 1
                || !is_string($result['target_fingerprint']) || preg_match('/\A[a-f0-9]{64}\z/D', $result['target_fingerprint']) !== 1) {
                throw new RuntimeException();
            }
            return $result;
        } catch (\Throwable) {
            throw new RuntimeException('Native preparation was not confirmed. Inspect held state before retrying.');
        }
    }

    private function exchange(string $request): string
    {
        // Immutable root-owned ancestors prevent unprivileged endpoint replacement.
        $current = '';
        $info = false;
        foreach (explode('/', trim(self::SOCKET, '/')) as $part) {
            $current .= '/' . $part; clearstatcache(true, $current); $info = @lstat($current);
            if (!$info || $info['uid'] !== 0 || is_link($current) || ($info['mode'] & 0002) !== 0
                || ($current !== self::SOCKET && (($info['mode'] & 0170000) !== 0040000 || ($info['mode'] & 0020) !== 0))) {
                throw new RuntimeException();
            }
        }
        if (!$info || ($info['mode'] & 0170000) !== 0140000 || ($info['mode'] & 0777) !== 0660 || $info['nlink'] !== 1) { throw new RuntimeException(); }
        $stream = @stream_socket_client('unix://' . self::SOCKET, $code, $message, 2, STREAM_CLIENT_CONNECT);
        if ($stream === false) { throw new RuntimeException(); }
        try {
            stream_set_timeout($stream, 180);
            $sent = 0;
            while ($sent < strlen($request)) {
                $written = fwrite($stream, substr($request, $sent));
                if ($written === false || $written === 0) { throw new RuntimeException(); }
                $sent += $written;
            }
            $response = fgets($stream, 4098);
            if (!is_string($response) || (stream_get_meta_data($stream)['timed_out'] ?? false)) { throw new RuntimeException(); }
            return $response;
        } finally { fclose($stream); }
    }
}
