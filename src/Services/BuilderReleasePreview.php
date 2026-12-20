<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use RuntimeException;

/**
 * Read the same bounded candidate reviewed by the publication controller.
 * The only pages this exposes are the ones in the new manifest. A previous
 * selection supplies change labels, never page contents or old files.
 */
final class BuilderReleasePreview
{
    public function __construct(private readonly Application $app) {}

    /**
     * @return array{id:string,comparison:?string,origin:string,pages:list<array{id:string,revision:string,positions:list<int>,title:string,path:string,change:string,steps:list<array{area:string,label:string,section:?int}>,html:string}>,redirects:list<array{from:string,to:string}>,assets:array<string,string>}|null
     */
    public function read(int $customer, int $service, ?string $candidate, ?int $page, ?int $revision): ?array
    {
        $review = (new BuilderRedirectPublication($this->app))->review($customer, $service);
        /** @var mixed $account */
        $account = $review['service'] ?? null;
        if (!is_array($account) || ($account['status'] ?? null) !== 'active' || isset($account['parent_hold_service_id'])
            || (int) ($account['customer_id'] ?? 0) !== $customer || (int) ($account['id'] ?? 0) !== $service) {
            throw new RuntimeException('Website unavailable.');
        }

        /** @var array{id:string,manifestJson:string,files:array<string,string>}|null $artifact */
        $artifact = $review['candidate'];
        if ($artifact === null || ($candidate !== null && !hash_equals($artifact['id'], $candidate))) {
            return null;
        }
        /** @var array{site:array{customer_id:int,service_id:int,website_id:int,origin:string},pages:list<array{page_id:int,revision_id:int,path:string}>,redirects:list<array{from:string,to:string}>} $manifest */
        $manifest = json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        $site = $manifest['site'];
        /** @var mixed $website */
        $website = $review['website'] ?? null;
        if (!is_array($website) || !is_array($website['pages'] ?? null)
            || $site['customer_id'] !== $customer || $site['service_id'] !== $service
            || $site['website_id'] !== (int) ($website['id'] ?? 0)) {
            throw new RuntimeException('Website changed during review.');
        }
        $saved = array_column($website['pages'], null, 'id');
        /** @var array<int,array{path:string,revision:int}>|null $prior */
        $prior = $review['selected_page_bindings'] ?? null;
        $impact = ($review['impact'] ?? null) instanceof BuilderReleaseImpact ? $review['impact'] : null;
        /** @var array<int,list<int>> $positions */
        $positions = $review['report']['positions'] ?? [];
        $pages = [];
        $matched = $candidate !== null;
        foreach ($manifest['pages'] as $binding) {
            $id = $binding['page_id'];
            $path = $binding['path'];
            $row = $saved[$id] ?? null;
            // Link review and rendering can span two reads of the site.
            // Never show a title or address from a different revision.
            if (!is_array($row) || (int) $row['current_revision_id'] !== $binding['revision_id']
                || BuilderLinkReview::pagePath((string) $row['slug']) !== $path) {
                return null;
            }
            if ($id === $page && $binding['revision_id'] === $revision) $matched = true;
            $file = $path === '/' ? 'index.html' : ltrim($path, '/') . '/index.html';
            $steps = $impact?->steps($id) ?? [];
            $change = match (true) {
                $prior === null => '',
                !isset($prior[$id]) => 'Added',
                $prior[$id]['path'] !== $path => 'Moved',
                $prior[$id]['revision'] !== $binding['revision_id'] => 'Updated',
                $steps !== [] => 'Output changed',
                default => '',
            };
            $html = $artifact['files'][$file];
            $blocks = $positions[$id] ?? [];
            $pages[] = [
                'id' => (string) $id,
                'revision' => (string) $binding['revision_id'],
                'positions' => count($blocks) === substr_count($html, '<section data-builder-block ') ? $blocks : [],
                'title' => (string) $row['title'],
                'path' => $path,
                'change' => $change,
                'steps' => $steps,
                'html' => $html,
            ];
        }
        if (!$matched) return null;

        // Send each immutable image or font once, even if every page uses it.
        // Never resolve URLs, read a draft upload, or expose arbitrary files.
        $assets = [];
        foreach ($artifact['files'] as $file => $bytes) {
            if (preg_match('~\Amedia/[a-f0-9]{64}\.(?:webp|jpe?g|png|gif)\z~D', $file)
                || BuilderReleaseFontFiles::contentType($file) === 'font/woff2') {
                $assets['/' . $file] = base64_encode($bytes);
            }
        }
        return ['id' => $artifact['id'], 'comparison' => $impact?->comparison, 'origin' => $site['origin'], 'pages' => $pages,
            'redirects' => $manifest['redirects'], 'assets' => $assets];
    }
}
