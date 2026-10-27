<?php
declare(strict_types=1);

use App\Hosting\HostingRuntimeAdapter;
use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeReceipt;
use App\Hosting\RuntimeTarget;
use App\Hosting\SerializedHostingRuntime;

/** Synthetic runtime only. Never executes host commands or activates services. */
function serialized_runtime_fixture(callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-coordination-' . bin2hex(random_bytes(8));
    mkdir($root . '/ledger', 0700, true);
    mkdir($root . '/sites/service-1/public', 0700, true);
    mkdir($root . '/sites/service-2/public', 0700, true);
    $backend = new class implements HostingRuntimeAdapter {
        public int $calls = 0;
        public ?\App\Hosting\ClaimedJobAttempt $attempt = null;
        public string $actualState = 'unknown';
        public string $bad = '';
        public ?Closure $during = null;
        public function capabilities(): RuntimeCapabilities { return new RuntimeCapabilities(true, true, true, true, true, true, true); }
        public function reconcile(RuntimeTarget $target, string $state, string $operationId, ?\App\Hosting\ClaimedJobAttempt $attempt = null): RuntimeReceipt
        {
            $this->calls++;
            $this->attempt = $attempt;
            $this->actualState = $state;
            if ($this->during !== null) { ($this->during)(); }
            if ($this->bad === 'throw') { throw new RuntimeException('Synthetic unknown outcome'); }
            return new RuntimeReceipt($this->bad === 'tenant' ? 'foreign' : $target->fingerprint(), $this->bad === 'operation' ? 'foreign' : $operationId, $this->bad === 'state' ? 'unknown' : $state, $this->bad !== 'isolation');
        }
    };
    $target = RuntimeTarget::fromService(['id' => 1, 'customer_id' => 7, 'service_type' => 'website_hosting'], $root . '/sites');
    try { $test(new SerializedHostingRuntime($root . '/ledger', $backend), $backend, $target, $root); }
    finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

return [
    'Runtime coordinator forwards the same immutable context and rejects missing or foreign context' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10'), RuntimeException::class);
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(11, 1)), RuntimeException::class);
            test_assert_same([], glob($root . '/ledger/*'));
            test_assert_same(0, $backend->calls);
            $attempt = new \App\Hosting\ClaimedJobAttempt(10, 71);
            $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', $attempt);
            test_assert_true($backend->attempt === $attempt);
        });
    },
    'Runtime target directories are revalidated before a backend is invoked' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            rmdir($target->publicPath);
            symlink($root . '/sites/service-2/public', $target->publicPath);
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class, 'real service directories');
            test_assert_same(0, $backend->calls);
        });
    },
    'Runtime process exit releases exclusion but preserves the durable generation floor' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            $process = proc_open([PHP_BINARY, dirname(__DIR__) . '/Support/SerializedRuntimeCrashWorker.php', $root], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
            test_assert_true(is_resource($process));
            try {
                stream_set_timeout($pipes[1], 5);
                test_assert_same("locked\n", fgets($pipes[1]));
                test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class, 'in progress');
                fwrite($pipes[0], "exit\n"); fclose($pipes[0]);
                test_assert_same('', stream_get_contents($pipes[1])); fclose($pipes[1]);
                test_assert_same('', stream_get_contents($pipes[2])); fclose($pipes[2]);
                test_assert_same(77, proc_close($process));
                test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class, 'stale');
                $adapter->reconcile($target, 'suspended', 'hosting:1:suspend:job-20', new \App\Hosting\ClaimedJobAttempt(20, 1));
                test_assert_same(1, $backend->calls);
            } finally {
                foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
                if (is_resource($process)) { proc_terminate($process); proc_close($process); }
            }
        });
    },
    'Runtime coordinator defaults unavailable without touching the ledger' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            $disabled = new SerializedHostingRuntime($root . '/ledger');
            test_assert_same(false, $disabled->capabilities()->supports('provision'));
            test_assert_throws(static fn() => $disabled->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            test_assert_same([], glob($root . '/ledger/*'));
            test_assert_same(false, $adapter->capabilities()->databaseRecovery);
            test_assert_same(false, $adapter->capabilities()->filesRecovery);
            test_assert_same(false, $adapter->capabilities()->mailRecovery);
        });
    },
    'Durable runtime high water rejects old jobs after a new adapter instance' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1));
            $adapter->reconcile($target, 'suspended', 'hosting:1:suspend:job-20', new \App\Hosting\ClaimedJobAttempt(20, 1));
            $again = new SerializedHostingRuntime($root . '/ledger', $backend);
            test_assert_throws(static fn() => $again->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class, 'stale');
            test_assert_same(2, $backend->calls);
            test_assert_same('suspended', $backend->actualState);
            $again->reconcile($target, 'active', 'hosting:1:reactivate:job-30', new \App\Hosting\ClaimedJobAttempt(30, 1));
            test_assert_same('active', $backend->actualState);
            test_assert_same(0600, fileperms($root . '/ledger/service-1.ledger') & 0777);
        });
    },
    'Runtime duplicate retry calls the backend again and never replays a receipt' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target): void {
            $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1));
            $backend->actualState = 'unknown';
            $backend->bad = 'throw';
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            test_assert_same(2, $backend->calls);
            $backend->bad = '';
            $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1));
            test_assert_same(3, $backend->calls);
        });
    },
    'Unknown runtime outcome persists its floor before backend side effects' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            $backend->during = static function() use ($root): void {
                test_assert_same(true, str_contains(file_get_contents($root . '/ledger/service-1.ledger'), 'job-20'));
            };
            $backend->bad = 'throw';
            test_assert_throws(static fn() => $adapter->reconcile($target, 'suspended', 'hosting:1:suspend:job-20', new \App\Hosting\ClaimedJobAttempt(20, 1)), RuntimeException::class);
            test_assert_throws(static fn() => (new SerializedHostingRuntime($root . '/ledger', $backend))->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class, 'stale');
            test_assert_same(1, $backend->calls);
        });
    },
    'Runtime coordinator rejects same generation equivocation and tenant reassignment' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1));
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:reactivate:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class, 'conflicts');
            $foreign = RuntimeTarget::fromService(['id' => 1, 'customer_id' => 99, 'service_type' => 'website_hosting'], $root . '/sites');
            test_assert_throws(static fn() => $adapter->reconcile($foreign, 'active', 'hosting:1:reactivate:job-20', new \App\Hosting\ClaimedJobAttempt(20, 1)), RuntimeException::class, 'binding');
            test_assert_same(1, $backend->calls);
        });
    },
    'Runtime intents reject manual foreign overflow malformed and contradictory identities' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target): void {
            foreach (['hosting:1:provision:manual', 'hosting:2:provision:job-10', 'hosting:1:provision:job-0', 'hosting:1:provision:job-01', 'hosting:1:provision:job-999999999999999999999999', "hosting:1:provision:job-10\n", 'hosting:1:../bad:job-10'] as $id) {
                test_assert_throws(static fn() => $adapter->reconcile($target, 'active', $id), RuntimeException::class);
            }
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:suspend:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            test_assert_same(0, $backend->calls);
        });
    },
    'Runtime receipt failures preserve the floor and release the lock' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target): void {
            foreach (['tenant', 'operation', 'state', 'isolation'] as $bad) {
                $backend->bad = $bad;
                test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class, 'confirm');
            }
            $backend->bad = '';
            $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1));
            test_assert_same(5, $backend->calls);
        });
    },
    'Runtime lock excludes competing instances while other tenants proceed' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            $other = new SerializedHostingRuntime($root . '/ledger', $backend);
            $second = RuntimeTarget::fromService(['id' => 2, 'customer_id' => 8, 'service_type' => 'website_hosting'], $root . '/sites');
            $backend->during = static function() use ($other, $target, $second, $backend): void {
                test_assert_throws(static fn() => $other->reconcile($target, 'suspended', 'hosting:1:suspend:job-20', new \App\Hosting\ClaimedJobAttempt(20, 1)), RuntimeException::class, 'in progress');
                $backend->during = null;
                $other->reconcile($second, 'active', 'hosting:2:provision:job-5', new \App\Hosting\ClaimedJobAttempt(5, 1));
            };
            $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1));
            test_assert_same(2, $backend->calls);
            $other->reconcile($target, 'suspended', 'hosting:1:suspend:job-20', new \App\Hosting\ClaimedJobAttempt(20, 1));
            test_assert_same(3, $backend->calls);
        });
    },
    'Empty torn oversized or inconsistent runtime ledgers fail closed' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            $path = $root . '/ledger/service-1.ledger';
            foreach (['', 'torn', str_repeat('x', 2049)] as $raw) {
                file_put_contents($path, $raw); chmod($path, 0600);
                test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
                test_assert_same($raw, file_get_contents($path));
            }
            $record = json_encode(['version' => 1, 'target' => $target->fingerprint(), 'generation' => 8, 'operation' => 'hosting:1:provision:job-9', 'state' => 'active']);
            file_put_contents($path, hash('sha256', $record) . "\n" . $record);
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class, 'inconsistent');
            test_assert_same(0, $backend->calls);
        });
    },
    'Runtime ledger refuses symlinks hardlinks loose modes and tenant directories' => static function(): void {
        serialized_runtime_fixture(static function($adapter, $backend, $target, $root): void {
            $path = $root . '/ledger/service-1.ledger';
            file_put_contents($root . '/victim', 'unchanged'); chmod($root . '/victim', 0600);
            symlink($root . '/victim', $path);
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            unlink($path); link($root . '/victim', $path);
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            unlink($path); file_put_contents($path, 'untrusted'); chmod($path, 0644);
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            chmod($root . '/ledger', 0755);
            test_assert_throws(static fn() => $adapter->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            chmod($root . '/ledger', 0700);
            $inside = new SerializedHostingRuntime($target->publicPath, $backend);
            test_assert_throws(static fn() => $inside->reconcile($target, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            $rootSites = RuntimeTarget::fromService(['id' => 1, 'customer_id' => 7, 'service_type' => 'website_hosting'], '/');
            test_assert_throws(static fn() => $adapter->reconcile($rootSites, 'active', 'hosting:1:provision:job-10', new \App\Hosting\ClaimedJobAttempt(10, 1)), RuntimeException::class);
            test_assert_same('unchanged', file_get_contents($root . '/victim'));
            test_assert_same(0, $backend->calls);
        });
    },
];
