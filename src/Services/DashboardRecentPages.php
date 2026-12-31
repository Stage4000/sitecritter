<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use App\View\BuilderPageVersion;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

/**
 * @phpstan-type RecentPage array{service:int,page:int,site:string,title:string,home:bool,updated:DateTimeImmutable,revision?:int,path?:string,version?:BuilderPageVersion,published?:int}
 * @psalm-api Used by the customer dashboard view.
 */
final class DashboardRecentPages
{
    private const LIMIT = 5;

    /**
     * Pin just the five visible pages in one read. Never load revision content into the dashboard.
     * @param array<array<mixed>> $services
     * @return list<RecentPage>
     */
    public static function forCustomer(PDO $pdo, int $customerId, array $services, string $search, string $status, bool $canCompare = false): array
    {
        if ($customerId < 1 || !PlatformSuperAdmin::isDirectSession()
            || ($status !== '' && $status !== DashboardWebsiteFilter::bucket('active'))) {
            return [];
        }
        $pages = self::forWebsites(array_filter($services, static fn (array $service): bool =>
            PlatformSuperAdmin::id($service['customer_id'] ?? null) === $customerId
            && DashboardServiceSearch::matches($service, $search)));
        if ($pages === []) {
            return [];
        }

        $markers = implode(',', array_fill(0, count($pages), '?'));
        try {
            $query = $pdo->prepare(
                "SELECT p.id, p.slug, p.updated_at, p.title, p.is_homepage, w.service_id,
                        p.is_published, r.id AS current_revision_id, published.id AS published_revision_id
                 FROM website_pages p
                 JOIN website_page_revisions r ON r.id = p.current_revision_id AND r.page_id = p.id
                 LEFT JOIN website_page_revisions published ON published.id = p.published_revision_id AND published.page_id = p.id
                 JOIN websites w ON w.id = p.website_id AND w.builder_enrolled = 1
                 JOIN services s ON s.id = w.service_id
                 JOIN plans pl ON pl.id = s.plan_id AND pl.builder_enabled = 1
                 WHERE s.customer_id = ? AND p.id IN ($markers) AND s.service_type = 'website_hosting'
                   AND s.status = 'active' AND s.parent_hold_service_id IS NULL"
            );
            $query->execute([$customerId, ...array_column($pages, 'page')]);
            /**
             * @var array<int,array{
             *     service_id:int|string,updated_at:string,title:string|null,is_homepage:int|string,slug:string,
             *     current_revision_id:int|string,published_revision_id:int|string|null,is_published:int|string
             * }> $pins
             */
            $pins = $query->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        } catch (PDOException) {
            // Older installations can still use the normal edit and preview links.
            return $pages;
        }
        foreach ($pages as $index => $page) {
            $pin = $pins[$page['page']] ?? null;
            if ($pin === null || (int) $pin['service_id'] !== $page['service']
                || SavedTimestamp::parse($pin['updated_at']) != $page['updated']
                || (int) $pin['is_homepage'] !== (int) $page['home']
                || !is_string($pin['title']) || self::label($pin['title'], $page['page']) !== $page['title']
                || ($revision = BuilderPageVersion::revision($pin['current_revision_id'])) === null
                || ($path = BuilderPageNavigation::href($pin['slug'])) === null) {
                continue;
            }
            $pages[$index]['revision'] = $revision;
            $pages[$index]['path'] = $path;
            $pages[$index]['version'] = BuilderPageVersion::fromPage($pin);
            $published = BuilderPageVersion::revision($pin['published_revision_id']);
            if ($canCompare && $published !== null && $pages[$index]['version'] === BuilderPageVersion::Changed) {
                $pages[$index]['published'] = $published;
            }
        }
        return $pages;
    }

    /**
     * @param array<array<mixed>> $services
     * @return list<RecentPage>
     */
    public static function forWebsites(array $services): array
    {
        $recent = [];
        $utc = new DateTimeZone('UTC');
        foreach ($services as $service) {
            $id = PlatformSuperAdmin::id($service['id'] ?? null);
            $site = $service['website'] ?? null;
            if ($id === null || !is_array($site) || ($service['status'] ?? null) !== 'active'
                || !empty($service['parent_hold_service_id']) || !BuilderEnrollmentPolicy::allows($service)
                || PlatformSuperAdmin::id($site['service_id'] ?? null) !== $id || !is_array($site['pages'] ?? null)) {
                continue;
            }
            $name = is_string($site['name'] ?? null) ? trim($site['name']) : '';
            if ($name === '' && is_string($service['name'] ?? null)) {
                $name = trim($service['name']);
            }
            foreach ($site['pages'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $page = PlatformSuperAdmin::id($row['id'] ?? null);
                $updated = SavedTimestamp::parse($row['updated_at'] ?? null);
                if ($page === null || $updated === null || !is_string($row['title'] ?? null)) {
                    continue;
                }
                $recent[] = [
                    'service' => $id,
                    'page' => $page,
                    'site' => $name !== '' ? $name : 'Website #' . $id,
                    'title' => self::label($row['title'], $page),
                    'home' => in_array($row['is_homepage'] ?? null, [true, 1, '1'], true),
                    'updated' => $updated->setTimezone($utc),
                ];
                // Keep the working set bounded. Template pages often share a timestamp.
                usort($recent, static fn (array $a, array $b): int =>
                    $b['updated'] <=> $a['updated'] ?: $b['home'] <=> $a['home'] ?: $b['page'] <=> $a['page']);
                if (count($recent) > self::LIMIT) {
                    array_pop($recent);
                }
            }
        }
        return $recent;
    }

    private static function label(string $title, int $page): string
    {
        return trim($title) !== '' ? trim($title) : 'Page #' . $page;
    }
}
