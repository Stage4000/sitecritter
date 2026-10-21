<?php
declare(strict_types=1);

use App\Hosting\NativeHostingPreparation;
use App\Hosting\NativePreparationBackend;
use App\Hosting\NativePreparationStep;
use App\Hosting\RuntimeTarget;

/** Synthetic registry/system only: no user, chmod, config or service operations. */
final class PreparationFixture implements NativePreparationBackend
{
    public array $resources = [];
    public array $created = [];
    public bool $held = false;
    public bool $confirmHold = true;
    public bool $authorized = true;
    public bool $busy = false;
    public int $generation = 0;
    public ?string $binding = null;
    public ?string $failAfter = null;
    public bool $forgetCreated = false;
    public $beforeCreate = null;
    public $beforeCurrent = null;
    public $beforeObserve = null;

    public function authorizedLease(RuntimeTarget $target, string $operationId, callable $work): string
    {
        if ($this->busy) { throw new RuntimeException('Fixture lease busy.'); }
        $this->assertCurrent($target, $operationId);
        $generation = (int) substr($operationId, strrpos($operationId, '-') + 1);
        if ($generation < $this->generation) { throw new RuntimeException('Fixture stale generation.'); }
        if ($this->binding !== null && $this->binding !== $target->fingerprint()) { throw new RuntimeException('Fixture binding changed.'); }
        $this->binding = $target->fingerprint();
        $this->generation = $generation;
        $this->busy = true;
        try { return $work(); } finally { $this->busy = false; }
    }
    public function assertCurrent(RuntimeTarget $target, string $operationId): void
    {
        if ($this->beforeCurrent !== null) { ($this->beforeCurrent)($this, $target); }
        if (!$this->authorized) { throw new RuntimeException('Fixture authorization revoked.'); }
    }
    public function hold(RuntimeTarget $target, string $operationId): void { $this->held = $this->confirmHold; }
    public function isHeld(RuntimeTarget $target): bool { return $this->held; }
    public function observe(RuntimeTarget $target, NativePreparationStep $step): ?array
    {
        if ($this->beforeObserve !== null) { ($this->beforeObserve)($this, $step); }
        return $this->resources[$step->id] ?? null;
    }
    public function create(RuntimeTarget $target, NativePreparationStep $step, string $operationId): void
    {
        if ($this->beforeCreate !== null) { ($this->beforeCreate)($this, $step); }
        if (!$this->busy || !$this->authorized || !$this->held || $this->binding !== $target->fingerprint()) {
            throw new RuntimeException('Fixture effect lease is no longer authorized and held.');
        }
        if (isset($this->resources[$step->id])) { throw new RuntimeException('Fixture exclusive create collision.'); }
        $this->created[] = $step->id;
        if (!$this->forgetCreated) { $this->resources[$step->id] = ['target' => $target->fingerprint(), 'spec' => $step->spec]; }
        if ($this->failAfter === $step->id) { throw new RuntimeException('Fixture unknown create result.'); }
    }
}

