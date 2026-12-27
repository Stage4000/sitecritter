<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DOMDocument;
use RuntimeException;

/** Capture owned uploads and pinned library illustrations; never fetch remote URLs. */
final class BuilderReleaseAssets
{
    private const SNAPSHOT_LIMIT = 6291456;
    private const IMAGE_LIMIT = 2097152;
    private const MAX_UPLOAD_ENTRIES = 16384;

    /** @var array{directory:string,dev:int,ino:int,paths:array<string,string>}|null */
    private ?array $directoryIndex = null;

    public function __construct(private readonly Application $app) {}

    /** @param array{id:string,manifestJson:string,files:array<string,string>} $artifact
     * @param array<mixed> $context
     * @return array{id:string,manifestJson:string,files:array<string,string>}
     */
    public function snapshot(array $artifact, array $context): array
    {
        $this->directoryIndex = null;
        $assets = self::uploadOwners($context['website'] ?? null);
        $service = self::recordId($context['service'] ?? null);
        $website = self::recordId($context['website'] ?? null);
        $manifest = json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || ($manifest['format'] ?? null) !== 1) {
            throw new RuntimeException('Release manifest is invalid.');
        }
        $cards = BuilderReleaseShareCards::forPages($context['website'] ?? null, $service, $manifest);
        $platform = rtrim((string) $this->app->config('url'), '/');
        foreach ($artifact['files'] as $file => $html) {
            if (!str_ends_with($file, '.html')) { continue; }
            $replacements = [];
            $images = self::imageSources($html);
            $document = self::readDocument($html);
            $expectedSources = self::documentSources($document);
            if (array_column($images, 'source') !== $expectedSources) {
                throw new RuntimeException('Release image attributes could not be safely matched.');
            }
            foreach ($images as $index => $image) {
                $source = $image['source'];
                $path = parse_url($source, PHP_URL_PATH);
                // Match the exact local path or the renderer's exact platform URL, never an alias.
                $library = $platform !== '' && str_starts_with($source, $platform . '/')
                    ? substr($source, strlen($platform)) : $source;
                if (BuilderLibraryMedia::known($library)) {
                    $bytes = BuilderLibraryMedia::read($library);
                    $relative = 'media/' . hash('sha256', $bytes) . '.webp';
                    $artifact['files'][$relative] = $bytes;
                    $replacements[] = ['offset' => $image['offset'], 'length' => $image['length'], 'value' => '/' . $relative];
                    $expectedSources[$index] = '/' . $relative;
                    continue;
                }
                if (is_string($path) && BuilderPrivateProjectMedia::privatePath($path)) {
                    if ($source !== $path && ($platform === '' || $source !== $platform . $path)) {
                        throw new RuntimeException('A private project picture does not match its checked website.');
                    }
                    if ($service === null || $website === null) {
                        throw new RuntimeException('A private project picture needs a verified checked website.');
                    }
                    try {
                        $privateId = BuilderPrivateProjectMedia::idAt($path,$service);
                        $media = (new BuilderPrivateProjectMedia($this->app))->read($website,$privateId);
                    } catch (\DomainException) {
                        throw new RuntimeException('A private project picture could not be verified for this release.');
                    }
                    $relative = 'media/' . $media['digest'] . '.' . $media['extension'];
                    $artifact['files'][$relative] = $media['bytes'];
                    $replacements[] = ['offset'=>$image['offset'],'length'=>$image['length'],'value'=>'/' . $relative];
                    $expectedSources[$index] = '/' . $relative;
                    continue;
                }
                if (!is_string($path) || !str_starts_with($path, '/uploads/')) { continue; }
                $host = parse_url($source, PHP_URL_HOST);
                if ($host !== null && $host !== parse_url((string) $this->app->config('url'), PHP_URL_HOST)) {
                    throw new RuntimeException('A referenced upload has a foreign origin.');
                }
                if ($service === null || $website === null) {
                    throw new RuntimeException('A referenced upload needs a verified checked website.');
                }
                $prefix = '/uploads/service-' . $service . '/';
                if (($assets[$path] ?? null) !== $website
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
                $replacements[] = ['offset' => $image['offset'], 'length' => $image['length'], 'value' => '/' . $relative];
                $expectedSources[$index] = '/' . $relative;
            }
            // Reverse offsets refer to the original HTML. Never rewrite authored
            // prose, alternative text, links, comments or script contents.
            foreach (array_reverse($replacements) as $replacement) {
                $html = substr_replace($html, $replacement['value'], $replacement['offset'], $replacement['length']);
            }
            if (isset($cards[$file])) {
                $html = $cards[$file]->decorate($html, $document, array_values($expectedSources), $platform);
            }
            unset($document);
            $actualSources = self::documentSources(self::readDocument($html));
            // Compare fixed-size digests of the ordered, exact attribute lists.
            if (!hash_equals(hash('sha256', serialize($expectedSources), true), hash('sha256', serialize($actualSources), true))) {
                throw new RuntimeException('Release image attributes changed unexpectedly.');
            }
            $artifact['files'][$file] = $html;
        }
        ksort($artifact['files'], SORT_STRING);
        $manifest['files'] = [];
        $total = 0;
        foreach ($artifact['files'] as $file => $bytes) {
            $total += strlen($bytes);
            $manifest['files'][$file] = ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        }
        if ($total > self::SNAPSHOT_LIMIT) {
            // Round up so a replacement that saves the suggested number of
            // decimal kilobytes covers the current excess, including page files.
            $kilobytes = intdiv($total - self::SNAPSHOT_LIMIT + 999, 1000);
            throw new RuntimeException(
                'The release exceeds the six-megabyte snapshot limit. Reduce the total by at least '
                . number_format($kilobytes) . ' KB. Replace a large photo with a smaller file everywhere it appears. '
                . 'Cropping alone keeps the original file size. Save your changes and recheck the saved pages.'
            );
        }
        $artifact['manifestJson'] = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $artifact['id'] = hash('sha256', $artifact['manifestJson']);
        return $artifact;
    }

