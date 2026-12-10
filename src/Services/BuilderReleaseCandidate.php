<?php

declare(strict_types=1);

namespace App\Services;

use App\Hosting\ApacheSiteConfig;
use RuntimeException;

/** @phpstan-type Artifact array{id:string,manifestJson:string,files:array<string,string>} */
final class BuilderReleaseCandidate
{
    private const MAX_PAGES = 100;
    private const MAX_FILE_BYTES = 524288;
    private const MAX_RELEASE_BYTES = 6291456;

    public function __construct(private readonly ManagedContentPaths $managedPaths) {}

    /**
     * The origin is supplied by the trusted caller, independently of request headers.
     * @param array<mixed> $pages Owned pages with their exact joined current revisions.
     * @param callable(array<mixed>,array<mixed>,list<array<mixed>>,string):string $render
     * @param array{name:string,accent:string,footer_text:string}|null $appearance
     * @param array<string,string> $fontFiles Verified, selected local faces and license notices
     * @return Artifact
     */
    public function build(
        int $websiteId,
        int $serviceId,
        int $customerId,
        string $canonicalOrigin,
        array $pages,
        mixed $redirectInput,
        callable $render,
        ?array $appearance = null,
        array $fontFiles = [],
        ?BuilderReleaseSelectedFonts $selectedFonts = null,
    ): array {
        if ($websiteId < 1 || $serviceId < 1 || $customerId < 1) {
            throw new RuntimeException('The release must belong to a single website and customer.');
        }
        if ($pages === [] || count($pages) > self::MAX_PAGES) {
            throw new RuntimeException('A release needs between one and 100 saved pages.');
        }
        $origin = $this->canonicalOrigin($canonicalOrigin);
        $this->managedPaths->assertServicePages($serviceId, $pages);

        $records = [];
        $ids = [];
        foreach ($pages as $page) {
            if (!is_array($page)) {
                throw new RuntimeException('A saved page could not be verified.');
            }
            $pageId = filter_var($page['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $revision = filter_var($page['current_revision_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $path = BuilderLinkReview::pagePath((string) ($page['slug'] ?? ''));
            if ((int) ($page['website_id'] ?? 0) !== $websiteId || $pageId === false || $revision === false
                || $path === null || isset($records[$path]) || isset($ids[$pageId])) {
                throw new RuntimeException('A saved page address or revision could not be verified.');
            }
            $homepageFlag = $page['is_homepage'] ?? null;
            if (!in_array($homepageFlag, [0, '0', false, 1, '1', true], true)
                || (($path === '/') !== in_array($homepageFlag, [1, '1', true], true))) {
                throw new RuntimeException('Choose exactly one saved homepage at / in Builder before preparing a release.');
            }
            $ids[$pageId] = true;
            $schema = BuilderPageAccess::publicSchema($page['current_content_json'] ?? null);
            if (!empty($page['publish_blocked']) || !is_array($schema['sections'] ?? null) || !array_is_list($schema['sections'])) {
                throw new RuntimeException('Resolve the blocking page checks before preparing a release.');
            }

            $page['id'] = $pageId;
            $page['slug'] = self::directoryPath($path);
            $records[$path] = ['page' => $page, 'revision' => $revision, 'schema' => $schema];
        }
        if (!isset($records['/'])) {
            throw new RuntimeException('Save a homepage at / before preparing a release.');
        }
        ksort($records, SORT_STRING);

        $eligiblePaths = array_fill_keys(array_keys($records), true);
        $occupiedPaths = $eligiblePaths;
        foreach (array_keys($records) as $path) {
            $parent = $path;
            while (($separator = strrpos($parent, '/')) !== false && $separator > 0) {
                $parent = substr($parent, 0, $separator);
                // Apache may redirect a real directory before a content handler runs.
                $occupiedPaths[$parent] = true;
            }
        }
        [$redirects, $errors] = (new BuilderLinkReview($this->managedPaths))
            ->previewRedirects($serviceId, $occupiedPaths, $eligiblePaths, $redirectInput);
        if ($errors !== []) {
            throw new RuntimeException('Check the proposed redirects. ' . $errors[0]);
        }
        ksort($redirects, SORT_STRING);
        $redirectMap = [];
        foreach ($redirects as $rule) {
            // A single logical source represents both its bare and directory request paths.
            $redirectMap[] = ['from' => $rule['from'], 'to' => self::directoryPath($rule['final'])];
        }

        $navigation = array_column($records, 'page');
        usort($navigation, static function (array $a, array $b): int {
            $homeOrder = (int) ($b['is_homepage'] ?? 0) <=> (int) ($a['is_homepage'] ?? 0);
            return $homeOrder !== 0 ? $homeOrder : $a['id'] <=> $b['id'];
        });
        $hasFace = false;
        $hasNotice = false;
        foreach ($fontFiles as $path => $bytes) {
            if (!BuilderReleaseFontFiles::isValid($path, $bytes)) {
                throw new RuntimeException('A Builder font file or notice is invalid.');
            }
            $hasFace = $hasFace || str_ends_with($path, '.woff2');
            $hasNotice = $hasNotice || str_ends_with($path, '.txt');
        }
        if ($hasFace !== $hasNotice) {
            throw new RuntimeException('A Builder font release must include font faces and license notices together.');
        }
        $pageFiles = [];
        $bindings = [];
        $sitemap = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($records as $path => ['page' => $page, 'revision' => $revision, 'schema' => $schema]) {
            $canonical = $origin . $page['slug'];
            $relative = ltrim($page['slug'], '/') . 'index.html';
            $pageFiles[$relative] = $render($page, $schema, $navigation, $canonical);
            $bindings[] = ['page_id' => $page['id'], 'revision_id' => $revision, 'path' => $path, 'canonical' => $canonical];
            if (!BuilderPageSearchVisibility::excluded($schema)) {
                $sitemap .= '  <url><loc>' . htmlspecialchars($canonical, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>' . "\n";
            }
        }
        $files = ($selectedFonts?->apply($pageFiles) ?? $pageFiles) + $fontFiles;
        $files['sitemap.xml'] = $sitemap . "</urlset>\n";
        ksort($files, SORT_STRING);

        $manifest = [
            'format' => 1,
            'site' => ['website_id' => $websiteId, 'service_id' => $serviceId, 'customer_id' => $customerId, 'origin' => $origin],
            'pages' => $bindings,
            'redirects' => $redirectMap,
            'files' => $this->fileManifest($files),
        ];
        if ($appearance !== null) {
            $manifest['appearance'] = $appearance;
        }
        $manifestJson = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return ['id' => hash('sha256', $manifestJson), 'manifestJson' => $manifestJson, 'files' => $files];
    }

    private function canonicalOrigin(string $origin): string
    {
        $host = parse_url($origin, PHP_URL_HOST);
        if (!is_string($host) || $origin !== 'https://' . (new ApacheSiteConfig())->hostname($host)) {
            throw new RuntimeException('Use the website’s canonical HTTPS origin without a path or port.');
        }
        return $origin;
    }

    private static function directoryPath(string $path): string
    {
        return $path === '/' ? '/' : $path . '/';
    }

    /** @param array<string,string> $files
     * @return array<string,array{size:int,sha256:string}>
     */
    private function fileManifest(array $files): array
    {
        $manifest = [];
        $total = 0;
        foreach ($files as $path => $contents) {
            $size = strlen($contents);
            $total += $size;
            $limit = BuilderReleaseFontFiles::contentType($path) === 'font/woff2' ? BuilderReleaseFontFiles::MAX_FACE_BYTES : self::MAX_FILE_BYTES;
            if ($size === 0 || $size > $limit || $total > self::MAX_RELEASE_BYTES) {
                throw new RuntimeException('Generated page output falls outside the release size limits.');
            }
            $manifest[$path] = ['size' => $size, 'sha256' => hash('sha256', $contents)];
        }
        return $manifest;
    }
}