function preparation_target(callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-prepare-' . bin2hex(random_bytes(8)); mkdir($root, 0700);
    try {
        $target = RuntimeTarget::fromService(['id' => 1, 'customer_id' => 2, 'service_type' => 'website_hosting'], $root);
        $test($target, $root);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

return [
    'Native preparation defaults unavailable and cannot return a runtime activation receipt' => static function(): void {
        preparation_target(static function($target, $root): void {
            test_assert_throws(static fn() => (new NativeHostingPreparation())->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'unavailable');
            test_assert_same([], array_values(array_diff(scandir($root), ['.', '..'])));
        });
    },
    'Preparation policy binds deterministic isolated account and private directory specs without host mutation' => static function(): void {
        preparation_target(static function($target, $root): void {
            $steps = NativePreparationStep::forTarget($target);
            test_assert_same(['group','account','jail','public','data','temporary','sessions','backups'], array_map(static fn($step) => $step->id, $steps));
            test_assert_same('scsite_1', $steps[1]->spec['name']);
            test_assert_same('', $steps[1]->spec['supplementary_groups']);
            test_assert_same('/usr/sbin/nologin', $steps[1]->spec['shell']);
            test_assert_same(0, $steps[1]->spec['create_home']);
            test_assert_same(1, $steps[1]->spec['login_locked']);
            test_assert_same(['kind' => 'directory', 'path' => $target->publicPath, 'owner' => 'scsite_1', 'group' => 'www-data', 'mode' => 02750], $steps[3]->spec);
            test_assert_same(0700, $steps[4]->spec['mode']);
            test_assert_same('root', $steps[7]->spec['owner']);
            $other = RuntimeTarget::fromService(['id' => 2, 'customer_id' => 3, 'service_type' => 'website_hosting'], $root);
            test_assert_same('scsite_2', NativePreparationStep::forTarget($other)[1]->spec['name']);
            test_assert_same([], array_values(array_diff(scandir($root), ['.', '..'])));
        });
    },
    'Preparation holds first reobserves every retry and never replays a cached success' => static function(): void {
        preparation_target(static function($target): void {
            $backend = new PreparationFixture(); $preparer = new NativeHostingPreparation($backend);
            $digest = $preparer->prepare($target, 'hosting:1:provision:job-1');
            test_assert_same(64, strlen($digest)); test_assert_same(true, $backend->held); test_assert_count(8, $backend->created);
            test_assert_same($digest, $preparer->prepare($target, 'hosting:1:provision:job-1')); test_assert_count(8, $backend->created);
            unset($backend->resources['temporary']);
            test_assert_same($digest, $preparer->prepare($target, 'hosting:1:provision:job-1')); test_assert_count(9, $backend->created);
            test_assert_same($digest, $preparer->prepare($target, 'hosting:1:provision:job-2')); test_assert_count(9, $backend->created);
            test_assert_throws(static fn() => $preparer->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'stale');
        });
    },
    'Preparation retries every partial unknown-create boundary without deleting or recreating verified resources' => static function(): void {
        preparation_target(static function($target): void {
            foreach (NativePreparationStep::forTarget($target) as $step) {
                $backend = new PreparationFixture(); $backend->failAfter = $step->id;
                $preparer = new NativeHostingPreparation($backend);
                test_assert_throws(static fn() => $preparer->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'unknown');
                test_assert_same(true, $backend->held); test_assert_same(false, $backend->busy);
                $preserved = $backend->resources; $backend->failAfter = null;
                $preparer->prepare($target, 'hosting:1:provision:job-1'); test_assert_count(8, $backend->created);
                foreach ($preserved as $id => $resource) { test_assert_same($resource, $backend->resources[$id]); }
            }
        });
    },
    'Preparation preflights all resources and refuses foreign unmanaged or permission-drift adoption' => static function(): void {
        preparation_target(static function($target): void {
            $last = NativePreparationStep::forTarget($target)[7];
            foreach ([['target' => str_repeat('0', 64), 'spec' => $last->spec],
                ['target' => $target->fingerprint(), 'spec' => array_replace($last->spec, ['mode' => 0777])]] as $foreign) {
                $backend = new PreparationFixture(); $backend->resources['backups'] = $foreign;
                test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'refuses');
                test_assert_same([], $backend->created); test_assert_same(true, $backend->held);
            }
        });
    },
    'Preparation rejects malformed cross-tenant nonprovision and overflowing intents before acquiring a lease' => static function(): void {
        preparation_target(static function($target): void {
            foreach (['hosting:2:provision:job-1','hosting:1:reactivate:job-1','hosting:1:suspend:job-1','hosting:1:provision:job-01','hosting:1:provision:job-999999999999999999999','evil'] as $intent) {
                $backend = new PreparationFixture();
                test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, $intent), RuntimeException::class, 'bound');
                test_assert_same(null, $backend->binding); test_assert_same(false, $backend->held); test_assert_same([], $backend->created);
            }
        });
    },
    'Preparation never creates after failed hold revoked authorization concurrent collision or unconfirmed write' => static function(): void {
        preparation_target(static function($target): void {
            $backend = new PreparationFixture(); $backend->confirmHold = false;
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'held'); test_assert_same([], $backend->created);
            $backend = new PreparationFixture(); $backend->authorized = false;
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'revoked'); test_assert_same(false, $backend->held);
            $backend = new PreparationFixture(); $backend->forgetCreated = true;
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'unconfirmed'); test_assert_same(['group'], $backend->created);
            $backend = new PreparationFixture(); $backend->beforeCreate = static function($fixture, $step): void { $fixture->resources[$step->id] = ['target' => 'foreign', 'spec' => $step->spec]; };
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'collision'); test_assert_same([], $backend->created);
            foreach (['authorized', 'held'] as $lost) {
                $backend = new PreparationFixture();
                $backend->beforeCreate = static function($fixture) use($lost): void { $fixture->$lost = false; };
                test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'effect lease');
                test_assert_same([], $backend->created);
            }
        });
    },
    'Preparation rechecks authorization and held state between individual creates' => static function(): void {
        preparation_target(static function($target): void {
            $backend = new PreparationFixture();
            $backend->beforeCurrent = static function($fixture): void { if (count($fixture->created) === 1) { $fixture->authorized = false; } };
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'revoked'); test_assert_same(['group'], $backend->created);
            $backend = new PreparationFixture();
            $backend->beforeObserve = static function($fixture): void { if (count($fixture->created) === 1) { $fixture->held = false; } };
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'held'); test_assert_same(['group'], $backend->created);
        });
    },
    'Preparation refuses a busy lease rebound customer and final resource drift' => static function(): void {
        preparation_target(static function($target, $root): void {
            $backend = new PreparationFixture(); $backend->busy = true;
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'busy'); test_assert_same([], $backend->created);
            $backend = new PreparationFixture(); $preparer = new NativeHostingPreparation($backend); $preparer->prepare($target, 'hosting:1:provision:job-1');
            $other = RuntimeTarget::fromService(['id' => 1, 'customer_id' => 3, 'service_type' => 'website_hosting'], $root);
            test_assert_throws(static fn() => $preparer->prepare($other, 'hosting:1:provision:job-2'), RuntimeException::class, 'binding');
            $backend = new PreparationFixture();
            $backend->beforeObserve = static function($fixture, $step): void {
                if (count($fixture->created) === 8 && $step->id === 'group') { unset($fixture->resources['group']); }
            };
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'changed'); test_assert_same(true, $backend->held);
        });
    },
    'Preparation revalidates canonical paths between operations without traversing substitutions' => static function(): void {
        preparation_target(static function($target, $root): void {
            $backend = new PreparationFixture();
            $backend->beforeCreate = static function($fixture, $step) use($root): void {
                if ($step->id === 'group') { mkdir($root . '/service-1', 0700); symlink($root, $root . '/service-1/public'); }
            };
            test_assert_throws(static fn() => (new NativeHostingPreparation($backend))->prepare($target, 'hosting:1:provision:job-1'), RuntimeException::class, 'real service directories');
            test_assert_same(['group'], $backend->created); test_assert_same(true, $backend->held);
        });
    },
];
