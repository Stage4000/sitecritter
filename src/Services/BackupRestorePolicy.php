<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Validates snapshot destinations before any restore mutation. */
class BackupRestorePolicy
{
    /** @param array<mixed> $snapshot */
    public function sitePath(int $serviceId, array $snapshot, string $sitesRoot): string
    {
        $snapshotId = $snapshot['service']['id'] ?? null;
        if ($serviceId < 1 || !in_array($snapshotId, [$serviceId, (string) $serviceId], true)) {
            throw new RuntimeException('Backup snapshot does not belong to this service.');
        }
        $website = $snapshot['website'] ?? null;
        if (!is_array($website)) {
            throw new RuntimeException('This backup does not include website data.');
        }
        $root = realpath($sitesRoot);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Configured website root is unavailable.');
        }
        $path = rtrim(str_replace('\\', '/', $root), '/') . '/service-' . $serviceId . '/public';
        $storedPath = $website['site_path'] ?? null;
        if (!is_string($storedPath) || rtrim(str_replace('\\', '/', $storedPath), '/') !== $path) {
            throw new RuntimeException('Backup website path does not match this service destination.');
        }
        $this->assertDirectory(dirname($path));
        $this->assertDirectory($path);

        $pages = $website['pages'] ?? [];
        if (!is_array($pages)) {
            throw new RuntimeException('Backup website pages are invalid.');
        }
        // Even an unpublished snapshot can write a placeholder at the root.
        $this->assertOutput($path . '/index.html');
        $addresses = [];
        $hasHomepage = false;
        foreach ($pages as $page) {
            $slug = is_array($page) ? ($page['slug'] ?? null) : null;
            if (!is_string($slug) || ($slug !== '/' && !preg_match('~^/[a-z0-9_-]+(?:/[a-z0-9_-]+)*/?$~iD', $slug))) {
                throw new RuntimeException('Backup page slug is not a safe website path.');
            }
            // The editor's canonical addresses are case-insensitive, and a
            // trailing slash does not select a different generated index file.
            $address = strtolower(rtrim($slug, '/'));
            if (isset($addresses[$address])) {
                throw new RuntimeException('Backup contains more than one page at the same website address.');
            }
            $addresses[$address] = true;
            if (!empty($page['is_homepage'])) {
                if ($hasHomepage) {
                    throw new RuntimeException('Backup contains more than one homepage.');
                }
                $hasHomepage = true;
            }
            $directory = $path;
            foreach (array_filter(explode('/', trim($slug, '/')), static fn (string $part): bool => $part !== '') as $part) {
                $directory .= '/' . $part;
                $this->assertDirectory($directory);
            }
            $this->assertOutput($directory . '/index.html');
        }
        return $path;
    }

    private function assertDirectory(string $path): void
    {
        clearstatcache(true, $path);
        if (is_link($path) || (file_exists($path) && !is_dir($path))) {
            throw new RuntimeException('Backup destination must contain real directories.');
        }
    }

    private function assertOutput(string $path): void
    {
        clearstatcache(true, $path);
        if (is_link($path) || (file_exists($path) && !is_file($path))) {
            throw new RuntimeException('Backup output must be a regular file, not a link or directory.');
        }
    }
}
