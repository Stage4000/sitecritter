<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DOMDocument;
use DomainException;
use PDO;
use RuntimeException;
use ZipArchive;

/** Independent copy of a selected static release; never reads draft history or live files. */
final class BuilderPublishedExport
{
    /** @var int */
    private const MAX_ENTRIES = 512;
    /** @var int */
    private const MAX_ARCHIVE_BYTES = 7340032;
    /** @var int */
    private const ARCHIVE_MTIME = 315532800;

    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @psalm-api Called by the direct customer published download route.
     * @return array{filename:string,bytes:string}
     */
    public function download(int $customer, int $service, int $actor): array
    {
        $pdo = $this->app->db()->pdo();
        PaidAccessActor::requireCurrent($pdo, $actor, $customer, '');
        $before = self::selection($pdo, $customer, $service);
        $publication = new BuilderRedirectPublication($this->app);
        $selected = $publication->selectedHttpDelivery($customer, $service);
        if ($selected === null || $selected['artifact']['id'] !== $before['id']) {
            throw new RuntimeException('No checked release is currently published.');
        }
        $artifact = $selected['artifact'];
        $files = $artifact['files'];
        if (!isset($files['index.html'], $files['sitemap.xml']) || count($files) >= self::MAX_ENTRIES) {
            throw new RuntimeException('The selected release is not a bounded static website.');
        }

        $pages = self::admittedPages(json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR));
        foreach ($pages as $path => $_) {
            if (!isset($files[$path])) {
                throw new RuntimeException('A selected page is missing from the release.');
            }
        }
        foreach ($files as $path => $bytes) {
            if (isset($pages[$path])) {
                self::assertStaticPage($bytes, $files);
                continue;
            }
            if ($path === 'sitemap.xml' || BuilderReleaseFontFiles::isValid($path, $bytes)) {
                continue;
            }
            if (preg_match('~\Amedia/[a-f0-9]{64}\.(png|jpe?g|gif|webp)\z~D', $path, $match) !== 1
                || !hash_equals(substr($path, 6, 64), hash('sha256', $bytes))
                || !BlogReleaseMedia::validImage($bytes, $match[1] === 'jpeg' ? 'jpg' : $match[1])) {
                throw new RuntimeException('The release contains an unsupported file.');
            }
        }

        $files['SITECRITTER-EXPORT.txt'] = "SiteCritter published website files\n"
            . "Release: " . $artifact['id'] . "\n\n"
            . "Unzip into the root of a static web server, including the nested directories. "
            . "Opening the files directly may not resolve root-relative links. This export contains the selected release’s HTML, "
            . "sitemap and verified bundled images and fonts. It does not include editable drafts, access rules, redirect configuration, "
            . "store or blog runtimes, mail, accounts, databases or customer records. Any links to other sites still require internet access. "
            . "Update canonical URLs and the sitemap if you serve these files at a different domain.\n";
        $archive = self::zip($files);

