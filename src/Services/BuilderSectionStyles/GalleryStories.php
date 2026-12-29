<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Image-only compositions; built-in media admission remains the catalog owner's gate. */
final class GalleryStories
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid,
[data-builder-block][data-layout="section-gallery-context-insets"] .gallery-grid,
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-grid {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1rem;
    margin:1.5rem 0 0; padding:0; min-width:0;
}
[data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid > .gallery-card,
[data-builder-block][data-layout="section-gallery-context-insets"] .gallery-grid > .gallery-card,
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-grid > .gallery-card {
    width:auto; max-width:100%; min-width:0; margin:0; padding:0;
}
[data-builder-block][data-layout="section-gallery-image-window"] .gallery-card img,
[data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card img,
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-card img {
    display:block; width:100%; max-width:100%; height:auto;
    aspect-ratio:3 / 2; object-fit:cover; border-radius:0;
}
[data-builder-block][data-layout="section-gallery-image-window"] h2,
[data-builder-block][data-layout="section-gallery-context-insets"] h2,
[data-builder-block][data-layout="section-gallery-filmstrip"] h2 { overflow-wrap:anywhere; }

/* Window. The center mark is drawn with the heading ink. The type
   inherits site and field settings when the owner chooses them. */
[data-builder-block][data-layout="section-gallery-image-window"] h2 {
    font-size:clamp(1.9rem,4.5vw,4rem); line-height:1.06; letter-spacing:-.035em;
    text-align:center; text-wrap:balance; min-width:0;
}
body:not([data-builder-typography]) [data-layout="section-gallery-image-window"] h2:not([data-text-style]) {
    font-family:Georgia,"Times New Roman",serif; font-weight:400;
}
[data-builder-block][data-layout="section-gallery-image-window"] h2::before {
    content:""; display:block; margin:0 auto .42em; width:1.05em; height:1.36em;
    border:1.5px solid currentColor; border-radius:1em 1em 0 0;
    background:radial-gradient(circle at 67% 34%,currentColor 0 8%,transparent 9%),
        linear-gradient(158deg,transparent 57%,currentColor 58% 59%,transparent 60%),
        linear-gradient(24deg,transparent 50%,currentColor 51% 53%,transparent 54%) left bottom / 51% 57% no-repeat;
}
[data-builder-block][data-layout="section-gallery-image-window"] .gallery-card img { aspect-ratio:1.45; }
[data-builder-block][data-layout="section-gallery-image-window"] .gallery-card > .gallery-caption {
    display:flex; gap:.65em; align-items:baseline; font-size:.85rem; line-height:1.5;
}
[data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid { counter-reset:window; }
[data-builder-block][data-layout="section-gallery-image-window"] .gallery-card { counter-increment:window; }
[data-builder-block][data-layout="section-gallery-image-window"] .gallery-caption::before {
    content:counter(window,decimal-leading-zero) "  /"; white-space:pre; font:600 .76em/1.4 ui-monospace,monospace;
}
@media (min-width:36rem) {
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media (min-width:62rem) {
    [data-builder-block][data-layout="section-gallery-image-window"] > .shell:has(.gallery-card:nth-child(4)) {
        display:grid; grid-template-columns:minmax(0,3fr) minmax(0,2fr) minmax(0,3fr);
        gap:clamp(1.4rem,2.6vw,2rem); align-items:center;
    }
    [data-builder-block][data-layout="section-gallery-image-window"] > .shell:has(.gallery-card:nth-child(4)) > h2 {
        grid-column:2; grid-row:1 / 3; margin:0;
    }
    [data-builder-block][data-layout="section-gallery-image-window"] > .shell:has(.gallery-card:nth-child(4)) > .gallery-grid { display:contents; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid:has(> :nth-child(4)) > .gallery-card:nth-child(1) { grid-area:1/1; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid:has(> :nth-child(4)) > .gallery-card:nth-child(2) { grid-area:1/3; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid:has(> :nth-child(4)) > .gallery-card:nth-child(3) { grid-area:2/1; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid:has(> :nth-child(4)) > .gallery-card:nth-child(4) { grid-area:2/3; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-card:nth-child(n+5) { grid-column:span 1; }
}

/* Pairs. Reserve room alongside each large image for its close-up, so a
   long caption remains readable and an unpaired final image stands alone. */
[data-builder-block][data-layout="section-gallery-context-insets"] > .shell { container:folio / inline-size; }
[data-builder-block][data-layout="section-gallery-context-insets"] h2 {
    font-size:clamp(1.25rem,calc(.88rem + 4cqi),3.6rem); letter-spacing:-.045em; line-height:1.08;
    padding-top:.38em; border-top:2px solid currentColor; text-wrap:balance;
}
[data-builder-block][data-layout="section-gallery-context-insets"] .gallery-grid { row-gap:clamp(1rem,4cqi,3rem); }
[data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(even) {
    width:75%; margin-inline-start:auto;
}
[data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(even) img { aspect-ratio:4/3; }
[data-builder-block][data-layout="section-gallery-context-insets"] .gallery-caption {
    padding-inline-start:.7rem; border-inline-start:2px solid currentColor;
}
@container folio (min-width:38rem) {
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-grid {
        grid-template-columns:repeat(12,minmax(0,1fr)); align-items:start; column-gap:0;
    }
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(odd) { grid-column:1 / 9; }
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(even) {
        grid-column:9 / -1; width:115%; max-width:none; margin-block-start:12cqi; margin-inline-start:-15%;
        position:relative; z-index:1;
    }
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(even) img {
        box-shadow:0 0 0 .45rem var(--folio-mat),0 .75rem 2rem rgb(0 0 0 / .12);
    }
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(even) .gallery-caption {
        margin-inline-start:19%; margin-top:1.15em;
    }
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(odd):last-child { grid-column:1 / -1; }
}
[data-builder-block][data-layout="section-gallery-context-insets"] { --folio-mat:var(--bg,#fff); }
[data-builder-block][data-layout="section-gallery-context-insets"][data-tone="dark"] { --folio-mat:var(--ink); }

/* Listening room. The outer rail is always keyboard reachable, even when
   the owner has not enabled full photos. */
[data-builder-block][data-layout="section-gallery-filmstrip"] h2 {
    display:flex; align-items:center; gap:.45em; font-size:clamp(2rem,5vw,4rem);
    line-height:1.05; letter-spacing:-.04em; margin-bottom:.45em;
}
[data-builder-block][data-layout="section-gallery-filmstrip"] h2::before {
    content:""; flex:none; width:1em; height:1em; border-radius:50%;
    background:radial-gradient(circle,currentColor 0 11%,transparent 12% 23%,currentColor 24% 27%,transparent 28%),
        repeating-radial-gradient(circle,transparent 0 4.8%,currentColor 5.5% 7.3%);
}
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-grid {
    grid-template-columns:none; grid-auto-flow:column; grid-auto-columns:86%;
    overflow-x:auto; overflow-y:hidden; gap:clamp(.75rem,1.75vw,1.25rem);
    scroll-snap-type:x proximity; scrollbar-color:currentColor transparent;
    padding:1rem 0; border-block:1px solid currentColor; counter-reset:frame;
}
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-grid:focus-visible {
    outline:3px solid currentColor; outline-offset:4px;
}
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-card {
    counter-increment:frame; scroll-snap-align:start;
}
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-card img { object-fit:contain; }
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-card .gallery-caption {
    display:flex; align-items:baseline; gap:.7em; padding-block:.45rem;
}
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-caption::before {
    content:counter(frame,decimal-leading-zero); flex:none; white-space:nowrap; font:600 .85em/1 ui-monospace,monospace;
    border:1px solid; border-radius:.22em; padding:.25em .4em;
}
[data-builder-block][data-layout="section-gallery-filmstrip"] > .shell { container:record / inline-size; }
@container record (max-width:15rem) {
    [data-builder-block][data-layout="section-gallery-filmstrip"] h2 { display:block; font-size:1.6rem; }
    [data-builder-block][data-layout="section-gallery-filmstrip"] h2::before { display:block; margin-bottom:.45em; }
    [data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-card .gallery-caption {
        flex-direction:column; gap:.35em;
    }
}
@media (min-width:48rem) {
    [data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-grid { grid-auto-columns:64%; }
}
CSS;
    }
}
