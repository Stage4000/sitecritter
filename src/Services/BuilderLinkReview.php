<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * @phpstan-type Preview array{from:string,to:string,final:string,hops:int}
 * @phpstan-type Issue array{page_id:int,page_title:string,path:string,label:string,destination:string,reason:string,repair:string,block:?int,text_link?:int}
 * @phpstan-type Report array{redirects:list<Preview>,errors:list<string>,issues:list<Issue>,positions:array<int,list<int>>,scanned_pages:int,complete:bool,paths:?BuilderVisitorPaths}
 */
final class BuilderLinkReview
{
    public const MAX_PAGES = 100;
    public const REDIRECT_ADVICE = 'This address uses a proposed redirect.';
    private const MAX_ISSUES = 100;
    private const MAX_REDIRECTS = 20;
    private const MAX_HOPS = 5;

    public function __construct(private readonly ManagedContentPaths $managedPaths) {}

    /**
     * @param array<mixed> $pages
     * @param list<string> $hosts
     * @param callable(array<mixed>, array<mixed>, list<array<mixed>>): string $render
     * @param (callable(string): (true|array{reason:string,repair:string}|null))|null $storeReview
     * @return Report
     */
    public function review(int $serviceId, array $pages, array $hosts, mixed $input, callable $render, ?callable $storeReview = null): array
    {
        $documents = [];
        $positions = [];
        $destinations = [];
        $occupiedPaths = [];
        $eligiblePaths = [];
        $scannable = [];
        $errors = [];
        $complete = true;

        /** @var mixed $page */
        foreach ($pages as $page) {
            if (!is_array($page)) {
                $complete = false;
                continue;
            }
            $path = self::pagePath((string) ($page['slug'] ?? ''));
            if ($path === null) {
                $complete = false;
                continue;
            }
            if (isset($occupiedPaths[$path])) {
                unset($eligiblePaths[$path], $scannable[$path]);
                $complete = false;
                continue;
            }
            // A members-only draft or an unverifiable revision still owns its address.
            $occupiedPaths[$path] = true;
            try {
                $public = BuilderPageAccess::publicPage($page['current_content_json'] ?? null);
            } catch (RuntimeException) {
                continue;
            }
            $eligiblePaths[$path] = true;
            if (count($scannable) < self::MAX_PAGES) {
                $scannable[$path] = ['page' => $page, 'schema' => $public['schema'], 'indices' => $public['indices']];
            }
        }
        $navigation = array_column($scannable, 'page');
        foreach ($scannable as $path => ['page' => $page, 'schema' => $schema, 'indices' => $indices]) {
            $html = $render($page, $schema, $navigation);
            $document = new DOMDocument();
            if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                unset($eligiblePaths[$path]);
                $complete = false;
                continue;
            }
            // The preview needs the same original editor positions as link
            // repair. Empty sections may disappear even after access filtering.
            $numbers = [];
            $previous = 0;
            $anchors = [];
            foreach ($document->getElementsByTagName('*') as $element) {
                if ($numbers !== null && $element->tagName === 'section' && $element->hasAttribute('data-builder-block')) {
                    $number = self::blockNumber($element, $indices);
                    if ($number === null || $number <= $previous) {
                        $numbers = null;
                    } else {
                        $numbers[] = $number;
                        $previous = $number;
                    }
                }
                if ($element->hasAttribute('id')) {
                    $anchors[$element->getAttribute('id')] = true;
                }
            }
            if ($numbers !== null && $numbers !== []) {
                $positions[(int) $page['id']] = $numbers;
            }
            $links = [];
            $phrases = [];
            foreach ($document->getElementsByTagName('a') as $link) {
                if ($link->hasAttribute('href')) {
                    $href = $link->getAttribute('href');
                    $label = trim($link->textContent);
                    $block = self::blockNumber($link, $indices);
                    // Count rendered links before address deduplication. One
                    // mixed-weight phrase is a single anchor. Only its ordinal
                    // travels with the block and revision in the editor URL.
                    $ordinal = null;
                    $parent = $link->parentNode;
                    if ($block !== null && $parent instanceof DOMElement && $parent->getAttribute('class') === 'content-copy') {
                        $phrases[$block] = ($phrases[$block] ?? 0) + 1;
                        $ordinal = $phrases[$block];
                    }
                    $links[$href] ??= [$href, $label, $block, [], $ordinal];
                    // Record each repairable Store source once per editor block.
                    // Ordinary link review still reports each address once per page.
                    if ($storeReview !== null) {
                        $links[$href][3][$block ?? 0] ??= [$label, $block, $ordinal];
                    }
                }
            }
            $documents[$path] = [
                'id' => (int) $page['id'], 'title' => (string) $page['title'],
                'revision' => PlatformSuperAdmin::id($page['current_revision_id'] ?? null),
                'anchors' => $anchors, 'links' => $links,
            ];
        }
        if (!$complete || count($documents) < min(count($eligiblePaths), self::MAX_PAGES)) {
            $errors[] = 'Some saved page addresses or contents could not be checked.';
            $complete = false;
        }
        if (count($eligiblePaths) > self::MAX_PAGES) {
            $errors[] = 'This check covers the first 100 eligible saved pages. Review the remaining pages separately.';
            $complete = false;
        }

