<?php
declare(strict_types=1);

namespace App\Hosting;

use RuntimeException;

/** No commands, host effects, configuration switch or available capability. */
final class UnavailableNativePreparationBackend implements NativePreparationBackend
{
    public function authorizedLease(RuntimeTarget $target, string $operationId, callable $work): string { throw new RuntimeException('Native preparation backend is unavailable.'); }
    public function assertCurrent(RuntimeTarget $target, string $operationId): void { throw new RuntimeException('Native preparation backend is unavailable.'); }
    public function hold(RuntimeTarget $target, string $operationId): void { throw new RuntimeException('Native preparation backend is unavailable.'); }
    public function isHeld(RuntimeTarget $target): bool { return false; }
    public function observe(RuntimeTarget $target, NativePreparationStep $step): ?array { throw new RuntimeException('Native preparation backend is unavailable.'); }
    public function create(RuntimeTarget $target, NativePreparationStep $step, string $operationId): void { throw new RuntimeException('Native preparation backend is unavailable.'); }
}
