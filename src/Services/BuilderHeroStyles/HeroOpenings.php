<?php

declare(strict_types=1);

namespace App\Services\BuilderHeroStyles;

final class HeroOpenings
{
    public static function css(): string
    {
        $opening = '.hero:is([data-layout="hero-reference-companion"],[data-layout="hero-inset-illustration"],'
            . '[data-layout="hero-picture-action-stage"],[data-layout="hero-enquiry-triptych"],[data-layout="hero-frontispiece-brief"])';

        return <<<CSS
{$opening} {
    container: hero-opening / inline-size;
    --opening-rule: color-mix(in srgb, currentColor 26%, transparent);
}
{$opening} > .shell.row {
    display:grid; grid-template-columns:minmax(0,1fr); gap:clamp(1rem,2.1cqi,1.6rem);
    min-width:0; margin:0 auto; padding-inline:min(5cqi,1.25rem);
}
{$opening} > :where(.shell.row) > * { min-width:0; max-width:100%; width:100%; margin:0; padding:0; }
{$opening} .builder-block-copy { display:contents; }
{$opening} :is(h1,h2) {
    grid-row:1; margin:0; max-width:22ch; text-wrap:balance; overflow-wrap:anywhere;
    font-size:clamp(min(2.4rem,9cqi),7.4cqi,5.75rem); line-height:1.02; letter-spacing:-.055em;
}
{$opening} .lead {
    grid-row:2; margin:0; font-size:clamp(1.05rem,1.9cqi,1.38rem); line-height:1.4;
    font-weight:600; text-wrap:balance; overflow-wrap:anywhere;
}
{$opening} .content-copy {
    grid-row:4; margin:0; max-width:60ch; line-height:1.65; font-size:clamp(1rem,1.55cqi,1.18rem);
    overflow-wrap:anywhere; text-wrap:pretty;
}
{$opening} .button {
    grid-row:5; display:inline-flex; align-items:center; justify-content:center; min-height:48px;
    width:fit-content; max-width:100%; margin:0; padding:.9em 1.35em; line-height:1.35;
    white-space:normal; overflow-wrap:anywhere; text-align:center;
}
{$opening} .button:focus-visible { outline:3px solid var(--builder-ink); outline-offset:4px; }
{$opening} .hero-image { grid-row:3; min-width:0; position:relative; }
{$opening} .hero-image > img {
    display:block; width:100%; max-width:none; height:auto; margin:0;
    border-radius:0; box-shadow:none; object-fit:cover;
}
{$opening} > .shell.row:not(:has(.hero-image)) .content-copy { grid-row:3; }
{$opening} > .shell.row:not(:has(.hero-image)) .button { grid-row:4; }

/* Travel. The compass sits beside the title, clear of the owner's photo. */
.hero[data-layout="hero-reference-companion"] :is(h1,h2) { max-width:19ch; }
.hero[data-layout="hero-reference-companion"] .lead {
    max-width:none; padding-block:1rem; border-block:1px solid var(--opening-rule);
    display:flex; align-items:center; gap:.8em;
}
.hero[data-layout="hero-reference-companion"] .lead::before {
    content:""; flex:none; width:2.4em; height:1.35em; background:var(--accent);
    clip-path:polygon(0 100%,32% 14%,49% 58%,68% 0,100% 100%);
}
.hero[data-layout="hero-reference-companion"] .hero-image > img {
    aspect-ratio:1.45; border-radius:6rem .5rem .5rem .5rem; object-position:center 56%;
}
.hero[data-layout="hero-reference-companion"] .button { border-radius:3em; }
.hero[data-layout="hero-reference-companion"] .button::after {
    content:""; flex:none; width:.52em; height:.52em; margin-inline-start:1.1em;
    border:solid currentColor; border-width:2px 2px 0 0; transform:rotate(45deg);
}

/* Materials. A short woven edge and a swatch inset into the reading column. */
.hero[data-layout="hero-inset-illustration"] .lead {
    border-block:1px solid var(--opening-rule); padding-block:1rem; max-width:none;
}
.hero[data-layout="hero-inset-illustration"] .lead::before {
    content:""; display:inline-block; width:2.2em; height:.85em; margin-inline-end:.65em;
    background:repeating-linear-gradient(120deg,var(--accent) 0 3px,transparent 3px 6px);
}
.hero[data-layout="hero-inset-illustration"] .hero-image { padding:0 0 .9rem .9rem; }
.hero[data-layout="hero-inset-illustration"] .hero-image::before {
    content:""; position:absolute; inset:.9rem .9rem 0 0; pointer-events:none;
    background:repeating-linear-gradient(135deg,currentColor 0 1px,transparent 1px 5px);
}
.hero[data-layout="hero-inset-illustration"] .hero-image > img {
    position:relative; aspect-ratio:1.65; border-radius:0 4rem 0 0;
}
.hero[data-layout="hero-inset-illustration"] .button { border-radius:0; }

/* Dining. Keep the invitation above the picture, with a solid booking action. */
.hero[data-layout="hero-picture-action-stage"] > .shell.row { justify-items:center; text-align:center; gap:1rem; }
.hero[data-layout="hero-picture-action-stage"] :is(h1,h2) { font-size:clamp(min(2.5rem,10cqi),8cqi,6.6rem); }
.hero[data-layout="hero-picture-action-stage"] .lead { font-weight:500; font-style:italic; }
.hero[data-layout="hero-picture-action-stage"] .lead::before,
.hero[data-layout="hero-picture-action-stage"] .lead::after {
    content:""; display:inline-block; width:.48em; height:.48em; margin:0 .8em .13em;
    background:var(--accent); transform:rotate(45deg);
}
.hero[data-layout="hero-picture-action-stage"] .content-copy { grid-row:3; max-width:57ch; }
.hero[data-layout="hero-picture-action-stage"] .hero-image {
    grid-area:4/1; min-height:16rem; align-self:stretch; margin-top:1rem;
}
.hero[data-layout="hero-picture-action-stage"] .hero-image > img {
    height:100%; aspect-ratio:2.7; min-height:16rem; object-position:center 58%;
    border-radius:50% 50% .65rem .65rem / 22% 22% .65rem .65rem;
}
.hero[data-layout="hero-picture-action-stage"] .button {
    grid-area:4/1; align-self:end; position:relative; z-index:1; padding:1.15em 2em;
    width:min(22rem,100% - 2rem); margin-block:1.5rem; border-radius:3rem;
    box-shadow:0 0 0 4px var(--accent-text),0 8px 24px #0004;
}
.hero[data-layout="hero-picture-action-stage"] .button:focus-visible {
    outline-color:#111; outline-offset:4px; box-shadow:0 0 0 10px white;
}
.hero[data-layout="hero-picture-action-stage"] > .shell.row:not(:has(.hero-image)) .button {
    width:fit-content; margin-block:1rem 0; box-shadow:none;
}

/* Workshops. A marked action column closes the image and session brief. */
.hero[data-layout="hero-enquiry-triptych"] > .shell.row { gap:1.25rem; }
.hero[data-layout="hero-enquiry-triptych"] :is(h1,h2) { font-size:clamp(min(2.4rem,9cqi),5.6cqi,4.5rem); }
.hero[data-layout="hero-enquiry-triptych"] .lead { padding-block-start:1rem; border-top:1px solid var(--opening-rule); }
.hero[data-layout="hero-enquiry-triptych"] .hero-image > img {
    height:100%; aspect-ratio:1.8; clip-path:polygon(0 0,100% 0,100% 83%,80% 100%,0 100%);
}
.hero[data-layout="hero-enquiry-triptych"] .button {
    width:100%; border-radius:0; justify-content:space-between; text-align:start; gap:1em; padding:1.2em;
}
.hero[data-layout="hero-enquiry-triptych"] .button::after {
    content:""; flex:none; width:1.3em; aspect-ratio:1; background:currentColor;
    clip-path:polygon(0 90%,73% 17%,18% 17%,18% 0,100% 0,100% 82%,83% 82%,83% 27%,10% 100%);
}

/* Interior design. Wide photograph, collection caption and a separate title. */
.hero[data-layout="hero-frontispiece-brief"] .hero-image > img {
    aspect-ratio:1.45; object-position:center 58%; border-radius:.4rem 14cqi .4rem .4rem;
}
.hero[data-layout="hero-frontispiece-brief"] .lead { line-height:1.3; font-weight:500; }
.hero[data-layout="hero-frontispiece-brief"] .lead::before {
    content:""; display:block; width:5.25rem; height:1.75rem; margin-bottom:.85em;
    background:radial-gradient(circle closest-side,currentColor 96%,transparent 100%) left / 33.333% 100% no-repeat,
        radial-gradient(circle closest-side,var(--accent) 96%,transparent 100%) center / 33.333% 100% no-repeat,
        radial-gradient(circle closest-side,transparent 78%,currentColor 80% 94%,transparent 96%) right / 33.333% 100% no-repeat;
}
.hero[data-layout="hero-frontispiece-brief"] .button { border-radius:.25rem; }

@container hero-opening (min-width:56em) {
    .hero[data-layout="hero-reference-companion"] > .shell.row {
        grid-template-columns:minmax(0,1.08fr) minmax(0,1fr); column-gap:3rem; align-items:start;
    }
    .hero[data-layout="hero-reference-companion"] :is(h1,h2,.lead) { grid-column:1/-1; }
    .hero[data-layout="hero-reference-companion"] :is(h1,h2) {
        --compass:min(12cqi,9rem); position:relative; min-height:var(--compass); max-width:none;
        display:grid; align-items:center; padding-inline-end:calc(var(--compass) + 2rem);
    }
    .hero[data-layout="hero-reference-companion"] :is(h1,h2)::before,
    .hero[data-layout="hero-reference-companion"] :is(h1,h2)::after {
        content:""; position:absolute; inset-inline-end:0; width:var(--compass); aspect-ratio:1;
        top:50%; transform:translateY(-50%); border-radius:50%; pointer-events:none;
    }
    .hero[data-layout="hero-reference-companion"] :is(h1,h2)::before {
        background:repeating-conic-gradient(currentColor 0 1deg,transparent 1deg 9deg);
        mask:radial-gradient(circle,transparent 56%,black 57% 58%,transparent 59% 63%,black 64%);
    }
    .hero[data-layout="hero-reference-companion"] :is(h1,h2)::after {
        background:linear-gradient(140deg,var(--accent) 50%,currentColor 50%);
        clip-path:polygon(50% 12%,55% 39%,72% 28%,61% 45%,88% 50%,61% 55%,72% 72%,55% 61%,50% 88%,45% 61%,28% 72%,39% 55%,12% 50%,39% 45%,28% 28%,45% 39%);
    }
    .hero[data-layout="hero-reference-companion"] .content-copy { grid-area:3/1; }
    .hero[data-layout="hero-reference-companion"] .button { grid-area:4/1; }
    .hero[data-layout="hero-reference-companion"] .hero-image {
        grid-column:2; grid-row:3/5; position:sticky; top:1.25rem; align-self:start;
    }
    .hero[data-layout="hero-reference-companion"] .hero-image > img { max-height:70vh; }
    .hero[data-layout="hero-reference-companion"] > .shell.row:not(:has(.hero-image)) .content-copy { grid-column:1/-1; }

    /* The float reserves the same space as the image. Long prose can use the
       entire width again below the swatch, even after the author edits it. */
    .hero[data-layout="hero-inset-illustration"] > .shell.row { --swatch-width:36%; --swatch-height:12rem; }
    .hero[data-layout="hero-inset-illustration"] .content-copy {
        grid-area:3/1; display:flow-root; max-width:none;
    }
    .hero[data-layout="hero-inset-illustration"] .hero-image {
        grid-area:3/1; width:var(--swatch-width); height:var(--swatch-height); justify-self:end; align-self:start;
    }
    .hero[data-layout="hero-inset-illustration"] .hero-image > img { height:100%; }
    .hero[data-layout="hero-inset-illustration"] .shell:has(.hero-image) .content-copy::before {
        content:""; float:inline-end; width:var(--swatch-width); height:var(--swatch-height);
        margin-inline-start:2rem; margin-block-end:1rem;
    }
    .hero[data-layout="hero-inset-illustration"] .button { grid-row:4; }

    .hero[data-layout="hero-enquiry-triptych"] > .shell.row {
        grid-template-columns:minmax(0,4fr) minmax(0,5fr) minmax(10rem,2fr);
        gap:1.35rem clamp(1.5rem,3cqi,3.25rem);
    }
    .hero[data-layout="hero-enquiry-triptych"] .hero-image { grid-area:1/1/4; align-self:stretch; }
    .hero[data-layout="hero-enquiry-triptych"] .hero-image > img { aspect-ratio:auto; position:absolute; inset:0; }
    .hero[data-layout="hero-enquiry-triptych"] :is(h1,h2,.lead,.content-copy) { grid-column:2; }
    .hero[data-layout="hero-enquiry-triptych"] .content-copy { grid-row:3; align-self:end; }
    .hero[data-layout="hero-enquiry-triptych"] .button {
        grid-column:-2; grid-row:1/4; flex-direction:column-reverse; align-items:start; align-self:stretch;
        padding:1.3rem; font-size:1.18rem; position:relative;
    }
    /* Keep a long brief from turning the action and photo into page-height strips. */
    .hero[data-layout="hero-enquiry-triptych"] :is(.button,.hero-image) {
        position:sticky; top:1.25rem; max-height:max(18rem,min(42rem,80vh)); min-height:min-content;
    }
    .hero[data-layout="hero-enquiry-triptych"] .button::after { width:min(4em,90%); align-self:end; }
    .hero[data-layout="hero-enquiry-triptych"] > .shell.row:not(:has(.hero-image)) {
        grid-template-columns:minmax(0,3fr) minmax(10rem,1fr);
    }
    .hero[data-layout="hero-enquiry-triptych"] .shell:not(:has(.hero-image)) :is(h1,h2,.lead,.content-copy) { grid-column:1; }
    .hero[data-layout="hero-enquiry-triptych"] > .shell.row:not(:has(.hero-image)) .button { grid-row:1/4; }

    .hero[data-layout="hero-frontispiece-brief"] > .shell.row {
        grid-template-columns:minmax(0,1fr) minmax(0,2.2fr); gap:1.35rem 3rem;
    }
    .hero[data-layout="hero-frontispiece-brief"] .hero-image { grid-column:1/-1; grid-row:1; }
    .hero[data-layout="hero-frontispiece-brief"] .hero-image > img { aspect-ratio:2.85; }
    .hero[data-layout="hero-frontispiece-brief"] .lead { grid-area:2/1/5; border-inline-end:1px solid var(--opening-rule); padding-inline-end:1.5rem; }
    .hero[data-layout="hero-frontispiece-brief"] :is(h1,h2) { grid-area:2/2; font-size:clamp(2rem,5.5cqi,4.5rem); }
    .hero[data-layout="hero-frontispiece-brief"] .content-copy { grid-area:3/2; }
    .hero[data-layout="hero-frontispiece-brief"] .button { grid-area:4/2; }
    .hero[data-layout="hero-frontispiece-brief"] .shell:not(:has(.hero-image)) :is(h1,h2) { grid-row:1; }
    .hero[data-layout="hero-frontispiece-brief"] .shell:not(:has(.hero-image)) .lead { grid-row:1/4; }
    .hero[data-layout="hero-frontispiece-brief"] > .shell.row:not(:has(.hero-image)) .content-copy { grid-row:2; }
    .hero[data-layout="hero-frontispiece-brief"] > .shell.row:not(:has(.hero-image)) .button { grid-row:3; }
}
@container hero-opening (max-width:26em) {
    .hero[data-layout="hero-reference-companion"] .lead { flex-direction:column; align-items:start; }
    {$opening} .button { padding-inline:min(1.25em,5cqi); }
}
@media (forced-colors:active) {
    {$opening} .button { border:2px solid LinkText; }
    {$opening} .button:focus-visible { outline-color:Highlight; }
}

CSS;
    }
}
