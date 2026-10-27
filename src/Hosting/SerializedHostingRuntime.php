<?php
declare(strict_types=1);

namespace App\Hosting;

use RuntimeException;

/**
 * Single-host coordination for an explicitly injected, independently accepted backend.
 * No host commands, activation switch, or success cache. The private ledger is
 * control-plane state: never delete/restore it independently of the job database.
 */
final class SerializedHostingRuntime implements HostingRuntimeAdapter
{
    public function __construct(
        private readonly string $ledgerDirectory,
        private readonly HostingRuntimeAdapter $backend = new UnavailableHostingRuntime(),
    ) {
        if ($backend instanceof BrokerOwnedHostingRuntime) { throw new RuntimeException('Broker-owned runtime requires its native ledger; this wrapper is unsupported.'); }
    }

    public function capabilities(): RuntimeCapabilities
    {
        $caps = $this->backend->capabilities();
        // This wrapper implements lifecycle coordination, never recovery.
        return new RuntimeCapabilities($caps->isolated, $caps->provision, $caps->suspend, $caps->reactivate);
    }

    public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?ClaimedJobAttempt $attempt = null): RuntimeReceipt
    {
        [$generation, $operation] = $this->intent($target, $state, $operationId);
        if (!$this->capabilities()->supports($operation)) {
            throw new RuntimeException('An accepted hosting runtime adapter is not available.');
        }
        if ($attempt === null || $attempt->jobId !== $generation) {
            throw new HostingIntentChanged('Runtime coordination requires the exact claimed job attempt.');
        }
        $this->assertDirectory($target);
        $path = $this->ledgerDirectory . '/service-' . $target->serviceId . '.ledger';
        $created = false;
        clearstatcache(true, $path);
        if (!file_exists($path) && !is_link($path)) {
            $stream = @fopen($path, 'x+b');
            if ($stream !== false) {
                $created = true;
                if (!chmod($path, 0600)) {
                    fclose($stream);
                    throw new RuntimeException('Runtime coordination state is unavailable.');
                }
            }
        } else {
            $stream = false;
        }
        if ($stream === false) {
            $this->assertFile($path);
            $stream = @fopen($path, 'r+b');
        }
        if ($stream === false) {
            throw new RuntimeException('Runtime coordination state is unavailable.');
        }
        try {
            if (!flock($stream, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Runtime reconciliation is already in progress.');
            }
            $this->assertDirectory($target);
            $this->assertFile($path);
            $stat = fstat($stream);
            $named = lstat($path);
            if ($stat === false || $named === false || $stat['ino'] !== $named['ino'] || $stat['dev'] !== $named['dev']) {
                throw new RuntimeException('Runtime coordination file identity changed.');
            }
            $raw = stream_get_contents($stream, 2049);
            if ($raw === false || strlen($raw) > 2048) {
                throw new RuntimeException('Runtime coordination state is invalid.');
            }
            if (!$created || $raw !== '') {
                $previous = $this->readRecord($raw);
                if (!hash_equals($target->fingerprint(), $previous['target'])) {
                    throw new RuntimeException('Runtime coordination tenant binding changed.');
                }
                [$storedGeneration] = $this->intent($target, $previous['state'], $previous['operation']);
                if ($storedGeneration !== $previous['generation']) {
                    throw new RuntimeException('Runtime coordination state is inconsistent.');
                }
                if ($generation < $previous['generation']) {
                    throw new RuntimeException('Runtime reconciliation intent is stale.');
                }
                if ($generation === $previous['generation'] && ($operationId !== $previous['operation'] || $state !== $previous['state'])) {
                    throw new RuntimeException('Runtime reconciliation intent conflicts with its generation.');
                }
            }
            // Persist the generation BEFORE the backend: even an unknown result
            // must fence older jobs after a worker exception or process death.
            $record = json_encode([
                'version' => 1, 'target' => $target->fingerprint(),
                'generation' => $generation, 'operation' => $operationId, 'state' => $state,
            ], JSON_THROW_ON_ERROR);
            $encoded = hash('sha256', $record) . "\n" . $record;
            if (!rewind($stream) || fwrite($stream, $encoded) !== strlen($encoded)
                || !ftruncate($stream, strlen($encoded)) || !fflush($stream) || !fsync($stream)) {
                throw new RuntimeException('Runtime reconciliation intent could not be persisted.');
            }
            // Every retry invokes the backend while holding the same lock. It
            // must observe real state; a prior receipt cannot establish success.
            RuntimeTarget::fromService(
                ['id' => $target->serviceId, 'customer_id' => $target->customerId, 'service_type' => 'website_hosting'],
                dirname(dirname($target->publicPath)),
                ['service_id' => $target->serviceId, 'site_path' => $target->publicPath],
            );
            $receipt = $this->backend->reconcile($target, $state, $operationId, $attempt);
            if (!$receipt->isolated || $receipt->state !== $state || $receipt->operationId !== $operationId
                || !hash_equals($target->fingerprint(), $receipt->targetFingerprint)) {
                throw new RuntimeException('Hosting runtime did not confirm the requested tenant state.');
            }
            return $receipt;
        } finally {
            fclose($stream); // Also releases the advisory lock, including exceptions.
        }
    }

    /** @return array{int, string} */
    private function intent(RuntimeTarget $target, string $state, string $operationId): array
    {
        if (!preg_match('/\Ahosting:([1-9][0-9]*):(provision|suspend|reactivate):job-([1-9][0-9]*)\z/D', $operationId, $parts)
            || $parts[1] !== (string) $target->serviceId) {
            throw new RuntimeException('Runtime coordination requires a bound durable job identity.');
        }
        $generation = filter_var($parts[3], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($generation === false || $state !== ($parts[2] === 'suspend' ? 'suspended' : 'active')) {
            throw new RuntimeException('Runtime reconciliation intent is invalid.');
        }
        return [$generation, $parts[2]];
    }

    private function assertDirectory(RuntimeTarget $target): void
    {
        clearstatcache(true, $this->ledgerDirectory);
        $root = realpath($this->ledgerDirectory);
        $sites = dirname(dirname($target->publicPath));
        $mode = @fileperms($this->ledgerDirectory);
        if ($root === false || $root !== $this->ledgerDirectory || !is_dir($root) || is_link($root)
            || $mode === false || ($mode & 0777) !== 0700
            || $root === $sites || str_starts_with($root . '/', rtrim($sites, '/') . '/') || str_starts_with($sites . '/', rtrim($root, '/') . '/')) {
            throw new RuntimeException('Runtime coordination requires a separate private canonical directory.');
        }
    }

    private function assertFile(string $path): void
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || ($stat['mode'] & 0777) !== 0600 || $stat['nlink'] !== 1) {
            throw new RuntimeException('Runtime coordination requires a private regular file.');
        }
    }

    /** @return array{target: string, generation: int, operation: string, state: string} */
    private function readRecord(string $raw): array
    {
        $parts = explode("\n", $raw, 2);
        if (count($parts) !== 2 || !hash_equals(hash('sha256', $parts[1]), $parts[0])) {
            throw new RuntimeException('Runtime coordination state is invalid; operator reconciliation is required.');
        }
        $record = json_decode($parts[1], true);
        if (!is_array($record) || count($record) !== 5 || ($record['version'] ?? null) !== 1
            || !is_string($record['target'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/D', $record['target'])
            || !is_int($record['generation'] ?? null) || $record['generation'] < 1
            || !is_string($record['operation'] ?? null) || !is_string($record['state'] ?? null)) {
            throw new RuntimeException('Runtime coordination state is invalid; operator reconciliation is required.');
        }
        return ['target' => $record['target'], 'generation' => $record['generation'], 'operation' => $record['operation'], 'state' => $record['state']];
    }
}
