<?php
declare(strict_types=1);

namespace App\Hosting;

use RuntimeException;

/** Production stays disabled until an isolated backend passes appliance acceptance. */
final class UnavailableHostingRuntime implements HostingRuntimeAdapter
{
    public function capabilities(): RuntimeCapabilities { return new RuntimeCapabilities(); }

    public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?ClaimedJobAttempt $attempt = null): RuntimeReceipt
    {
        throw new RuntimeException('An accepted hosting runtime adapter is not available.');
    }
}
