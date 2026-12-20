<?php

declare(strict_types=1);

namespace App\Services;

use App\Hosting\ApacheSiteConfig;
use DOMDocument;
use DOMElement;
use RuntimeException;

/** Resolve the owner's opt-in against the same revision and files as the checked website. */
final class BuilderReleaseShareCards
{
    private function __construct(
        private readonly string $choice,
        private readonly string $origin,
        private readonly string $canonical,
    ) {}

    /**
     * Index by the output file, never a submitted page address. A draft change
     * between the publication reads must not attach older sharing preferences.
     *
     * @param array<mixed> $manifest
     * @return array<string,self>
     */
    public static function forPages(mixed $website, ?int $service, array $manifest): array
    {
        $pages = is_array($website) ? ($website['pages'] ?? null) : null;
        $site = $manifest['site'] ?? null;
        if (!is_array($website) || !is_array($pages) || !is_array($manifest['pages'] ?? null) || !is_array($site)) {
            return [];
        }
        $websiteId = CustomerSupportGrants::id($website['id'] ?? null);
        $requested = [];
        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }
            $choice = BuilderShareCard::setting($page['current_content_json'] ?? null);
            if ($choice === '') {
                continue;
            }
            $id = CustomerSupportGrants::id($page['id'] ?? null);
            $revision = CustomerSupportGrants::id($page['current_revision_id'] ?? null);
            if ($id === null || $revision === null || isset($requested[$id])
                || $websiteId === null || $websiteId !== ($site['website_id'] ?? null)
                || $websiteId !== CustomerSupportGrants::id($page['website_id'] ?? null)
                || $service === null || $service !== ($site['service_id'] ?? null)
                || $service !== CustomerSupportGrants::id($website['service_id'] ?? null)
                || ($choice !== 'text' && !BuilderShareCard::localPhoto($choice, $service))) {
                throw new RuntimeException('The link preview could not be verified for this website.');
            }
            $requested[$id] = [$revision, $choice];
        }
        $cards = [];
        foreach ($manifest['pages'] as $binding) {
            if (!is_array($binding) || !is_int($binding['page_id'] ?? null) || !isset($requested[$binding['page_id']])) {
                continue;
            }
            [$revision, $choice] = $requested[$binding['page_id']];
            $origin = $site['origin'] ?? null;
            $path = $binding['path'] ?? null;
            $host = is_string($origin) ? parse_url($origin, PHP_URL_HOST) : null;
            if ($revision !== ($binding['revision_id'] ?? null) || !is_string($host)
                || $origin !== 'https://' . (new ApacheSiteConfig())->hostname($host) || !is_string($path)
                || !is_string($binding['canonical'] ?? null) || $binding['canonical'] !== $origin . rtrim($path, '/') . '/') {
                throw new RuntimeException('The link preview changed. Reopen the website review.');
            }
            $file = $path === '/' ? 'index.html' : ltrim($path, '/') . '/index.html';
            $cards[$file] = new self($choice, $origin, $binding['canonical']);
        }
        return $cards;
    }

    /**
     * Use the rendered page title and description, including their defaults.
     * Only an existing, rewritten image from the main content can be shared.
     * A removed, incomplete or hidden placement leaves a text-only card.
     *
     * @param list<string> $releasedSources Verified in document order by BuilderReleaseAssets.
     */
    public function decorate(string $html, DOMDocument $source, array $releasedSources, string $platform): string
    {
        $end = strpos($html, '</head>');
        $title = $source->getElementsByTagName('title')->item(0)?->textContent;
        if ($end === false || $title === null) {
            throw new RuntimeException('The link preview could not be prepared.');
        }
        $tags = self::tag('og:type', 'website') . self::tag('og:title', $title) . self::tag('og:url', $this->canonical);
        foreach ($source->getElementsByTagName('meta') as $meta) {
            if ($meta->getAttribute('name') === 'description' && $meta->getAttribute('content') !== '') {
                $tags .= self::tag('og:description', $meta->getAttribute('content'));
                break;
            }
        }
        $picture = $this->picture($source, $releasedSources, $platform);
        $format = $picture === '' ? 'summary' : 'summary_large_image';
        $tags .= $picture . '    <meta name="twitter:card" content="' . $format . '">' . "\n";
        return substr_replace($html, $tags, $end, 0);
    }

    private static function tag(string $property, string $value): string
    {
        return '    <meta property="' . $property . '" content="'
            . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . "\n";
    }

    /** @param list<string> $releasedSources */
    private function picture(DOMDocument $source, array $releasedSources, string $platform): string
    {
        if ($this->choice === 'text') {
            return '';
        }
        $position = 0;
        foreach ($source->getElementsByTagName('img') as $image) {
            if (!$image->hasAttribute('src')) {
                continue;
            }
            $released = $releasedSources[$position++] ?? '';
            $src = $image->getAttribute('src');
            if (($src !== $this->choice && $src !== $platform . $this->choice)
                || $src === $released || !self::insidePage($image)
                || !preg_match('~\A/media/[a-f0-9]{64}\.(?:png|jpe?g|gif|webp)\z~D', $released)) {
                continue;
            }
            $alt = trim($image->getAttribute('alt'));
            return self::tag('og:image', $this->origin . $released)
                . ($alt !== '' ? self::tag('og:image:alt', $alt) : '');
        }
        return '';
    }

    private static function insidePage(DOMElement $image): bool
    {
        for ($node = $image->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if ($node->tagName === 'main') {
                return true;
            }
        }
        return false;
    }
}
