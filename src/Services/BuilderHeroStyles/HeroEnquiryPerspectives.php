<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;

final class HeroEnquiryPerspectives
{
    public static function css(): string
    {
        return <<<'CSS'
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]){container-type:inline-size;container-name:enquiry-perspective;--perspective-paper:#fff;--perspective-soft:#f1f3ef;--perspective-rule:#c8d0cb;padding-block:clamp(2rem,5vw,5rem)}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"])[data-tone="tint"]{--perspective-paper:#edf5fa;--perspective-soft:#e0ecf2;--perspective-rule:#b1c8d5}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"])[data-tone="dark"]{--perspective-paper:#152a36;--perspective-soft:#203b49;--perspective-rule:#52717d}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"])>.shell.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.75rem;max-width:78rem;margin:0 auto;padding-inline:20px;min-width:0}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"])>.shell.row>*{width:100%;max-width:100%;min-width:0;margin:0;padding:0}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .builder-block-copy{display:contents}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) :is(h1,h2){grid-row:1;max-width:17ch;margin:0;font-size:clamp(1.65rem,6.2vw,5.5rem);font-weight:800;line-height:1.02;letter-spacing:-.055em;overflow-wrap:normal;word-break:normal;hyphens:manual}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .lead{grid-row:2;display:block;float:none;max-width:48ch;margin:0;font-size:1.2rem;line-height:1.6;overflow-wrap:normal;word-break:normal;hyphens:manual}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .content-copy{grid-row:4;max-width:72ch;margin:0;font-size:1.0625rem;line-height:1.8;overflow-wrap:normal;word-break:normal;hyphens:manual}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .button{grid-row:5;display:inline-flex;align-items:center;justify-content:space-between;gap:1.25rem;justify-self:start;min-height:52px;max-width:100%;width:fit-content;margin:0;padding:1rem 1.4rem;border:1px solid transparent;border-radius:0;background:var(--accent);color:var(--accent-text);font-size:1rem;font-weight:750;line-height:1.5;text-align:start;white-space:normal;overflow-wrap:normal;word-break:normal;text-decoration:none}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .button::after{content:"";flex:0 0 .6rem;width:.6rem;height:.6rem;border-block-start:2px solid currentColor;border-inline-end:2px solid currentColor;transform:rotate(45deg)}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .button:hover{text-decoration:underline;text-underline-offset:.2em}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .button:focus-visible{outline:3px solid var(--builder-ink);outline-offset:5px}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .hero-image{grid-row:3;position:relative;isolation:isolate;margin:0}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .hero-image>img{display:block;width:100%;max-width:100%;height:auto;max-height:none;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
.hero[data-layout="hero-practical-scene-note"] .lead{padding-inline-start:14px;border-inline-start:3px solid var(--accent)}
.hero[data-layout="hero-practical-scene-note"] .content-copy{padding:18px;background:var(--perspective-soft);border-block-start:4px solid var(--accent)}
.hero[data-layout="hero-persistent-enquiry-margin"] :is(h1,h2){max-width:18ch}
.hero[data-layout="hero-persistent-enquiry-margin"] .hero-image{padding:12px 12px 0 0;background:var(--perspective-soft);border-inline-end:4px solid var(--accent)}
.hero[data-layout="hero-persistent-enquiry-margin"] .content-copy{padding-block-start:1.5rem;border-block-start:1px solid var(--perspective-rule)}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"])>.shell:not(:has(>.hero-image)) .content-copy{grid-row:3}
.hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"])>.shell:not(:has(>.hero-image)) .button{grid-row:4}
@container enquiry-perspective (min-width:58em){
 .hero[data-layout="hero-practical-scene-note"]>.shell.row{grid-template-columns:repeat(12,minmax(0,1fr));gap:2.5rem 0;padding-block-end:1.75rem}
 .hero[data-layout="hero-practical-scene-note"] :is(h1,h2){grid-column:1/9;grid-row:1;max-width:15ch;padding-inline-end:2rem;font-size:clamp(3rem,6.2vw,5.5rem)}
 .hero[data-layout="hero-practical-scene-note"] .lead{grid-column:9/-1;grid-row:1;align-self:end;max-width:none;margin-block-end:.5rem;padding-inline-start:1.5rem;font-size:1.15rem}
 .hero[data-layout="hero-practical-scene-note"] .hero-image{grid-column:1/-1;grid-row:2;align-self:stretch;overflow:hidden;border-radius:3rem 0 0 0}
 .hero[data-layout="hero-practical-scene-note"] .hero-image>img{height:100%;min-height:30rem;aspect-ratio:1.95;object-fit:cover}
 .hero[data-layout="hero-practical-scene-note"] .content-copy{grid-column:8/-1;grid-row:2;position:relative;z-index:1;align-self:center;margin:2.5rem 2.5rem 2.5rem 0;padding:2rem;background:var(--perspective-paper);box-shadow:0 12px 32px #00000014;font-size:1.05rem}
 .hero[data-layout="hero-practical-scene-note"] .button{grid-column:1/7;grid-row:2;position:relative;z-index:2;align-self:end;margin:0 0 -1.75rem 2.5rem;padding:1.3rem 1.7rem;min-width:16rem}
 .hero[data-layout="hero-practical-scene-note"]>.shell:not(:has(>.hero-image)) .content-copy{grid-column:1/9;grid-row:2;max-width:76ch;margin:0;padding:1.75rem;background:var(--perspective-soft);box-shadow:none}
 .hero[data-layout="hero-practical-scene-note"]>.shell:not(:has(>.hero-image)) .button{grid-column:9/-1;grid-row:2;align-self:start;margin:0 0 0 1.5rem;min-width:0}
 .hero[data-layout="hero-persistent-enquiry-margin"]>.shell.row{grid-template-columns:repeat(12,minmax(0,1fr));column-gap:2rem;row-gap:1.75rem;align-items:start}
 .hero[data-layout="hero-persistent-enquiry-margin"] :is(h1,h2){grid-column:1/-1;grid-row:1;max-width:17ch;font-size:clamp(3rem,6.8vw,5.6rem)}
 .hero[data-layout="hero-persistent-enquiry-margin"] .lead{grid-column:1/10;grid-row:2;max-width:48ch;margin-block-end:1rem}
 .hero[data-layout="hero-persistent-enquiry-margin"] .hero-image{grid-column:1/10;grid-row:3}
 .hero[data-layout="hero-persistent-enquiry-margin"] .content-copy{grid-column:1/10;grid-row:4;max-width:75ch}
 .hero[data-layout="hero-persistent-enquiry-margin"] .button{grid-column:10/-1;grid-row:3/5;position:sticky;top:2rem;align-self:start;justify-self:stretch;flex-direction:column;align-items:flex-start;gap:2.5rem;width:100%;padding:1.75rem 1.25rem;font-size:1.2rem;line-height:1.45;border-radius:0 0 2.5rem 0}
 .hero[data-layout="hero-persistent-enquiry-margin"] .button::after{width:1.5rem;height:1.5rem;flex-basis:1.5rem;align-self:flex-end;transform:rotate(45deg);margin-inline-end:.5rem}
 .hero[data-layout="hero-persistent-enquiry-margin"]>.shell:not(:has(>.hero-image)) .content-copy{grid-column:1/10;grid-row:3}
 .hero[data-layout="hero-persistent-enquiry-margin"]>.shell:not(:has(>.hero-image)) .button{grid-column:10/-1;grid-row:3}
}
@container enquiry-perspective (max-width:22em){
 .hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) :is(h1,h2){font-size:clamp(1.15rem,9cqi,2.1rem);max-width:none;line-height:1.08;letter-spacing:-.04em}
 .hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .lead{font-size:1rem}
 .hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .content-copy{font-size:1rem;padding-inline:12px}
 .hero:is([data-layout="hero-practical-scene-note"],[data-layout="hero-persistent-enquiry-margin"]) .button{padding-inline:12px;gap:12px;font-size:1rem}
}
@media(prefers-reduced-motion:reduce){.hero[data-layout="hero-persistent-enquiry-margin"] .button{position:static}}
CSS;
    }
}
