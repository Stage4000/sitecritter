<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DOMDocument;
use DOMElement;
use DomainException;
use JsonException;
use RuntimeException;

/** Read only the search text from the currently selected, checked public page. */
final class BuilderPublishedListing
{
    public function __construct(private readonly Application $app) {}

    /**
     * Call only after the regular owner listing read has confirmed the site, service and page.
     * @param array<string,string> $draft
     * @return array{title:string,description:string,path:string,revision:string}
     */
    public function compare(int $actor, int $customer, int $service, int $site, int $page, array $draft, string $version): array
    {
        if ($draft['version'] !== $version || $draft['selected'] === '' || $draft['page'] !== (string) $page) {
            throw new DomainException('Listing unavailable.');
        }
        // This explicit action is the only time the desk loads a release. Use
        // the checked delivery reader, including its destination and integrity
        // checks, without holding any draft locks or making a network request.
        try {
            $selection = (new BuilderRedirectPublication($this->app))->selectedHttpDelivery($customer, $service);
            if ($selection === null) {
                throw new DomainException('Release unavailable.');
            }
            $artifact = $selection['artifact'];
            $path = self::path($artifact['manifestJson'], $site, $page, $draft['selected']);
            $file = $path === '/' ? 'index.html' : ltrim($path, '/') . '/index.html';
            $text = self::metadata($artifact['files'][$file] ?? '');
        } catch (JsonException | RuntimeException) {
            throw new DomainException('Release unavailable.');
        }

        // A renamed page keeps its id. Never match by path alone or compare
        // cached text after a selection, enrollment or ownership change.
        $query = $this->app->db()->pdo()->prepare('SELECT r.content_json FROM website_pages p
            JOIN website_redirect_drafts d ON d.website_id=p.website_id
            JOIN website_page_revisions r ON r.page_id=p.id AND r.id=p.published_revision_id
            WHERE p.website_id=? AND p.id=? AND p.current_revision_id=? AND p.is_published=1
                AND p.published_revision_id=? AND d.selected_release_id=?');
        $query->execute([$site, $page, $draft['revision'], $draft['selected'], $artifact['id']]);
        $schema = BuilderPageAccess::publicSchema($query->fetchColumn());
        $query->closeCursor();
        if (BuilderPageSearchVisibility::excluded($schema)
            || (new BuilderListingDrafts($this->app))->listing($actor, $customer, $service, $site, $page, null)['listing'] !== $draft) {
            throw new DomainException('Listing changed.');
        }
        return $text + ['path' => $path, 'revision' => $draft['selected']];
    }

    private static function path(string $json, int $site, int $page, string $revision): string
    {
        /** @var array{site:array{website_id:int},pages:list<array{page_id:int,revision_id:int,path:string}>} $manifest */
        $manifest = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $matches = array_values(array_filter($manifest['pages'], static fn (array $entry): bool => $entry['page_id'] === $page));
        if ($manifest['site']['website_id'] !== $site || count($matches) !== 1 || (string) $matches[0]['revision_id'] !== $revision
            || BuilderLinkReview::pagePath($matches[0]['path']) !== $matches[0]['path']) {
            throw new DomainException('Page unavailable.');
        }
        return $matches[0]['path'];
    }

    /** @return array{title:string,description:string} */
    private static function metadata(string $html): array
    {
        $end = strpos($html, '</head>');
        $document = new DOMDocument();
        if ($end === false || !$document->loadHTML(substr($html, 0, $end + 7) . '</html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new DomainException('Missing page head.');
        }
        $head = $document->getElementsByTagName('head')->item(0);
        if (!$head instanceof DOMElement || $head->getElementsByTagName('title')->length !== 1) {
            throw new DomainException('Missing listing.');
        }
        $title = trim((string) $head->getElementsByTagName('title')->item(0)?->textContent);
        $description = null;
        foreach ($head->getElementsByTagName('meta') as $tag) {
            $name = strtolower($tag->getAttribute('name'));
            if ($name === 'robots' && stripos($tag->getAttribute('content'), 'noindex') !== false) {
                throw new DomainException('Not listed.');
            }
            if ($name === 'description') {
                if ($description !== null) {
                    throw new DomainException('Ambiguous listing.');
                }
                $description = trim($tag->getAttribute('content'));
            }
        }
        if ($title === '') {
            throw new DomainException('Missing title.');
        }
        return ['title' => $title, 'description' => $description ?? ''];
    }
}
