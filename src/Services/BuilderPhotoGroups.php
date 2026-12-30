<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;

/** Per-request grouping. Only numbers cross the boundary from saved sources to rows. */
final class BuilderPhotoGroups
{
    /** @var array<string,int> */
    private array $numbers = [];
    private readonly string $origin;

    public function __construct(private readonly Application $app, private readonly int $service)
    {
        $this->origin = rtrim((string) $app->config('url'), '/');
    }

    public function number(string $source): int
    {
        // The saved stack accepts both forms of the same managed upload.
        if ($this->origin !== '' && str_starts_with($source, $this->origin . '/uploads/service-' . $this->service . '/')) {
            $source = substr($source, strlen($this->origin));
        }
        // Prefix keys so PHP never converts an unexpected numeric string to an integer.
        return $this->numbers[':' . $source] ??= count($this->numbers) + 1;
    }

    /**
     * Group only this window of matches, preserving page and block order within each photo.
     * Do not suggest that two different filenames are different pictures.
     * @param list<array{hits:list<array<string,mixed>>, ...<string,mixed>}> $pages
     * @return list<array<string,mixed>>
     */
    public function arrange(array $pages, int $actor, int $customer, string $identity): array
    {
        $groups = [];
        foreach ($pages as $page) {
            $hits = $page['hits'];
            unset($page['hits']);
            foreach ($hits as $use) {
                if (!is_int($use['source'] ?? null)) {
                    throw new \LogicException('Grouped photo use missing its reference.');
                }
                $number = $use['source'];
                $groups[$number] ??= ['uses' => [], 'preview' => null];
                $groups[$number]['uses'][] = ['page' => $page, 'use' => $use];
            }
        }
        $paths = [];
        foreach ($this->numbers as $key => $number) {
            if (!isset($groups[$number])) continue;
            $path = substr($key, 1);
            if (BuilderLibraryMedia::known($path)) {
                $groups[$number]['preview'] = $path;
            } elseif (preg_match('~\A/uploads/service-' . $this->service . '/[A-Za-z0-9_-]{1,160}\.(?i:png|jpe?g|gif|webp)\z~D', $path)) {
                $paths[] = $path;
            }
        }
        if ($paths) {
            foreach ($this->images($paths, $actor, $customer, $identity) as $path => $id) {
                $groups[$this->numbers[':' . $path]]['preview'] = '/services/' . $this->service . "/media/$id/image";
            }
        }
        return array_values($groups);
    }

    /**
     * Resolve at most the visible uses in one lookup. The image route checks current
     * access and the file itself again. Never fall back to a stored upload URL.
     * @param list<string> $paths
     * @return array<string,int>
     */
    private function images(array $paths, int $actor, int $customer, string $identity): array
    {
        $placeholders = implode(',', array_fill(0, count($paths), '?'));
        $query = $this->app->db()->pdo()->prepare(
            'SELECT w.id AS site, a.public_path, MIN(a.id) AS asset, MIN(a.stored_name) AS filename'
            . ' FROM websites w JOIN services s ON s.id = w.service_id JOIN plans p ON s.plan_id = p.id'
            . ' JOIN customers c ON s.customer_id = c.id JOIN users u ON u.customer_id = c.id'
            . ' JOIN website_assets a ON a.website_id = w.id'
            . " WHERE u.id = ? AND c.id = ? AND s.id = ? AND u.is_active = 1 AND c.status = 'active'"
            . " AND s.service_type = 'website_hosting' AND s.status = 'active' AND w.builder_enrolled = 1 AND p.builder_enabled = 1"
            . ' AND s.parent_service_id IS NULL AND s.parent_hold_service_id IS NULL'
            . " AND a.public_path IN ($placeholders) GROUP BY w.id, a.public_path HAVING COUNT(*) = 1"
        );
        $query->execute([$actor, $customer, $this->service, ...$paths]);
        $images = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $path = $row['public_path'];
            $id = (int) $row['asset'];
            if ($id > 0 && is_string($path) && in_array($path, $paths, true)
                && $row['filename'] === basename($path)
                && hash_equals($identity, "$actor:$customer:" . $this->service . ':' . (int) $row['site'])) {
                $images[$path] = $id;
            }
        }
        return $images;
    }
}