        [$redirects, $ruleErrors] = $this->previewRedirects($serviceId, $occupiedPaths, $eligiblePaths, $input);
        $errors = [...$errors, ...$ruleErrors];
        $validRules = $errors === [] ? $redirects : [];

        $issues = [];
        foreach ($documents as $path => $page) {
            foreach ($page['links'] as [$href, $label, $block, $sources, $ordinal]) {
                $locations = [[$label, $block, $ordinal]];
                $storeResult = $storeReview !== null ? $storeReview($href) : null;
                if ($storeResult === true) {
                    continue;
                }
                if ($storeResult !== null) {
                    $address = $href;
                    $locations = array_values($sources);
                    $reason = $storeResult['reason'];
                    $repair = $storeResult['repair'];
                } else {
                    $target = $this->linkTarget($href, $path, $hosts);
                    if ($target === null) {
                        continue;
                    }
                    [$destination, $fragment, $address] = $target;
                    $repair = 'Edit the link to use a saved page available to everyone.';
                    if ($destination !== null && isset($validRules[$destination])) {
                        $final = $validRules[$destination]['final'];
                        if ($fragment !== '' && isset($documents[$final]) && !isset($documents[$final]['anchors'][$fragment])) {
                            $reason = 'The proposed destination has no matching section.';
                            $repair = 'Choose an existing section at ' . $final . ' or link to the whole page.';
                        } else {
                            $destinations[$path][$final] = true;
                            $reason = self::REDIRECT_ADVICE;
                            $repair = 'Link directly to ' . $final . ($fragment === '' ? '' : '#' . rawurlencode($fragment)) . '.';
                        }
                    } elseif ($destination === null || !isset($eligiblePaths[$destination])) {
                        $reason = 'This address does not lead to a saved page available to everyone.';
                    } elseif ($fragment !== '' && isset($documents[$destination]) && !isset($documents[$destination]['anchors'][$fragment])) {
                        $reason = 'The saved page has no matching section.';
                        $repair = 'Choose an existing section or link to the whole page.';
                    } else {
                        $destinations[$path][$destination] = true;
                        continue;
                    }
                }
                foreach ($locations as [$label, $block, $ordinal]) {
                    if (count($issues) === self::MAX_ISSUES) {
                        $errors[] = 'Only the first 100 link issues are shown.';
                        $complete = false;
                        break 3;
                    }
                    $issues[] = ['page_id' => $page['id'], 'page_title' => $page['title'], 'path' => $path,
                        'label' => $label === '' ? 'Link' : mb_strimwidth($label, 0, 120, '…', 'UTF-8'),
                        'destination' => $address, 'reason' => $reason, 'repair' => $repair, 'block' => $block]
                        + ($ordinal === null ? [] : ['text_link' => $ordinal]);
                }
            }
        }

        // A valid link doesn't imply there's a way to reach the page containing it.
        // Reuse the resolved, public links. Never infer missing paths from a partial scan.
        $paths = $complete && $errors === []
            && !array_filter($issues, static fn (array $issue): bool => $issue['reason'] !== self::REDIRECT_ADVICE)
            ? BuilderVisitorPaths::trace($serviceId, $documents, $destinations) : null;

