<?php
declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;

/**
 * Imports a bounded plain-text description from a conventional HTML document's own head.
 *
 * @psalm-api Used by the native import worker's route-scoped projection.
 */
final class HtmlImportSeoDescriptions
{
    /** @var int libxml2 XML_ERR_ATTRIBUTE_REDEFINED. */
    private const REDEFINED_ATTRIBUTE = 42;

    /** @var array<string,string> */
    private array $descriptions = [];

    /** Returns false for offered metadata that requires manual review; missing metadata is normal. */
    public function take(string $route, string $html): bool
    {
        if ($html === '' || strlen($html) > 1048576 || preg_match('//u', $html) !== 1 || str_contains($html, "\0")) {
            return false;
        }
        $document = new DOMDocument();
        // NOIMPLIED prevents a body or top-level meta tag from being adopted into an invented head.
        // UTF-8 is verified before parse. Never enable external entities or a network parser.
        $previous = libxml_use_internal_errors(true);
        $priorErrors = count(libxml_get_errors());
        try {
            if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_HTML_NOIMPLIED)) {
                return false;
            }
            foreach (array_slice(libxml_get_errors(), $priorErrors) as $error) {
                // Recovery would pick one of two competing attributes; do not import that guess.
                if ($error->code === self::REDEFINED_ATTRIBUTE) { return false; }
            }
        } finally {
            if (!$previous) { libxml_clear_errors(); }
            libxml_use_internal_errors($previous);
        }

        $root = null;
        foreach ($document->childNodes as $node) {
            if (!$node instanceof DOMElement) { continue; }
            if ($root !== null || $node->tagName !== 'html') { return true; }
            $root = $node;
        }
        if ($root === null) { return true; }

        $head = null;
        $firstElement = true;
        foreach ($root->childNodes as $node) {
            if (!$node instanceof DOMElement) { continue; }
            if ($node->tagName === 'head') {
                if (!$firstElement) { return false; }
                $head = $node;
            }
            $firstElement = false;
        }
        if ($head === null) { return true; }

        $description = null;
        foreach ($head->childNodes as $node) {
            if (!$node instanceof DOMElement || $node->tagName !== 'meta'
                || strcasecmp(trim($node->getAttribute('name')), 'description') !== 0) {
                continue;
            }
            if ($description !== null) { return false; }
            $description = $node->getAttribute('content');
        }
        if ($description === null) { return true; }

        $text = trim(preg_replace('/[\p{Z}\t\r\n\f]+/u', ' ', $description) ?? '');
        if (preg_match('/\A[^\p{Cc}<>]{1,320}\z/uD', $text) !== 1) {
            return false;
        }
        $this->descriptions[$route] = $text;
        return true;
    }

    public function forRoute(string $route): ?string
    {
        return $this->descriptions[$route] ?? null;
    }
}