    private static function recordId(mixed $record): ?int
    {
        return is_array($record) ? CustomerSupportGrants::id($record['id'] ?? null) : null;
    }

    /** @return array<string,int> */
    private static function uploadOwners(mixed $website): array
    {
        $records = is_array($website) ? ($website['assets'] ?? []) : [];
        if (!is_array($records)) {
            throw new RuntimeException('The saved website upload inventory is invalid.');
        }
        $owners = [];
        foreach (array_keys($records) as $key) {
            $reference = self::uploadReference($records[$key] ?? null);
            if ($reference === null) {
                continue;
            }
            if (isset($owners[$reference['path']]) && $owners[$reference['path']] !== $reference['owner']) {
                throw new RuntimeException('The saved website upload inventory is invalid.');
            }
            $owners[$reference['path']] = $reference['owner'];
        }
        return $owners;
    }

    /** @return array{path:string,owner:int}|null */
    private static function uploadReference(mixed $record): ?array
    {
        if (!is_array($record) || !is_string($record['public_path'] ?? null)) {
            throw new RuntimeException('The saved website upload inventory is invalid.');
        }
        $path = $record['public_path'];
        if (!str_starts_with($path, '/uploads/')) {
            return null;
        }
        $owner = CustomerSupportGrants::id($record['website_id'] ?? null);
        if ($owner === null) {
            throw new RuntimeException('The saved website upload inventory is invalid.');
        }
        return ['path' => $path, 'owner' => $owner];
    }