        return ['redirects' => array_values($validRules), 'errors' => $errors, 'issues' => $issues, 'paths' => $paths,
            'positions' => $positions, 'scanned_pages' => count($documents), 'complete' => $complete];
    }

    /**
     * @param array<string,true> $occupiedPaths
     * @param array<string,true> $eligiblePaths
     * @return array{array<string,Preview>,list<string>}
     */
    public function previewRedirects(int $serviceId, array $occupiedPaths, array $eligiblePaths, mixed $input): array
    {
        [$rules, $errors] = $this->redirectRules($serviceId, $occupiedPaths, $input);
        if ($errors !== []) {
            return [[], $errors];
        }

        $redirects = [];
        foreach ($rules as $from => $to) {
            [$final, $hops, $problem] = $this->follow($from, $rules, $eligiblePaths);
            if ($problem !== null) {
                $errors[] = $from . ' · ' . $problem;
            } else {
                $redirects[$from] = ['from' => $from, 'to' => $to, 'final' => $final, 'hops' => $hops];
            }
        }

        return [$errors === [] ? $redirects : [], $errors];
    }

    /** @param array<string, true> $occupiedPaths
     * @return array{array<string,string>,list<string>}
     */
    private function redirectRules(int $serviceId, array $occupiedPaths, mixed $input): array
    {
        if (!is_string($input) || strlen($input) > 8192) {
            return [[], ['Use up to 20 same-site redirect rules.']];
        }
        $lines = preg_split('/\R/u', trim($input));
        if ($lines === false) {
            return [[], ['Enter redirect paths as plain text.']];
        }
        $lines = array_filter($lines, static fn (string $line): bool => trim($line) !== '');
        if (count($lines) > self::MAX_REDIRECTS) {
            return [[], ['Use up to 20 same-site redirect rules, one per line.']];
        }
        $rules = [];
        $errors = [];
        foreach ($lines as $index => $line) {
            $parts = explode('->', $line);
            $from = self::pagePath(trim($parts[0]));
            $to = self::pagePath(trim($parts[1] ?? ''));
            $prefix = 'Rule ' . ($index + 1) . ' · ';
            if (count($parts) !== 2 || $from === null || $to === null) {
                $errors[] = $prefix . 'Enter two same-site page paths, such as /old-page -> /new-page.';
                continue;
            }
            if (preg_match('~^/(?:uploads|media|assets|forms|admin|login|logout)(?:/|$)~D', $from . '/')
                || preg_match('~^/(?:uploads|media|assets|forms|admin|login|logout)(?:/|$)~D', $to . '/')) {
                $errors[] = $prefix . 'That address is reserved for platform files or actions.';
                continue;
            }
            if ($from === '/' || isset($occupiedPaths[$from])) {
                $errors[] = $prefix . 'That starting address is already used by the website.';
                continue;
            }
            if (isset($rules[$from])) {
                $errors[] = $prefix . 'This starting address has more than one redirect.';
                continue;
            }
            try {
                $this->managedPaths->assertServicePages($serviceId, [['slug' => $from], ['slug' => $to]]);
            } catch (RuntimeException) {
                $errors[] = $prefix . 'These addresses conflict with managed content or could not be verified.';
                continue;
            }
            $rules[$from] = $to;
        }

        return [$rules, $errors];
    }

    /** @param array<string,string> $rules
     * @param array<string,true> $eligiblePaths
     * @return array{string,int,?string}
     */
    private function follow(string $path, array $rules, array $eligiblePaths): array
    {
        $visited = [];
        while (isset($rules[$path])) {
            if (isset($visited[$path])) {
                return [$path, count($visited), 'The redirects form a loop.'];
            }
            if (count($visited) === self::MAX_HOPS) {
                return [$path, count($visited), 'The chain is longer than five redirects. Link directly to the saved page.'];
            }
            $visited[$path] = true;
            $path = $rules[$path];
        }

        return [$path, count($visited), isset($eligiblePaths[$path]) ? null : 'The chain does not end at a saved Builder page available to everyone.'];
    }

    /** @param list<string> $hosts
     * @return array{?string,string,string}|null
     */
    private function linkTarget(string $href, string $source, array $hosts): ?array
    {
        $parts = parse_url($href);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        if ($scheme !== '' && !in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $port = $parts['port'] ?? null;
        if ($port !== null && !(($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80))) {
            return null;
        }
        if ($host !== '' && !in_array($host, $hosts, true)) {
            return null;
        }
        $raw = $parts['path'] ?? '';
        $segments = $host !== '' || str_starts_with($raw, '/') || $source === '/' ? [] : explode('/', trim($source, '/'));
        foreach (explode('/', $raw) as $part) {
            // Keep encoded separators distinct from path syntax.
            $part = preg_replace_callback('/%[0-9a-f]{2}/i', static function (array $escape): string {
                $decoded = rawurldecode($escape[0]);
                return preg_match('/^[a-z0-9._~-]$/iD', $decoded) ? $decoded : $escape[0];
            }, $part) ?? $part;
            if ($part === '..') {
                array_pop($segments);
            } elseif ($part !== '' && $part !== '.') {
                $segments[] = $part;
            }
        }
        if (end($segments) === 'index.html') {
            array_pop($segments);
        }
        $address = '/' . implode('/', $segments);
        $encoded = $parts['fragment'] ?? '';
        $fragment = rawurldecode($encoded);
        $display = mb_strimwidth($address . ($encoded === '' ? '' : '#' . $encoded), 0, 250, '…', 'UTF-8');

        return [self::pagePath($address), $fragment, $display];
    }

    /** @param list<int> $indices */
    private static function blockNumber(DOMElement $element, array $indices): ?int
    {
        for ($node = $element; $node instanceof DOMElement; $node = $node->parentNode) {
            if (!$node->hasAttribute('data-builder-block')) continue;
            $slot = filter_var($node->getAttribute('data-link-block'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => BuilderBlockStack::MAX_BLOCKS - 1],
            ]);
            if ($slot === false || !isset($indices[$slot])) return null;
            return $indices[$slot] < BuilderBlockStack::MAX_BLOCKS ? $indices[$slot] + 1 : null;
        }
        return null;
    }

    public static function pagePath(string $value): ?string
    {
        if ($value === '/') {
            return $value;
        }
        if (strlen(rtrim($value, '/')) > 255 || !preg_match('~\A(?:/[a-z0-9_-]+)+/?\z~D', $value)) {
            return null;
        }

        return rtrim($value, '/');
    }
}
