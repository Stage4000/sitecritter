<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

final class GalleryReading
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-gallery-context-reading-rail"],[data-layout="section-gallery-sticky-image-leaves"]) { container-type:inline-size; container-name:gr-reading; }
[data-builder-block]:is([data-layout="section-gallery-context-reading-rail"],[data-layout="section-gallery-sticky-image-leaves"]) h2 { overflow-wrap:anywhere; }
[data-builder-block]:is([data-layout="section-gallery-context-reading-rail"],[data-layout="section-gallery-sticky-image-leaves"]) .gallery-grid { display:grid; grid-template-columns:minmax(0,1fr); gap:2rem; min-width:0; margin:2rem 0 0; padding:0; }
[data-builder-block]:is([data-layout="section-gallery-context-reading-rail"],[data-layout="section-gallery-sticky-image-leaves"]) .gallery-card { min-width:0; width:auto; max-width:100%; margin:0; padding:0; }
[data-builder-block]:is([data-layout="section-gallery-context-reading-rail"],[data-layout="section-gallery-sticky-image-leaves"]) .gallery-card img { display:block; width:100%; max-width:100%; height:auto; aspect-ratio:auto; object-fit:contain; border-radius:0; box-shadow:none; }

[data-builder-block][data-layout="section-gallery-sticky-image-leaves"] > .shell,
[data-builder-block][data-layout="section-gallery-sticky-image-leaves"] .gallery-grid,
[data-builder-block][data-layout="section-gallery-sticky-image-leaves"] .gallery-card { background:inherit; }
[data-builder-block][data-layout="section-gallery-sticky-image-leaves"] .gallery-grid { display:flow-root; }
[data-builder-block][data-layout="section-gallery-sticky-image-leaves"] .gallery-card { margin-block-end:2rem; }
[data-builder-block][data-layout="section-gallery-sticky-image-leaves"] .gallery-card:last-child { margin-block-end:0; }

@media (prefers-reduced-motion:no-preference) {
@container gr-reading (min-width:56em) {
    [data-builder-block][data-layout="section-gallery-context-reading-rail"] > .shell:has(> .gallery-grid) { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,3fr); gap:2.5rem; align-items:start; }
    [data-builder-block][data-layout="section-gallery-context-reading-rail"] > .shell:has(> .gallery-grid) > h2 { position:sticky; inset-block-start:1rem; align-self:start; max-width:18ch; margin:0; }
    [data-builder-block][data-layout="section-gallery-context-reading-rail"] .gallery-grid { margin:0; }
    [data-builder-block][data-layout="section-gallery-sticky-image-leaves"] .gallery-grid:has(> .gallery-card:nth-child(2)) > .gallery-card { position:sticky; inset-block-start:1rem; max-height:calc(100vh - 3rem); max-height:calc(100svh - 3rem); }
    [data-builder-block][data-layout="section-gallery-sticky-image-leaves"] .gallery-grid:has(> .gallery-card:nth-child(2)) > .gallery-card img { max-height:calc(100vh - 3rem); max-height:calc(100svh - 3rem); }
}
}
CSS;
    }
}
