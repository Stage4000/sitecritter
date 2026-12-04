<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DOMDocument;
use RuntimeException;

/** Copy referenced, owned uploads into the immutable release; never fetch remote URLs. */
final class BuilderReleaseAssets
{
    private const IMAGE_LIMIT = 2097152;
    public function __construct(private readonly Application $app) {}

    /** @param array{id:string,manifestJson:string,files:array<string,string>} $artifact
     * @param array<mixed> $context
     * @return array{id:string,manifestJson:string,files:array<string,string>}
     */
    public function snapshot(array $artifact, array $context): array
    {
        $assets = [];
        foreach ($context['website']['assets'] as $asset) { $assets[$asset['public_path']] = $asset; }
        foreach ($artifact['files'] as $file => $html) {
            if (!str_ends_with($file, '.html')) { continue; }
            $document = new DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach ($document->getElementsByTagName('img') as $image) {
                $source = $image->getAttribute('src');
                $path = parse_url($source, PHP_URL_PATH);
                if (!is_string($path) || !str_starts_with($path, '/uploads/')) { continue; }
                $host = parse_url($source, PHP_URL_HOST);
                if ($host !== null && $host !== parse_url((string) $this->app->config('url'), PHP_URL_HOST)) {
                    throw new RuntimeException('A referenced upload has a foreign origin.');
                }
                $asset = $assets[$path] ?? null;
                $service = (int) $context['service']['id'];
                $prefix = '/uploads/service-' . $service . '/';
                if (!is_array($asset) || (int) $asset['website_id'] !== (int) $context['website']['id']
                    || !str_starts_with($path, $prefix) || !preg_match('/\A[a-zA-Z0-9_-]+\.(?:png|jpe?g|gif|webp)\z/D', substr($path, strlen($prefix)))) {
                    throw new RuntimeException('A referenced upload does not belong to this website.');
                }
                $name = substr($path, strlen($prefix));
                $bytes = $this->read($service, $name);
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!BlogReleaseMedia::validImage($bytes, $extension === 'jpeg' ? 'jpg' : $extension)) {
                    throw new RuntimeException('A referenced upload is not a readable image.');
                }
                $relative = 'media/' . hash('sha256', $bytes) . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $artifact['files'][$relative] = $bytes;
                $artifact['files'][$file] = str_replace(htmlspecialchars($source, ENT_QUOTES, 'UTF-8'), '/' . $relative, $artifact['files'][$file]);
            }
        }
        $manifest = json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        ksort($artifact['files'], SORT_STRING);
        $manifest['files'] = [];
        $total = 0;
        foreach ($artifact['files'] as $file => $bytes) {
            $total += strlen($bytes);
            $manifest['files'][$file] = ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        }
        if ($total > 6291456) { throw new RuntimeException('The release exceeds the six-megabyte snapshot limit.'); }
        $artifact['manifestJson'] = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $artifact['id'] = hash('sha256', $artifact['manifestJson']);
        return $artifact;
    }

    /** The configured root may be deployment-managed; its service directories and files must remain canonical. */
    private function read(int $service, string $name): string
    {
        $unsafe = 'A referenced upload cannot be safely snapshotted.';
        $configured = rtrim(str_replace('\\', '/', (string) $this->app->config('paths.uploads')), '/');
        clearstatcache(true);
        $root = $configured === '' ? false : realpath($configured);
        if ($root === false || $root === DIRECTORY_SEPARATOR) {
            throw new RuntimeException($unsafe);
        }
        $directory = $root . '/service-' . $service;
        $disk = $directory . '/' . $name;
        $rootStat = @lstat($root);
        $directoryStat = @lstat($directory);
        $leafStat = @lstat($disk);
        if ($rootStat === false || $directoryStat === false || $leafStat === false
            || ($rootStat['mode'] & 0170000) !== 0040000 || ($directoryStat['mode'] & 0170000) !== 0040000
            || ($leafStat['mode'] & 0170000) !== 0100000 || realpath($root) !== $root
            || realpath($directory) !== $directory || realpath($disk) !== $disk) {
            throw new RuntimeException($unsafe);
        }
        if ($leafStat['size'] < 1 || $leafStat['size'] > self::IMAGE_LIMIT) {
            throw new RuntimeException('A referenced upload is not a readable image.');
        }
        $handle = @fopen($disk, 'rb');
        if ($handle === false) {
            throw new RuntimeException($unsafe);
        }
        try {
            $opened = fstat($handle);
            if ($opened === false || ($opened['mode'] & 0170000) !== 0100000) {
                throw new RuntimeException($unsafe);
            }
            foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $field) {
                if ($opened[$field] !== $leafStat[$field]) {
                    throw new RuntimeException($unsafe);
                }
            }
            $bytes = @stream_get_contents($handle, self::IMAGE_LIMIT + 1);
            $finished = fstat($handle);
            clearstatcache(true);
            $rootAfter = @lstat($root);
            $directoryAfter = @lstat($directory);
            $leafAfter = @lstat($disk);
            if (!is_string($bytes) || strlen($bytes) !== $leafStat['size'] || $finished === false
                || $rootAfter === false || $directoryAfter === false || $leafAfter === false
                || realpath($configured) !== $root || realpath($root) !== $root
                || realpath($directory) !== $directory || realpath($disk) !== $disk) {
                throw new RuntimeException($unsafe);
            }
            foreach (['dev', 'ino', 'mode'] as $field) {
                if ($rootAfter[$field] !== $rootStat[$field] || $directoryAfter[$field] !== $directoryStat[$field]) {
                    throw new RuntimeException($unsafe);
                }
            }
            foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $field) {
                if ($finished[$field] !== $leafStat[$field] || $leafAfter[$field] !== $leafStat[$field]) {
                    throw new RuntimeException($unsafe);
                }
            }
        } finally {
            fclose($handle);
        }
        return $bytes;
    }

    /** @param array<mixed> $artifact */
    public static function verify(array $artifact): void
    {
        if (!is_string($artifact['id'] ?? null) || !is_string($artifact['manifestJson'] ?? null)
            || !hash_equals(hash('sha256', $artifact['manifestJson']), $artifact['id']) || !is_array($artifact['files'] ?? null)) {
            throw new RuntimeException('Release checksum mismatch.');
        }
        try { $manifest = json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new RuntimeException('Release manifest is invalid.', 0, $error); }
        if (!is_array($manifest) || ($manifest['format'] ?? null) !== 1 || !is_array($manifest['files'] ?? null)
            || !is_array($manifest['site'] ?? null) || !is_array($manifest['pages'] ?? null) || !array_is_list($manifest['pages'])
            || !is_array($manifest['redirects'] ?? null) || !array_is_list($manifest['redirects'])
            || count($manifest['pages']) < 1 || count($manifest['pages']) > 100 || count($manifest['redirects']) > 20
            || array_keys($artifact['files']) !== array_keys($manifest['files'])) { throw new RuntimeException('Release inventory mismatch.'); }
        self::approvedAppearance($manifest);
        $paths = [];
        $destinations = [];
        foreach ($manifest['pages'] as $page) {
            if (!is_array($page) || !is_int($page['page_id'] ?? null) || !is_int($page['revision_id'] ?? null)
                || $page['page_id'] < 1 || $page['revision_id'] < 1 || !is_string($page['path'] ?? null)
                || BuilderLinkReview::pagePath($page['path']) !== $page['path'] || isset($paths[$page['path']])) { throw new RuntimeException('Release page binding is invalid.'); }
            $paths[$page['path']] = true;
            $destinations[$page['path'] === '/' ? '/' : $page['path'] . '/'] = true;
        }
        $sources = [];
        foreach ($manifest['redirects'] as $rule) {
            if (!is_array($rule) || !is_string($rule['from'] ?? null) || !is_string($rule['to'] ?? null)
                || $rule['from'] === '/' || BuilderLinkReview::pagePath($rule['from']) !== $rule['from']
                || isset($paths[$rule['from']]) || isset($sources[$rule['from']])
                || !isset($destinations[$rule['to']])) { throw new RuntimeException('Release redirect binding is invalid.'); }
            $sources[$rule['from']] = true;
        }
        $total = 0;
        foreach ($artifact['files'] as $file => $bytes) {
            if (!is_string($bytes) || !preg_match('~\A(?:(?:[a-z0-9_-]+/)*index\.html|sitemap\.xml|media/[a-f0-9]{64}\.(?:png|jpe?g|gif|webp))\z~D', $file)
                || $manifest['files'][$file] !== ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)]) {
                throw new RuntimeException('Release file checksum or path mismatch.');
            }
            $total += strlen($bytes);
        }
        if ($total > 6291456) { throw new RuntimeException('Release inventory exceeds its size bound.'); }
    }

    /**
     * Read the site-wide appearance from a verified Builder manifest.
     * @param array<mixed> $manifest
     * @return array{name:string,accent:string,footer_text:string}|null
     */
    public static function approvedAppearance(array $manifest): ?array
    {
        if (!array_key_exists('appearance', $manifest)) {
            return null;
        }
        $appearance = $manifest['appearance'];
        $accent = is_array($appearance) ? BuilderSiteSettings::accentColor($appearance['accent'] ?? null) : null;
        if (!is_array($appearance) || count($appearance) !== 3 || $accent === null
            || !is_string($appearance['name'] ?? null) || !is_string($appearance['footer_text'] ?? null)) {
            throw new RuntimeException('Release website appearance is invalid.');
        }
        return ['name' => $appearance['name'], 'accent' => $accent, 'footer_text' => $appearance['footer_text']];
    }
}
