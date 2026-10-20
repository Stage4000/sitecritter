<?php

declare(strict_types=1);

use App\Application;
use App\Services\BuilderEnrollmentService;

function builder_enrollment_fixture(callable $test): void
{
    $root = sys_get_temp_dir() . '/sitecritter-enrollment-' . bin2hex(random_bytes(8));
    mkdir($root . '/sites/service-1/public', 0700, true);
    $app = new Application(['paths' => ['sites' => $root . '/sites'], 'db' => [
        'dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ],
    ]]);
    $pdo = $app->db()->pdo();
    $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-10-20 12:00:00');
    $pdo->exec("CREATE TABLE plans (id INTEGER PRIMARY KEY, builder_enabled INTEGER);
        CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, plan_id INTEGER, service_type TEXT, status TEXT);
        CREATE TABLE websites (id INTEGER PRIMARY KEY, service_id INTEGER, site_path TEXT, name TEXT,
            builder_enrolled INTEGER NOT NULL DEFAULT 0, publish_status TEXT, published_at TEXT, updated_at TEXT);
        CREATE TABLE website_pages (id INTEGER PRIMARY KEY, website_id INTEGER, content TEXT);
        CREATE TABLE website_assets (id INTEGER PRIMARY KEY, website_id INTEGER, content TEXT);
        CREATE TABLE import_jobs (id INTEGER PRIMARY KEY, website_id INTEGER, status TEXT);
        CREATE TABLE audit_logs (actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT);
        INSERT INTO plans VALUES (1, 1);
        INSERT INTO services VALUES (1, 7, 1, 'website_hosting', 'active')");
    $insert = $pdo->prepare("INSERT INTO websites (id, service_id, site_path, name, publish_status, published_at) VALUES (10, 1, :path, 'Original site', 'published', '2020-01-01')");
    $insert->execute(['path' => $root . '/sites/service-1/public']);
    try {
        $test(new BuilderEnrollmentService($app), $app, $pdo, $root . '/sites/service-1/public', $root);
    } finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

$tests = [
    'Empty website enrollment records scoped ownership and audit without creating output' => static function (): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo, $public): void {
            $pdo->exec("INSERT INTO websites (id, service_id, site_path, name, builder_enrolled) VALUES (20, 2, '/unrelated', 'Unrelated', 0)");
            $enrollment->enrollForCustomer(7, 1, 70);
            $website = $pdo->query('SELECT * FROM websites WHERE id = 10')->fetch();
            test_assert_same(1, $website['builder_enrolled']);
            test_assert_same('Original site', $website['name']);
            test_assert_same('draft', $website['publish_status']);
            test_assert_same(null, $website['published_at']);
            test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites WHERE id = 20')->fetchColumn());
            test_assert_same(['.', '..'], scandir($public));
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            $audit = $pdo->query('SELECT * FROM audit_logs')->fetch();
            test_assert_same(70, $audit['actor_user_id']);
            test_assert_same('builder.website_enrolled', $audit['action']);
            test_assert_same(10, $audit['entity_id']);
            test_assert_same(['service_id' => 1, 'previous_builder_enrolled' => 0, 'builder_enrolled' => 1], json_decode($audit['context_json'], true));
        });
    },
    'Enrollment retry preserves subsequent publication and pages without duplicate audit' => static function (): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo, $public): void {
            $enrollment->enrollForCustomer(7, 1, 70);
            $pdo->exec("UPDATE websites SET publish_status = 'published', published_at = '2026-10-20'; INSERT INTO website_pages VALUES (1, 10, 'Published revision')");
            file_put_contents($public . '/index.html', 'Published output');
            $before = $pdo->query('SELECT * FROM websites')->fetch();
            $enrollment->enrollForCustomer(7, 1, 70);
            test_assert_same($before, $pdo->query('SELECT * FROM websites')->fetch());
            test_assert_same('Published output', file_get_contents($public . '/index.html'));
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
        });
    },
    'Enrollment never accepts another customer or missing service' => static function (): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo): void {
            foreach ([[8, 1], [7, 2], [0, 1], [7, 0]] as [$customerId, $serviceId]) {
                test_assert_throws(static fn () => $enrollment->enrollForCustomer($customerId, $serviceId, 70), RuntimeException::class, 'not found');
            }
            test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        });
    },
    'Enrollment refuses legacy metadata even when the website directory is empty' => static function (): void {
        foreach (['website_pages', 'website_assets'] as $table) {
            builder_enrollment_fixture(static function ($enrollment, $app, $pdo, $public) use ($table): void {
                $pdo->exec("INSERT INTO {$table} VALUES (1, 10, 'Preserved legacy content')");
                test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, 'operator enrollment review');
                test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
                test_assert_same('Preserved legacy content', $pdo->query("SELECT content FROM {$table}")->fetchColumn());
                test_assert_same(['.', '..'], scandir($public));
            });
        }
    },
    'Pending queued and processing imports prevent enrollment' => static function (): void {
        foreach (['queued', 'processing'] as $status) {
            builder_enrollment_fixture(static function ($enrollment, $app, $pdo) use ($status): void {
                $pdo->exec("INSERT INTO import_jobs VALUES (1, 10, '{$status}')");
                test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, 'Pending website imports');
                test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
                test_assert_same($status, $pdo->query('SELECT status FROM import_jobs')->fetchColumn());
            });
        }
    },
    'Unknown enrollment state is never silently classified' => static function (): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo): void {
            $pdo->exec('UPDATE websites SET builder_enrolled = 2');
            test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, 'operator enrollment review');
            test_assert_same(2, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
        });
    },
    'Enrollment fails closed when the additive migration has not been applied' => static function (): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo): void {
            $pdo->exec('ALTER TABLE websites DROP COLUMN builder_enrolled');
            $before = $pdo->query('SELECT * FROM websites')->fetch();
            test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, 'schema update');
            test_assert_same($before, $pdo->query('SELECT * FROM websites')->fetch());
        });
    },
    'Enrollment conditional update failure leaves ownership and audit unchanged' => static function (): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo): void {
            $pdo->exec('CREATE TRIGGER ignore_enrollment BEFORE UPDATE OF builder_enrolled ON websites BEGIN SELECT RAISE(IGNORE); END');
            $before = $pdo->query('SELECT * FROM websites')->fetch();
            test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, 'enrollment changed');
            test_assert_same($before, $pdo->query('SELECT * FROM websites')->fetch());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        });
    },
    'Enrollment rolls back ownership when its audit cannot be persisted' => static function (): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo): void {
            $pdo->exec('DROP TABLE audit_logs');
            $before = $pdo->query('SELECT * FROM websites')->fetch();
            test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), PDOException::class);
            test_assert_same($before, $pdo->query('SELECT * FROM websites')->fetch());
        });
    },
    'Enrollment migration preserves legacy records and defaults ownership to zero' => static function (): void {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE websites (id INTEGER PRIMARY KEY, name TEXT); CREATE TABLE website_pages (id INTEGER, website_id INTEGER, revision TEXT);
            INSERT INTO websites VALUES (1, 'Legacy'); INSERT INTO website_pages VALUES (1, 1, 'Legacy revision')");
        $pdo->exec(file_get_contents(dirname(__DIR__, 2) . '/migrations/019_website_builder_enrollment.sql'));
        test_assert_same('Legacy', $pdo->query('SELECT name FROM websites')->fetchColumn());
        test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
        test_assert_same('Legacy revision', $pdo->query('SELECT revision FROM website_pages')->fetchColumn());
    },
];

