<?php

declare(strict_types=1);

namespace App\Services\BuilderHeroStyles;

/** Editorial hero structures using the existing heading, brief and action fields. */
final class EditorialHeaders
{
    public static function css(): string
    {
        return <<<'CSS'
.hero[data-layout="hero-editorial-masthead"] > .shell,
.hero[data-layout="hero-consultation-title-rail"] > .shell,
.hero[data-layout="hero-compact-directory-header"] > .shell,
.hero[data-layout="hero-document-cover"] > .shell {
    display:grid; gap:1.5rem; margin-inline:auto; margin-block-start:0; align-items:start;
}
.hero[data-layout="hero-editorial-masthead"] > .shell > .builder-block-copy,
.hero[data-layout="hero-consultation-title-rail"] > .shell > .builder-block-copy,
.hero[data-layout="hero-compact-directory-header"] > .shell > .builder-block-copy,
.hero[data-layout="hero-document-cover"] > .shell > .builder-block-copy {
    width:100%; max-width:none; min-width:0; padding-inline:0; margin:0;
}
.hero[data-layout="hero-editorial-masthead"] :is(h1,h2,.lead,.content-copy,.button),
.hero[data-layout="hero-consultation-title-rail"] :is(h1,h2,.lead,.content-copy,.button),
.hero[data-layout="hero-compact-directory-header"] :is(h1,h2,.lead,.content-copy,.button),
.hero[data-layout="hero-document-cover"] :is(h1,h2,.lead,.content-copy,.button) {
    margin:0; min-width:0;
}
.hero[data-layout="hero-editorial-masthead"] .button,
.hero[data-layout="hero-consultation-title-rail"] .button,
.hero[data-layout="hero-compact-directory-header"] .button,
.hero[data-layout="hero-document-cover"] .button {
    display:inline-flex; align-items:center; justify-content:center; min-height:44px;
    max-width:100%; box-sizing:border-box; white-space:normal; justify-self:start;
}
.hero[data-layout="hero-editorial-masthead"] > .shell > :is(.hero-image,img),
.hero[data-layout="hero-consultation-title-rail"] > .shell > :is(.hero-image,img),
.hero[data-layout="hero-compact-directory-header"] > .shell > :is(.hero-image,img),
.hero[data-layout="hero-document-cover"] > .shell > :is(.hero-image,img) {
    width:100%; max-width:none; min-width:0; margin:0; padding-inline:0;
}
.hero[data-layout="hero-editorial-masthead"] .hero-image img,
.hero[data-layout="hero-consultation-title-rail"] .hero-image img,
.hero[data-layout="hero-compact-directory-header"] .hero-image img,
.hero[data-layout="hero-document-cover"] .hero-image img {
    display:block; width:100%; max-width:none; height:auto; box-sizing:border-box;
}

/* A large masthead gives way to a separate reading and enquiry band. */
.hero[data-layout="hero-editorial-masthead"] .builder-block-copy {
    display:grid; gap:1.25rem;
}
.hero[data-layout="hero-editorial-masthead"] :is(h1,h2) {
    font-size:clamp(2.75rem,7.2vw,6rem); line-height:1.02; letter-spacing:-.045em;
    max-width:18ch; padding-block-end:1.5rem; border-block-end:2px solid currentColor;
}
.hero[data-layout="hero-editorial-masthead"] .lead {
    font-size:clamp(1.2rem,2.2vw,1.65rem); line-height:1.4; max-width:45ch;
}
.hero[data-layout="hero-editorial-masthead"] .content-copy {
    max-width:65ch;
}
.hero[data-layout="hero-editorial-masthead"] :is(.hero-image img,.shell > img) {
    aspect-ratio:21/8; object-fit:cover; border-radius:0; box-shadow:none;
}
@media (min-width:768px) {
    .hero[data-layout="hero-editorial-masthead"] .builder-block-copy {
        grid-template-columns:minmax(0,2fr) minmax(13rem,1fr); column-gap:clamp(1.5rem,4vw,3rem);
    }
    .hero[data-layout="hero-editorial-masthead"] :is(h1,h2) {
        grid-column:1/-1; max-width:none;
    }
    .hero[data-layout="hero-editorial-masthead"] :is(.lead,.content-copy) {
        grid-column:1; max-width:none; padding-inline-end:clamp(1.5rem,4vw,3rem); border-inline-end:1px solid currentColor;
    }
    .hero[data-layout="hero-editorial-masthead"] .button {
        grid-column:2; grid-row:2/4; align-self:center;
    }
}

/* A title rail stays beside the complete consultation brief, not beside a photo. */
.hero[data-layout="hero-consultation-title-rail"] .builder-block-copy {
    display:grid; gap:1.25rem;
}
.hero[data-layout="hero-consultation-title-rail"] :is(h1,h2) {
    border-block-start:4px solid var(--accent,currentColor); padding-block-start:1rem;
    font-size:clamp(2.25rem,4.2vw,4rem); line-height:1.08; letter-spacing:-.035em;
}
.hero[data-layout="hero-consultation-title-rail"] .lead {
    font-size:clamp(1.15rem,2vw,1.5rem); line-height:1.45; max-width:42ch;
}
.hero[data-layout="hero-consultation-title-rail"] .content-copy {
    max-width:62ch;
}
.hero[data-layout="hero-consultation-title-rail"] :is(.hero-image img,.shell > img) {
    aspect-ratio:16/6; object-fit:cover; border-radius:0; box-shadow:none;
}
@media (min-width:768px) {
    .hero[data-layout="hero-consultation-title-rail"] .builder-block-copy {
        grid-template-columns:minmax(0,2fr) minmax(0,3fr); column-gap:clamp(2rem,5vw,4.5rem);
    }
    .hero[data-layout="hero-consultation-title-rail"] :is(h1,h2) {
        grid-column:1; grid-row:1/4; max-width:13ch;
    }
    .hero[data-layout="hero-consultation-title-rail"] :is(.lead,.content-copy,.button) {
        grid-column:2;
    }
}

/* A small directory header makes the help action visible before the explanatory row. */
.hero[data-layout="hero-compact-directory-header"] .builder-block-copy {
    display:grid; gap:.85rem; border-block-end:1px solid currentColor; padding-block-end:1.25rem;
}
.hero[data-layout="hero-compact-directory-header"] :is(h1,h2) {
    font-size:clamp(1.9rem,3.8vw,3rem); line-height:1.12; letter-spacing:-.025em;
}
.hero[data-layout="hero-compact-directory-header"] .lead {
    font-size:1.1rem; line-height:1.5; max-width:65ch;
}
.hero[data-layout="hero-compact-directory-header"] .content-copy {
    border-block-start:1px solid currentColor; padding-block-start:1rem; max-width:none;
}
.hero[data-layout="hero-compact-directory-header"] :is(.hero-image img,.shell > img) {
    aspect-ratio:5/1; object-fit:cover; border-radius:0; box-shadow:none;
}
@media (min-width:768px) {
    .hero[data-layout="hero-compact-directory-header"] .builder-block-copy {
        grid-template-columns:minmax(0,1fr) minmax(0,max-content); column-gap:2rem;
    }
    .hero[data-layout="hero-compact-directory-header"] :is(h1,h2) {
        grid-column:1; grid-row:1; align-self:center;
    }
    .hero[data-layout="hero-compact-directory-header"] .button {
        grid-column:2; grid-row:1; justify-self:end; align-self:center; max-width:20rem;
    }
    .hero[data-layout="hero-compact-directory-header"] :is(.lead,.content-copy) {
        grid-column:1/-1;
    }
}

/* A cover and standfirst sit above the practical brief and its action footer. */
.hero[data-layout="hero-document-cover"] > .shell {
    grid-template-columns:minmax(0,1fr); grid-template-areas:"title" "standfirst" "brief" "action";
    border-block-start:2px solid currentColor; padding-block-start:1.5rem;
}
.hero[data-layout="hero-document-cover"] > .shell > .builder-block-copy {
    display:contents;
}
.hero[data-layout="hero-document-cover"] :is(h1,h2) {
    grid-area:title; font-size:clamp(2.5rem,5.5vw,5rem); line-height:1.06; letter-spacing:-.035em; max-width:18ch;
}
.hero[data-layout="hero-document-cover"] .lead {
    grid-area:standfirst; font-size:clamp(1.2rem,2.1vw,1.6rem); line-height:1.45; max-width:48ch;
}
.hero[data-layout="hero-document-cover"] .content-copy {
    grid-area:brief; border-block-start:1px solid currentColor; padding-block-start:1.25rem; max-width:70ch;
}
.hero[data-layout="hero-document-cover"] .button {
    grid-area:action;
}
.hero[data-layout="hero-document-cover"] > .shell > :is(.hero-image,img) {
    grid-area:image;
}
.hero[data-layout="hero-document-cover"] :is(.hero-image img,.shell > img) {
    aspect-ratio:4/3; object-fit:cover; border-radius:0; box-shadow:none;
}
.hero[data-layout="hero-document-cover"] > .shell:has(> :is(.hero-image,img)) {
    grid-template-areas:"title" "standfirst" "image" "brief" "action";
}
@media (min-width:768px) {
    .hero[data-layout="hero-document-cover"] > .shell {
        grid-template-columns:minmax(0,2fr) minmax(0,1fr);
        grid-template-areas:"title title" "standfirst standfirst" "brief action";
        column-gap:clamp(1.5rem,4vw,3rem); row-gap:1.5rem;
    }
    .hero[data-layout="hero-document-cover"] > .shell:has(> :is(.hero-image,img)) {
        grid-template-areas:"title image" "standfirst image" "brief action";
    }
    .hero[data-layout="hero-document-cover"] > .shell > .hero-image {
        align-self:stretch;
    }
    .hero[data-layout="hero-document-cover"] :is(.hero-image img,.shell > img) {
        height:100%; min-height:14rem; max-height:30rem;
    }
    .hero[data-layout="hero-document-cover"] .button {
        align-self:start; margin-block-start:1.25rem; justify-self:end;
    }
}
/* The print and its paper share one grid cell. A selected photo replaces both. */
.hero[data-illustrated] > .shell > .hero-print {
    display:block; width:100%; height:auto; min-width:0; overflow:hidden; margin:0; padding:0;
    grid-area:2/1; z-index:1; pointer-events:none; aspect-ratio:10/3;
}
.hero[data-illustrated] > .shell:has(> .hero-print) :is(h1,h2,.lead) {
    text-wrap:balance;
}
.hero[data-illustrated] > .shell:has(> .hero-print)::after {
    content:""; display:block; grid-area:2/1; align-self:stretch;
    background:linear-gradient(135deg,#fff1cd,#ffc2ac);
}
.hero[data-illustrated][data-layout="hero-editorial-masthead"] > .shell::after {
    background:linear-gradient(115deg,#ff6b48 38%,#ffd85b 38%);
}
@media (max-width:767.98px) {
    .hero[data-illustrated] > .shell > .hero-print {
        aspect-ratio:1.62;
    }
}
.hero[data-illustrated][data-layout="hero-document-cover"] > .shell:has(> .hero-print) {
    grid-template-areas:"title" "standfirst" "image" "brief" "action";
}
.hero[data-illustrated][data-layout="hero-document-cover"] > .shell > .hero-print,
.hero[data-illustrated][data-layout="hero-document-cover"] > .shell:has(> .hero-print)::after {
    grid-area:image; aspect-ratio:24/23; width:100%; max-width:26rem;
    place-self:center; border-radius:50% 50% 0 0;
}
.hero[data-illustrated][data-layout="hero-document-cover"] > .shell:has(> .hero-print)::after {
    background:linear-gradient(160deg,#ffe7b4,#efb07a);
}
@media (min-width:768px) {
    .hero[data-illustrated][data-layout="hero-document-cover"] > .shell:has(> .hero-print) {
        grid-template-areas:"title image" "standfirst image" "brief image" "action image";
        grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);
    }
    .hero[data-illustrated][data-layout="hero-document-cover"] > .shell:has(> .hero-print) :is(h1,h2) {
        align-self:end;
    }
    .hero[data-illustrated][data-layout="hero-document-cover"] > .shell:has(> .hero-print) .button {
        justify-self:start; margin-block-start:0;
    }
}
CSS;
    }
}
