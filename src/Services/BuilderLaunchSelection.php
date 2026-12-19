<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Support\SavedTimestamp;
use PDO;
use PDOException;

/**
 * The publication transaction records the page selection and the release pointer together.
 * Read those records only. Never load page content, release files or media for the checklist.
 */
final class BuilderLaunchSelection
{
    /** @param list<array{id:int,title:string,revision:int,state:'same'|'changed'|'outside'}> $pages */
    private function __construct(
        private readonly int $customerId,
        private readonly int $serviceId,
        private readonly int $websiteId,
        private readonly string $publishedAt,
        public readonly int $selected,
        public readonly int $changed,
        public readonly array $pages,
    ) {}

    /** @param array<mixed> $service Already scoped to the signed-in owner. */
    public static function read(Application $app, int $customerId, array $service): ?self
    {
        $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
        $websiteId = CustomerSupportGrants::id($service['website']['id'] ?? null);
        if ($customerId < 1 || $serviceId === null || $websiteId === null || !self::eligible($service)
            || CustomerSupportGrants::id($service['customer_id'] ?? null) !== $customerId) {
            return null;
        }
        $publishedAt = $service['website']['published_at'] ?? null;
        $date = SavedTimestamp::parse($publishedAt);
        if (!is_string($publishedAt) || $date === null || $date->getTimestamp() > time()) {
            return null;
        }
        /** @var mixed $bindings */
        $bindings = $app->config('builder.release_bindings', []);
        $binding = is_array($bindings) ? ($bindings[$serviceId] ?? null) : null;
        if (!is_array($binding) || CustomerSupportGrants::id($binding['website_id'] ?? null) !== $websiteId
            || CustomerSupportGrants::id($binding['customer_id'] ?? null) !== $customerId) {
            return null;
        }

        // Keep the release, current draft and selected revision in the same snapshot.
        // A left join exposes broken revision references instead of silently losing a page.
        try {
            $query = $app->db()->prepare("SELECT d.selected_release_id, r.id AS release_id,
                    p.id, p.title, p.is_published, draft.id AS draft_id, chosen.id AS selected_id
                FROM services s
                JOIN customers c ON c.id = s.customer_id AND c.status = 'active'
                JOIN plans pl ON pl.id = s.plan_id AND pl.builder_enabled = 1
                JOIN websites w ON w.service_id = s.id AND w.builder_enrolled = 1
                JOIN website_redirect_drafts d ON d.website_id = w.id AND d.revision > 0
                JOIN website_builder_releases r ON r.website_id = w.id AND r.id = d.selected_release_id
                JOIN website_pages p ON p.website_id = w.id
                LEFT JOIN website_page_revisions draft ON draft.page_id = p.id AND draft.id = p.current_revision_id
                LEFT JOIN website_page_revisions chosen ON chosen.page_id = p.id AND chosen.id = p.published_revision_id
                WHERE s.id = :service AND s.customer_id = :customer AND s.service_type = 'website_hosting'
                    AND s.status = 'active' AND s.parent_hold_service_id IS NULL
                    AND (s.suspension_reason IS NULL OR s.suspension_reason = '')
                    AND w.id = :website AND w.publish_status = 'published' AND w.published_at = :published
                ORDER BY p.is_homepage DESC, p.id LIMIT " . (BuilderLinkReview::MAX_PAGES + 1));
            $query->execute(['service' => $serviceId, 'customer' => $customerId,
                'website' => $websiteId, 'published' => $publishedAt]);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            // Missing optional release records must not prevent access to the service.
            return null;
        }

        $release = $rows[0]['selected_release_id'] ?? null;
        if (!is_string($release) || !preg_match('/\A[a-f0-9]{64}\z/', $release)
            || count($rows) > BuilderLinkReview::MAX_PAGES) {
            return null;
        }
        $pages = [];
        $selected = $changed = 0;
        foreach ($rows as $row) {
            $id = CustomerSupportGrants::id($row['id']);
            $draft = CustomerSupportGrants::id($row['draft_id']);
            $chosen = CustomerSupportGrants::id($row['selected_id']);
            if ($row['release_id'] !== $release || $id === null || isset($pages[$id]) || $draft === null
                || !is_string($row['title']) || !in_array($row['is_published'], [0, '0', 1, '1'], true)) {
                return null;
            }
            // A page omitted on rollback can retain a historical published_revision_id.
            $state = 'outside';
            if ($row['is_published']) {
                if ($chosen === null) {
                    return null;
                }
                ++$selected;
                $state = $chosen === $draft ? 'same' : 'changed';
                if ($state === 'changed') {
                    ++$changed;
                }
            }
            $pages[$id] = ['id' => $id, 'title' => $row['title'], 'revision' => $draft, 'state' => $state];
        }
        return $selected === 0 ? null : new self(
            $customerId, $serviceId, $websiteId, $publishedAt, $selected, $changed, array_values($pages)
        );
    }

    public function differences(): string
    {
        $counts = [];
        if ($this->changed > 0) {
            $counts[] = $this->changed . ($this->changed === 1 ? ' draft differs' : ' drafts differ');
        }
        $outside = count($this->pages) - $this->selected;
        if ($outside > 0) {
            $counts[] = $outside . ' outside selection';
        }
        return implode(' · ', $counts);
    }

    /** @param array<mixed> $service */
    public function matches(array $service): bool
    {
        return self::eligible($service)
            && CustomerSupportGrants::id($service['customer_id'] ?? null) === $this->customerId
            && CustomerSupportGrants::id($service['id'] ?? null) === $this->serviceId
            && CustomerSupportGrants::id($service['website']['id'] ?? null) === $this->websiteId
            && ($service['website']['published_at'] ?? null) === $this->publishedAt;
    }

    /** @param array<mixed> $service */
    private static function eligible(array $service): bool
    {
        return ($service['status'] ?? null) === 'active' && BuilderEnrollmentPolicy::allows($service)
            && ($service['website']['publish_status'] ?? null) === 'published'
            && !(new SiteHealthChecklist())->deliveryHeld($service);
    }
}
