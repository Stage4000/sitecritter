<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\HtmlText;

/** Original uses the page titles and order directly, without a saved menu design. */
final class BuilderDefaultHeader
{
    /** @param array<mixed> $pages
     *  @param array<mixed> $page */
    public static function html(string $site, array $pages, array $page, string $language, string $sampleHome): string
    {
        $current = $sampleHome === ''
            ? BuilderPageNavigation::href($page['slug'] ?? null)
            : BuilderPageNavigation::previewHref($sampleHome, $page['id'] ?? null);
        $anchors = [];
        $length = 0;
        foreach ($pages as $candidate) {
            if (!is_array($candidate) || !BuilderPageNavigation::visible($candidate)) {
                continue;
            }
            $href = $sampleHome === ''
                ? BuilderPageNavigation::href($candidate['slug'] ?? null)
                : BuilderPageNavigation::previewHref($sampleHome, $candidate['previewPageId'] ?? null);
            $title = $candidate['title'] ?? null;
            if ($href === null || !is_string($title) || trim($title) === '') {
                continue;
            }
            $active = $current !== null && rtrim($current, '/') === rtrim($href, '/') ? ' aria-current="page"' : '';
            $anchors[] = '<a href="' . HtmlText::escape($href) . '"' . $active . '>' . HtmlText::escape($title) . '</a>';
            $length += mb_strlen($title, 'UTF-8');
        }

        // A short pair of destinations can stay directly reachable on phones.
        // Count only public labels, before escaping, so hidden pages don't affect the layout.
        $count = count($anchors);
        $links = implode('', $anchors);
        $navigation = $count > 2 || $length > 32
            ? BuilderHeaderRenderer::disclosure(BuilderHeaderRenderer::menuLabel($language), $links)
            : ($count === 0 ? '' : '<div class="links">' . $links . '</div>');
        $classes = $count > 6 || $length > 64 ? 'sc-original sc-directory' : 'sc-original';
        $brand = HtmlText::escape($site);
        $home = $sampleHome === '' ? '/' : HtmlText::escape($sampleHome);

        return <<<HTML
    <header class="{$classes}">
        <div class="shell">
            <nav>
                <a class="brand" href="{$home}">{$brand}</a>
                {$navigation}
            </nav>
        </div>
    </header>
HTML;
    }

    public static function styles(): string
    {
        return <<<'CSS'
        .sc-original nav { padding-block:.7rem; gap:.4rem 1rem; }
        .sc-original :is(a,summary) {
            display:flex; align-items:center; min-height:44px; min-width:min(44px,100%); max-width:100%; line-height:1.35;
        }
        .sc-original :focus-visible { outline:2px solid currentColor; outline-offset:3px; }
        .sc-original .brand { font-size:1.15rem; letter-spacing:-.025em; }
        .sc-original .links { max-width:100%; gap:.2rem 1.35rem; }
        /* The inline row needs the full tap width during intrinsic sizing.
           A percentage minimum can resolve to zero until after the row wraps. */
        .sc-original .links a { min-width:44px; font-weight:600; }
        .sc-original .links a:is([aria-current],:hover) {
            text-decoration:underline; text-underline-offset:.32em; text-decoration-thickness:2px;
        }
        .sc-original .links [aria-current] { color:inherit; }
        .sc-original details { display:none; max-width:100%; margin-inline-start:auto; }
        .sc-original summary {
            cursor:pointer; gap:.65em; list-style:none; padding:.5em .85em; border-radius:2em;
            font-size:.925rem; font-weight:600; border:1px solid currentColor;
        }
        .sc-original summary::-webkit-details-marker { display:none; }
        .sc-original summary::after { content:""; flex:none; width:1em; height:.5em; border-block:2px solid; }
        .sc-original details[open] summary::after { height:0; border-bottom:0; }
        .sc-directory details { display:block; }
        .sc-directory details:not([open]) + .links { display:none; }
        .sc-original details[open] + .links {
            width:100%; display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,13rem),1fr));
            gap:.2rem .75rem; padding-top:.55rem; border-top:1px solid #94a3b866;
        }
        .sc-original details[open] + .links a { padding:.6em .7em; border-radius:.45rem; }
        .sc-original details[open] + .links a:is(:hover,[aria-current],:focus-visible) { background:#94a3b81f; }
        /* Restore the inline row after rotating with the phone menu open. */
        @media (width > 48rem) {
            .sc-original:not(.sc-directory) details[open] + .links {
                display:flex; width:auto; gap:.2rem 1.35rem; padding:0; border:0;
            }
            .sc-original:not(.sc-directory) details[open] + .links a { padding:0; background:none; }
        }
        @media (max-width:48rem) {
            .sc-original nav { gap:.4rem .65rem; }
            .sc-original nav .brand { flex:1 1 7rem; }
            .sc-original details { display:block; }
            .sc-original details:not([open]) + .links { display:none; }
            .sc-original .links { gap:.2rem .85rem; }
        }
        CSS;
    }
}
