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

/* Four panels surround a title; incomplete sets retain an ordinary reading grid. */
@media (min-width:768px) {
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media (min-width:1024px) {
    [data-builder-block][data-layout="section-gallery-image-window"] > .shell:has(> .gallery-grid > .gallery-card:nth-child(4)) {
        display:grid; grid-template-columns:minmax(0,3fr) minmax(0,2fr) minmax(0,3fr); gap:1rem; align-items:center;
    }
    [data-builder-block][data-layout="section-gallery-image-window"] > .shell:has(> .gallery-grid > .gallery-card:nth-child(4)) > h2 {
        grid-column:2; grid-row:1 / 3; margin:0; text-align:center;
        font-size:clamp(1.6rem,2.8vw,2.4rem); line-height:1.25;
    }
    [data-builder-block][data-layout="section-gallery-image-window"] > .shell:has(> .gallery-grid > .gallery-card:nth-child(4)) > .gallery-grid { display:contents; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-card:nth-child(1) { grid-column:1; grid-row:1; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-card:nth-child(2) { grid-column:3; grid-row:1; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-card:nth-child(3) { grid-column:1; grid-row:2; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-card:nth-child(4) { grid-column:3; grid-row:2; }
    [data-builder-block][data-layout="section-gallery-image-window"] .gallery-grid:not(:has(> .gallery-card:nth-child(4))) > .gallery-card { grid-column:auto; grid-row:auto; }
}

/* An overall setting is followed by its own detail inset, in source order. */
@media (min-width:768px) {
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-grid { grid-template-columns:repeat(12,minmax(0,1fr)); gap:1.5rem; }
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(odd) { grid-column:1 / -1; }
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(even) {
        grid-column:8 / -1; position:relative; margin-block-start:-5rem;
        border:4px solid currentColor;
    }
    [data-builder-block][data-layout="section-gallery-context-insets"] .gallery-card:nth-child(even) img { aspect-ratio:4 / 3; }
}

/* Native scrolling reveals the sequence; no slideshow or imitation controls. */
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-grid {
    grid-template-columns:none; grid-auto-flow:column; grid-auto-columns:86%;
    overflow-x:auto; overflow-y:hidden; padding-block-end:1rem;
}
[data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-card img { object-fit:contain; }
@media (min-width:768px) {
    [data-builder-block][data-layout="section-gallery-filmstrip"] .gallery-grid { grid-auto-columns:72%; }
}
CSS;
    }
}
