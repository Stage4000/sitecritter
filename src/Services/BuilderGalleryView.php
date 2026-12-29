<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\HtmlText;

/** Native photo controls. Closed galleries need no script, external viewer or new image URL. */
final class BuilderGalleryView
{
    public static function trigger(string $id, string $count, bool $canvas, bool $hasCaption): string
    {
        // On the canvas, tapping a photo must still select it for editing.
        $tag = $canvas ? 'span' : 'button';
        $attrs = $canvas ? 'aria-hidden="true"' : 'type="button" popovertarget="' . $id
            . '" aria-haspopup="dialog" aria-label="Enlarge photo ' . $count . '"'
            . ($hasCaption ? ' aria-describedby="' . $id . '-caption"' : '');
        return <<<HTML
            <{$tag} class="gallery-zoom" {$attrs}>
                <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 4h6v6m0-6-6 6M4 14v6h6m-6 0 6-6"/>
                </svg>
            </{$tag}>
            HTML;
    }

    /** $image is the exact same escaped image tag as the tile, without its crop. */
    public static function panel(string $id, string $count, string $image, string $caption): string
    {
        $text = $caption === '' ? '' : '<p>' . HtmlText::escape($caption) . '</p>';
        return <<<HTML
            <div id="{$id}" data-gallery-view popover="auto" role="dialog" aria-label="Photo {$count}">
                <div class="gallery-bar">
                    <span>Photo {$count}</span>
                    <button type="button" autofocus popovertarget="{$id}" popovertargetaction="hide" aria-label="Close photo">
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m5 5 14 14M19 5 5 19"/></svg>
                    </button>
                </div>
                {$image}{$text}
            </div>
            HTML;
    }

    /** Freeze only the trusted navigation module into the reviewed HTML.
     *  Disabled or blocked scripts retain the native per-photo controls. */
    public static function navigation(): string
    {
        $path = dirname(__DIR__, 2) . '/public/assets/builder-gallery-view.js';
        if (!is_readable($path)) {
            return '';
        }
        $module = file_get_contents($path);
        if ($module === false || stripos($module, '</script') !== false) {
            return '';
        }
        return '<script type="module">' . $module . "\nconnectGalleryViews(document);\n</script>";
    }

    public static function styles(): string
    {
        return <<<'CSS'

        /* Keep each authored tile's proportions. Fitting never erases the saved crop. */
        main [data-fit-photos] .gallery-card img {
            object-fit:contain !important; object-position:center !important;
            background-color:color-mix(in srgb,currentColor 7%,transparent);
        }
        .gallery-zoom, [data-gallery-view] { display:none; }
        @supports selector(:popover-open) {
            .gallery-grid > .gallery-card:has(> .gallery-zoom) { position:relative; isolation:isolate; }
            .gallery-grid > .gallery-card > .gallery-zoom:not([inert]) {
                position:absolute; z-index:2; inset:0; margin:0; padding:0; border:0; border-radius:0;
                width:100%; min-width:0; height:100%; cursor:zoom-in;
                display:flex; justify-content:flex-end; align-items:flex-start;
                color:#fff; background:transparent; box-shadow:none;
            }
            .gallery-grid .gallery-zoom :is(svg,span) {
                width:36px; height:36px; max-width:100%; margin:8px; padding:8px;
                color:#fff; background:#101216db; border-radius:50%; border:1px solid #ffffff70;
            }
            .gallery-grid .gallery-zoom span { display:grid; place-content:center; font:600 20px/1 system-ui; }
            .gallery-grid .gallery-zoom:hover :is(svg,span) { background:#101216; }
            .gallery-grid .gallery-zoom:focus-visible {
                outline:3px solid #141519; outline-offset:2px; box-shadow:0 0 0 2px #fff;
            }
            .gallery-grid .gallery-zoom:focus-visible :is(svg,span) {
                outline:3px solid #fff; outline-offset:1px; box-shadow:0 0 0 6px #141519;
            }
            :is([data-gallery-view],.gallery-reader) button:focus-visible {
                outline:3px solid #fff; outline-offset:-4px; box-shadow:inset 0 0 0 6px #16181c;
            }
            /* A native popover is non-modal. Reveal keyboard focus if the
               visitor tabs back to the page instead of pressing Escape. */
            body:has(:focus-visible) [data-gallery-view]:popover-open:not(:focus-within) { opacity:0; pointer-events:none; }
            body:has(:focus-visible) [data-gallery-view]:popover-open:not(:focus-within)::backdrop { background:none; pointer-events:none; }
            .gallery-grid span.gallery-zoom { pointer-events:none; }
            :is([data-gallery-view]:popover-open,.gallery-reader[open]) {
                display:flex; flex-direction:column; position:fixed; inset:0; margin:auto;
                width:fit-content; min-width:min(94vw,24rem); max-width:min(94vw,100rem); max-height:94vh; max-height:94dvh;
                overflow:auto; overscroll-behavior:contain;
                background:#141519; color:#faf9f5; border:1px solid #ffffff38; border-radius:14px;
                padding:0; text-align:start; font:1rem/1.45 system-ui,sans-serif;
            }
            :is([data-gallery-view],.gallery-reader)::backdrop { background:#111216e8; }
            html:has(.gallery-reader[open]) { overflow:hidden; }
            :is([data-gallery-view],.gallery-reader) .gallery-bar {
                display:flex; flex:none; flex-wrap:wrap; align-items:center; gap:.4rem; position:sticky; top:0;
                padding:.45rem; font-size:.85em; font-weight:600; background:#141519;
                font-variant-numeric:tabular-nums;
            }
            :is([data-gallery-view],.gallery-reader) .gallery-bar > span { margin-inline:.5rem auto; }
            :is([data-gallery-view],.gallery-reader) button {
                display:grid; place-items:center; flex:none; width:44px; height:44px; padding:0;
                background:#292a30; color:inherit; border-radius:50%; border:1px solid #ffffff60; cursor:pointer;
            }
            .gallery-reader button span { font:500 24px/1 system-ui; }
            .gallery-reader [hidden] { display:none !important; }
            .gallery-reader .gallery-feedback {
                display:grid; gap:1rem; place-items:center; align-content:center; text-align:center;
                min-height:min(40vh,17rem); max-width:30rem; padding:1rem; overflow-wrap:anywhere;
                color:#eee; background:#202126;
            }
            .gallery-reader .gallery-feedback button {
                width:auto; min-height:44px; height:auto; padding:.5rem 1rem; border-radius:2rem; font:inherit;
            }
            :is([data-gallery-view],.gallery-reader) button:hover { background:#41424b; }
            :is([data-gallery-view],.gallery-reader) > img {
                display:block; margin:auto; flex:none; max-width:100%; width:auto; height:auto; min-height:0;
                max-height:max(40vh,calc(94dvh - 8rem)); object-fit:contain; object-position:center; touch-action:pan-y pinch-zoom;
            }
            :is([data-gallery-view],.gallery-reader) > p {
                flex:none; padding:.9rem; margin:0 auto; max-width:62ch; overflow-wrap:anywhere; color:inherit;
            }
            @media (max-width:28rem) {
                :is([data-gallery-view]:popover-open,.gallery-reader[open]) { max-width:100%; border-inline:0; border-radius:0; width:100%; }
            }
        }
        @media (max-height:24rem) {
            :is([data-gallery-view],.gallery-reader) .gallery-bar { position:static; }
        }
        @media print {
            .gallery-grid > .gallery-card > .gallery-zoom, [data-gallery-view]:popover-open { display:none !important; }
        }

        CSS;
    }
}
