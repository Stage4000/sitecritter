<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/** Explicit opt-in for empty sites only; legacy adoption is a separate reviewed operation. */
class BuilderEnrollmentService
{
    public function __construct(private readonly Application $app)
    {
    }

    public function enrollForCustomer(int $customerId, int $serviceId, ?int $actorUserId): void
    {
        if ($customerId < 1 || $serviceId < 1) {
            throw new RuntimeException('Website service not found.');
        }

        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            // MySQL/MariaDB hold the website and associated entitlement rows until commit.
            // SQLite fixtures use the conditional update and transaction instead.
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $statement = $pdo->prepare(
                'SELECT w.*, s.customer_id, s.service_type, s.status AS service_status, pl.builder_enabled
                 FROM websites w
                 INNER JOIN services s ON s.id = w.service_id
                 INNER JOIN plans pl ON pl.id = s.plan_id
                 WHERE s.id = :service_id AND s.customer_id = :customer_id
                 LIMIT 1' . $lock
            );
            $statement->execute(['service_id' => $serviceId, 'customer_id' => $customerId]);
            $website = $statement->fetch(PDO::FETCH_ASSOC);

            if (!is_array($website)) {
                throw new RuntimeException('Website service not found.');
            }
            if ($website['service_type'] !== 'website_hosting' || empty($website['builder_enabled'])) {
                throw new RuntimeException('This plan does not include the website builder.');
            }
            if ($website['service_status'] !== 'active') {
                throw new RuntimeException('Only an active website service can enroll in the builder.');
            }
            if (!array_key_exists('builder_enrolled', $website)) {
                throw new RuntimeException('Builder enrollment requires the website enrollment schema update.');
            }

            $path = $this->sitePath($serviceId, (string) ($website['site_path'] ?? ''));
            if (in_array($website['builder_enrolled'], [1, '1', true], true)) {
                // A retry never resets a previously enrolled website's pages or publication.
                $pdo->commit();
                return;
            }
            if (!in_array($website['builder_enrolled'], [0, '0', false], true)) {
                throw new RuntimeException('This website requires an operator enrollment review.');
            }

            $this->assertEmptyDirectory($path);
            $websiteId = (int) $website['id'];
            foreach (['website_pages', 'website_assets'] as $table) {
                $existing = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE website_id = :website_id');
                $existing->execute(['website_id' => $websiteId]);
                if ((int) $existing->fetchColumn() > 0) {
                    throw new RuntimeException('Existing builder content requires an operator enrollment review.');
                }
            }
            $imports = $pdo->prepare(
                "SELECT COUNT(*) FROM import_jobs
                 WHERE website_id = :website_id AND status IN ('queued', 'processing')"
            );
            $imports->execute(['website_id' => $websiteId]);
            if ((int) $imports->fetchColumn() > 0) {
                throw new RuntimeException('Pending website imports must be resolved before builder enrollment.');
            }

            // Recheck mutable filesystem state immediately before recording ownership.
            // Directory ownership must prevent concurrent out-of-band deployment/replacement.
            $this->sitePath($serviceId, (string) $website['site_path']);
            $this->assertEmptyDirectory($path);
            $update = $pdo->prepare(
                "UPDATE websites
                 SET builder_enrolled = 1, publish_status = 'draft', published_at = NULL, updated_at = NOW()
                 WHERE id = :website_id AND service_id = :service_id AND builder_enrolled = 0"
            );
            $update->execute(['website_id' => $websiteId, 'service_id' => $serviceId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Website enrollment changed. Review the site before trying again.');
            }
            $this->app->audit()->log($actorUserId, 'builder.website_enrolled', 'website', $websiteId, [
                'service_id' => $serviceId,
                'previous_builder_enrolled' => 0,
                'builder_enrolled' => 1,
            ]);
            $pdo->commit();
        } catch (\Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $throwable;
        }
    }

    /** Check the worker's new destination outside the lifecycle transaction. */
    public function assertNewDestination(int $serviceId, string $storedPath): void
    {
        $this->assertEmptyDirectory($this->sitePath($serviceId, $storedPath));
    }

    /** @phpstan-impure Reads mutable filesystem state. */
    private function sitePath(int $serviceId, string $storedPath): string
    {
        $root = rtrim(str_replace('\\', '/', (string) $this->app->config('paths.sites')), '/');
        $this->assertRealDirectoryComponents($root);
        $canonicalRoot = realpath($root);
        if ($canonicalRoot === false) {
            throw new RuntimeException('Configured website root is unavailable.');
        }
        $path = rtrim(str_replace('\\', '/', $canonicalRoot), '/') . '/service-' . $serviceId . '/public';
        if (rtrim(str_replace('\\', '/', $storedPath), '/') !== $path) {
            throw new RuntimeException('Website path does not match this service destination.');
        }
        $this->assertRealDirectoryComponents($path);

        return $path;
    }

    private function assertRealDirectoryComponents(string $path): void
    {
        if (!str_starts_with($path, '/') && !preg_match('~^[A-Za-z]:/~', $path)) {
            throw new RuntimeException('Website path must be an absolute directory.');
        }
        $parts = explode('/', $path);
        $current = str_starts_with($path, '/') ? '' : (string) array_shift($parts);
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if ($part === '.' || $part === '..') {
                throw new RuntimeException('Website path must not contain traversal components.');
            }
            $current .= '/' . $part;
            clearstatcache(true, $current);
            if (is_link($current) || !is_dir($current)) {
                throw new RuntimeException('Website path must contain existing real directories, not links.');
            }
        }
    }

    /** @phpstan-impure Reads mutable filesystem state. */
    private function assertEmptyDirectory(string $path): void
    {
        if (!is_readable($path) || !is_writable($path)) {
            throw new RuntimeException('Website directory must be readable and writable for builder enrollment.');
        }
        $entries = scandir($path);
        if ($entries === false) {
            throw new RuntimeException('Failed to inspect website directory for builder enrollment.');
        }
        if (array_diff($entries, ['.', '..']) !== []) {
            throw new RuntimeException('Builder enrollment requires an empty website directory. Existing files are never adopted.');
        }
    }
}
