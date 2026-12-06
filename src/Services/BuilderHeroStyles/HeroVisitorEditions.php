<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;

final class HeroVisitorEditions
{
    public static function css(): string
    {
        return <<<'CSS'
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]){container-type:inline-size;container-name:visitor-edition;--edition-paper:#fff;--edition-soft:#f2f2ec;--edition-rule:#c5cfc9;padding-block:clamp(2rem,5vw,5rem)}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])[data-tone="tint"]{--edition-paper:#edf5fa;--edition-soft:#e1edf3;--edition-rule:#b4c8d4}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])[data-tone="dark"]{--edition-paper:#152a36;--edition-soft:#203b49;--edition-rule:#536f7b}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])>.shell.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.6rem;max-width:78rem;margin:0 auto;padding-inline:20px;min-width:0}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])>.shell.row>*{width:100%;max-width:100%;min-width:0;margin:0;padding:0}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .builder-block-copy{display:contents}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) :is(h1,h2){grid-row:1;max-width:18ch;margin:0;font-size:clamp(1.65rem,6.5vw,6rem);font-weight:800;line-height:1.01;letter-spacing:-.055em;overflow-wrap:normal;word-break:normal;hyphens:manual}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .lead{grid-row:2;display:block;float:none;max-width:46ch;margin:0;font-size:1.2rem;line-height:1.6;overflow-wrap:normal;word-break:normal;hyphens:manual}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .content-copy{grid-row:4;max-width:70ch;margin:0;font-size:1.0625rem;line-height:1.8;overflow-wrap:normal;word-break:normal;hyphens:manual}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .hero-image{grid-row:3;position:relative;isolation:isolate;margin:0}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .hero-image>img{display:block;width:100%;max-width:100%;height:auto;max-height:none;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .button{grid-row:5;display:inline-flex;align-items:center;justify-content:space-between;gap:1.2rem;justify-self:start;min-height:52px;max-width:100%;width:fit-content;margin:0;padding:1rem 1.4rem;border:1px solid transparent;border-radius:0;background:var(--accent);color:var(--accent-text);font-size:1rem;font-weight:750;line-height:1.5;text-align:start;white-space:normal;overflow-wrap:normal;word-break:normal;text-decoration:none}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .button::after{content:"";flex:0 0 .6rem;width:.6rem;height:.6rem;border-block-start:2px solid currentColor;border-inline-end:2px solid currentColor;transform:rotate(45deg)}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .button:hover{text-decoration:underline;text-underline-offset:.2em}
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .button:focus-visible{outline:3px solid var(--builder-ink);outline-offset:5px}
.hero[data-layout="hero-table-medallion-masthead"]>.shell.row>.hero-image{max-width:15rem;justify-self:center;padding:12px;border:1px solid var(--edition-rule);border-radius:50%;background:var(--edition-soft)}
.hero[data-layout="hero-table-medallion-masthead"] .hero-image>img{aspect-ratio:1;object-fit:cover;border-radius:50%}
.hero[data-layout="hero-table-medallion-masthead"] .lead{padding-block:12px;border-block:1px solid var(--edition-rule)}
.hero[data-layout="hero-retreat-picture-poster"]>.shell.row>.hero-image{padding:12px;background:var(--edition-soft);border-block-end:4px solid var(--accent)}
.hero[data-layout="hero-retreat-picture-poster"] .lead{padding-inline-start:14px;border-inline-start:3px solid var(--accent)}
.hero[data-layout="hero-studio-closing-signature"]>.shell.row>.hero-image{padding:12px;background:var(--edition-soft);border-inline-start:4px solid var(--accent)}
.hero[data-layout="hero-studio-closing-signature"] .lead{font-size:1.6rem;font-weight:650;line-height:1.3;color:var(--builder-ink)}
@container visitor-edition (min-width:58em){
 .hero[data-layout="hero-table-medallion-masthead"]>.shell.row{position:relative;grid-template-columns:repeat(12,minmax(0,1fr));gap:1.5rem;align-items:center;border-block:1px solid var(--edition-rule);padding-block:2rem}
 .hero[data-layout="hero-table-medallion-masthead"]>.shell.row>.hero-image{grid-column:5/9;grid-row:1;width:13rem;justify-self:center}
 .hero[data-layout="hero-table-medallion-masthead"] .lead{grid-column:2/12;grid-row:2;max-width:none;justify-self:center;padding:0;border:0;font-size:.85rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;text-align:center}
 .hero[data-layout="hero-table-medallion-masthead"] :is(h1,h2){grid-column:1/-1;grid-row:3;max-width:17ch;justify-self:center;font-size:clamp(3.5rem,8vw,7rem);text-align:center;margin-block:.5rem 1rem}
 .hero[data-layout="hero-table-medallion-masthead"] .content-copy{grid-column:2/9;grid-row:4;max-width:none;padding-inline-end:2rem}
 .hero[data-layout="hero-table-medallion-masthead"] .button{grid-column:9/12;grid-row:4;justify-self:end;border-radius:100vmax}
 .hero[data-layout="hero-retreat-picture-poster"]>.shell.row{grid-template-columns:repeat(12,minmax(0,1fr));column-gap:2rem;row-gap:1.5rem}
 .hero[data-layout="hero-retreat-picture-poster"] .lead{grid-column:1/-1;grid-row:1;justify-self:center;max-width:none;padding:.5rem 1.2rem;border:1px solid var(--edition-rule);border-radius:100vmax;font-size:.8rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
 .hero[data-layout="hero-retreat-picture-poster"] :is(h1,h2){grid-column:1/-1;grid-row:2;justify-self:center;max-width:20ch;font-size:clamp(3.5rem,7.5vw,6rem);text-align:center;margin-block:1rem}
 .hero[data-layout="hero-retreat-picture-poster"]>.shell.row>.hero-image{grid-column:1/-1;grid-row:3;padding:0 20px 20px 0;border:0;background:transparent}
 .hero[data-layout="hero-retreat-picture-poster"] .hero-image::before{content:"";position:absolute;z-index:-1;inset:20px 0 0 20px;border:1px solid var(--accent);background:var(--edition-soft)}
 .hero[data-layout="hero-retreat-picture-poster"] .hero-image>img{aspect-ratio:2.1;object-fit:cover;object-position:center 58%}
 .hero[data-layout="hero-retreat-picture-poster"] .content-copy{grid-column:1/9;grid-row:4;max-width:none;margin-block-start:.5rem}
 .hero[data-layout="hero-retreat-picture-poster"] .button{grid-column:9/-1;grid-row:4;justify-self:end;align-self:center}
 .hero[data-layout="hero-studio-closing-signature"]>.shell.row{grid-template-columns:repeat(12,minmax(0,1fr));column-gap:2rem;row-gap:2.5rem;align-items:center}
 .hero[data-layout="hero-studio-closing-signature"]>.shell.row>.hero-image{grid-column:1/7;grid-row:1/3;align-self:stretch;display:flex;align-items:center;padding:2rem 1rem 1rem 2rem;border:0;background:var(--edition-soft)}
 .hero[data-layout="hero-studio-closing-signature"] .hero-image::before{content:"";position:absolute;z-index:-1;inset:0 auto auto 0;width:4rem;height:4rem;border-block-start:8px solid var(--accent);border-inline-start:8px solid var(--accent)}
 .hero[data-layout="hero-studio-closing-signature"] .lead{grid-column:8/-1;grid-row:1;align-self:end;max-width:14ch;font-size:clamp(2rem,3.6vw,3rem);line-height:1.13;letter-spacing:-.03em}
 .hero[data-layout="hero-studio-closing-signature"] .content-copy{grid-column:8/-1;grid-row:2;align-self:start;max-width:none;padding-block-start:1.5rem;border-block-start:1px solid var(--edition-rule)}
 .hero[data-layout="hero-studio-closing-signature"] :is(h1,h2){grid-column:1/10;grid-row:3;max-width:none;font-size:clamp(3.5rem,6.6vw,5.8rem);padding-block-start:1.5rem;border-block-start:4px solid var(--accent)}
 .hero[data-layout="hero-studio-closing-signature"] .button{grid-column:10/-1;grid-row:3;justify-self:stretch;align-self:center;padding:1.25rem;line-height:1.6}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])>.shell:not(:has(>.hero-image)){grid-template-columns:minmax(0,1fr);max-width:68rem;justify-items:start}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])>.shell:not(:has(>.hero-image)) :is(h1,h2){grid-column:1;grid-row:1;max-width:20ch;justify-self:start;text-align:start}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])>.shell:not(:has(>.hero-image)) .lead{grid-column:1;grid-row:2;justify-self:start;max-width:48ch;text-align:start}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])>.shell:not(:has(>.hero-image)) .content-copy{grid-column:1;grid-row:3;max-width:75ch;padding:0}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])>.shell:not(:has(>.hero-image)) .button{grid-column:1;grid-row:4;justify-self:start;max-width:100%}
}
@container visitor-edition (max-width:22em){
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) :is(h1,h2){font-size:clamp(1.15rem,10cqi,2.5rem);max-width:none;line-height:1.08;letter-spacing:-.04em}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .lead{font-size:1rem;letter-spacing:normal}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .button{padding-inline:12px;gap:12px}
}
CSS;
    }
}
