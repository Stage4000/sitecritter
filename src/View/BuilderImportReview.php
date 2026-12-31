<?php

declare(strict_types=1);

namespace App\View;

/** @psalm-api Read by the Builder import history partial. */
final class BuilderImportReview
{
    /**
     * Only offer shortcuts for unchanged drafts from the latest successful import.
     * Use the site's current pages for display, never titles or URLs from the receipt.
     *
     * @param array<mixed> $website
     * @param array<mixed> $job
     * @return list<array{id:int,title:string,slug:string}>
     */
    public static function pages(array $website, array $job): array
    {
        $site = (int) ($website['id'] ?? 0);
        $service = (int) ($website['service_id'] ?? 0);
        if ($site < 1 || $service < 1 || $site !== (int) ($job['website_id'] ?? 0)
            || $service !== (int) ($job['service_id'] ?? 0)
            || !in_array($job['status'] ?? null, ['completed', 'partial'], true)
            || !is_array($website['pages'] ?? null) || !is_array($job['report'] ?? null)
            || !is_array($job['report']['draft_revisions'] ?? null)) {
            return [];
        }
        $links = [];
        foreach (array_keys($website['pages']) as $key) {
            if (!is_array($website['pages'][$key])) {
                continue;
            }
            $page = $website['pages'][$key];
            $id = (int) ($page['id'] ?? 0);
            $revision = (int) ($page['current_revision_id'] ?? 0);
            if ($id > 0 && $revision > 0 && $site === (int) ($page['website_id'] ?? 0)
                && $revision === ($job['report']['draft_revisions'][$id] ?? null)) {
                $links[] = ['id' => $id, 'title' => (string) $page['title'], 'slug' => (string) $page['slug']];
                if (count($links) === 3) {
                    break;
                }
            }
        }
        return $links;
    }
}
