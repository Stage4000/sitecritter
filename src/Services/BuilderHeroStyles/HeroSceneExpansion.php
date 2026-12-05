<?php
declare(strict_types=1);

namespace App\Services\BuilderHeroStyles;

/** Candidate image relationships using only the existing editable hero fields. */
final class HeroSceneExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
.hero[data-layout="hero-scene-reading-room"] > .shell.row,
.hero[data-layout="hero-image-reading-plate"] > .shell.row {
    display:grid;gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem;
}
.hero[data-layout="hero-scene-reading-room"] > .shell.row > *,
.hero[data-layout="hero-image-reading-plate"] > .shell.row > * {
    min-width:0;max-width:100%;width:100%;margin:0;padding:0;
}
.hero[data-layout="hero-scene-reading-room"] :is(h1,h2),
.hero[data-layout="hero-image-reading-plate"] :is(h1,h2) {
    font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere;
}
.hero[data-layout="hero-scene-reading-room"] .lead,
.hero[data-layout="hero-image-reading-plate"] .lead {
    font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere;
}
.hero[data-layout="hero-scene-reading-room"] .content-copy,
.hero[data-layout="hero-image-reading-plate"] .content-copy {
    line-height:1.75;overflow-wrap:anywhere;
}
.hero[data-layout="hero-scene-reading-room"] .button,
.hero[data-layout="hero-image-reading-plate"] .button {
    display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;
    min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere;text-align:center;
}
.hero[data-layout="hero-scene-reading-room"] .button:focus-visible,
.hero[data-layout="hero-image-reading-plate"] .button:focus-visible {
    outline:3px solid var(--builder-ink);outline-offset:4px;
}

/* The real image fills the section, not a separate image row or an edge-crossing card. */
.hero[data-layout="hero-scene-reading-room"] {
    position:relative;isolation:isolate;
    --hero-scene-surface:#fff;
}
.hero[data-layout="hero-scene-reading-room"][data-tone="tint"] { --hero-scene-surface:#edf5fa; }
.hero[data-layout="hero-scene-reading-room"][data-tone="dark"] { --hero-scene-surface:#152a36; }
.hero[data-layout="hero-scene-reading-room"] > .shell.row {
    position:static;grid-template-columns:minmax(0,1fr);align-items:center;
}
.hero[data-layout="hero-scene-reading-room"] > .shell.row > .builder-block-copy {
    position:relative;z-index:1;max-width:42rem;justify-self:start;
    padding:clamp(1.25rem,4vw,3rem);background:var(--hero-scene-surface);box-sizing:border-box;
}
.hero[data-layout="hero-scene-reading-room"] .builder-block-copy :is(h1,h2) {
    max-width:18ch;margin:0 0 1.25rem;
}
.hero[data-layout="hero-scene-reading-room"] .builder-block-copy .lead {
    max-width:44ch;margin:0 0 1rem;
}
.hero[data-layout="hero-scene-reading-room"] .builder-block-copy .content-copy { max-width:62ch; }
.hero[data-layout="hero-scene-reading-room"] .builder-block-copy .button { margin:1.5rem 0 0; }
.hero[data-layout="hero-scene-reading-room"] > .shell.row > :is(.hero-image,img) {
    position:absolute;inset:0;z-index:0;display:block;width:100%;max-width:none;height:100%;
    margin:0;padding:0;border:0;border-radius:0;box-shadow:none;overflow:hidden;
}
.hero[data-layout="hero-scene-reading-room"] > .shell.row > .hero-image > img,
.hero[data-layout="hero-scene-reading-room"] > .shell.row > img {
    display:block;width:100%;max-width:none;height:100%;object-fit:cover;
    margin:0;border-radius:0;box-shadow:none;
}
.hero[data-layout="hero-scene-reading-room"] > .shell.row:has(> :is(.hero-image,img)) { min-height:28rem; }
.hero[data-layout="hero-scene-reading-room"] > .shell.row:not(:has(> :is(.hero-image,img))) > .builder-block-copy {
    padding:0;background:transparent;max-width:46rem;
}
@media (max-width:30rem) {
    .hero[data-layout="hero-scene-reading-room"] > .shell.row > .builder-block-copy { padding:min(1.25rem,3.125vw); }
    .hero[data-layout="hero-scene-reading-room"] :is(h1,h2) { font-size:clamp(1.125rem,8vw,2rem); }
}

/* The image interrupts the opening before two distinct supporting reading roles. */
.hero[data-layout="hero-image-reading-plate"] > .shell.row { grid-template-columns:minmax(0,1fr); }
.hero[data-layout="hero-image-reading-plate"] > .shell.row > .builder-block-copy { display:contents; }
.hero[data-layout="hero-image-reading-plate"] :is(h1,h2) { order:0;max-width:24ch;margin:0; }
.hero[data-layout="hero-image-reading-plate"] > .shell.row > :is(.hero-image,img) {
    order:1;display:block;margin:0;padding:0;border-radius:0;box-shadow:none;
}
.hero[data-layout="hero-image-reading-plate"] > .shell.row > .hero-image > img,
.hero[data-layout="hero-image-reading-plate"] > .shell.row > img {
    display:block;width:100%;max-width:none;height:auto;object-fit:contain;
    margin:0;border-radius:0;box-shadow:none;
}
.hero[data-layout="hero-image-reading-plate"] .lead {
    order:2;max-width:36ch;margin:0;padding-block-start:1.25rem;border-block-start:3px solid currentColor;
}
.hero[data-layout="hero-image-reading-plate"] .content-copy { order:3;max-width:66ch;margin:0; }
.hero[data-layout="hero-image-reading-plate"] .button { order:4;justify-self:start;margin:0; }
@media (min-width:60rem) {
    .hero[data-layout="hero-image-reading-plate"] > .shell.row {
        grid-template-columns:minmax(0,2fr) minmax(0,3fr);column-gap:clamp(2rem,5vw,4rem);row-gap:1.5rem;
    }
    .hero[data-layout="hero-image-reading-plate"] :is(h1,h2),
    .hero[data-layout="hero-image-reading-plate"] > .shell.row > :is(.hero-image,img) { grid-column:1/-1; }
    .hero[data-layout="hero-image-reading-plate"] .lead { grid-column:1;grid-row:3/span 2; }
    .hero[data-layout="hero-image-reading-plate"] .content-copy { grid-column:2;grid-row:3;padding-block-start:1.25rem; }
    .hero[data-layout="hero-image-reading-plate"] .button { grid-column:2;grid-row:4; }
    .hero[data-layout="hero-image-reading-plate"] > .shell.row:not(:has(> :is(.hero-image,img))) .lead { grid-row:2/span 2; }
    .hero[data-layout="hero-image-reading-plate"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:2; }
    .hero[data-layout="hero-image-reading-plate"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:3; }
}
CSS;
    }
}
