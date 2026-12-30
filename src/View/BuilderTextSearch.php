<?php

declare(strict_types=1);

namespace App\View;

use App\Services\CustomerSupportGrants;

/** @psalm-api Controls discovery only. Search checks the current actor and site again. */
final class BuilderTextSearch
{
    /**
     * @param array<mixed>|null $actor
     * @param array<mixed> $service
     * @param array<mixed> $website
     */
    public static function identity(?array $actor, array $service, array $website): ?string
    {
        $roles = (array) ($actor['roles'] ?? []);
        $user = (int) ($actor['id'] ?? 0);
        $customer = (int) ($actor['customer_id'] ?? 0);
        $id = (int) ($service['id'] ?? 0);
        $site = (int) ($website['id'] ?? 0);
        if (min($user, $customer, $id, $site) < 1 || $customer !== (int) ($service['customer_id'] ?? 0)
            || $id !== (int) ($website['service_id'] ?? 0) || ($service['status'] ?? '') !== 'active'
            || ($service['service_type'] ?? '') !== 'website_hosting' || isset($service['parent_hold_service_id'])
            || empty($service['builder_enabled']) || empty($website['builder_enrolled'])
            || !in_array('customer', $roles, true) || array_intersect(['admin', 'support', 'support_agent'], $roles)
            || !SiteNavigationView::isDirectVisit($actor) || array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? [])) {
            return null;
        }
        return "$user:$customer:$id:$site";
    }

    /** @param array<mixed> $website
     *  @return array{id:int,title:string,slug:string}|null
     */
    public static function latest(array $website): ?array
    {
        $selected = null;
        $rank = [];
        foreach ((array) ($website['pages'] ?? []) as $page) {
            if (!is_array($page) || (int) ($page['website_id'] ?? 0) !== (int) ($website['id'] ?? 0)
                || BuilderPageVersion::revision($page['id'] ?? null) === null
                || BuilderPageVersion::revision($page['current_revision_id'] ?? null) === null
                || !is_string($page['updated_at'] ?? null) || !is_string($page['title'] ?? null)
                || !is_string($page['slug'] ?? null)) continue;
            // Use the same recency and tie-breaks as the website directory.
            $key = [$page['updated_at'], (int) ($page['is_homepage'] ?? 0), (int) $page['id']];
            if ($key <= $rank) continue;
            $outline = BuilderPageOutline::fromPage([
                'current_revision_id' => $page['current_revision_id'],
                'current_content_json' => $page['current_content_json'] ?? null,
            ]);
            if ($outline->readable && !$outline->members) {
                $rank = $key;
                $selected = ['id' => (int) $page['id'], 'title' => $page['title'], 'slug' => $page['slug']];
            }
        }
        return $selected;
    }
}
