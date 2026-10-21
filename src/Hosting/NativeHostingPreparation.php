<?php
declare(strict_types=1);

namespace App\Hosting;

use RuntimeException;

/**
 * Account/directory preparation only, never an isolated runtime success receipt.
 * No active-site config, database grants, service startup or release of a hold.
 * Partial resources are retained for re-observed retry/operator reconciliation.
 * The accepted backend must maintain its deny hold across failure. This component
 * never releases a hold or deletes accounts/files as a pretend atomic rollback.
 */
final class NativeHostingPreparation
{
    public function __construct(private readonly NativePreparationBackend $backend = new UnavailableNativePreparationBackend()) {}

    /** Deterministic plan digest returned only after verified preparation, still held. */
    public function prepare(RuntimeTarget $target, string $operationId): string
    {
        if (!preg_match('/\Ahosting:([1-9][0-9]*):provision:job-([1-9][0-9]*)\z/D', $operationId, $parts)
            || $parts[1] !== (string) $target->serviceId
            || filter_var($parts[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new RuntimeException('Native preparation requires a bound provisioning job.');
        }
        $steps = NativePreparationStep::forTarget($target);
        $digest = hash('sha256', json_encode([$target->fingerprint(), array_map(
            static fn(NativePreparationStep $step): array => [$step->id, $step->spec], $steps,
        )], JSON_THROW_ON_ERROR));
        return $this->backend->authorizedLease($target, $operationId, function() use($target, $operationId, $steps, $digest): string {
            $this->current($target, $operationId);
            $this->backend->hold($target, $operationId);
            $this->held($target);
            // Preflight the WHOLE plan before account/directory creation. A
            // foreign existing resource late in the plan must not create users.
            foreach ($steps as $step) {
                $this->current($target, $operationId);
                $this->observe($target, $step);
            }
            foreach ($steps as $step) {
                $this->current($target, $operationId);
                $this->held($target);
                if (!$this->observe($target, $step)) {
                    $this->current($target, $operationId);
                    // Backend must reject a concurrent collision, not adopt it.
                    $this->backend->create($target, $step, $operationId);
                    if (!$this->observe($target, $step)) {
                        throw new RuntimeException('Native preparation outcome is unconfirmed; activation is not authorized.');
                    }
                }
            }
            // No cached receipt: recheck every resource and the current tenant
            // intent before reporting a completed, still inactive preparation.
            foreach ($steps as $step) {
                $this->current($target, $operationId);
                if (!$this->observe($target, $step)) {
                    throw new RuntimeException('Native preparation changed before confirmation.');
                }
            }
            $this->current($target, $operationId);
            $this->held($target);
            return $digest;
        });
    }

    private function current(RuntimeTarget $target, string $operationId): void
    {
        $target->assertConfigurationSafe();
        $this->backend->assertCurrent($target, $operationId);
    }

    private function held(RuntimeTarget $target): void
    {
        if (!$this->backend->isHeld($target)) { throw new RuntimeException('Native preparation requires confirmed held delivery.'); }
    }

    private function observe(RuntimeTarget $target, NativePreparationStep $step): bool
    {
        $observed = $this->backend->observe($target, $step);
        if ($observed === null) { return false; }
        if (count($observed) !== 2 || !hash_equals($target->fingerprint(), $observed['target']) || $observed['spec'] !== $step->spec) {
            throw new RuntimeException('Native preparation refuses foreign unmanaged or drifted resources.');
        }
        return true;
    }
}
