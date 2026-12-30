<?php

declare(strict_types=1);

namespace App\Services;

/**
 * A paragraph is still plain text. Each marked run must quote the text at
 * its Unicode code point offset. Stale metadata must never link other words.
 *
 * @phpstan-type Run array{start:int, text:string, bold?:true, italic?:true, href?:string}
 */
final class BuilderInlineText
{
    public const MAX_RUNS = 64;

    /**
     * @return list<array{start:int, text:string, bold?:true, italic?:true, href?:string}>|null
     */
    public static function runs(string $body, mixed $raw): ?array
    {
        if (!is_array($raw) || !array_is_list($raw) || count($raw) > self::MAX_RUNS || strlen($body) > 16000) {
            return null;
        }
        $runs = [];
        $end = 0;
        $link = null;
        $hasLabel = false;
        $size = mb_strlen($body, 'UTF-8');
        foreach ($raw as $item) {
            if ($item instanceof \stdClass) {
                $item = (array) $item;
            }
            if (!is_array($item) || array_diff_key($item, ['start'=>1, 'text'=>1, 'bold'=>1, 'italic'=>1, 'href'=>1])) {
                return null;
            }
            $start = $item['start'] ?? null;
            $text = $item['text'] ?? null;
            if (!is_int($start) || $start < $end || $start >= $size || !is_string($text)
                || $text === '' || strlen($text) > strlen($body)) {
                return null;
            }
            $length = mb_strlen($text, 'UTF-8');
            if (mb_substr($body, $start, $length, 'UTF-8') !== $text) {
                return null;
            }
            $run = ['start'=>$start, 'text'=>$text];
            foreach (['bold', 'italic'] as $flag) {
                if (array_key_exists($flag, $item)) {
                    if ($item[$flag] !== true) {
                        return null;
                    }
                    $run[$flag] = true;
                }
            }
            if (array_key_exists('href', $item)) {
                $href = $item['href'];
                if (!is_string($href) || !self::destination($href)) {
                    return null;
                }
                $run['href'] = $href;
            }
            if (count($run) === 2) {
                return null;
            }
            // A single linked phrase can span several styled runs. Only
            // judge its accessible name once the whole phrase is known.
            $next = $run['href'] ?? null;
            if ($next !== $link || $start !== $end) {
                if ($link !== null && !$hasLabel) {
                    return null;
                }
                $link = $next;
                $hasLabel = false;
            }
            if ($link !== null && preg_match('/[^\p{Z}\p{C}]/u', $text) === 1) {
                $hasLabel = true;
            }
            $runs[] = $run;
            $end = $start + $length;
        }
        return $link !== null && !$hasLabel ? null : $runs;
    }

    private static function destination(string $href): bool
    {
        if ($href === '' || strlen($href) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $href) !== 0) {
            return false;
        }
        if ($href[0] === '/') {
            return !str_starts_with($href, '//');
        }
        if ($href[0] === '#') {
            return $href === '#contact' || BuilderBlockStack::sectionAnchor(substr($href, 1)) !== null;
        }
        if (preg_match('~^https?://~i', $href)) {
            return filter_var($href, FILTER_VALIDATE_URL) !== false && parse_url($href, PHP_URL_USER) === null;
        }
        if (preg_match('/\Atel:\+?[0-9]+\z/i', $href)) {
            return true;
        }
        // Match the Builder email picker: one recipient, optional subject
        // and body, no additional recipients or injected mail headers.
        if (!preg_match('/\Amailto:([^?#%&,;]+)(?:\?([^?#]+))?\z/i', $href, $match)
            || filter_var($match[1], FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $seen = [];
        foreach (isset($match[2]) ? explode('&', $match[2]) : [] as $pair) {
            if (!preg_match('/\A(subject|body)=(.*)\z/', $pair, $parts) || isset($seen[$parts[1]])) {
                return false;
            }
            $seen[$parts[1]] = true;
            $value = rawurldecode($parts[2]);
            if ($parts[1] === 'body') {
                $value = str_replace(["\r\n", "\n"], '', $value);
            }
            if (preg_match('/[\x00-\x1f\x7f]/u', $value) !== 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * Check the permitted path, fragment or scheme at the HTML boundary.
     * @psalm-taint-escape url_scheme
     */
    private static function escapedHref(string $href): string
    {
        return self::destination($href) ? htmlspecialchars($href, ENT_QUOTES, 'UTF-8') : '';
    }

    public static function render(string $body, mixed $raw): string
    {
        $runs = self::runs($body, $raw);
        if ($runs === null || $runs === []) {
            return self::plain($body);
        }
        $html = '';
        $end = 0;
        $open = null;
        foreach ($runs as $run) {
            $gap = $run['start'] - $end;
            $href = $run['href'] ?? null;
            // Keep a mixed-weight link a single stop in the visitor's tab order.
            if ($open !== null && ($gap || $open !== $href)) {
                $html .= '</a>';
                $open = null;
            }
            if ($gap) {
                $html .= self::plain(mb_substr($body, $end, $gap, 'UTF-8'));
            }
            if ($href !== null && $open === null) {
                $html .= '<a href="' . self::escapedHref($href) . '">';
                $open = $href;
            }
            $words = self::plain($run['text']);
            if (isset($run['italic'])) {
                $words = '<em>' . $words . '</em>';
            }
            $html .= isset($run['bold']) ? '<strong>' . $words . '</strong>' : $words;
            $end = $run['start'] + mb_strlen($run['text'], 'UTF-8');
        }
        return $html . ($open === null ? '' : '</a>') . self::plain(mb_substr($body, $end, null, 'UTF-8'));
    }

    private static function plain(string $text): string
    {
        return nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
    }
}
