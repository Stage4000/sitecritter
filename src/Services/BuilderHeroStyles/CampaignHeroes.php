<?php

declare(strict_types=1);

namespace App\Services\BuilderHeroStyles;

/** Typographic campaign compositions using the existing editable hero fields. */
final class CampaignHeroes
{
    public static function css(): string
    {
        return <<<'CSS'
/* The Bootstrap shell remains opt-in; these recipes place its existing content. */
.hero[data-layout="hero-campaign-poster"] > .shell.row,
.hero[data-layout="hero-event-billboard"] > .shell.row,
.hero[data-layout="hero-launch-three-zone"] > .shell.row,
.hero[data-layout="hero-opening-letter"] > .shell.row {
    display:grid;
    grid-template-columns:minmax(0,1fr);
    gap:clamp(1rem,2.5vw,1.75rem);
    margin-inline:auto;
    margin-block-start:0;
    align-items:start;
}
.hero[data-layout="hero-campaign-poster"] > .shell.row > *,
.hero[data-layout="hero-event-billboard"] > .shell.row > *,
.hero[data-layout="hero-launch-three-zone"] > .shell.row > *,
.hero[data-layout="hero-opening-letter"] > .shell.row > * {
    min-width:0;
    width:auto;
    max-width:100%;
    padding-inline:0;
    margin-block-start:0;
}
.hero[data-layout="hero-campaign-poster"] .builder-block-copy,
.hero[data-layout="hero-event-billboard"] .builder-block-copy,
.hero[data-layout="hero-launch-three-zone"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-campaign-poster"] :where(h1,h2,.lead,.content-copy,.button),
.hero[data-layout="hero-event-billboard"] :where(h1,h2,.lead,.content-copy,.button),
.hero[data-layout="hero-launch-three-zone"] :where(h1,h2,.lead,.content-copy,.button),
.hero[data-layout="hero-opening-letter"] :where(h1,h2,.lead,.content-copy,.button) {
    min-width:0;
    max-width:100%;
    margin:0;
    overflow-wrap:anywhere;
}
.hero[data-layout="hero-campaign-poster"] .button,
.hero[data-layout="hero-event-billboard"] .button,
.hero[data-layout="hero-launch-three-zone"] .button {
    justify-self:start;
    min-height:44px;
    line-height:1.4;
    white-space:normal;
}
.hero[data-layout="hero-campaign-poster"] .hero-image img,
.hero[data-layout="hero-event-billboard"] .hero-image img,
.hero[data-layout="hero-launch-three-zone"] .hero-image img,
.hero[data-layout="hero-opening-letter"] .hero-image img {
    display:block;
    width:100%;
    max-width:100%;
    height:auto;
    margin:0;
    box-shadow:none;
}

/* Poster: the large statement and offset brief are different reading scales. */
.hero[data-layout="hero-campaign-poster"] :is(h1,h2) {
    max-width:15ch;
    font-size:clamp(2.6rem,8vw,7rem);
    line-height:.98;
    letter-spacing:-.045em;
    font-weight:800;
}
.hero[data-layout="hero-campaign-poster"] .lead {
    max-width:32ch;
    font-size:clamp(1.15rem,2.4vw,1.7rem);
    line-height:1.35;
}
.hero[data-layout="hero-campaign-poster"] .content-copy { max-width:48ch; }
.hero[data-layout="hero-campaign-poster"] > .shell > :is(.hero-image,img) {
    max-width:17rem;
    justify-self:start;
    align-self:end;
}
.hero[data-layout="hero-campaign-poster"] :is(.hero-image img,.shell > img) {
    aspect-ratio:1;
    object-fit:contain;
    border-radius:0;
}

/* Billboard: the participation brief and action share their own ruled band. */
.hero[data-layout="hero-event-billboard"] :is(h1,h2) {
    max-width:20ch;
    justify-self:center;
    text-align:center;
    font-size:clamp(2.25rem,5.5vw,5rem);
    line-height:1.05;
    letter-spacing:-.035em;
}
.hero[data-layout="hero-event-billboard"] .lead {
    justify-self:center;
    max-width:48ch;
    text-align:center;
    font-size:clamp(1.1rem,2vw,1.4rem);
    line-height:1.5;
}
.hero[data-layout="hero-event-billboard"] .content-copy {
    border-block-start:1px solid currentColor;
    padding-block-start:1.25rem;
}
.hero[data-layout="hero-event-billboard"] :is(.hero-image img,.shell > img) {
    display:block;
    width:100%;
    max-width:100%;
    height:auto;
    aspect-ratio:21 / 8;
    object-fit:cover;
    border-radius:0;
}

/* Launch: text / optional media / a short orientation-and-action column. */
.hero[data-layout="hero-launch-three-zone"] { container:launch / inline-size; }
.hero[data-layout="hero-launch-three-zone"][data-tone="light"] { background:#fbf7ef; }
.hero[data-layout="hero-launch-three-zone"] > .shell.row {
    max-width:80rem;
    padding:0 clamp(1rem,4cqi,3rem);
    gap:clamp(1rem,2.25cqi,2rem);
    margin:0 auto;
}
.hero[data-layout="hero-launch-three-zone"] :is(h1,h2) {
    grid-row:1;
    font-weight:650;
    max-width:16ch;
    font-size:clamp(1.2rem,8.75cqi,5rem);
    line-height:1.06;
    letter-spacing:-.052em;
    text-wrap:balance;
}
.hero[data-layout="hero-launch-three-zone"] :is(h1,h2)::before {
    content:"";
    display:block;
    width:1.15em;
    height:.52em;
    margin-bottom:.35em;
    background:repeating-radial-gradient(ellipse 50% 100% at 50% 100%,transparent 0 12%,var(--accent) 13% 21%,transparent 22% 28%);
    border-radius:50% 50% 0 0 / 100% 100% 0 0;
}
.hero[data-layout="hero-launch-three-zone"] .lead {
    grid-row:2;
    max-width:38ch;
    font-size:clamp(1.125rem,1.85cqi,1.5rem);
    line-height:1.28;
    font-weight:650;
    letter-spacing:-.018em;
}
.hero[data-layout="hero-launch-three-zone"] .content-copy {
    max-width:52ch;
    line-height:1.65;
}
.hero[data-layout="hero-launch-three-zone"] .button {
    align-self:start;
    padding:.9rem 1.25rem;
    border-radius:0;
    text-align:start;
    font-weight:700;
}
.hero[data-layout="hero-launch-three-zone"] .button:focus-visible {
    outline:3px solid var(--builder-ink);
    outline-offset:4px;
}
.hero[data-layout="hero-launch-three-zone"] > .shell.row > .hero-image {
    grid-row:3;
    width:100%;
    position:relative;
}
.hero[data-layout="hero-launch-three-zone"] .hero-image > img {
    aspect-ratio:3 / 2;
    max-height:none;
    object-fit:cover;
    border-radius:0;
}
.hero[data-layout="hero-launch-three-zone"] .hero-image::after {
    content:"";
    position:absolute;
    inset:0;
    border:1px solid #fff9;
    margin:clamp(.5rem,1cqi,1rem);
    pointer-events:none;
}
@container launch (min-width:62em) {
    .hero[data-layout="hero-launch-three-zone"] > .shell.row {
        grid-template-columns:minmax(0,1fr) minmax(0,1fr);
        grid-template-rows:1fr auto 1fr;
        column-gap:clamp(2rem,3cqi,3rem);
        border-block:1px solid currentColor;
        padding-block:clamp(1.5rem,3cqi,2.75rem);
    }
    .hero[data-layout="hero-launch-three-zone"] > .shell.row:has(> .hero-image) {
        grid-template-columns:minmax(0,1.22fr) minmax(0,1.55fr) minmax(0,1.1fr);
    }
    .hero[data-layout="hero-launch-three-zone"] :is(h1,h2) {
        grid-column:1;
        grid-row:1 / -1;
        align-self:center;
        font-size:clamp(1.75rem,4.3cqi,3.5rem);
    }
    .hero[data-layout="hero-launch-three-zone"] > .shell.row > .hero-image {
        grid-column:2;
        grid-row:1 / -1;
        align-self:center;
    }
    .hero[data-layout="hero-launch-three-zone"] .hero-image > img { aspect-ratio:1.14; }
    .hero[data-layout="hero-launch-three-zone"] .lead { grid-column:-2 / -1; grid-row:1; align-self:end; }
    .hero[data-layout="hero-launch-three-zone"] .content-copy { grid-column:-2 / -1; grid-row:2; }
    .hero[data-layout="hero-launch-three-zone"] .button { grid-column:-2 / -1; grid-row:3; }
}

/* Letter: prose stays together; the action reads as a closing invitation. */
.hero[data-layout="hero-opening-letter"] > .shell.row { max-width:48rem; }
.hero[data-layout="hero-opening-letter"] > .shell.row > .builder-block-copy { max-width:62ch; justify-self:center; }
.hero[data-layout="hero-opening-letter"] :is(h1,h2) {
    max-width:24ch;
    font-size:clamp(1.85rem,3.3vw,2.65rem);
    line-height:1.2;
    letter-spacing:-.025em;
}
.hero[data-layout="hero-opening-letter"] .lead {
    margin-block:1.15rem 1.5rem;
    font-size:1rem;
    line-height:1.6;
}
.hero[data-layout="hero-opening-letter"] .content-copy { line-height:1.85; }
.hero[data-layout="hero-opening-letter"] .button {
    display:inline-flex;
    align-items:center;
    min-height:44px;
    margin-block-start:1.5rem;
    padding:.45rem 0;
    color:inherit;
    background:transparent;
    border:0;
    border-block-end:1px solid currentColor;
    border-radius:0;
    line-height:1.5;
    white-space:normal;
}
.hero[data-layout="hero-opening-letter"] > .shell > :is(.hero-image,img) {
    width:7rem;
    max-width:100%;
    justify-self:start;
}
.hero[data-layout="hero-opening-letter"] :is(.hero-image img,.shell > img) {
    display:block;
    width:100%;
    height:auto;
    aspect-ratio:1;
    object-fit:cover;
    border-radius:50%;
}

@media (min-width:768px) {
    /* Campaign poster and event billboard use their own container widths
       in HeroCampaignArtDirection. Viewport placement creates implicit tracks
       when the hero is narrower than the desktop composition. */
    .hero[data-layout="hero-opening-letter"] > .shell.row:has(> .hero-image,> img) {
        max-width:58rem;
        grid-template-columns:minmax(0,62ch) 7rem;
        gap:clamp(1.5rem,5vw,4rem);
        justify-content:center;
    }
    .hero[data-layout="hero-opening-letter"] > .shell.row:has(> .hero-image,> img) .builder-block-copy { justify-self:start; }
    .hero[data-layout="hero-opening-letter"] .builder-block-copy { grid-column:1; grid-row:1; }
    .hero[data-layout="hero-opening-letter"] > .shell > :is(.hero-image,img) { grid-column:2; grid-row:1; }
}
CSS;
    }
}
