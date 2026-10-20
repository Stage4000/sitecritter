<?php
declare(strict_types=1);

namespace App\Hosting;

interface HostingRuntimeAdapter
{
    public function capabilities(): RuntimeCapabilities;

    /**
     * Reconcile active/suspended state without editing or deleting customer files.
     * The operation ID is stable for a job retry. Repeat reconciliation must be safe;
     * the backend must serialize a service and observe state on every call, not
     * replay a cached receipt after a later operation changed runtime state.
     * Never return success for partial/unknown outcomes. No shell commands or
     * customer-supplied paths are accepted by this boundary.
     */
    public function reconcile(RuntimeTarget $target, string $state, string $operationId): RuntimeReceipt;
}
