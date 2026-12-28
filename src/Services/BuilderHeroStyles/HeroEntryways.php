<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;

final class HeroEntryways
{
 public static function css(): string
 {
  return <<<'CSS'
.hero[data-layout="hero-standfirst-compass"] { container-type:inline-size;container-name:hero-entryway; }
.hero[data-layout="hero-standfirst-compass"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-standfirst-compass"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-standfirst-compass"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-standfirst-compass"] :is(h1,h2) { grid-row:1;margin:0;max-width:24ch;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-standfirst-compass"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-standfirst-compass"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-standfirst-compass"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;width:fit-content;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-standfirst-compass"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-standfirst-compass"] > .shell.row > :is(.hero-image,img) { grid-row:3;margin:0;padding:0; }
.hero[data-layout="hero-standfirst-compass"] .hero-image > img,.hero[data-layout="hero-standfirst-compass"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-standfirst-compass"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-standfirst-compass"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-checking-console"] { container-type:inline-size;container-name:hero-entryway; }
.hero[data-layout="hero-checking-console"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-checking-console"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-checking-console"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-checking-console"] :is(h1,h2) { grid-row:1;margin:0;max-width:24ch;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-checking-console"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-checking-console"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-checking-console"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;width:fit-content;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-checking-console"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-checking-console"] > .shell.row > :is(.hero-image,img) { grid-row:3;margin:0;padding:0; }
.hero[data-layout="hero-checking-console"] .hero-image > img,.hero[data-layout="hero-checking-console"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-checking-console"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-checking-console"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-afterword-invitation"] { container-type:inline-size;container-name:hero-entryway; }
.hero[data-layout="hero-afterword-invitation"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-afterword-invitation"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-afterword-invitation"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-afterword-invitation"] :is(h1,h2) { grid-row:1;margin:0;max-width:24ch;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-afterword-invitation"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-afterword-invitation"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-afterword-invitation"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;width:fit-content;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-afterword-invitation"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-afterword-invitation"] > .shell.row > :is(.hero-image,img) { grid-row:3;margin:0;padding:0; }
.hero[data-layout="hero-afterword-invitation"] .hero-image > img,.hero[data-layout="hero-afterword-invitation"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-afterword-invitation"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-afterword-invitation"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }

.hero[data-layout="hero-afterword-invitation"] .content-copy { grid-row:2;max-width:78ch; }
.hero[data-layout="hero-afterword-invitation"] .lead { grid-row:4;padding-block-start:1rem;border-block-start:2px solid currentColor; }
.hero[data-layout="hero-afterword-invitation"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:2; }
.hero[data-layout="hero-afterword-invitation"] > .shell.row:not(:has(> :is(.hero-image,img))) .lead { grid-row:3; }
@container hero-entryway (min-width:56em) {
 .hero[data-layout="hero-standfirst-compass"] > .shell.row { grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1.5rem 3rem; }
 .hero[data-layout="hero-standfirst-compass"] .lead { grid-column:1;grid-row:1/5;padding:1.25rem 2rem 0 0;border-block-start:3px solid currentColor;border-inline-end:1px solid currentColor; }
 .hero[data-layout="hero-standfirst-compass"] :is(h1,h2) { grid-column:2;grid-row:1; }
 .hero[data-layout="hero-standfirst-compass"] > .shell.row > :is(.hero-image,img) { grid-column:2;grid-row:2; }
 .hero[data-layout="hero-standfirst-compass"] .content-copy { grid-column:2;grid-row:3; }
 .hero[data-layout="hero-standfirst-compass"] .button { grid-column:2;grid-row:4; }
 .hero[data-layout="hero-standfirst-compass"] > .shell.row:not(:has(> :is(.hero-image,img))) .lead { grid-row:1/4; }
 .hero[data-layout="hero-standfirst-compass"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:2; }
 .hero[data-layout="hero-standfirst-compass"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:3; }
 .hero[data-layout="hero-checking-console"] > .shell.row { grid-template-columns:minmax(0,1.25fr) minmax(0,1.25fr) minmax(8rem,.65fr);gap:1.5rem 2rem; }
 .hero[data-layout="hero-checking-console"] :is(h1,h2,.lead) { grid-column:1/-1; }
 .hero[data-layout="hero-checking-console"] .content-copy { grid-column:1;grid-row:3;align-self:center; }
 .hero[data-layout="hero-checking-console"] > .shell.row > :is(.hero-image,img) { grid-column:2;grid-row:3;align-self:center; }
 .hero[data-layout="hero-checking-console"] .button { grid-column:3;grid-row:3;align-self:stretch;justify-self:stretch;width:100%;border-radius:0;padding:1.25rem; }
 .hero[data-layout="hero-checking-console"] > .shell.row:not(:has(> :is(.hero-image,img))) { grid-template-columns:minmax(0,3fr) minmax(9rem,1fr); }
 .hero[data-layout="hero-checking-console"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-column:2;grid-row:3; }
 .hero[data-layout="hero-afterword-invitation"] > .shell.row { grid-template-columns:minmax(0,3fr) minmax(0,1fr);gap:1.5rem 2rem; }
 .hero[data-layout="hero-afterword-invitation"] :is(h1,h2,.content-copy) { grid-column:1/-1; }
 .hero[data-layout="hero-afterword-invitation"] > .shell.row > :is(.hero-image,img) { grid-column:1/-1;grid-row:3; }
 .hero[data-layout="hero-afterword-invitation"] .hero-image > img { aspect-ratio:21/9;object-fit:cover; }
 .hero[data-layout="hero-afterword-invitation"] .lead { grid-column:1;grid-row:4; }
 .hero[data-layout="hero-afterword-invitation"] .button { grid-column:2;grid-row:4;align-self:center;justify-self:end; }
 .hero[data-layout="hero-afterword-invitation"] > .shell.row:not(:has(> :is(.hero-image,img))) .lead { grid-row:3; }
 .hero[data-layout="hero-afterword-invitation"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:3; }
}

/* Keep the photo and its caption together. The action belongs to both columns. */
.hero[data-layout="hero-captioned-reference"] { container:captioned-reference / inline-size; }
.hero[data-layout="hero-captioned-reference"] > .shell.row {
    display:grid;
    grid-template-columns:minmax(0,1fr);
    gap:clamp(1rem,2.2cqi,1.625rem);
    align-items:start;
    max-width:76rem;
    margin:0 auto;
    padding-inline:clamp(1rem,4cqi,3rem);
}
.hero[data-layout="hero-captioned-reference"] > .shell.row > * { min-width:0; max-width:100%; width:100%; padding:0; margin:0; }
.hero[data-layout="hero-captioned-reference"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-captioned-reference"] :is(h1,h2,.lead,.content-copy,.button) { min-width:0; margin:0; overflow-wrap:anywhere; }
.hero[data-layout="hero-captioned-reference"] :is(h1,h2) {
    grid-row:1;
    font-size:clamp(1.125rem,6.95cqi,5.1rem);
    font-weight:850;
    line-height:1.02;
    letter-spacing:-.055em;
    text-wrap:balance;
}
.hero[data-layout="hero-captioned-reference"] .lead { grid-row:2; font-size:clamp(1.125rem,2.6cqi,2rem); line-height:1.25; max-width:24ch; }
.hero[data-layout="hero-captioned-reference"] .content-copy {
    grid-row:4;
    max-width:62ch;
    padding-inline-start:1rem;
    border-inline-start:.25rem solid var(--accent);
    font-size:1rem;
    line-height:1.65;
}
.hero[data-layout="hero-captioned-reference"] .hero-image { grid-row:3; position:relative; isolation:isolate; }
.hero[data-layout="hero-captioned-reference"] .hero-image > img {
    display:block;
    width:100%;
    height:auto;
    max-height:none;
    margin:0;
    border-radius:clamp(.75rem,2cqi,1.5rem) 35% clamp(.75rem,2cqi,1.5rem) clamp(.75rem,2cqi,1.5rem);
    box-shadow:none;
}
.hero[data-layout="hero-captioned-reference"] .hero-image::after {
    content:"";
    position:absolute;
    inset:auto -.65rem -.6rem auto;
    width:clamp(2.75rem,7.5cqi,6.25rem);
    aspect-ratio:1;
    background:var(--accent);
    clip-path:polygon(43% 0,57% 0,57% 33%,80% 10%,90% 20%,67% 43%,100% 43%,100% 57%,67% 57%,90% 80%,80% 90%,57% 67%,57% 100%,43% 100%,43% 67%,20% 90%,10% 80%,33% 57%,0 57%,0 43%,33% 43%,10% 20%,20% 10%,43% 33%);
    transform:rotate(14deg);
    pointer-events:none;
}
.hero[data-layout="hero-captioned-reference"] .button {
    grid-row:5;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:1rem;
    padding:1rem 1.5rem;
    min-height:3.25rem;
    border-radius:2rem;
    line-height:1.35;
    font-weight:750;
    font-size:1.125rem;
    white-space:normal;
}
.hero[data-layout="hero-captioned-reference"] .button::after {
    content:"";
    flex:none;
    width:.65rem;
    height:.65rem;
    border:solid currentColor;
    border-width:.16rem .16rem 0 0;
    transform:rotate(45deg);
}
.hero[data-layout="hero-captioned-reference"] .button:focus-visible { outline:3px solid var(--builder-ink); outline-offset:4px; }
.hero[data-layout="hero-captioned-reference"] .shell:not(:has(> .hero-image)) .content-copy { grid-row:3; }
.hero[data-layout="hero-captioned-reference"] .shell:not(:has(> .hero-image)) .button { grid-row:4; }
@container captioned-reference (max-width:25em) {
    .hero[data-layout="hero-captioned-reference"] .button { padding-inline:.65rem; font-size:1rem; justify-content:center; text-align:center; }
    .hero[data-layout="hero-captioned-reference"] .button::after { display:none; }
}
@container captioned-reference (min-width:52em) {
    .hero[data-layout="hero-captioned-reference"] > .shell.row { grid-template-columns:repeat(2,minmax(0,1fr)); gap:1.625rem clamp(2rem,6cqi,5rem); }
    .hero[data-layout="hero-captioned-reference"] .shell:has(> .hero-image) :is(h1,h2) { font-size:clamp(3rem,5.5cqi,5.1rem); }
    .hero[data-layout="hero-captioned-reference"] .hero-image { grid-column:1; grid-row:1 / 3; align-self:center; }
    .hero[data-layout="hero-captioned-reference"] .content-copy { grid-column:1; grid-row:3; }
    .hero[data-layout="hero-captioned-reference"] :is(h1,h2) { grid-column:2; grid-row:1; align-self:end; }
    .hero[data-layout="hero-captioned-reference"] .lead { grid-column:2; grid-row:2; }
    .hero[data-layout="hero-captioned-reference"] .shell .button { grid-column:1 / -1; grid-row:4; padding:1.25rem 2rem; }
    .hero[data-layout="hero-captioned-reference"] .shell:not(:has(> .hero-image)) :is(h1,h2) { grid-column:1 / -1; }
    .hero[data-layout="hero-captioned-reference"] .shell:not(:has(> .hero-image)) .lead { grid-column:1; grid-row:2; }
    .hero[data-layout="hero-captioned-reference"] .shell:not(:has(> .hero-image)) .content-copy { grid-column:2; grid-row:2; }
    .hero[data-layout="hero-captioned-reference"] .shell:not(:has(> .hero-image)) .button { grid-row:3; }
}
CSS;
 }
}
