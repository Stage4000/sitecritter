<?php
declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use RuntimeException;
use ZipArchive;

final class HtmlImportArchive
{
    /** @var int */
    private const MAX_ENTRIES = 1000;
    /** @var int */
    private const MAX_PAGES = 100;
    /** @var int */
    private const MAX_FILE_BYTES = 1048576;
    /** @var int */
    private const MAX_TOTAL_BYTES = 8388608;

    /**
     * @return array{entries: list<array{index:int,name:string,size:int,extension:string}>, routes: array<int,string>}
     */
    public static function inspect(ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('The ZIP contains more than 1,000 files and folders.');
        }

        $entries = [];
        $html = [];
        $total = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            ['name' => $name, 'size' => $size] = self::entryMetadata($zip->statIndex($index));
            if (strlen($name) > 512 || preg_match('~[\\x00-\\x1f\\x7f\\\\\\\\:]|^/|//|(?:^|/)\\.\\.?(?:/|$)~', $name) !== 0) {
                throw new RuntimeException('The ZIP contains an unsafe file path.');
            }

            if (str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/')) {
                continue;
            }
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($extension, ['html', 'htm', 'json'], true)) {
                continue;
            }

            $total += $size;
            if ($size < 0 || $size > self::MAX_FILE_BYTES || $total > self::MAX_TOTAL_BYTES || count($entries) >= self::MAX_PAGES) {
                throw new RuntimeException('Import up to 100 HTML or JSON files, at 1 MB each and 8 MB total.');
            }
            $entries[] = compact('index', 'name', 'size', 'extension');

            if ($extension !== 'json') {
                $html[$index] = $name;
            }
        }

        return ['entries' => $entries, 'routes' => self::routes($html)];
    }

    /** @return array{name:string,size:int} */
    private static function entryMetadata(mixed $file): array
    {
        if (!is_array($file) || !isset($file['name'], $file['size']) || !is_string($file['name']) || !is_int($file['size'])) {
            throw new RuntimeException('Unable to read a ZIP file entry.');
        }

        return ['name' => $file['name'], 'size' => $file['size']];
    }

    /**
     * @param array<int,string> $html
     * @return array<int,string>
     */
    private static function routes(array $html): array
    {
        if ($html === []) {
            return [];
        }

        $first = reset($html);
        $wrapper = explode('/', $first, 2)[0] . '/';
        $wrapped = true;
        $wrappedIndex = false;
        foreach ($html as $name) {
            $wrapped = $wrapped && str_starts_with($name, $wrapper);
            $wrappedIndex = $wrappedIndex || preg_match('~^index\\.html?$~iD', substr($name, strlen($wrapper))) === 1;
        }
        $prefix = $wrapped && $wrappedIndex ? strlen($wrapper) : 0;

        $routes = [];
        $seen = [];
        foreach ($html as $index => $name) {
            $path = strtolower(substr($name, $prefix));
            if (preg_match('~^(?:[a-z0-9]+(?:-[a-z0-9]+)*/)*[a-z0-9]+(?:-[a-z0-9]+)*\\.html?$~D', $path) !== 1) {
                throw new RuntimeException('ZIP page names must use letters, digits, and single hyphens between words.');
            }
            $slug = '/' . substr($path, 0, (int) strrpos($path, '.'));
            $nested = preg_replace('~/index$~D', '', $slug);
            $slug = $nested === null || $nested === '' ? '/' : $nested;
            if (strlen($slug) > 190) {
                throw new RuntimeException('A ZIP page route exceeds 190 characters.');
            }
            if (isset($seen[$slug])) {
                throw new RuntimeException('More than one ZIP page maps to the same Builder route: ' . $slug);
            }
            $routes[$index] = $slug;
            $seen[$slug] = true;
        }

        if (!isset($seen['/'])) {
            throw new RuntimeException('An HTML ZIP needs index.html or index.htm at its root, or inside one common export folder.');
        }

        return $routes;
    }

    /** @return array{text:string,button:array{label:string,url:string}|null,review:list<string>} */
    public static function editablePage(string $html, HtmlImportLinkRoutes $routes, string $sourceFile, string $sourceRoute, int $limit): array
    {
        $empty = ['text' => '', 'button' => null, 'review' => []];
        if ($html === '') {
            return $empty;
        }

        $document = new DOMDocument();
        $encoded = preg_match('//u', $html) === 1 ? '<?xml encoding="UTF-8">' . $html : $html;
        if (!$document->loadHTML($encoded, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return $empty;
        }

        // Relative links in a document with a base URL are not trustworthy
        // as archive-relative links. Preserve only reviewed paths in the report.
        $localBase = $document->getElementsByTagName('base')->length === 0;
        $button = null;
        $samples = [];
        $count = 0;
        foreach ($document->getElementsByTagName('a') as $link) {
            if (++$count > 256) {
                break;
            }
            $href = trim($link->getAttribute('href'));
            if ($button === null && $localBase) {
                $target = $routes->target($sourceFile, $href);
                $label = trim(preg_replace('/[\p{C}\s]+/u', ' ', $link->textContent) ?? '');
                if ($target !== null && $target !== $sourceRoute && $label !== '' && mb_strlen($label) <= 80) {
                    $button = ['label' => $label, 'url' => $target];
                    continue;
                }
            }
            if (count($samples) >= $limit || str_starts_with($href, '//')) {
                continue;
            }
            $path = explode('#', explode('?', $href, 2)[0], 2)[0];
            if ($path === '' || strlen($path) > 190 || preg_match('~^[a-zA-Z0-9./_-]+$~D', $path) !== 1) {
                continue;
            }
            $samples[$path] = $path;
        }

        $text = '';
        self::collectCopy($document->getElementsByTagName('body')->item(0) ?? $document, $text);
        $text = preg_replace('/ +/', ' ', $text) ?? '';
        $text = preg_replace('/ *\n[ \n]*/', "\n\n", $text) ?? '';
        return ['text' => trim($text), 'button' => $button, 'review' => array_values($samples)];
    }

    private static function collectCopy(DOMNode $node, string &$text): void
    {
        if ($node instanceof DOMText) {
            $text .= preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $node->data) ?? '';
            return;
        }
        $tag = $node instanceof DOMElement ? $node->tagName : '';
        if (in_array($tag, ['head', 'script', 'style', 'template', 'noscript', 'form', 'iframe', 'object', 'svg'], true)
            || $node instanceof DOMElement && $node->hasAttribute('hidden')) {
            return;
        }
        $boundary = in_array($tag, ['address', 'article', 'aside', 'blockquote', 'br', 'dd', 'div', 'dl', 'dt', 'figcaption',
            'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'li', 'main', 'p', 'pre', 'section', 'td', 'th', 'tr'], true);
        if ($boundary) { $text .= "\n"; }
        foreach ($node->childNodes as $child) { self::collectCopy($child, $text); }
        if ($boundary) { $text .= "\n"; }
    }
}
