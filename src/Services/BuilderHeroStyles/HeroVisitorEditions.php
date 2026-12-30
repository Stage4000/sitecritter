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
.hero[data-layout="hero-table-medallion-masthead"] .lead{padding-block:12px;border-block:1px solid var(--edition-rule)}
.hero[data-layout="hero-retreat-picture-poster"]>.shell.row>.hero-image{padding:12px;background:var(--edition-soft);border-block-end:4px solid var(--accent)}
.hero[data-layout="hero-retreat-picture-poster"] .lead{padding-inline-start:14px;border-inline-start:3px solid var(--accent)}
.hero[data-layout="hero-studio-closing-signature"]>.shell.row>.hero-image{padding:12px;background:var(--edition-soft);border-inline-start:4px solid var(--accent)}
.hero[data-layout="hero-studio-closing-signature"] .lead{font-size:1.6rem;font-weight:650;line-height:1.3;color:var(--builder-ink)}
/* Reserve the picture position for local decorative artwork until the owner adds a photo. */
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) :is(h1,h2,.lead) { text-wrap:balance; }
.hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"])>.shell:not(:has(>.hero-image))::after {
 content:""; grid-row:3; grid-column:1; justify-self:center; box-sizing:border-box; width:100%; min-width:0; pointer-events:none;
}
.hero[data-layout="hero-table-medallion-masthead"]>.shell:not(:has(>.hero-image))::after {
 max-width:11rem; aspect-ratio:1; border-radius:50%; box-shadow:0 0 0 .3rem var(--edition-paper),0 0 0 calc(.3rem + 1px) var(--edition-rule);
 background:
  radial-gradient(ellipse 6% 3% at 58% 43%,#ffedb6 90%,transparent 100%),
  radial-gradient(ellipse 7% 12% at 57% 32%,#245244 93%,transparent 100%),
  radial-gradient(ellipse 10% 5% at 46% 36%,#56835c 92%,transparent 100%),
  radial-gradient(circle at 60% 53%,#f06733 0 12%,#bd3822 12.5% 14%,transparent 14.5%),
  radial-gradient(circle at 41% 54%,#ffbd3c 0 15%,#ed8223 15.5% 17%,transparent 17.5%),
  radial-gradient(circle,#fff1d3 0 49%,var(--accent) 49.5% 50%,#fff1d3 50.5% 55%,transparent 55.5% 66%,var(--accent) 66.5%),
  repeating-conic-gradient(var(--accent) 0 3deg,#fff1d3 3deg 9deg);
}
.hero[data-layout="hero-retreat-picture-poster"]>.shell:not(:has(>.hero-image))::after {
 aspect-ratio:2.25; border-radius:50% 50% 0 0 / 36% 36% 0 0; border-bottom:.4rem solid var(--accent);
 background:
  radial-gradient(ellipse 45% 42% at 90% 116%,#173d3c 99%,transparent 100%),
  radial-gradient(ellipse 70% 54% at 4% 117%,#245651 99%,transparent 100%),
  radial-gradient(ellipse 69% 57% at 102% 108%,#508679 99%,transparent 100%),
  radial-gradient(ellipse 68% 55% at 7% 104%,#85ab91 99%,transparent 100%),
  radial-gradient(ellipse 75% 55% at 90% 93%,#b0c7a4 99%,transparent 100%),
  radial-gradient(circle at 64% 39%,#f1743d 0 9%,transparent 9.2%),
  radial-gradient(ellipse 10% 1% at 31% 32%,#fff5d8 96%,transparent),
  radial-gradient(ellipse 7% 1.2% at 37% 28%,#fff5d8 96%,transparent),
  linear-gradient(#b1d6d0,#ffe0ac 58%);
}
.hero[data-layout="hero-studio-closing-signature"]>.shell:not(:has(>.hero-image))::after {
 aspect-ratio:1.6; border: .6rem solid var(--edition-soft);
 background:
  repeating-linear-gradient(90deg,#ffffff18 0 1px,transparent 1px 4px),
  repeating-linear-gradient(#14232314 0 1px,transparent 1px 4px),
  repeating-radial-gradient(circle at 0 100%,#f6dcab 0 7%,var(--accent) 7.3% 14%) left top/50% 50% no-repeat,
  radial-gradient(circle at 50% 100%,#361d2d 0 24%,#d65335 24.5% 47%,#e9ad49 47.5%) right top/50% 50% no-repeat,
  repeating-conic-gradient(#d65335 0 25%,#f5d9a7 25% 50%) left bottom/12.5% 25% repeat,
  var(--edition-soft);
}
@container visitor-edition (min-width:22em) and (max-width:58em){
 .hero:is([data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) :is(h1,h2){font-size:clamp(2.25rem,10.5cqi,4.75rem);line-height:1.03}
 .hero[data-layout="hero-studio-closing-signature"] .lead{font-size:1.05rem;letter-spacing:.035em;font-weight:500;padding-inline-start:1rem;border-inline-start:.2rem solid var(--accent)}
}
@container visitor-edition (min-width:58em){
 .hero[data-layout="hero-table-medallion-masthead"]>.shell.row{position:relative;grid-template-columns:repeat(12,minmax(0,1fr));gap:1.5rem;align-items:center;border-block:1px solid var(--edition-rule);padding-block:2rem}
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
 .hero[data-layout="hero-table-medallion-masthead"]>.shell:not(:has(>.hero-image))::after{grid-column:5/9;grid-row:1}
 .hero[data-layout="hero-retreat-picture-poster"]>.shell:not(:has(>.hero-image))::after{grid-column:1/-1;aspect-ratio:4.5}
 .hero[data-layout="hero-studio-closing-signature"]>.shell:not(:has(>.hero-image))::after{grid-column:1/7;grid-row:1/3;align-self:center}
}
@container visitor-edition (max-width:22em){
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) :is(h1,h2){font-size:clamp(1.15rem,10cqi,2.5rem);max-width:none;line-height:1.08;letter-spacing:-.04em}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .lead{font-size:1rem;letter-spacing:normal}
 .hero:is([data-layout="hero-table-medallion-masthead"],[data-layout="hero-retreat-picture-poster"],[data-layout="hero-studio-closing-signature"]) .button{padding-inline:12px;gap:12px}
}
/* With a photo, frame the table in an arch. Leave the drawn medallion for text-only introductions. */
.hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image):not([data-tone="dark"]):not([data-tone="tint"]){--builder-ink:#392720;--edition-rule:#c7b7a3;color:var(--builder-ink);background:#fbf6eb}
.hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image)>.shell.row{row-gap:clamp(1rem,2.2cqi,1.75rem);padding-inline:clamp(1.125rem,5cqi,4.5rem);align-items:center}
.hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) :is(h1,h2){font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(2.25rem,8.6cqi,5.25rem));font-weight:500;line-height:1.02;letter-spacing:-.052em;overflow-wrap:anywhere;max-width:15ch;color:inherit}
.hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) .lead{font-size:var(--sc-text-subheading-size,.875rem);font-weight:700;letter-spacing:.08em;line-height:1.55;padding:0;border:0;overflow-wrap:anywhere;color:inherit}
.hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) .content-copy{font-size:1.0625rem;line-height:1.63;max-width:42ch;color:inherit;overflow-wrap:anywhere}
.hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) .button{min-block-size:3rem;border-radius:.25rem;white-space:normal;overflow-wrap:anywhere}
.hero[data-layout="hero-table-medallion-masthead"]>.shell.row>.hero-image{position:relative;width:100%;max-width:35rem;justify-self:center;padding:clamp(.45rem,1.1cqi,.9rem);border:1px solid var(--edition-rule);background:none;border-radius:50% 50% .25rem .25rem / 36% 36% .25rem .25rem}
.hero[data-layout="hero-table-medallion-masthead"] .hero-image>img{border-radius:50% 50% .125rem .125rem / 35% 35% .125rem .125rem;aspect-ratio:5/4;object-fit:cover}
@container visitor-edition (max-width:22em){
 .hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) :is(h1,h2){font-size:clamp(1.15rem,10cqi,2.5rem);max-width:none;line-height:1.08;letter-spacing:-.04em;overflow-wrap:normal;word-break:normal;hyphens:manual}
}
@container visitor-edition (min-width:58em){
 .hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image)>.shell.row{border:0;padding-block:0;column-gap:clamp(.75rem,2cqi,1.5rem);grid-template-rows:1fr auto auto 1fr}
 .hero[data-layout="hero-table-medallion-masthead"]>.shell.row>.hero-image{grid-column:7/-1;grid-row:1/5;justify-self:end}
 .hero[data-layout="hero-table-medallion-masthead"] .hero-image>img{aspect-ratio:4/5}
 .hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) .lead{grid-column:1/7;grid-row:1;justify-self:start;align-self:end;text-align:start;text-transform:uppercase}
 .hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) .lead::before{content:"";display:block;width:3.5rem;height:0;border-block-start:3px double currentColor;margin-block-end:1rem}
 .hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) :is(h1,h2){grid-column:1/7;grid-row:2;justify-self:start;margin:0;text-align:start;font-size:var(--sc-text-heading-size,clamp(3rem,6.4cqi,5.75rem))}
 .hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) .content-copy{grid-column:1/7;grid-row:3;padding-inline-end:1rem}
 .hero[data-layout="hero-table-medallion-masthead"]:has(.hero-image) .button{grid-column:1/7;grid-row:4;justify-self:start;align-self:start}
}
CSS;
    }
}
