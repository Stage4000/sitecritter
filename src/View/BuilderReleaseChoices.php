<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderLinkReview;

/**
 * @psalm-api Used by the customer Builder page browser and release review.
 * The saved exclusion list and the selected release describe different things.
 * No public availability is inferred from either the menu or the page's version.
 */
final readonly class BuilderReleaseChoices
{
    /** @param array<int,true>|null $excluded */
    private function __construct(public ?array $excluded) {}

    /** @param list<int>|null $omissions */
    public static function directory(mixed $pages, ?array $omissions): self
    {
        if ($omissions === null || !is_array($pages) || count($omissions) > BuilderLinkReview::MAX_PAGES) {
            return new self(null);
        }
        $known = [];
        /** @var mixed $row */
        foreach ($pages as $row) {
            $id = is_array($row) ? BuilderPageVersion::revision($row['id'] ?? null) : null;
            if ($id === null || isset($known[$id])) {
                return new self(null);
            }
            $known[$id] = true;
        }
        $excluded = [];
        foreach ($omissions as $id) {
            if (!isset($known[$id]) || isset($excluded[$id])) {
                return new self(null);
            }
            $excluded[$id] = true;
        }
        return new self($excluded);
    }

    /**
     * Only link to a unique saved address. Never guess which page a fragment,
     * redirect, query, external URL or ambiguous path was meant to reach.
     * @param list<array{id:int,slug:string,...}> $pages
     * @param list<int> $omitted
     * @return array<string,int>
     */
    public static function omittedPaths(array $pages, array $omitted): array
    {
        $paths = [];
        foreach ($pages as $page) {
            $path = BuilderLinkReview::pagePath($page['slug']);
            if ($path !== null) {
                $paths[$path] = isset($paths[$path]) ? 0 : $page['id'];
            }
        }
        return array_filter($paths, static fn (int $id): bool => $id > 0 && in_array($id, $omitted, true));
    }

    /**
     * Read the same limited, typed page metadata as the directory. Never send
     * revision bodies, images or protected content to the page filter.
     * @return array<int,BuilderPageOutline>
     */
    public static function outlines(mixed $pages): array
    {
        $outlines = [];
        /** @var mixed $row */
        foreach (is_array($pages) ? $pages : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = BuilderPageVersion::revision($row['id'] ?? null);
            if ($id !== null) {
                $outlines[$id] = BuilderPageOutline::fromPage([
                    'current_revision_id' => $row['current_revision_id'] ?? null,
                    'current_content_json' => $row['current_content_json'] ?? null,
                ]);
            }
        }
        return $outlines;
    }
}
