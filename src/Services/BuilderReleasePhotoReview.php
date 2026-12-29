<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;

/**
 * Diagnostics for a rejected snapshot. Keep only sizes and editor coordinates,
 * never the rejected files, media paths, image descriptions or exception trace.
 */
final class BuilderReleasePhotoReview
{
    private const MAX_LOCATIONS = 10;

    /**
     * @param array<int,int> $revisions
     * @param list<array{bytes:int,total:int,uses:list<array{page:int,block:?int,image:int}>}> $photos
     */
    private function __construct(
        private readonly int $customer,
        private readonly int $service,
        private readonly int $website,
        private readonly array $revisions,
        public readonly int $reduceKB,
        public readonly array $photos,
    ) {}

    /** @param array<int,int> $saved */
    public function matches(int $customer, int $service, int $website, array $saved): bool
    {
        return $customer === $this->customer && $service === $this->service && $website === $this->website
            && array_diff_assoc($this->revisions, $saved) === [];
    }

    /**
     * Read the final HTML only after rejection. A shared original occupies one
     * slot even if several pages or differently cropped blocks use it.
     * @param array<mixed> $manifest
     * @param array<string,string> $files
     * @param array<int,list<int>>|null $positions
     * @param callable(string):DOMDocument $read
     */
    public static function inspect(array $manifest, array $files, ?array $positions, int $reduceKB, callable $read): ?self
    {
        $site = $manifest['site'] ?? null;
        if (!is_array($site) || !is_array($manifest['pages'] ?? null) || $positions === null) {
            return null;
        }
        $customer = CustomerSupportGrants::id($site['customer_id'] ?? null);
        $service = CustomerSupportGrants::id($site['service_id'] ?? null);
        $website = CustomerSupportGrants::id($site['website_id'] ?? null);
        if ($customer === null || $service === null || $website === null) {
            return null;
        }

        $sizes = [];
        foreach ($files as $file => $bytes) {
            if (str_starts_with($file, 'media/')) {
                $sizes['/' . $file] = strlen($bytes);
            }
        }
        arsort($sizes, SORT_NUMERIC);
        $largest = array_slice($sizes, 0, 3, true);
        if ($largest === []) {
            return null;
        }

        $counts = $uses = $logos = $revisions = [];
        foreach ($manifest['pages'] as $binding) {
            if (!is_array($binding) || !is_string($binding['path'] ?? null)) {
                return null;
            }
            $id = CustomerSupportGrants::id($binding['page_id'] ?? null);
            $revision = CustomerSupportGrants::id($binding['revision_id'] ?? null);
            $file = trim($binding['path'], '/');
            $html = $files[$file === '' ? 'index.html' : $file . '/index.html'] ?? null;
            if ($id === null || $revision === null || isset($revisions[$id]) || $html === null) {
                return null;
            }
            $revisions[$id] = $revision;
            foreach (self::locations($read($html), $positions[$id] ?? null, $largest) as $source => $location) {
                if ($location['block'] === 0) {
                    // One header edit affects the whole website.
                    if (isset($logos[$source])) {
                        continue;
                    }
                    $logos[$source] = true;
                }
                $counts[$source] = ($counts[$source] ?? 0) + 1;
                if ($counts[$source] <= self::MAX_LOCATIONS) {
                    $uses[$source][] = ['page' => $id] + $location;
                }
            }
        }
        $photos = [];
        foreach ($largest as $source => $bytes) {
            if (isset($uses[$source])) {
                $photos[] = ['bytes' => $bytes, 'total' => $counts[$source], 'uses' => $uses[$source]];
            }
        }
        return $photos === [] ? null : new self($customer, $service, $website, $revisions, $reduceKB, $photos);
    }

    /**
     * @param list<int>|null $numbers
     * @param array<string,int> $largest
     * @return \Generator<string,array{block:?int,image:int}>
     */
    private static function locations(DOMDocument $doc, ?array $numbers, array $largest): \Generator
    {
        $blocks = [];
        foreach ($doc->getElementsByTagName('section') as $section) {
            if ($section->hasAttribute('data-builder-block')) {
                $blocks[] = $section;
            }
        }
        // Use the same public → editor mapping as checked preview. If
        // a section was suppressed or cannot be matched, link only the page.
        $mapped = $numbers !== null && count($numbers) === count($blocks);
        $previous = 0;
        foreach ($numbers ?? [] as $number) {
            if ($number <= $previous || $number > BuilderBlockStack::MAX_BLOCKS) {
                $mapped = false;
                break;
            }
            $previous = $number;
        }
        $indices = [];
        foreach ($doc->getElementsByTagName('img') as $image) {
            // A larger view reuses the same checked photo. It has no second
            // editable slot and must not shift the number of the next photo.
            if ($image->parentNode instanceof DOMElement && $image->parentNode->hasAttribute('data-gallery-view')) {
                continue;
            }
            $source = $image->getAttribute('src');
            $slot = false;
            $logo = false;
            for ($parent = $image->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode) {
                if ($parent->tagName === 'header' && $parent->parentNode?->nodeName === 'body') {
                    $logo = true;
                    break;
                }
                if ($parent->hasAttribute('data-builder-block')) {
                    $slot = array_search($parent, $blocks, true);
                    break;
                }
            }
            $offset = $slot === false ? -1 : $slot;
            $indices[$offset] = ($indices[$offset] ?? 0) + 1;
            if (!isset($largest[$source])) {
                continue;
            }
            $block = $mapped && $slot !== false ? ($numbers[$slot] ?? null) : null;
            yield $source => ['block' => $logo ? 0 : $block, 'image' => $block === null ? 0 : $indices[$offset]];
        }
    }
}
