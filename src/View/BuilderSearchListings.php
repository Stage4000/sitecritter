<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderLinkReview;
use App\Services\BuilderPageAccess;
use App\Services\BuilderPageSearchVisibility;
use App\Services\BuilderSiteSettings;
use App\Services\CustomerSupportGrants;
use RuntimeException;

/**
 * Saved drafts only. No guess at a provider's search results.
 * @psalm-api Read by the Builder overview and the page form.
 */
final class BuilderSearchListings
{
    /**
     * @psalm-api Builder overview and page form
     * @param array<mixed>|null $actor
     * @param array<mixed> $service
     * @param array<mixed> $website
     */
    public static function owner(?array $actor, array $service, array $website): bool
    {
        $customer = CustomerSupportGrants::id($actor['customer_id'] ?? null);
        $id = CustomerSupportGrants::id($service['id'] ?? null);
        $roles = (array) ($actor['roles'] ?? []);
        return $customer !== null && $id !== null
            && $customer === CustomerSupportGrants::id($service['customer_id'] ?? null)
            && $id === CustomerSupportGrants::id($website['service_id'] ?? null)
            && ($service['status'] ?? null) === 'active' && !isset($service['parent_hold_service_id'])
            && in_array('customer', $roles, true)
            && array_intersect($roles, ['admin', 'support', 'support_agent']) === []
            && SiteNavigationView::isDirectVisit($actor)
            && !array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? []);
    }

    /**
     * @psalm-api Builder overview
     * @param array<mixed> $website
     * @return list<array{page:int,name:string,path:string,title:string,description:string,excluded:bool,
     *     autoTitle:bool,autoDescription:bool,repeated:bool}>
     */
    public static function rows(array $website): array
    {
        $site = CustomerSupportGrants::id($website['id'] ?? null);
        if ($site === null || !is_array($website['pages'] ?? null) || !is_array($website['theme'] ?? null)) {
            return [];
        }

        $settings = new BuilderSiteSettings();
        $rows = $occurrences = [];
        foreach ($website['pages'] as $page) {
            if (!is_array($page) || CustomerSupportGrants::id($page['website_id'] ?? null) !== $site
                || CustomerSupportGrants::id($page['current_revision_id'] ?? null) === null
                || !is_string($page['title'] ?? null) || !is_string($page['slug'] ?? null)
                || !is_string($page['seo_title'] ?? '') || !is_string($page['seo_description'] ?? '')) {
                continue;
            }
            $id = CustomerSupportGrants::id($page['id'] ?? null);
            $path = BuilderLinkReview::pagePath($page['slug']);
            if ($id === null || $path === null) {
                continue;
            }
            try {
                $schema = BuilderPageAccess::publicSchema($page['current_content_json'] ?? null);
            } catch (RuntimeException | \TypeError) {
                continue;
            }
            $metadata = $settings->pageMetadata($page, $website['theme']);
            $title = (string) ($metadata['title'] ?: $page['title']);
            $excluded = BuilderPageSearchVisibility::excluded($schema);
            if (!$excluded) {
                $occurrences[$title] = ($occurrences[$title] ?? 0) + 1;
            }
            $rows[] = [
                'page' => $id, 'name' => $page['title'], 'path' => $path,
                'title' => $title, 'description' => (string) $metadata['description'],
                'autoTitle' => trim((string) ($page['seo_title'] ?? '')) === '',
                'autoDescription' => trim((string) ($page['seo_description'] ?? '')) === '',
                'excluded' => $excluded, 'repeated' => false,
            ];
        }
        foreach ($rows as $position => $row) {
            $rows[$position]['repeated'] = !$row['excluded'] && $occurrences[$row['title']] > 1;
        }
        return $rows;
    }
}
