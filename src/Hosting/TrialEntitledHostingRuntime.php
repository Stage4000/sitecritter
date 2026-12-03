<?php
declare(strict_types=1);
namespace App\Hosting;

/** Trial effects use broker-owned preparation plus an independently accepted policy. */
interface TrialEntitledHostingRuntime extends BrokerOwnedHostingRuntime
{
    /** Recheck independently accepted trial-aware native composition; no host effects. */
    public function assertTrialPolicyAccepted(): void;
}
