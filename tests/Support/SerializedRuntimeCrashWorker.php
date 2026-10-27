<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Hosting\HostingRuntimeAdapter;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeReceipt;
use App\Hosting\RuntimeTarget;
use App\Hosting\SerializedHostingRuntime;

$root = $argv[1] ?? '';
$backend = new class implements HostingRuntimeAdapter {
    public function capabilities(): RuntimeCapabilities { return new RuntimeCapabilities(true, true, true, true); }
    public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?\App\Hosting\ClaimedJobAttempt $attempt = null): RuntimeReceipt
    {
        echo "locked\n";
        fflush(STDOUT);
        stream_set_timeout(STDIN, 10);
        fgets(STDIN);
        // Deliberately leave without a receipt or unwinding the adapter finally.
        // This is a synthetic backend: there are no real runtime side effects.
        exit(77);
    }
};
$target = RuntimeTarget::fromService(['id' => 1, 'customer_id' => 7, 'service_type' => 'website_hosting'], $root . '/sites');
(new SerializedHostingRuntime($root . '/ledger', $backend))->reconcile($target, 'suspended', 'hosting:1:suspend:job-20', new \App\Hosting\ClaimedJobAttempt(20, 1));