        // Do not return a completed archive after an authority or release-selection change.
        PaidAccessActor::requireCurrent($pdo, $actor, $customer, '');
        if (self::selection($pdo, $customer, $service) !== $before) {
            throw new DomainException('The published selection or website ownership changed.');
        }
        return ['filename' => 'sitecritter-published-' . substr($artifact['id'], 0, 12) . '.zip', 'bytes' => $archive];
    }

    /** @return array{id:string,version:int} */
    private static function selection(PDO $pdo, int $customer, int $service): array
    {
        $current = $pdo->prepare("SELECT d.selected_release_id, d.revision FROM services s
            JOIN customers c ON c.id = s.customer_id JOIN plans p ON p.id = s.plan_id
            JOIN websites w ON w.service_id = s.id JOIN website_redirect_drafts d ON d.website_id = w.id
            WHERE s.id = :service AND s.customer_id = :customer AND c.status = 'active'
            AND s.service_type = 'website_hosting' AND s.status = 'active' AND s.parent_hold_service_id IS NULL
            AND p.builder_enabled <> 0 AND w.builder_enrolled = 1
            AND (s.suspension_reason IS NULL OR s.suspension_reason = '') AND w.publish_status = 'published'");
        $current->execute(['service' => $service, 'customer' => $customer]);
        return self::selectionRow($current->fetch(PDO::FETCH_ASSOC));
    }

    /** @return array{id:string,version:int} */
    private static function selectionRow(mixed $selection): array
    {
        if (!is_array($selection) || !is_string($selection['selected_release_id'] ?? null)
            || preg_match('/\A[a-f0-9]{64}\z/D', $selection['selected_release_id']) !== 1) {
            throw new DomainException('There is no selected release for this owned website.');
        }
        $version = filter_var($selection['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($version)) {
            throw new DomainException('There is no valid published selection.');
        }
        return ['id' => $selection['selected_release_id'], 'version' => $version];
    }

    /** @return array<string,true> */
    private static function admittedPages(mixed $manifest): array
    {
        if (!is_array($manifest) || !isset($manifest['pages']) || !is_array($manifest['pages'])) {
            throw new RuntimeException('The published page inventory is not available.');
        }
        $pages = array_map(static function (mixed $page): string {
            if (!is_array($page) || !is_string($page['path'] ?? null)) {
                throw new RuntimeException('The published page inventory is not valid.');
            }
            return $page['path'] === '/' ? 'index.html' : substr($page['path'], 1) . '/index.html';
        }, $manifest['pages']);
        return array_fill_keys($pages, true);
    }

    /** @param array<string,string> $files */
    private static function assertStaticPage(string $html, array $files): void
    {
        $document = new DOMDocument();
        if ($html === '' || !$document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('A published HTML page could not be checked.');
        }

        foreach ($document->getElementsByTagName('*') as $element) {
            $tag = strtolower($element->tagName);
            if (in_array($tag, ['form', 'input', 'select', 'textarea', 'script', 'iframe', 'frame', 'embed', 'object', 'portal',
                'audio', 'video', 'track', 'source', 'base', 'svg'], true)
                || ($tag === 'meta' && $element->hasAttribute('http-equiv'))
                || ($tag === 'link' && strtolower($element->getAttribute('rel')) !== 'canonical')) {
                throw new RuntimeException('The selected release needs interactive services or unsupported embedded content.');
            }
            if ($tag === 'style') {
                self::assertLocalCss($element->textContent, $files);
            }
            foreach ($element->attributes as $attribute) {
                $name = strtolower($attribute->name);
                if (str_starts_with($name, 'on') || in_array($name, ['srcset', 'srcdoc', 'poster', 'background', 'action', 'formaction', 'ping', 'manifest', 'codebase'], true)) {
                    throw new RuntimeException('The selected release references unsupported dynamic content.');
                }
                if ($name === 'src' && ($tag !== 'img' || !str_starts_with($attribute->value, '/media/') || !self::bundledAsset($attribute->value, $files))) {
                    throw new RuntimeException('A displayed resource is not bundled in the selected release.');
                }
                if ($name === 'style') {
                    self::assertLocalCss($attribute->value, $files);
                }
                if ($name === 'href' && !self::allowedLink($attribute->value)) {
                    throw new RuntimeException('A published link is not supported by static export.');
                }
            }
        }
    }

    private static function allowedLink(string $href): bool
    {
        $href = trim($href);
        if (preg_match('~[\x00-\x20\x7f]~', $href) !== 0) {
            return false;
        }
        if (preg_match('~\A([a-z][a-z0-9+.-]*):~i', $href, $match) === 1) {
            return in_array(strtolower($match[1]), ['http', 'https', 'mailto', 'tel'], true);
        }
        return true;
    }

    /** @param array<string,string> $files */
    private static function assertLocalCss(string $css, array $files): void
    {
        if (str_contains($css, '\\') || preg_match('~@import|(?:https?\s*:)|(?:\bimage(?:-set)?\s*\()~i', $css) !== 0) {
            throw new RuntimeException('A stylesheet needs resources outside the release.');
        }
        $total = preg_match_all('~\burl\s*\(~i', $css);
        $parsed = preg_match_all('~\burl\s*\(\s*([^()]+?)\s*\)~i', $css, $matches, PREG_SET_ORDER);
        if ($total === false || $parsed !== $total) {
            throw new RuntimeException('A published stylesheet could not be checked.');
        }
        foreach ($matches as $match) {
            if (!self::bundledAsset(trim($match[1], "\"' \t\r\n"), $files)) {
                throw new RuntimeException('A stylesheet references a resource outside the release.');
            }
        }
    }

    /** @param array<string,string> $files */
    private static function bundledAsset(string $path, array $files): bool
    {
        return preg_match('~\A/(?:media/[a-f0-9]{64}\.(?:png|jpe?g|gif|webp)|fonts/[a-f0-9]{64}\.woff2)\z~D', $path) === 1
            && isset($files[substr($path, 1)]);
    }

    /** @param array<string,string> $files */
    private static function zip(array $files): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('ZIP export is not available.');
        }
        $path = tempnam(sys_get_temp_dir(), 'sc-static-export-');
        if ($path === false) {
            throw new RuntimeException('Could not prepare a temporary ZIP.');
        }
        $zip = new ZipArchive();
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open the temporary ZIP.');
            }
            try {
                ksort($files, SORT_STRING);
                foreach ($files as $name => $file) {
                    if (!$zip->addFromString($name, $file) || !$zip->setMtimeName($name, self::ARCHIVE_MTIME)) {
                        throw new RuntimeException('Could not assemble the complete website ZIP.');
                    }
                }
            } finally {
                if (!$zip->close()) {
                    throw new RuntimeException('Could not confirm the complete website ZIP.');
                }
            }
            $bytes = file_get_contents($path, false, null, 0, self::MAX_ARCHIVE_BYTES + 1);
            if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_ARCHIVE_BYTES) {
                throw new RuntimeException('The website ZIP could not be read within its size bound.');
            }
            return $bytes;
        } finally {
            unlink($path);
        }
    }
}