foreach ([
    "UPDATE plans SET builder_enabled = 0" => 'does not include',
    "UPDATE services SET service_type = 'email_service'" => 'does not include',
    "UPDATE services SET status = 'suspended'" => 'active website',
    "UPDATE services SET status = 'provisioning'" => 'active website',
    "UPDATE websites SET site_path = '/unrelated'" => 'does not match',
] as $sql => $message) {
    $tests['Enrollment revalidates prerequisites: ' . $sql] = static function () use ($sql, $message): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo) use ($sql, $message): void {
            $pdo->exec($sql);
            foreach ([0, 1] as $enrolled) {
                $pdo->exec('UPDATE websites SET builder_enrolled = ' . $enrolled);
                test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, $message);
                test_assert_same($enrolled, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
            }
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        });
    };
}
foreach (['index.html', 'index.php', '.htaccess', '.hidden', 'assets'] as $entry) {
    $tests['Enrollment never adopts existing website entry: ' . $entry] = static function () use ($entry): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo, $public) use ($entry): void {
            if ($entry === 'assets') { mkdir($public . '/' . $entry); }
            else { file_put_contents($public . '/' . $entry, 'Original customer bytes'); }
            test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, 'empty website directory');
            test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
            if ($entry !== 'assets') { test_assert_same('Original customer bytes', file_get_contents($public . '/' . $entry)); }
            else { test_assert_true(is_dir($public . '/' . $entry)); }
        });
    };
}
if (PHP_OS_FAMILY !== 'Windows') {
    foreach (['public', 'service', 'sites'] as $component) {
        $tests['Enrollment rejects a symbolic link in the ' . $component . ' directory'] = static function () use ($component): void {
            builder_enrollment_fixture(static function ($enrollment, $app, $pdo, $public, $root) use ($component): void {
                $target = match ($component) { 'public' => $public, 'service' => dirname($public), default => $root . '/sites' };
                rename($target, $root . '/original');
                symlink($root . '/original', $target);
                test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, 'real directories');
                test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
            });
        };
    }
    $tests['Enrollment preserves a dangling entry symlink and never creates its target'] = static function (): void {
        builder_enrollment_fixture(static function ($enrollment, $app, $pdo, $public, $root): void {
            symlink($root . '/absent', $public . '/index.html');
            test_assert_throws(static fn () => $enrollment->enrollForCustomer(7, 1, 70), RuntimeException::class, 'empty website directory');
            test_assert_true(is_link($public . '/index.html'));
            test_assert_true(!file_exists($root . '/absent'));
            test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
        });
    };
}

return $tests;
