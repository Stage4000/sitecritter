<?php
declare(strict_types=1);
namespace App\Hosting;

/** Explicit native preparation strategy; never chosen by an environment flag. */
interface BrokerOwnedHostingRuntime extends HostingRuntimeAdapter
{
    /** Refuse an application destination outside the independently staged native root. */
    public function assertTarget(RuntimeTarget $target): void;
}
