<?php

declare(strict_types=1);

namespace App\Services;

/**
 * One shortest path through the links in a complete saved-page review.
 * Keep page identities and predecessors only. No HTML, query strings or form values.
 *
 * @phpstan-type Page array{id:int, revision:int, title:string, distance:?int, from:?string}
 */
final readonly class BuilderVisitorPaths
{
    /** @param array<string,Page> $pages */
    private function __construct(public int $service, public array $pages) {}

    /**
     * @param array<string,array{id:int,revision:?int,title:string,...}> $documents
     * @param array<string,array<string,true>> $destinations
     */
    public static function trace(int $service, array $documents, array $destinations): ?self
    {
        if ($service < 1 || !isset($documents['/']) || count($documents) < 2 || count($documents) > BuilderLinkReview::MAX_PAGES) {
            return null;
        }

        $pages = [];
        $ids = [];
        foreach ($documents as $path => $document) {
            $id = $document['id'];
            $revision = $document['revision'];
            if ($id < 1 || isset($ids[$id]) || $revision === null || $revision < 1 || BuilderLinkReview::pagePath($path) !== $path) {
                return null;
            }
            $ids[$id] = true;
            $pages[$path] = [
                'id' => $id, 'revision' => $revision, 'title' => $document['title'], 'distance' => $path === '/' ? 0 : null, 'from' => null,
            ];
        }

        $queue = [['/', 0]];
        for ($i = 0; isset($queue[$i]); $i++) {
            [$source, $depth] = $queue[$i];
            foreach (array_keys($destinations[$source] ?? []) as $target) {
                if (!isset($pages[$target]) || $pages[$target]['distance'] !== null) {
                    continue;
                }
                $pages[$target]['distance'] = $depth + 1;
                $pages[$target]['from'] = $source;
                $queue[] = [$target, $depth + 1];
            }
        }
        return new self($service, $pages);
    }

    /**
     * @param array<int,int> $revisions
     * @param array<int,array{path:string,revision:int}>|null $release Exact included pages when checking a release.
     */
    public function matches(int $service, array $revisions, ?array $release = null): bool
    {
        if ($service !== $this->service || ($release !== null && count($release) !== count($this->pages))) {
            return false;
        }
        foreach ($this->pages as $path => $page) {
            $id = $page['id'];
            if (($revisions[$id] ?? null) !== $page['revision']) {
                return false;
            }
            if ($release !== null && (($release[$id]['revision'] ?? null) !== $page['revision']
                || BuilderLinkReview::pagePath($release[$id]['path']) !== $path)) {
                return false;
            }
        }
        return true;
    }
}