    private static function readDocument(string $html): DOMDocument
    {
        $document = new DOMDocument();
        if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('Release image attributes could not be safely read.');
        }
        return $document;
    }

    /** DOM parsing remains the authority. The byte tokenizer must agree with it.
     * @return list<string> */
    private static function documentSources(DOMDocument $document): array
    {
        $sources = [];
        foreach ($document->getElementsByTagName('img') as $image) {
            if ($image->hasAttribute('src')) { $sources[] = $image->getAttribute('src'); }
        }
        return $sources;
    }

    /**
     * Locate source-value bytes without reserializing the Builder's generated HTML.
     * Attributes are tokenized before looking for src: quoted values may themselves
     * contain tag-looking text, and only the first duplicate attribute is active.
     * @return list<array{source:string,offset:int,length:int}>
     */
    private static function imageSources(string $html): array
    {
        $images = [];
        $length = strlen($html);
        $cursor = 0;
        $space = " \t\r\n\f";
        while (($opening = strpos($html, '<', $cursor)) !== false) {
            if (substr($html, $opening, 4) === '<!--') {
                // Abrupt empty-comment endings are parsed differently by
                // libxml and browsers; do not accept an ambiguous image tree.
                if (substr($html, $opening, 5) === '<!-->' || substr($html, $opening, 6) === '<!--->') {
                    throw new RuntimeException('Release HTML attributes could not be safely read.');
                }
                // HTML also accepts --!> as a comment terminator.
                $normal = strpos($html, '-->', $opening + 4);
                $bang = strpos($html, '--!>', $opening + 4);
                $end = $normal === false ? $bang : ($bang === false ? $normal : min($normal, $bang));
                if ($end === false) { break; }
                $cursor = $end + (substr($html, $end, 4) === '--!>' ? 4 : 3);
                continue;
            }
            if (substr($html, $opening, 2) === '<!' || substr($html, $opening, 2) === '<?') {
                $cursor = $opening + 2;
                $quote = '';
                while ($cursor < $length) {
                    $char = $html[$cursor++];
                    if ($quote !== '') { if ($char === $quote) { $quote = ''; } }
                    elseif ($char === '"' || $char === "'") { $quote = $char; }
                    elseif ($char === '>') { break; }
                }
                continue;
            }
            if (preg_match('~\G<(/?)([a-z][a-z0-9:-]*)(?=[\s/>])~i', $html, $tag, 0, $opening) !== 1) {
                $cursor = $opening + 1;
                continue;
            }
            $name = strtolower($tag[2]);
            $closing = $tag[1] === '/';
            $cursor = $opening + strlen($tag[0]);
            $source = null;
            $seenSource = false;
            while ($cursor < $length && $html[$cursor] !== '>') {
                $cursor += strspn($html, $space . '/', $cursor);
                if ($cursor >= $length || $html[$cursor] === '>') { break; }
                $start = $cursor;
                $cursor += strcspn($html, $space . '/=>', $cursor);
                if ($cursor === $start) { throw new RuntimeException('Release HTML attributes could not be safely read.'); }
                $attribute = strtolower(substr($html, $start, $cursor - $start));
                $cursor += strspn($html, $space, $cursor);
                $offset = $cursor;
                $size = 0;
                if ($cursor < $length && $html[$cursor] === '=') {
                    $cursor++;
                    $cursor += strspn($html, $space, $cursor);
                    $quote = $cursor < $length && ($html[$cursor] === '"' || $html[$cursor] === "'") ? $html[$cursor++] : '';
                    $offset = $cursor;
                    if ($quote !== '') {
                        $end = strpos($html, $quote, $cursor);
                        if ($end === false) { throw new RuntimeException('Release HTML attributes could not be safely read.'); }
                        $size = $end - $cursor;
                        $cursor = $end + 1;
                    } else {
                        $size = strcspn($html, $space . '>', $cursor);
                        $cursor += $size;
                    }
                }
                if ($attribute === 'src' && !$seenSource) {
                    $seenSource = true;
                    $source = ['source' => html_entity_decode(substr($html, $offset, $size), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'offset' => $offset, 'length' => $size];
                }
            }
            if ($cursor >= $length) { throw new RuntimeException('Release HTML attributes could not be safely read.'); }
            $cursor++;
            if ($closing) { continue; }
            if ($name === 'img' && $source !== null) { $images[] = $source; }
            if ($name === 'plaintext') { break; }
            if (in_array($name, ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes'], true)) {
                if (preg_match('~</' . $name . '(?=[\s/>])~i', $html, $endTag, PREG_OFFSET_CAPTURE, $cursor) !== 1) { break; }
                $cursor = $endTag[0][1];
            }
        }
        return $images;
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
        $rootStat = @lstat($root);
        $directoryStat = @lstat($directory);
        if ($rootStat === false || $directoryStat === false
            || ($rootStat['mode'] & 0170000) !== 0040000 || ($directoryStat['mode'] & 0170000) !== 0040000
            || realpath($root) !== $root || realpath($directory) !== $directory) {
            throw new RuntimeException($unsafe);
        }
        $disk = $this->ownedDiskEntry($directory, $directoryStat['dev'], $directoryStat['ino'], $name);
        $leafStat = $disk === null ? false : @lstat($disk);
        if ($disk === null || $leafStat === false || ($leafStat['mode'] & 0170000) !== 0100000
            || $leafStat['nlink'] !== 1 || realpath($disk) !== $disk) {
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
            foreach (['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'] as $field) {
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
            foreach (['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'] as $field) {
                if ($finished[$field] !== $leafStat[$field] || $leafAfter[$field] !== $leafStat[$field]) {
                    throw new RuntimeException($unsafe);
                }
            }
        } finally {
            fclose($handle);
        }
        return $bytes;
    }

    private function ownedDiskEntry(string $directory, int $device, int $inode, string $name): ?string
    {
        $index = $this->directoryIndex;
        if ($index === null || $index['directory'] !== $directory || $index['dev'] !== $device || $index['ino'] !== $inode) {
            $paths = [];
            $examined = 0;
            try {
                $entries = new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO);
                /** @var \SplFileInfo $entry */
                foreach ($entries as $entry) {
                    if (++$examined > self::MAX_UPLOAD_ENTRIES) {
                        return null;
                    }
                    $entryName = $entry->getFilename();
                    if (preg_match('/\A[A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp)\z/iD', $entryName) === 1) {
                        $paths[$entryName] = $entry->getPathname();
                    }
                }
            } catch (\UnexpectedValueException) {
                return null;
            }
            $index = ['directory' => $directory, 'dev' => $device, 'ino' => $inode, 'paths' => $paths];
            $this->directoryIndex = $index;
        }

        // The saved basename selects a real entry, never a path for the stream opener.
        return $index['paths'][$name] ?? null;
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
        $hasFont = false;
        $hasNotice = false;
        foreach ($artifact['files'] as $file => $bytes) {
            if (!is_string($file)) {
                throw new RuntimeException('Release file checksum or path mismatch.');
            }
            $fontType = BuilderReleaseFontFiles::contentType($file);
            if ($fontType !== null) {
                $hasFont = $hasFont || $fontType === 'font/woff2';
                $hasNotice = $hasNotice || $fontType === 'text/plain; charset=UTF-8';
            }
            if (!is_string($bytes) || ($fontType !== null
                ? !BuilderReleaseFontFiles::isValid($file, $bytes)
                : !preg_match('~\A(?:(?:[a-z0-9_-]+/)*index\.html|sitemap\.xml|media/[a-f0-9]{64}\.(?:png|jpe?g|gif|webp))\z~D', $file))
                || !self::inventoryEntryMatches($manifest['files'][$file] ?? null, $bytes)) {
                throw new RuntimeException('Release file checksum or path mismatch.');
            }
            $total += strlen($bytes);
        }
        if ($hasFont !== $hasNotice) { throw new RuntimeException('Release font inventory lacks its matching notices or faces.'); }
        if ($total > self::SNAPSHOT_LIMIT) { throw new RuntimeException('Release inventory exceeds its size bound.'); }
    }

    private static function inventoryEntryMatches(mixed $entry, string $bytes): bool
    {
        return is_array($entry) && array_keys($entry) === ['size', 'sha256']
            && $entry['size'] === strlen($bytes)
            && is_string($entry['sha256'])
            && hash_equals(hash('sha256', $bytes), $entry['sha256']);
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
