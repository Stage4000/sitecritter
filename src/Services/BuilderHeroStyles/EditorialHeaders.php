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
/* Print illustrations occupy the media slot until an owner supplies a photo. */
.hero[data-illustrated]:is([data-layout="hero-editorial-masthead"],[data-layout="hero-consultation-title-rail"],[data-layout="hero-document-cover"]) > .shell:not(:has(> :is(.hero-image,img)))::after {
    content:""; display:block; width:100%; min-width:0; pointer-events:none;
}
/* A strip of record sleeves, centred on the label at every crop. */
.hero[data-illustrated][data-layout="hero-editorial-masthead"] > .shell:not(:has(> :is(.hero-image,img)))::after {
    height:clamp(9rem,17vw,14rem);
    background:
        radial-gradient(circle,#fff5dc 0 1.8%,#231834 2% 2.8%,transparent 3%),
        conic-gradient(from 35deg,#ffffff38,transparent 15%,transparent 49%,#ffffff38 50%,transparent 65%),
        radial-gradient(circle,#ff8456 0 15%,#fdd07b 15.5% 18%,#21142f 18.5% 21%,transparent 21.5%),
        radial-gradient(circle,#1c162d 29%,#514063 29.5% 30%,#1c162d 30.5% 36%,#514063 36.5% 37%,#1c162d 37.5% 44%,#514063 44.5% 45%,#1c162d 45.5% 52%,#514063 52.5% 53%,#1c162d 53.5% 61%,transparent 61.5%),
        linear-gradient(120deg,#ffbe6a 32%,#ff8050 32% 52%,var(--accent) 52%);
    background-size:15rem 15rem;
    background-position:center;
    background-repeat:repeat-x;
}
/* A glaze study in three vessels, with a low sun behind the necks. */
.hero[data-illustrated][data-layout="hero-document-cover"] > .shell:not(:has(> :is(.hero-image,img))) {
    grid-template-areas:"title" "standfirst" "image" "brief" "action";
}
.hero[data-illustrated][data-layout="hero-document-cover"] > .shell:not(:has(> :is(.hero-image,img)))::after {
    grid-area:image; aspect-ratio:5/4; max-width:24rem; justify-self:center; border-radius:50% 50% 0 0;
    background:
        linear-gradient(0deg,#382522 10%,transparent 10%),
        radial-gradient(ellipse 22% 3% at 33% 65%,#482d26 91%,#ffc488 94% 99%,transparent 100%),
        linear-gradient(#fbb46b 42%,#9d4e2e 42% 46%,#fbb46b 46% 52%,#9d4e2e 52% 56%,#fbb46b 56%) 19.64% 88%/44% 26% no-repeat,
        radial-gradient(ellipse 10% 11% at 55% 78%,transparent 57%,#fbb46b 60% 98%,transparent 100%),
        radial-gradient(ellipse 7% 1.75% at 76% 60%,#122822 85%,#89a37a 90% 99%,transparent 100%),
        radial-gradient(ellipse 18% 20% at 76% 80%,#254943 99%,transparent 100%),
        linear-gradient(#254943,#254943) 80% 76%/13% 21% no-repeat,
        radial-gradient(ellipse 21% 34% at 51% 73%,var(--accent) 99%,transparent 100%),
        linear-gradient(var(--accent),var(--accent)) 51% 39%/17% 28% no-repeat,
        radial-gradient(circle at 32% 35%,#ec9365 0 16%,transparent 16.5%),#ffe7bf;
}
@media (min-width:768px) {
    .hero[data-illustrated][data-layout="hero-document-cover"] > .shell:not(:has(> :is(.hero-image,img))) {
        grid-template-areas:"title image" "standfirst image" "brief action";
    }
}
/* A repeating border of pressed blooms and paired leaves. */
.hero[data-illustrated][data-layout="hero-consultation-title-rail"] > .shell:not(:has(> :is(.hero-image,img)))::after {
    height:clamp(8rem,15vw,12rem);
    background:
        radial-gradient(ellipse 6% 8% at 50% 43%,#ffb441 94%,transparent 100%),
        radial-gradient(ellipse 10% 18% at 50% 27%,var(--accent) 96%,transparent 100%),
        radial-gradient(ellipse 10% 18% at 50% 59%,var(--accent) 96%,transparent 100%),
        radial-gradient(ellipse 15% 12% at 37% 43%,#e45065 96%,transparent 100%),
        radial-gradient(ellipse 15% 12% at 63% 43%,#e45065 96%,transparent 100%),
        radial-gradient(ellipse 14% 7% at 36% 84%,#265344 96%,transparent 100%),
        radial-gradient(ellipse 14% 7% at 64% 75%,#759266 96%,transparent 100%),
        radial-gradient(ellipse 9% 15% at 0 20%,#eea79d 96%,transparent 100%),
        radial-gradient(ellipse 9% 15% at 100% 20%,#eea79d 96%,transparent 100%),
        linear-gradient(#ffeadb 42%,transparent 42%),
        linear-gradient(90deg,transparent 49%,#265344 49% 51%,transparent 51%),#ffeadb;
    background-size:clamp(10rem,18vw,15rem) 100%;
    background-position:center;
    background-repeat:repeat-x;
}
CSS;
    }
}
