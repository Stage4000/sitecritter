<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Disposable SQLite database and output directory. All application services are real;
 * NOW() is the only MySQL compatibility shim. No application/environment config is read.
 */
final class BuilderSocialLinksFixture
{
    public readonly string $root;

    public readonly int $homePageId;

    public readonly int $contactPageId;

    public function __construct()
    {
        $this->root = sys_get_temp_dir() . '/sitecritter-social-links-' . bin2hex(random_bytes(12));

        if (!mkdir($this->root . '/published', 0700, true)) {
            throw new RuntimeException('Failed to create disposable builder fixture directory.');
        }

        try {
            $app = $this->application();
            $pdo = $app->db()->pdo();
            $pdo->exec(<<<'SQL'
                CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT);
                CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT);
                CREATE TABLE plans (id INTEGER PRIMARY KEY, product_id INTEGER, name TEXT, storage_gb INTEGER, email_accounts INTEGER, builder_enabled INTEGER);
                CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, plan_id INTEGER, parent_service_id INTEGER, name TEXT, service_type TEXT, status TEXT, billing_status TEXT, parent_hold_service_id INTEGER NULL, suspension_reason TEXT NULL);
                CREATE TABLE websites (builder_enrolled INTEGER NOT NULL DEFAULT 0, id INTEGER PRIMARY KEY, service_id INTEGER, name TEXT, theme_json TEXT, site_path TEXT, publish_status TEXT, published_at TEXT, updated_at TEXT);
                CREATE TABLE website_pages (id INTEGER PRIMARY KEY, website_id INTEGER, title TEXT, slug TEXT, seo_title TEXT, seo_description TEXT, is_homepage INTEGER, is_published INTEGER, current_revision_id INTEGER, published_revision_id INTEGER, created_at TEXT, updated_at TEXT);
                CREATE TABLE website_page_revisions (id INTEGER PRIMARY KEY, page_id INTEGER, revision_number INTEGER, content_json TEXT, created_at TEXT);
                CREATE TABLE website_assets (id INTEGER PRIMARY KEY, website_id INTEGER);
                CREATE TABLE website_form_submissions (id INTEGER PRIMARY KEY, website_id INTEGER, page_id INTEGER);
                CREATE TABLE import_jobs (id INTEGER PRIMARY KEY, website_id INTEGER);
                CREATE TABLE templates (id INTEGER PRIMARY KEY, name TEXT, category TEXT, description TEXT, theme_json TEXT, is_active INTEGER);
                CREATE TABLE template_pages (id INTEGER PRIMARY KEY, template_id INTEGER, title TEXT, slug TEXT, is_homepage INTEGER, sort_order INTEGER);
                CREATE TABLE service_events (id INTEGER PRIMARY KEY, service_id INTEGER, event_type TEXT, message TEXT, created_at TEXT);
                CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, context_json TEXT, created_at TEXT);
                CREATE TABLE domains (id INTEGER PRIMARY KEY, service_id INTEGER, domain_name TEXT);
                CREATE TABLE dns_zones (id INTEGER PRIMARY KEY, service_id INTEGER, zone_name TEXT, status TEXT);
                CREATE TABLE dns_records (id INTEGER PRIMARY KEY, zone_id INTEGER, type TEXT, host TEXT, value TEXT, ttl INTEGER, priority INTEGER, is_system_managed INTEGER);
                CREATE TABLE certificates (id INTEGER PRIMARY KEY, service_id INTEGER, domain_id INTEGER);
                CREATE TABLE backups (id INTEGER PRIMARY KEY, service_id INTEGER);
                CREATE TABLE backup_restores (id INTEGER PRIMARY KEY, service_id INTEGER, requested_by_user_id INTEGER);
                CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT);
                CREATE TABLE mailboxes (id INTEGER PRIMARY KEY, service_id INTEGER, domain_id INTEGER, status TEXT);
                CREATE TABLE mail_forwarders (id INTEGER PRIMARY KEY, service_id INTEGER, domain_id INTEGER);
                CREATE TABLE provisioning_steps (id INTEGER PRIMARY KEY, service_id INTEGER, job_id INTEGER, step_key TEXT, status TEXT, message TEXT, context_json TEXT, started_at TEXT, completed_at TEXT, created_at TEXT);
                INSERT INTO customers VALUES (1, 'Synthetic Customer'), (2, 'Other Synthetic Customer');
                INSERT INTO products VALUES (1, 'Website Hosting');
                INSERT INTO plans VALUES (1, 1, 'Synthetic Builder Plan', 5, 0, 1);
                INSERT INTO services (id, customer_id, plan_id, parent_service_id, name, service_type, status, billing_status) VALUES (10, 1, 1, NULL, 'Synthetic Site', 'website_hosting', 'active', 'paid');
                SQL);

            require_once __DIR__ . '/FormDeliveryFixtureSchema.php';
            \form_delivery_fixture_schema($pdo);
            $releaseMigration = file_get_contents(dirname(__DIR__, 2) . '/migrations/048_builder_redirect_releases.sql');
            if ($releaseMigration === false) {
                throw new RuntimeException('Checked release fixture schema is missing.');
            }
            $pdo->exec(str_replace(' ENGINE=InnoDB', '', $releaseMigration));

            $insert = $pdo->prepare(
                'INSERT INTO websites (id, service_id, name, theme_json, site_path, publish_status, builder_enrolled)
                 VALUES (20, 10, :name, :theme, :path, :status, 1)'
            );
            $insert->execute([
                'name' => 'Synthetic Site',
                'theme' => json_encode(['footer_text' => 'Synthetic fixture footer.'], JSON_THROW_ON_ERROR),
                'path' => $this->root . '/published',
                'status' => 'draft',
            ]);

            $this->homePageId = $app->builder()->createPage(1, 10, [
                'title' => 'Home', 'slug' => '/', 'is_homepage' => 1,
            ], null);
            $this->contactPageId = $app->builder()->createPage(1, 10, [
                'title' => 'Contact', 'slug' => '/contact',
            ], null);
        } catch (\Throwable $throwable) {
            unset($insert, $pdo, $app);
            gc_collect_cycles();
            $this->cleanup();
            throw $throwable;
        }
    }

    /** Each call opens a fresh application and DB connection, not a cached service result. */
    public function application(): Application
    {
        $app = new Application([
            'url' => 'https://platform.example.test',
            'db' => [
                'dsn' => 'sqlite:' . $this->root . '/fixture.sqlite',
                'user' => '',
                'pass' => '',
                'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
            ],
            'paths' => ['uploads' => $this->root . '/uploads'],
        ]);
        $pdo = $app->db()->pdo();
        $now = static fn (): string => '2026-01-01 00:00:00';
        if ($pdo instanceof \Pdo\Sqlite) {
            $pdo->createFunction('NOW', $now);
        } else {
            $pdo->sqliteCreateFunction('NOW', $now);
        }

        return $app;
    }

    public function publishedHtml(string $page = 'index.html'): string
    {
        $content = file_get_contents($this->root . '/published/' . $page);
        if ($content === false) {
            throw new RuntimeException('Expected published fixture page is missing.');
        }

        return $content;
    }

    /** Render the actual customer settings view, preserving the surrounding test session. */
    public function settingsHtml(array $context): string
    {
        $service = $context['service'];
        $website = $context['website'];
        $session = $_SESSION ?? null;
        $_SESSION = ['_csrf_token' => 'synthetic-test-token'];
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/views/customer/builder-index.php';

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            if ($session === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $session;
            }
        }
    }

    public function cleanup(): void
    {
        if (!is_dir($this->root)) {
            return;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->root);
    }
}
