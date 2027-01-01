<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use Tests\Support\BuilderPublicationFixture;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$fixture = new BuilderPublicationFixture();
try {
    $mode = $argv[1] ?? 'current';
    $_SESSION = ['_csrf_token' => 'synthetic-health-token'];
    if ($mode === 'preview') {
        $_SESSION['admin_customer_preview'] = true;
    }
    $fixture->publish();
    if ($mode === 'collection') {
        $fixture->rename('/contact');
        foreach (range(3, 100) as $index) {
            $title = match ($index) {
                3 => 'Café menu & prices',
                4 => 'Coffee subscriptions',
                5 => 'Wholesale enquiries',
                6 => 'Café opening hours',
                7 => 'Roasting club',
                8 => 'Meet our growers',
                100 => 'Atelier <b>private</b> ' . str_repeat('Abc', 20),
                default => 'Roaster notes ' . $index,
            };
            $fixture->app->builder()->createPage(1, 10, [
                'title' => $title, 'slug' => '/coffee-' . $index,
                'hero_heading' => 'Coffee ' . $index, 'hero_body' => 'Outside the release.',
            ], 1);
        }
    }
    if ($mode === 'changed') {
        $fixture->rename('/contact');
    }
    if ($mode === 'omitted') {
        $fixture->publication->save(1, 10, 1, $fixture->revision(), '/contact -> /', [$fixture->source->contactPageId]);
        $fixture->publish();
    }
    $pdo = $fixture->app->db()->pdo();
    $pdo->exec("UPDATE websites SET published_at = datetime('now', '-5 minutes');
        ALTER TABLE domains ADD COLUMN dns_target TEXT;
        ALTER TABLE backups ADD COLUMN backup_type TEXT;");
    if ($mode === 'changed') {
        $pdo->prepare('UPDATE website_pages SET title = ? WHERE id = ?')
            ->execute(['<img src=x onerror=alert(1)> ' . str_repeat('LongTitle', 12), $fixture->source->contactPageId]);
    }
    if ($mode === 'held') {
        $pdo->exec("UPDATE services SET suspension_reason = 'Private fixture reason'");
    }
    if (in_array($mode, ['failed-support-owner', 'failed-support-missing', 'failed-support-assisted'], true)) {
        $pdo->exec("UPDATE services SET status = 'provisioning_failed' WHERE id = 10");
    }
    if ($mode === 'pending') {
        $pdo->exec("UPDATE websites SET publish_status = 'publishing';
            ALTER TABLE certificates ADD COLUMN status TEXT;
            ALTER TABLE certificates ADD COLUMN common_name TEXT;
            ALTER TABLE certificates ADD COLUMN provider TEXT;
            ALTER TABLE certificates ADD COLUMN issued_at TEXT;
            ALTER TABLE certificates ADD COLUMN expires_at TEXT;
            INSERT INTO certificates VALUES (1, 10, 1, 'active', 'site.customer-1.invalid', 'acme-dns01-certbot',
                datetime('now', '-1 day'), datetime('now', '+30 days'));");
    }

    // SQLite cannot run the session lookup's MariaDB GROUP_CONCAT syntax.
    $configuration = $fixture->app->config();
    if (in_array($mode, ['failed-support-owner', 'failed-support-assisted'], true)) {
        $configuration['public_support_email'] = 'help+setup@example.invalid';
    }
    $app = new class($configuration) extends Application {
        private ?AuthService $identity = null;
        public function auth(): AuthService
        {
            return $this->identity ??= new class($this) extends AuthService {
                public function user(): ?array
                {
                    return ['roles' => ['customer'], 'id' => 1, 'customer_id' => 1,
                        'name' => 'Synthetic owner', 'customer_name' => 'Synthetic customer',
                        'email' => 'owner@example.invalid'];
                }
            };
        }
    };
    $render = static fn (): Response => (new CustomerController($app))->serviceDetail(
        new Request('GET', '/services/10', [], [], '', [], [], ['id' => '10'])
    );
    $response = in_array($mode, ['support', 'failed-support-assisted'], true)
        ? $app->auth()->renderInCustomerSupport($app->auth()->user(), $render)
        : $render();
    test_assert_same(200, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
    if (in_array($mode, ['current', 'changed', 'omitted', 'collection'], true)) {
        $headers = (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
        test_assert_same('private, no-store', $headers['Cache-Control'] ?? null);
    }
    echo (new ReflectionProperty(Response::class, 'body'))->getValue($response);
} finally {
    $fixture->cleanup();
}
