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
        if ($websiteId < 1) { throw new RuntimeException('Invalid managed-path website identity.'); }
        $q=$this->app->db()->pdo()->prepare('SELECT service_id FROM websites WHERE id=:id');
        $q->execute(['id'=>$websiteId]); $id=$q->fetchColumn();
        if ($id===false) { throw new RuntimeException('Managed-path website unavailable.'); }
        $this->assertServicePages((int)$id,$pages);
    }
    /** @param array<mixed> $pages */
    public function assertServicePages(int $serviceId, array $pages): void
    {
        if ($serviceId < 1) { throw new RuntimeException('Invalid managed-path service identity.'); }
        $q=$this->app->db()->pdo()->prepare('SELECT customer_id FROM services WHERE id=:id');
        $q->execute(['id'=>$serviceId]); $customer=$q->fetchColumn();
        if ($customer===false || (int)$customer<1) { throw new RuntimeException('Managed-path service unavailable.'); }
        $roots=$this->registry->rootsForService($serviceId,(int)$customer);
        foreach ($roots as $root) {
            if (!preg_match('~^/[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*$~D',$root)) {
                throw new RuntimeException('Invalid managed-path reservation.');
            }
        }
        // Preserve legacy behavior until a trusted registry deliberately enrolls this site.
        if ($roots===[]) { return; }
        foreach ($pages as $page) {
            $slug=is_array($page)?($page['slug']??null):null;
            if (!is_string($slug) || !preg_match('~^/(?:[a-z0-9]+(?:[-_][a-z0-9]+)*(?:/[a-z0-9]+(?:[-_][a-z0-9]+)*)*)?$~D',$slug)) {
                throw new RuntimeException('Noncanonical page path cannot be checked against managed content.');
            }
            foreach ($roots as $root) {
                if ($slug===$root || str_starts_with($slug,$root.'/')) {
                    throw new RuntimeException('Page path conflicts with managed content.');
                }
            }
        }
    }
}
