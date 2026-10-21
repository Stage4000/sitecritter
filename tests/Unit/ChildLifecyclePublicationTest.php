<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/Support/HostingRuntimeFixture.php';

class ChildInterleavingMail extends Tests\Support\FakeEmailService
{
    public ?Closure $duringChild = null;
    public function applyServiceHold(int $serviceId, bool $held): void
    {
        parent::applyServiceHold($serviceId, $held);
        if ($serviceId === 3 && $this->duringChild !== null) {
            $callback = $this->duringChild; $this->duringChild = null; $callback();
        }
    }
}

function child_publication_fixture(callable $test): void
{
    $root = str_replace('\\', '/', sys_get_temp_dir()) . '/sitecritter-child-' . bin2hex(random_bytes(6));
    mkdir($root . '/service-1/public', 0700, true);
    file_put_contents($root . '/service-1/public/index.php', 'Synthetic custom application');
    try {
        $app = new Tests\Support\HostingRuntimeApplication($root);
        $app->mail = new ChildInterleavingMail();
        $app->provisioning()->handle(['id' => 10, 'payload' => ['service_id' => 1]]);
        $test($app);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) { if ($entry->isDir()) { rmdir($entry->getPathname()); } else { unlink($entry->getPathname()); } }
        rmdir($root);
    }
}

return [
    'Child reactivation cannot publish after a newer parent hold arrives during mail work' => static function (): void {
        child_publication_fixture(static function ($app): void {
            $hold = $app->operations()->queueSuspend(1, 'Parent initial hold', null);
            $app->operations()->handleSuspend(['id' => $hold, 'payload' => ['service_id' => 1]]);
            $job = $app->operations()->queueReactivate(1, null);
            $app->mail->duringChild = static function () use ($app): void { $app->operations()->queueSuspend(1, 'Newer parent hold', null); };
            test_assert_throws(static fn() => $app->operations()->handleReactivate(['id' => $job, 'payload' => ['service_id' => 1]]), App\Hosting\HostingIntentChanged::class);
            $pdo = $app->db()->pdo();
            test_assert_same('suspending', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same('suspended', $pdo->query('SELECT status FROM services WHERE id=3')->fetchColumn());
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE service_id=3 AND event_type='reactivated'")->fetchColumn());
            $newest = (int) $pdo->query('SELECT MAX(id) FROM jobs')->fetchColumn();
            $app->operations()->handleSuspend(['id' => $newest, 'payload' => ['service_id' => 1, 'reason' => 'Newer parent hold']]);
            test_assert_same(['service_id' => 3, 'held' => true], end($app->mail->holds));
        });
    },
    'Child binding changed during mail work cannot receive stale lifecycle publication' => static function (): void {
        child_publication_fixture(static function ($app): void {
            $job = $app->operations()->queueSuspend(1, 'Parent hold', null);
            $app->mail->duringChild = static function () use ($app): void { $app->db()->pdo()->exec('UPDATE services SET customer_id=2 WHERE id=3'); };
            test_assert_throws(static fn() => $app->operations()->handleSuspend(['id' => $job, 'payload' => ['service_id' => 1]]), RuntimeException::class);
            test_assert_same('active', $app->db()->pdo()->query('SELECT status FROM services WHERE id=3')->fetchColumn());
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM service_events WHERE service_id=3')->fetchColumn());
        });
    },
    'Parent reactivation preserves independently suspended failed and legacy unmarked children' => static function (): void {
        foreach (['suspended', 'failed'] as $status) {
            child_publication_fixture(static function ($app) use ($status): void {
                $pdo = $app->db()->pdo();
                $pdo->exec("UPDATE services SET status='$status',suspension_reason='Independent hold' WHERE id=3");
                $job = $app->operations()->queueSuspend(1, 'Parent hold', null);
                $app->operations()->handleSuspend(['id' => $job, 'payload' => ['service_id' => 1]]);
                $job = $app->operations()->queueReactivate(1, null);
                $app->operations()->handleReactivate(['id' => $job, 'payload' => ['service_id' => 1]]);
                test_assert_same($status, $pdo->query('SELECT status FROM services WHERE id=3')->fetchColumn());
                test_assert_same('Independent hold', $pdo->query('SELECT suspension_reason FROM services WHERE id=3')->fetchColumn());
                test_assert_same([], array_values(array_filter($app->mail->holds, static fn($call) => $call['service_id'] === 3)));
            });
        }
    },
    'Independent child hold during reactivation prevents stale child success' => static function (): void {
        child_publication_fixture(static function ($app): void {
            $job = $app->operations()->queueSuspend(1, 'Parent hold', null);
            $app->operations()->handleSuspend(['id' => $job, 'payload' => ['service_id' => 1]]);
            $job = $app->operations()->queueReactivate(1, null);
            $app->mail->duringChild = static function () use ($app): void {
                $app->serviceLifecycle()->markSuspended(3, 'Independent concurrent hold');
                $app->mail->applyServiceHold(3, true);
            };
            test_assert_throws(static fn() => $app->operations()->handleReactivate(['id' => $job, 'payload' => ['service_id' => 1]]), App\Hosting\HostingIntentChanged::class);
            test_assert_same('suspended', $app->db()->pdo()->query('SELECT status FROM services WHERE id=3')->fetchColumn());
            test_assert_same('Independent concurrent hold', $app->db()->pdo()->query('SELECT suspension_reason FROM services WHERE id=3')->fetchColumn());
            test_assert_same(0, (int) $app->db()->pdo()->query("SELECT COUNT(*) FROM service_events WHERE service_id=3 AND event_type='reactivated'")->fetchColumn());
        });
    },
    'Foreign child binding is rejected before child mail effects' => static function (): void {
        child_publication_fixture(static function ($app): void {
            $app->db()->pdo()->exec('UPDATE services SET customer_id=2 WHERE id=3');
            $job = $app->operations()->queueSuspend(1, 'Parent hold', null);
            test_assert_throws(static fn() => $app->operations()->handleSuspend(['id' => $job, 'payload' => ['service_id' => 1]]), App\Hosting\HostingIntentChanged::class);
            test_assert_same([], array_values(array_filter($app->mail->holds, static fn($call) => $call['service_id'] === 3)));
        });
    },
    'Independent child hold after parent suspension removes parent reactivation authority' => static function (): void {
        child_publication_fixture(static function ($app): void {
            $job = $app->operations()->queueSuspend(1, 'Parent hold', null);
            $app->operations()->handleSuspend(['id' => $job, 'payload' => ['service_id' => 1]]);
            $app->serviceLifecycle()->markSuspended(3, 'Independent later hold');
            $job = $app->operations()->queueReactivate(1, null);
            $app->operations()->handleReactivate(['id' => $job, 'payload' => ['service_id' => 1]]);
            test_assert_same('suspended', $app->db()->pdo()->query('SELECT status FROM services WHERE id=3')->fetchColumn());
            test_assert_same('Independent later hold', $app->db()->pdo()->query('SELECT suspension_reason FROM services WHERE id=3')->fetchColumn());
        });
    },
];
