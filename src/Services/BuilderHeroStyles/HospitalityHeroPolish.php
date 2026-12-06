<?php
declare(strict_types=1);

namespace App\Services\BuilderHeroStyles;

/** Art direction for two existing identities; no additional catalog entries. */
final class HospitalityHeroPolish
{
    public static function css(): string
    {
        return <<<'CSS'
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]){--hospitality-paper:#fbf4e8;--hospitality-ink:#252b25;--hospitality-muted:#505a50;background:var(--hospitality-paper);color:var(--hospitality-ink);--builder-ink:var(--hospitality-ink);--muted:var(--hospitality-muted);container-type:inline-size;container-name:hospitality-hero;padding-block:clamp(2rem,5vw,4.5rem)}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"])[data-tone="tint"]{--hospitality-paper:#eef2e9}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"])[data-tone="dark"]{--hospitality-paper:#17231d;--hospitality-ink:#f7f4e9;--hospitality-muted:#d1d9cf}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"])>.shell.row{display:grid;grid-template-columns:minmax(0,1fr);width:100%;max-width:80rem;gap:2.5rem;margin:0 auto;padding-inline:clamp(1rem,4vw,3rem)}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"])>.shell.row>*{width:100%;max-width:100%;min-width:0;margin:0;padding:0}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy{display:flex;flex-direction:column;gap:1.4rem;align-items:center;max-width:64rem;justify-self:center;text-align:center}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy :is(h1,h2){order:2;max-width:16ch;margin:0;color:inherit;font-size:clamp(2.5rem,7.8vw,6rem);font-weight:800;line-height:.99;letter-spacing:-.055em;overflow-wrap:anywhere}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy .lead{order:1;display:block;float:none;max-width:100%;margin:0;color:inherit;font-size:.75rem;font-weight:750;line-height:1.6;letter-spacing:.1em;text-transform:uppercase;overflow-wrap:anywhere}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy .content-copy{order:3;max-width:55ch;margin:0;color:var(--hospitality-muted);font-size:1.0625rem;line-height:1.75;overflow-wrap:anywhere}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy .button{order:4;display:inline-flex;justify-content:center;align-items:center;gap:1.5rem;min-height:48px;max-width:100%;width:fit-content;margin:0;padding:1rem 1.35rem;background:var(--accent);color:var(--accent-text);border:1px solid transparent;border-radius:0;font-size:1rem;font-weight:700;line-height:1.5;white-space:normal;text-align:start;overflow-wrap:anywhere}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .button::after{content:"";flex:0 0 8px;width:8px;height:8px;border-block-start:2px solid currentColor;border-inline-end:2px solid currentColor;transform:rotate(45deg)}
.hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .button:focus-visible{outline:3px solid var(--hospitality-ink);outline-offset:5px}
.hero[data-layout="hero-product-stage"] .builder-block-copy .lead{padding:.4rem 1rem;border-block:1px solid currentColor}
.hero[data-layout="hero-product-stage"]>.shell.row>.hero-image{position:relative;isolation:isolate;grid-row:2;max-width:100%;padding:0 0 16px;border:0;border-radius:0;background:transparent;overflow:visible}
.hero[data-layout="hero-product-stage"]>.shell.row>.hero-image>img{display:block;width:100%;height:auto;max-width:none;aspect-ratio:2.6;object-fit:cover;object-position:center 56%;margin:0;border-radius:2rem 2rem 0 0;box-shadow:none}
.hero[data-layout="hero-product-stage"] .hero-image::after{content:"";position:absolute;inset-inline:0;inset-block-end:0;height:16px;background:conic-gradient(var(--hospitality-ink) 25%,var(--hospitality-paper) 0 50%,var(--hospitality-ink) 0 75%,var(--hospitality-paper) 0) 0 0/32px 32px;pointer-events:none}
.hero[data-layout="hero-cover-note"]>.shell.row{gap:0}
.hero[data-layout="hero-cover-note"]>.shell.row>.hero-image{grid-row:1;grid-column:1;overflow:hidden;border-radius:0}
.hero[data-layout="hero-cover-note"]>.shell.row>.hero-image>img{display:block;width:100%;height:auto;max-width:none;aspect-ratio:1.85;object-fit:cover;object-position:center 48%;margin:0;border-radius:0;box-shadow:none}
.hero[data-layout="hero-cover-note"]>.shell.row>.builder-block-copy{grid-row:2;grid-column:1;position:relative;z-index:1;display:flex;align-items:flex-start;width:calc(100% - 2rem);max-width:66rem;margin:-2.5rem 0 0;padding:clamp(1.25rem,4vw,3rem);border:0;border-block-end:5px solid var(--accent);border-radius:0;background:var(--hospitality-paper);color:var(--hospitality-ink);box-shadow:0 1rem 2rem rgba(0,0,0,.06);text-align:start}
.hero[data-layout="hero-cover-note"] .builder-block-copy .lead{padding-inline-start:.8rem;border-inline-start:3px solid var(--accent)}
.hero[data-layout="hero-cover-note"]>.shell.row:not(:has(>.hero-image))>.builder-block-copy{grid-row:1;width:100%;max-width:66rem;margin:0;box-shadow:none}
@container hospitality-hero (min-width:54em){
 .hero[data-layout="hero-cover-note"]>.shell.row>.builder-block-copy{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:1.5rem 3rem;margin-block-start:-7rem}
 .hero[data-layout="hero-cover-note"] .builder-block-copy .lead{grid-column:1;grid-row:1}
 .hero[data-layout="hero-cover-note"] .builder-block-copy :is(h1,h2){grid-column:1;grid-row:2/4;align-self:start;font-size:clamp(3.25rem,5.6vw,4.5rem);max-width:12ch}
 .hero[data-layout="hero-cover-note"] .builder-block-copy .content-copy{grid-column:2;grid-row:2;align-self:start}
 .hero[data-layout="hero-cover-note"] .builder-block-copy .button{grid-column:2;grid-row:3;align-self:start}
}
@container hospitality-hero (max-width:30em){
 .hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"])>.shell.row{padding-inline:12px}
 .hero[data-layout="hero-product-stage"]>.shell.row>.hero-image>img{aspect-ratio:1.15;border-radius:1.25rem 1.25rem 0 0}
 .hero[data-layout="hero-cover-note"]>.shell.row>.hero-image>img{aspect-ratio:1.1}
 .hero[data-layout="hero-cover-note"]>.shell.row>.builder-block-copy{width:calc(100% - 1rem);padding:1rem}
 .hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy :is(h1,h2){font-size:max(1rem,11cqi);letter-spacing:-.045em;line-height:1.05}
 .hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy .lead{font-size:.7rem;letter-spacing:.045em;padding-inline:.4rem}
 .hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy .button{gap:.65rem;padding:.8rem .75rem}
}
@container hospitality-hero (max-width:18em){
 .hero[data-layout="hero-cover-note"]>.shell.row>.builder-block-copy{padding-inline:12px}
 .hero:is([data-layout="hero-product-stage"],[data-layout="hero-cover-note"]) .builder-block-copy .lead{padding-inline:0;letter-spacing:.025em}
}
CSS;
    }
}
