<?php
declare(strict_types=1);
namespace App\Services;
use App\Application;
use RuntimeException;
/** Policy seam only: not a persistent reservation, lock or filesystem authority. */
final class ManagedContentPaths
{
    public function __construct(private readonly Application $app, private readonly ManagedPathRegistry $registry) {}
    /** @param array<mixed> $pages */
    public function assertWebsitePages(int $websiteId, array $pages): void
    {
        $this->assertServicePages($this->serviceForWebsite($websiteId),$pages);
    }
    /**
     * Validate both the proposed batch and all page rows it would replace.
     * @param array<mixed> $pages
     */
    public function assertWebsiteReplacement(int $websiteId, array $pages): void
    {
        $this->assertServiceReplacement($this->serviceForWebsite($websiteId),$pages);
    }
    /**
     * Preflight only: does not provide cross-writer or filesystem locking.
     * @param array<mixed> $pages
     */
    public function assertServiceReplacement(int $serviceId, array $pages): void
    {
        $roots=$this->rootsForService($serviceId);
        $this->assertPages($roots,$pages);
        if ($roots===[]) { return; }
        $q=$this->app->db()->pdo()->prepare('SELECT p.slug FROM website_pages p INNER JOIN websites w ON w.id=p.website_id WHERE w.service_id=:service');
        $q->execute(['service'=>$serviceId]);
        $this->assertPages($roots,$q->fetchAll(\PDO::FETCH_ASSOC));
    }
    private function serviceForWebsite(int $websiteId): int
    {
        if ($websiteId < 1) { throw new RuntimeException('Invalid managed-path website identity.'); }
        $q=$this->app->db()->pdo()->prepare('SELECT service_id FROM websites WHERE id=:id');
        $q->execute(['id'=>$websiteId]); $id=$q->fetchColumn();
        if ($id===false) { throw new RuntimeException('Managed-path website unavailable.'); }
        return (int)$id;
    }
    /** @param array<mixed> $pages */
    public function assertServicePages(int $serviceId, array $pages): void
    {
        $this->assertPages($this->rootsForService($serviceId),$pages);
    }

    public function requireReservedRoot(int $serviceId, string $root): void
    {
        if (!$this->isCanonicalRoot($root) || !in_array($root, $this->rootsForService($serviceId), true)) {
            throw new RuntimeException('The managed content path is not reserved for this website.');
        }
    }

    /**
     * Inspect stored Builder page addresses for a proposed root.
     * @return array{collision: ?array{id:int, path:string}, uncheckablePageId:?int}|null Null if the site is unavailable.
     */
    public function reviewProposedSubtree(int $websiteId, int $serviceId, int $customerId, string $root): ?array
    {
        if (!$this->isCanonicalRoot($root)) {
            throw new RuntimeException('Invalid proposed managed root.');
        }
        $query = $this->app->db()->pdo()->prepare('SELECT p.id, p.slug
            FROM websites w JOIN services s ON s.id = w.service_id JOIN plans plan ON plan.id = s.plan_id
            LEFT JOIN website_pages p ON p.website_id = w.id
            WHERE w.id = :website AND s.id = :service AND s.customer_id = :customer
                AND s.service_type = \'website_hosting\' AND w.builder_enrolled = 1 AND plan.builder_enabled <> 0
            ORDER BY p.id');
        $query->execute(['website' => $websiteId, 'service' => $serviceId, 'customer' => $customerId]);
        $row = $query->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $collision = null;
        $uncheckablePageId = null;
        while ($row !== false && $row['id'] !== null) {
            $slug = $row['slug'];
            if (!$this->isCanonicalPagePath($slug)) {
                $uncheckablePageId ??= (int) $row['id'];
            } elseif ($collision === null && $this->overlapsRoot($slug, $root)) {
                $collision = ['id' => (int) $row['id'], 'path' => $slug];
            }
            if ($collision !== null && $uncheckablePageId !== null) {
                break;
            }
            $row = $query->fetch(\PDO::FETCH_ASSOC);
        }
        return ['collision' => $collision, 'uncheckablePageId' => $uncheckablePageId];
    }

    /** @return list<string> */
    private function rootsForService(int $serviceId): array
    {
        if ($serviceId < 1) { throw new RuntimeException('Invalid managed-path service identity.'); }
        $q=$this->app->db()->pdo()->prepare('SELECT customer_id FROM services WHERE id=:id');
        $q->execute(['id'=>$serviceId]); $customer=$q->fetchColumn();
        if ($customer===false || (int)$customer<1) { throw new RuntimeException('Managed-path service unavailable.'); }
        $roots=$this->registry->rootsForService($serviceId,(int)$customer);
        foreach ($roots as $root) {
            if (!$this->isCanonicalRoot($root)) {
                throw new RuntimeException('Invalid managed-path reservation.');
            }
        }
        return $roots;
    }
    /**
     * @param list<string> $roots
     * @param array<mixed> $pages
     */
    private function assertPages(array $roots, array $pages): void
    {
        // Preserve legacy behavior until a trusted registry deliberately enrolls this site.
        if ($roots===[]) { return; }
        foreach ($pages as $page) {
            $slug=is_array($page)?($page['slug']??null):null;
            if (!$this->isCanonicalPagePath($slug)) {
                throw new RuntimeException('Noncanonical page path cannot be checked against managed content.');
            }
            foreach ($roots as $root) {
                if ($this->overlapsRoot($slug, $root)) {
                    throw new RuntimeException('Page path conflicts with managed content.');
                }
            }
        }
    }

    private function isCanonicalRoot(string $root): bool
    {
        return preg_match('~^/[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*$~D', $root) === 1;
    }

    /** @phpstan-assert-if-true string $slug */
    private function isCanonicalPagePath(mixed $slug): bool
    {
        return is_string($slug) && preg_match('~^/(?:[a-z0-9]+(?:[-_][a-z0-9]+)*(?:/[a-z0-9]+(?:[-_][a-z0-9]+)*)*)?$~D', $slug) === 1;
    }

    private function overlapsRoot(string $slug, string $root): bool
    {
        return $slug === $root || str_starts_with($slug, $root . '/');
    }
}
