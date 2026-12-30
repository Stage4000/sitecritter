<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Hosting\RuntimeCapabilities;

/** Local declarations only; this diagnostic never performs a launch or contacts a provider. */
final class AdminReleaseReadiness
{
    /** @return list<array{title:string,status:string,detail:string}> */
    public static function inspect(Application $app): array
    {
        $capabilities = null;
        $broker = null;
        try {
            $runtime = $app->hostingRuntime();
            $broker = $runtime->usesBrokerPreparation();
            $capabilities = $runtime->capabilities();
        } catch (\Throwable) {
            // Do not expose a backend exception or present an unreadable runtime as enabled.
        }

        $stripe = null;
        try {
            $stripe = $app->billing()->stripeSettlementConfigured();
        } catch (\Throwable) {
            // Billing can fail independently of the runtime.
        }

        return self::fromDeclarations($capabilities, $broker, $stripe);
    }

    /** @return list<array{title:string,status:string,detail:string}> */
    public static function fromDeclarations(?RuntimeCapabilities $caps, ?bool $broker, ?bool $stripe): array
    {
        $hosting = match (true) {
            $caps === null || $broker === null => ['Unavailable', 'The selected hosting runtime could not be inspected.'],
            !$caps->supports('provision') => ['Held', 'Isolated provisioning is not declared by the selected runtime.'],
            $broker => ['Preparation only', 'The broker declares held preparation, not public serving or commercial activation.'],
            default => ['Declared', 'Isolated provisioning is declared. Verify serving and isolation independently.'],
        };
        $lifecycle = match (true) {
            $caps === null => ['Unavailable', 'Lifecycle declarations could not be inspected.'],
            !$caps->supports('suspend') || !$caps->supports('reactivate') => ['Incomplete', 'Isolated suspend and reactivate are not both declared.'],
            default => ['Declared', 'Suspend and reactivate are declared. Verify both on an isolated test service.'],
        };
        $recovery = match (true) {
            $caps === null => ['Unavailable', 'Recovery declarations could not be inspected.'],
            !$caps->isolated || !$caps->filesRecovery || !$caps->databaseRecovery || !$caps->mailRecovery =>
                ['Incomplete', 'The runtime does not declare isolated file, database and mail recovery together.'],
            default => ['Declared', 'All three recovery capabilities are declared. Verify a complete isolated restore independently.'],
        };
        $billing = match ($stripe) {
            null => ['Unavailable', 'Local payment configuration could not be inspected.'],
            false => ['Not configured', 'Card checkout and signed webhook settlement are not both configured.'],
            true => ['Configured', 'Local checkout and webhook configuration is present. Verify test settlement and webhook delivery.'],
        };

        return [
            ['title' => 'Hosting activation', 'status' => $hosting[0], 'detail' => $hosting[1]],
            ['title' => 'Service lifecycle', 'status' => $lifecycle[0], 'detail' => $lifecycle[1]],
            ['title' => 'Full-site recovery', 'status' => $recovery[0], 'detail' => $recovery[1]],
            ['title' => 'Card settlement', 'status' => $billing[0], 'detail' => $billing[1]],
        ];
    }
}
