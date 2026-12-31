<?php
declare(strict_types=1);

namespace App\Services\BuilderHeroStyles;

/** Four opt-in media compositions using the existing editable hero fields. */
final class MediaHeroes
{
    public static function css(): string
    {
        return <<<'CSS'
/* Media may be the existing hero-image wrapper or a direct decorated image. */
.hero[data-layout="hero-product-stage"] > .shell.row,
.hero[data-layout="hero-cover-note"] > .shell.row,
.hero[data-layout="hero-project-brief"] > .shell.row,
.hero[data-layout="hero-workbench-intro"] > .shell.row{display:grid;gap:clamp(1.25rem,3vw,2.5rem);margin-inline:auto;margin-block:0;padding-inline:1.25rem;min-width:0}
.hero[data-layout="hero-product-stage"] > .shell.row > *,
.hero[data-layout="hero-cover-note"] > .shell.row > *,
.hero[data-layout="hero-project-brief"] > .shell.row > *,
.hero[data-layout="hero-workbench-intro"] > .shell.row > *{width:100%;max-width:100%;min-width:0;margin:0;padding:0}
.hero[data-layout="hero-product-stage"] :is(h1,h2),
.hero[data-layout="hero-cover-note"] :is(h1,h2),
.hero[data-layout="hero-project-brief"] :is(h1,h2),
.hero[data-layout="hero-workbench-intro"] :is(h1,h2){font-size:clamp(2rem,4.7vw,4.25rem);line-height:1.08;letter-spacing:-.035em;overflow-wrap:anywhere}
.hero[data-layout="hero-product-stage"] .lead,
.hero[data-layout="hero-cover-note"] .lead,
.hero[data-layout="hero-project-brief"] .lead,
.hero[data-layout="hero-workbench-intro"] .lead{font-size:clamp(1.1rem,1.5vw,1.35rem);line-height:1.55}
.hero[data-layout="hero-product-stage"] .content-copy,
.hero[data-layout="hero-cover-note"] .content-copy,
.hero[data-layout="hero-project-brief"] .content-copy,
.hero[data-layout="hero-workbench-intro"] .content-copy{line-height:1.75;overflow-wrap:anywhere}
.hero[data-layout="hero-product-stage"] .button,
.hero[data-layout="hero-cover-note"] .button,
.hero[data-layout="hero-project-brief"] .button,
.hero[data-layout="hero-workbench-intro"] .button{display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;box-sizing:border-box;white-space:normal;overflow-wrap:anywhere;text-align:center}

/* The object is a wide stage beneath a complete, centered product introduction. */
.hero[data-layout="hero-product-stage"] > .shell.row{grid-template-columns:minmax(0,1fr)}
.hero[data-layout="hero-product-stage"] > .shell.row > .builder-block-copy{max-width:52rem;justify-self:center;text-align:center}
.hero[data-layout="hero-product-stage"] .builder-block-copy :is(h1,h2){max-width:17ch;margin:0 auto 1.25rem}
.hero[data-layout="hero-product-stage"] .builder-block-copy .lead{max-width:48ch;margin:0 auto 1rem}
.hero[data-layout="hero-product-stage"] .builder-block-copy .content-copy{max-width:64ch;margin-inline:auto}
.hero[data-layout="hero-product-stage"] .builder-block-copy .button{margin-block:1.5rem 0}
.hero[data-layout="hero-product-stage"] > .shell.row > :is(.hero-image,img){background:#e9eef2;border:1px solid rgba(23,44,58,.16);border-radius:1.25rem;box-sizing:border-box;overflow:hidden}
.hero[data-layout="hero-product-stage"] > .shell.row > .hero-image{padding:clamp(.75rem,2vw,1.5rem)}
.hero[data-layout="hero-product-stage"] > .shell.row > img,
.hero[data-layout="hero-product-stage"] > .shell.row > .hero-image > img{display:block;width:100%;max-width:none;height:auto;aspect-ratio:2/1;object-fit:contain;object-position:center;margin:0;border-radius:.5rem;box-shadow:none}

/* A solid card crosses the lower edge of a full-width photograph. */
.hero[data-layout="hero-cover-note"] > .shell.row{grid-template-columns:minmax(0,1fr);gap:0}
.hero[data-layout="hero-cover-note"] > .shell.row > :is(.hero-image,img){grid-column:1;grid-row:1;border-radius:1rem;overflow:hidden}
.hero[data-layout="hero-cover-note"] > .shell.row > img,
.hero[data-layout="hero-cover-note"] > .shell.row > .hero-image > img{display:block;width:100%;max-width:none;height:clamp(17rem,43vw,32rem);object-fit:cover;margin:0;border-radius:1rem;box-shadow:none}
.hero[data-layout="hero-cover-note"] > .shell.row > .builder-block-copy{grid-column:1;grid-row:2;position:relative;z-index:1;justify-self:end;width:calc(100% - 1.5rem);max-width:44rem;margin:-3rem .75rem 0;padding:clamp(1.25rem,4vw,3rem);box-sizing:border-box;border:1px solid #ccd6dd;border-radius:.75rem;background:#fff;color:#172c3a;--builder-ink:#172c3a;--muted:#40596b;box-shadow:0 1rem 2.5rem rgba(12,27,37,.12)}
.hero[data-layout="hero-cover-note"] .builder-block-copy :is(h1,h2){margin:0 0 1rem;max-width:17ch}
.hero[data-layout="hero-cover-note"] .builder-block-copy .lead{margin:0 0 1rem}
.hero[data-layout="hero-cover-note"] .builder-block-copy .button{margin-block:1.5rem 0}
.hero[data-layout="hero-cover-note"] > .shell.row:not(:has(> :is(.hero-image,img))) > .builder-block-copy{grid-row:1;justify-self:start;width:100%;margin:0;max-width:52rem}

/* A book-jacket opening. Keep the editable brief and its action together
   below the photograph, including a single reading column without media. */
.hero[data-layout="hero-project-brief"] { container: project-brief / inline-size; }
.hero[data-layout="hero-project-brief"] > .shell.row { grid-template-columns:minmax(0,1fr); padding-inline:min(1.25rem,5cqi); row-gap:clamp(1rem,2.5cqi,1.75rem); }
.hero[data-layout="hero-project-brief"] > .shell.row > .builder-block-copy { display:contents; }
.hero[data-layout="hero-project-brief"] .builder-block-copy :is(h1,h2) {
    order:1; margin:0; max-width:17ch; font-family:var(--sc-text-heading-family,Georgia,serif);
    font-weight:400; font-size:var(--sc-text-heading-size,clamp(1.34rem,.95rem + 5.4cqi,5.65rem));
    line-height:1.04; letter-spacing:-.04em; text-wrap:balance;
}
.hero[data-layout="hero-project-brief"] .builder-block-copy .lead {
    order:0; margin:0; max-width:40ch; padding-block-start:.75rem; border-block-start:4px double currentColor;
    font-weight:650; font-size:1rem; letter-spacing:.015em; line-height:1.45; overflow-wrap:anywhere;
}
.hero[data-layout="hero-project-brief"] > .shell.row > :is(.hero-image,img) { order:2; overflow:hidden; border-radius:0; }
.hero[data-layout="hero-project-brief"] > .shell.row > img,
.hero[data-layout="hero-project-brief"] > .shell.row > .hero-image > img {
    display:block; width:100%; max-width:none; height:auto; aspect-ratio:3/2; object-fit:cover; margin:0; border-radius:0; box-shadow:none;
}
.hero[data-layout="hero-project-brief"] .builder-block-copy .content-copy { order:3; margin:0; max-width:60ch; line-height:1.7; }
.hero[data-layout="hero-project-brief"] .builder-block-copy .button { order:4; justify-self:start; margin:0; padding-inline:min(1.2rem,4cqi); }
@container project-brief (min-width:44rem) {
    .hero[data-layout="hero-project-brief"] > .shell.row:has(> :is(.hero-image,img)) {
        grid-template-columns:minmax(0,7fr) minmax(0,5fr); column-gap:clamp(1.5rem,4cqi,3rem); align-items:center;
    }
    .hero[data-layout="hero-project-brief"] > .shell.row:has(> :is(.hero-image,img)) > :is(.hero-image,img) { grid-area:1/1/3/2; align-self:stretch; }
    .hero[data-layout="hero-project-brief"] > .shell.row > .hero-image > img,
    .hero[data-layout="hero-project-brief"] > .shell.row > img { height:100%; min-height:18rem; max-height:36rem; }
    .hero[data-layout="hero-project-brief"] > .shell.row:has(> :is(.hero-image,img)) .lead { grid-area:1/2; align-self:end; }
    .hero[data-layout="hero-project-brief"] > .shell.row:has(> :is(.hero-image,img)) :is(h1,h2) { grid-area:2/2; align-self:start; }
    .hero[data-layout="hero-project-brief"] > .shell.row:has(> :is(.hero-image,img)) .content-copy { grid-area:3/1; }
    .hero[data-layout="hero-project-brief"] > .shell.row:has(> :is(.hero-image,img)) .button { grid-area:3/2; }
}

/* A light project brief keeps the explanation beside the photograph.
   Use the block's own width so larger type can fall back to one column. */
.hero[data-layout="hero-project-brief"][data-tone="light"] {
    container:light-brief / inline-size;
}
.hero[data-layout="hero-project-brief"][data-tone="light"] > .shell.row:has(>.hero-image) {
    grid-template-columns:minmax(0,1fr);
}
.hero[data-layout="hero-project-brief"][data-tone="light"] > .shell.row:has(>.hero-image) :is(.hero-image,h1,h2,.lead,.content-copy,.button) {
    grid-area:auto;
}
.hero[data-layout="hero-project-brief"][data-tone="light"] > .shell.row:has(>.hero-image) .hero-image > img {
    min-height:0;
    height:auto;
    aspect-ratio:4/3;
}
.hero[data-layout="hero-project-brief"][data-tone="light"] > .shell.row:has(>.hero-image) .lead {
    font-weight:650;
    line-height:1.35;
}
@container light-brief (min-width:53em) {
    .hero[data-layout="hero-project-brief"][data-tone="light"] > .shell.row:has(>.hero-image) {
        grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);
        align-items:center;
    }
    .hero[data-layout="hero-project-brief"][data-tone="light"] > .shell.row:has(>.hero-image) > .builder-block-copy {
        grid-area:1/2;
        display:grid;
        gap:1.15rem;
        padding-block:1rem;
    }
    .hero[data-layout="hero-project-brief"][data-tone="light"] > .shell.row:has(>.hero-image) .hero-image {
        grid-area:1/1;
        align-self:center;
        clip-path:polygon(0 0,calc(100% - 2rem) 0,100% 2rem,100% 100%,0 100%);
        border-radius:0;
    }
    .hero[data-layout="hero-project-brief"][data-tone="light"] > .shell.row:has(>.hero-image) .hero-image > img {
        aspect-ratio:6/5;
        border-radius:0;
    }
}

/* A working title sits above the image; the support brief occupies the right side. */
.hero[data-layout="hero-workbench-intro"] > .shell.row{grid-template-columns:minmax(0,1fr)}
.hero[data-layout="hero-workbench-intro"] > .shell.row > .builder-block-copy{display:contents}
.hero[data-layout="hero-workbench-intro"] .builder-block-copy :is(h1,h2){order:0;margin:0;max-width:18ch}
.hero[data-layout="hero-workbench-intro"] > .shell.row > :is(.hero-image,img){order:1;border-radius:.75rem clamp(3rem,10vw,9rem) .75rem .75rem;overflow:hidden}
.hero[data-layout="hero-workbench-intro"] > .shell.row > img,
.hero[data-layout="hero-workbench-intro"] > .shell.row > .hero-image > img{display:block;width:100%;max-width:none;height:auto;aspect-ratio:5/4;object-fit:cover;margin:0;border-radius:.75rem clamp(3rem,10vw,9rem) .75rem .75rem;box-shadow:none}
.hero[data-layout="hero-workbench-intro"] .builder-block-copy .lead{order:2;margin:0;max-width:42ch;font-weight:650;text-wrap:balance}
.hero[data-layout="hero-workbench-intro"] .builder-block-copy .lead:before{content:"";display:block;width:3.75rem;height:1.8rem;margin-block-end:1.1rem;background:radial-gradient(ellipse at 50% 100%,transparent 25%,currentColor 26% 35%,transparent 36% 48%,currentColor 49% 58%,transparent 59% 71%,currentColor 72% 81%,transparent 82%);opacity:.78}
.hero[data-layout="hero-workbench-intro"] .builder-block-copy .content-copy{order:3;margin:0;max-width:48ch}
.hero[data-layout="hero-workbench-intro"] .builder-block-copy .button{order:4;justify-self:start;margin:0}
@media (min-width:768px){
 .hero[data-layout="hero-workbench-intro"] > .shell.row:has(> :is(.hero-image,img)){grid-template-columns:minmax(0,7fr) minmax(0,5fr);grid-template-rows:auto 1fr auto auto 1fr;column-gap:clamp(1.5rem,5vw,4rem);row-gap:1.5rem;align-items:start}
 .hero[data-layout="hero-workbench-intro"] > .shell.row:has(> :is(.hero-image,img)) .builder-block-copy :is(h1,h2){grid-column:1;grid-row:1}
 .hero[data-layout="hero-workbench-intro"] > .shell.row:has(> :is(.hero-image,img)) > :is(.hero-image,img){grid-column:1;grid-row:2/-1;align-self:stretch}
 .hero[data-layout="hero-workbench-intro"] > .shell.row:has(> :is(.hero-image,img)) > .hero-image > img{height:100%;min-height:18rem}
 .hero[data-layout="hero-workbench-intro"] > .shell.row:has(> img) > img{height:100%;min-height:18rem}
 .hero[data-layout="hero-workbench-intro"] > .shell.row:has(> :is(.hero-image,img)) .builder-block-copy .lead{grid-column:2;grid-row:2;align-self:end}
 .hero[data-layout="hero-workbench-intro"] > .shell.row:has(> :is(.hero-image,img)) .builder-block-copy .content-copy{grid-column:2;grid-row:3;align-self:start}
 .hero[data-layout="hero-workbench-intro"] > .shell.row:has(> :is(.hero-image,img)) .builder-block-copy .button{grid-column:2;grid-row:4}
}
/* Keep the photo in proportion as the text grows. */
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] {
    container:dark-workbench / inline-size;
    --builder-ink:#fffaf3;
    --muted:#dce1e7;
    --bench-mark:#ffb04f;
    background:#151d29;
    color:var(--builder-ink);
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row {
    padding-inline:clamp(1.25rem,5cqi,4rem);
    padding-block:clamp(.5rem,2.4cqi,1.75rem);
    row-gap:clamp(1.25rem,2.6cqi,2rem);
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] .builder-block-copy :is(h1,h2) {
    max-width:16ch;
    font-size:var(--sc-text-heading-size,clamp(2.25rem,5cqi,4.3rem));
    font-weight:800;
    line-height:1.02;
    letter-spacing:-.045em;
    text-wrap:balance;
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row > .hero-image,
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row > .hero-image > img {
    height:auto;
    min-height:0;
    aspect-ratio:3/2;
    border-radius:0;
    align-self:start;
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row > .hero-image {
    clip-path:polygon(0 0,calc(100% - 2rem) 0,100% 2rem,100% 100%,0 100%);
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] .builder-block-copy .lead {
    font-size:var(--sc-text-subheading-size,clamp(1.4rem,2.55cqi,2rem));
    line-height:1.15;
    letter-spacing:-.025em;
    max-width:21ch;
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] .builder-block-copy .lead::before {
    width:min(100%,5.9rem);
    height:.8rem;
    background:repeating-linear-gradient(116deg,var(--bench-mark) 0 .5rem,transparent .5rem .8rem);
    opacity:1;
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] .builder-block-copy .content-copy {
    font-size:var(--sc-text-body-size,clamp(1rem,1.5cqi,1.15rem));
    color:var(--muted);
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] .builder-block-copy .button {
    padding:1rem 1.4rem;
    border-radius:.3rem;
    font-weight:750;
    text-align:start;
    gap:1rem;
    max-width:100%;
}
.hero[data-layout="hero-workbench-intro"][data-tone="dark"] .button::after {
    content:"";
    flex:none;
    width:.65rem;
    height:.65rem;
    border:solid currentColor;
    border-width:2px 2px 0 0;
    transform:rotate(45deg);
}
@container dark-workbench (min-width:48em) {
    .hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row:has(>.hero-image) {
        grid-template-rows:auto auto auto auto;
        row-gap:1.25rem;
    }
    .hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row:has(>.hero-image) .builder-block-copy :is(h1,h2) {
        grid-column:1/-1;
        max-width:24ch;
        margin-block-end:.5rem;
    }
    .hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row:has(>.hero-image) .button {
        align-self:start;
    }
}
@container dark-workbench (max-width:47.99em) {
    .hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row:has(>.hero-image) {
        grid-template-columns:minmax(0,1fr);
        grid-template-rows:auto;
    }
    .hero[data-layout="hero-workbench-intro"][data-tone="dark"] > .shell.row:has(>.hero-image) :is(h1,h2,.lead,.content-copy,.hero-image,.button) {
        grid-area:auto;
    }
}
CSS;
    }
}
