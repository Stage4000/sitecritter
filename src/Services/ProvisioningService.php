<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class ProvisioningService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @param array<mixed> $job
     */
    public function handle(array $job): void
    {
        $payload = $job['payload'] ?? [];
        $jobId = isset($job['id']) ? (int) $job['id'] : null;
        if ($jobId !== null && $jobId < 1) {
            $jobId = null;
        }
        $serviceId = (int) ($payload['service_id'] ?? 0);

        if ($serviceId < 1) {
            throw new RuntimeException('Provisioning job is missing a valid service_id.');
        }

        $service = $this->fetchService($serviceId);

        match ($service['service_type']) {
            'website_hosting' => $this->provisionWebsiteService($serviceId, $jobId),
            'email_service' => $this->provisionEmailService($serviceId, $jobId),
            default => $this->provisionGenericService($serviceId, $jobId),
        };
    }

    public function provisionWebsiteService(int $serviceId, ?int $jobId = null): void
    {
        $pdo = $this->app->db()->pdo();
        $service = $this->fetchService($serviceId);

        $siteRoot = $this->app->config('paths.sites') . '/service-' . $serviceId;
        $publicPath = $siteRoot . '/public';
        $dataPath = $siteRoot . '/data';

        $websiteId = 0;

        try {
            $this->assertSiteDirectories($siteRoot, $publicPath, $dataPath);

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'lifecycle.mark_provisioning',
                'Marking service as provisioning.',
                'Service status set to provisioning.',
                function () use ($serviceId): void {
                    $this->app->serviceLifecycle()->markProvisioning($serviceId);
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'filesystem.ensure_site_structure',
                'Creating website root directories.',
                'Website root directories are ready.',
                function () use ($publicPath, $dataPath): void {
                    if (!is_dir($publicPath) && !mkdir($publicPath, 0775, true) && !is_dir($publicPath)) {
                        throw new RuntimeException('Failed to create website public directory.');
                    }

                    if (!is_dir($dataPath) && !mkdir($dataPath, 0775, true) && !is_dir($dataPath)) {
                        throw new RuntimeException('Failed to create website data directory.');
                    }
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'website.ensure_baseline_content',
                'Creating baseline website records.',
                'Baseline website records are ready.',
                function () use ($pdo, $serviceId, $service, $publicPath, &$websiteId): void {
                    $pdo->beginTransaction();

                    try {
                        $websiteStatement = $pdo->prepare(
                            'SELECT id FROM websites WHERE service_id = :service_id LIMIT 1'
                        );
                        $websiteStatement->execute(['service_id' => $serviceId]);
                        $websiteId = (int) $websiteStatement->fetchColumn();

                        if ($websiteId === 0) {
                            $createWebsite = $pdo->prepare(
                                'INSERT INTO websites (service_id, name, site_path, publish_status, theme_json, published_at, created_at, updated_at)
                                 VALUES (:service_id, :name, :site_path, :publish_status, :theme_json, NOW(), NOW(), NOW())'
                            );
                            $createWebsite->execute([
                                'service_id' => $serviceId,
                                'name' => $service['customer_name'] . ' Website',
                                'site_path' => $publicPath,
                                'publish_status' => 'published',
                                'theme_json' => json_encode(['accent' => '#0d6efd'], JSON_THROW_ON_ERROR),
                            ]);

                            $websiteId = (int) $pdo->lastInsertId();

                            if (empty($service['builder_enabled'])) {
                                $pdo->commit();
                                return;
                            }

                            $pageContent = [
                                'type' => 'page',
                                'nodes' => [
                                    [
                                        'type' => 'section',
                                        'children' => [
                                            [
                                                'type' => 'heading',
                                                'props' => ['text' => $service['customer_name']],
                                            ],
                                            [
                                                'type' => 'text',
                                                'props' => ['text' => 'Your website is provisioned and ready for editing.'],
                                            ],
                                        ],
                                    ],
                                ],
                            ];

                            $createPage = $pdo->prepare(
                                'INSERT INTO website_pages
                                    (website_id, title, slug, seo_title, seo_description, is_homepage, is_published, created_at, updated_at)
                                 VALUES
                                    (:website_id, :title, :slug, :seo_title, :seo_description, 1, 1, NOW(), NOW())'
                            );
                            $createPage->execute([
                                'website_id' => $websiteId,
                                'title' => 'Home',
                                'slug' => '/',
                                'seo_title' => $service['customer_name'],
                                'seo_description' => 'Starter page provisioned by the platform.',
                            ]);

                            $pageId = (int) $pdo->lastInsertId();

                            $createRevision = $pdo->prepare(
                                'INSERT INTO website_page_revisions (page_id, revision_number, content_json, created_at)
                                 VALUES (:page_id, 1, :content_json, NOW())'
                            );
                            $createRevision->execute([
                                'page_id' => $pageId,
                                'content_json' => json_encode($pageContent, JSON_THROW_ON_ERROR),
                            ]);

                            $revisionId = (int) $pdo->lastInsertId();

                            $updatePage = $pdo->prepare(
                                'UPDATE website_pages
                                 SET current_revision_id = :current_revision_id,
                                     published_revision_id = :published_revision_id,
                                     updated_at = NOW()
                                 WHERE id = :id'
                            );
                            $updatePage->execute([
                                'current_revision_id' => $revisionId,
                                'published_revision_id' => $revisionId,
                                'id' => $pageId,
                            ]);
                        }

                        $pdo->commit();
                    } catch (\Throwable $throwable) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }

                        throw $throwable;
                    }
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'website.publish_placeholder',
                'Publishing starter website output.',
                'Starter output initialized or existing website content preserved.',
                function () use ($publicPath, $service): void {
                    $this->assertSiteDirectories(dirname($publicPath), $publicPath, dirname($publicPath) . '/data');
                    $this->initializePlaceholder(
                        $publicPath,
                        $this->buildLandingHtml($service['customer_name'], $service['product_name'], $service['plan_name'])
                    );
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'filesystem.ensure_backup_directory',
                'Creating backup target directory.',
                'Backup target directory is ready.',
                function () use ($siteRoot): void {
                    $backupRoot = $siteRoot . '/backups';

                    if (!is_dir($backupRoot) && !mkdir($backupRoot, 0775, true) && !is_dir($backupRoot)) {
                        throw new RuntimeException('Failed to create website backup directory.');
                    }
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'lifecycle.mark_active',
                'Marking service as active.',
                'Service status set to active.',
                function () use ($serviceId): void {
                    $this->app->serviceLifecycle()->markActive($serviceId);
                }
            );

            $this->app->audit()->log(null, 'provisioning.completed', 'service', $serviceId, [
                'website_id' => $websiteId,
                'path' => $publicPath,
                'job_id' => $jobId,
            ]);
        } catch (\Throwable $throwable) {
            $this->app->serviceLifecycle()->markFailed($serviceId, $throwable->getMessage());
            $this->app->audit()->log(null, 'provisioning.failed', 'service', $serviceId, [
                'error' => $throwable->getMessage(),
                'job_id' => $jobId,
            ]);

            throw $throwable;
        }
    }

    public function provisionEmailService(int $serviceId, ?int $jobId = null): void
    {
        $mailRoot = rtrim((string) $this->app->config('paths.mail'), '/\\') . '/service-' . $serviceId;
        $domainRoot = $mailRoot . '/domains';

        try {
            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'lifecycle.mark_provisioning',
                'Marking service as provisioning.',
                'Service status set to provisioning.',
                function () use ($serviceId): void {
                    $this->app->serviceLifecycle()->markProvisioning($serviceId);
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'filesystem.ensure_mail_storage',
                'Creating email service directories.',
                'Email service directories are ready.',
                function () use ($domainRoot): void {
                    if (!is_dir($domainRoot) && !mkdir($domainRoot, 0775, true) && !is_dir($domainRoot)) {
                        throw new RuntimeException('Failed to create mail service directory.');
                    }
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'events.record_email_service_provisioned',
                'Recording email provisioning event.',
                'Email provisioning event recorded.',
                function () use ($serviceId): void {
                    $event = $this->app->db()->pdo()->prepare(
                        'INSERT INTO service_events (service_id, event_type, message, created_at)
                         VALUES (:service_id, :event_type, :message, NOW())'
                    );
                    $event->execute([
                        'service_id' => $serviceId,
                        'event_type' => 'email_service_provisioned',
                        'message' => 'Email service storage is ready for mailbox provisioning.',
                    ]);
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'lifecycle.mark_active',
                'Marking service as active.',
                'Service status set to active.',
                function () use ($serviceId): void {
                    $this->app->serviceLifecycle()->markActive($serviceId);
                }
            );

            $this->app->audit()->log(null, 'provisioning.email_service_completed', 'service', $serviceId, [
                'path' => $domainRoot,
                'job_id' => $jobId,
            ]);
        } catch (\Throwable $throwable) {
            $this->app->serviceLifecycle()->markFailed($serviceId, $throwable->getMessage());
            $this->app->audit()->log(null, 'provisioning.email_service_failed', 'service', $serviceId, [
                'error' => $throwable->getMessage(),
                'job_id' => $jobId,
            ]);

            throw $throwable;
        }
    }

    public function provisionGenericService(int $serviceId, ?int $jobId = null): void
    {
        $this->fetchService($serviceId);

        try {
            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'lifecycle.mark_provisioning',
                'Marking service as provisioning.',
                'Service status set to provisioning.',
                function () use ($serviceId): void {
                    $this->app->serviceLifecycle()->markProvisioning($serviceId);
                }
            );

            $this->runProvisioningStep(
                $serviceId,
                $jobId,
                'lifecycle.mark_active',
                'Marking service as active.',
                'Service status set to active.',
                function () use ($serviceId): void {
                    $this->app->serviceLifecycle()->markActive($serviceId);
                }
            );

            $this->app->audit()->log(null, 'provisioning.generic_completed', 'service', $serviceId, [
                'job_id' => $jobId,
            ]);
        } catch (\Throwable $throwable) {
            $this->app->serviceLifecycle()->markFailed($serviceId, $throwable->getMessage());
            throw $throwable;
        }
    }

    /**
     * @param callable(): void $step
     */
    private function runProvisioningStep(
        int $serviceId,
        ?int $jobId,
        string $stepKey,
        string $startMessage,
        string $successMessage,
        callable $step
    ): void {
        $stepId = $this->app->provisioningSteps()->start(
            $serviceId,
            $jobId,
            $stepKey,
            $startMessage
        );

        try {
            $step();
            $this->app->provisioningSteps()->complete($stepId, $successMessage);
        } catch (\Throwable $throwable) {
            $this->app->provisioningSteps()->fail($stepId, $throwable->getMessage());
            throw $throwable;
        }
    }

    private function assertSiteDirectories(string $siteRoot, string $publicPath, string $dataPath): void
    {
        // Reject pre-existing links. Directory ownership must prevent concurrent replacement.
        foreach ([$siteRoot, $publicPath, $dataPath, $siteRoot . '/backups'] as $path) {
            clearstatcache(true, $path);
            if (is_link($path) || (file_exists($path) && !is_dir($path))) {
                throw new RuntimeException('Website directory must be a real directory, not a link or file.');
            }
        }
    }

    private function initializePlaceholder(string $publicPath, string $html): void
    {
        // A PHP entry point, assets, or even a dotfile means this is not an empty site.
        if (!$this->isEmptyDirectory($publicPath)) {
            return;
        }

        $path = $publicPath . '/index.html';
        $temporary = dirname($publicPath) . '/data/.provision-' . bin2hex(random_bytes(16));
        $file = @fopen($temporary, 'xb');
        if ($file === false) {
            throw new RuntimeException('Failed to stage starter website output.');
        }

        try {
            $offset = 0;
            while ($offset < strlen($html)) {
                $written = fwrite($file, substr($html, $offset));
                if ($written === false || $written === 0) {
                    throw new RuntimeException('Failed to write starter website output.');
                }
                $offset += $written;
            }
            if (!fflush($file)) {
                throw new RuntimeException('Failed to flush starter website output.');
            }
            $closed = fclose($file);
            $file = null;
            if (!$closed) {
                throw new RuntimeException('Failed to close starter website output.');
            }

            $this->assertSiteDirectories(dirname($publicPath), $publicPath, dirname($publicPath) . '/data');
            if (!$this->isEmptyDirectory($publicPath)) {
                return;
            }

            // Atomic no-replace publication: a failed write never becomes the homepage.
            // data and public must be on the same filesystem; fail safely otherwise.
            if (!@link($temporary, $path)) {
                clearstatcache(true, $path);
                if (!file_exists($path) && !is_link($path)) {
                    throw new RuntimeException('Failed to publish starter website output.');
                }
            }
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
            unlink($temporary);
        }
    }

    /** @phpstan-impure Reads mutable filesystem state; publishers may add files between calls. */
    private function isEmptyDirectory(string $path): bool
    {
        $entries = scandir($path);
        if ($entries === false) {
            throw new RuntimeException('Failed to inspect website public directory.');
        }
        return array_diff($entries, ['.', '..']) === [];
    }

    private function buildLandingHtml(string $customerName, string $productName, string $planName): string
    {
        $customerName = htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8');
        $productName = htmlspecialchars($productName, ENT_QUOTES, 'UTF-8');
        $planName = htmlspecialchars($planName, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$customerName}</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #0f172a; color: #e2e8f0; }
        main { min-height: 100vh; display: grid; place-items: center; padding: 2rem; }
        article { max-width: 720px; background: rgba(15, 23, 42, 0.85); border: 1px solid rgba(148, 163, 184, 0.2); border-radius: 20px; padding: 3rem; }
        h1 { margin-top: 0; font-size: 2.5rem; }
        p { line-height: 1.6; color: #cbd5e1; }
        strong { color: #fff; }
    </style>
</head>
<body>
    <main>
        <article>
            <h1>{$customerName}</h1>
            <p>Your <strong>{$productName}</strong> service on the <strong>{$planName}</strong> plan has been provisioned.</p>
            <p>This starter page was generated by the platform's provisioning worker. The next steps are domain connection, SSL activation, and builder-driven content editing.</p>
        </article>
    </main>
</body>
</html>
HTML;
    }

    /**
     * @return array<mixed>
     */
    private function fetchService(int $serviceId): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT s.*, c.name AS customer_name, p.name AS product_name, pl.name AS plan_name, pl.builder_enabled
             FROM services s
             INNER JOIN customers c ON c.id = s.customer_id
             INNER JOIN plans pl ON pl.id = s.plan_id
             INNER JOIN products p ON p.id = pl.product_id
             WHERE s.id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $serviceId]);
        $service = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$service) {
            throw new RuntimeException('Service not found for provisioning.');
        }

        return $service;
    }
}
