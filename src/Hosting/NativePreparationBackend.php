<?php
declare(strict_types=1);

namespace App\Hosting;

/**
 * Restricted native boundary, deliberately without a command/path execution API.
 * No production implementation exists. A future accepted implementation must:
 * - hold a cross-process service lock and durable generation fence for the lease;
 * - reauthorize against current database ownership/job intent before every effect;
 * - attest resource ownership using a private durable registry, never names alone;
 * - perform descriptor-relative no-follow/exclusive creation, refusing collisions;
 * - require nonzero distinct per-service UID/GID, locked account-only creation
 *   without creating/chowning its home, and no shared supplementary memberships;
 * - keep delivery held across exceptions/process death. Never adopt or recursively
 *   change existing customer files, or delete resources as compensating rollback.
 */
interface NativePreparationBackend
{
    /** @param callable(): string $work */
    public function authorizedLease(RuntimeTarget $target, string $operationId, callable $work): string;

    public function assertCurrent(RuntimeTarget $target, string $operationId): void;

    /** Establish a deny-only delivery fence; must never enable/reload an active site. */
    public function hold(RuntimeTarget $target, string $operationId): void;

    public function isHeld(RuntimeTarget $target): bool;

    /**
     * null means absent. A present result must contain the exact managed spec and
     * target fingerprint from independently verified host state/registry. Unknown,
     * substituted, unowned, symlinked or drifted resources must not appear absent.
     * @return array{target: string, spec: array<string, int|string>}|null
     */
    public function observe(RuntimeTarget $target, NativePreparationStep $step): ?array;

    /**
     * Exclusively create the absent resource under the current authorized held
     * lease; reject a lost hold or stale lease at the effect boundary. No
     * overwrite/adoption/chown repair or implicit account home creation.
     */
    public function create(RuntimeTarget $target, NativePreparationStep $step, string $operationId): void;
}
