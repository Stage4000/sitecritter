<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;

final class HeroDecisionScenes
{
 public static function css(): string
 {
  return <<<'CSS'
.hero[data-layout="hero-choice-working-stage"] { container-type:inline-size;container-name:hero-decision;--decision-paper:#fff; }
.hero[data-layout="hero-choice-working-stage"][data-tone="tint"] { --decision-paper:#edf5fa; }
.hero[data-layout="hero-choice-working-stage"][data-tone="dark"] { --decision-paper:#152a36; }
.hero[data-layout="hero-choice-working-stage"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-choice-working-stage"] > .shell.row > * { min-width:0;width:100%;max-width:100%;margin:0;padding:0; }
.hero[data-layout="hero-choice-working-stage"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-choice-working-stage"] :is(h1,h2) { font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;margin:0;overflow-wrap:anywhere; }
.hero[data-layout="hero-choice-working-stage"] .lead { font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;margin:0;overflow-wrap:anywhere; }
.hero[data-layout="hero-choice-working-stage"] .content-copy { line-height:1.75;margin:0;max-width:none;overflow-wrap:anywhere; }
.hero[data-layout="hero-choice-working-stage"] .button { display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;width:fit-content;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-choice-working-stage"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-choice-working-stage"] :is(.hero-image,img) { min-width:0;max-width:100%; }
.hero[data-layout="hero-choice-working-stage"] .hero-image > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none; }
.hero[data-layout="hero-brief-islands"] { container-type:inline-size;container-name:hero-decision;--decision-paper:#fff; }
.hero[data-layout="hero-brief-islands"][data-tone="tint"] { --decision-paper:#edf5fa; }
.hero[data-layout="hero-brief-islands"][data-tone="dark"] { --decision-paper:#152a36; }
.hero[data-layout="hero-brief-islands"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-brief-islands"] > .shell.row > * { min-width:0;width:100%;max-width:100%;margin:0;padding:0; }
.hero[data-layout="hero-brief-islands"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-brief-islands"] :is(h1,h2) { font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;margin:0;overflow-wrap:anywhere; }
.hero[data-layout="hero-brief-islands"] .lead { font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;margin:0;overflow-wrap:anywhere; }
.hero[data-layout="hero-brief-islands"] .content-copy { line-height:1.75;margin:0;max-width:none;overflow-wrap:anywhere; }
.hero[data-layout="hero-brief-islands"] .button { display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;width:fit-content;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-brief-islands"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-brief-islands"] :is(.hero-image,img) { min-width:0;max-width:100%; }
.hero[data-layout="hero-brief-islands"] .hero-image > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none; }

.hero[data-layout="hero-choice-working-stage"] :is(h1,h2) { grid-row:1;max-width:24ch; }
.hero[data-layout="hero-choice-working-stage"] .lead { grid-row:2;max-width:68ch; }
.hero[data-layout="hero-choice-working-stage"] .content-copy { grid-row:3; }
.hero[data-layout="hero-choice-working-stage"] > .shell.row > :is(.hero-image,img) { grid-row:4;align-self:center; }
.hero[data-layout="hero-choice-working-stage"] .button { grid-row:5;justify-self:stretch;width:100%;padding-block:1.25rem;border-radius:0; }
.hero[data-layout="hero-choice-working-stage"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-brief-islands"] { position:relative;isolation:isolate; }
.hero[data-layout="hero-brief-islands"] > .shell.row { position:static;gap:0; }
.hero[data-layout="hero-brief-islands"] > .shell.row > :is(.hero-image,img) { position:absolute;inset:0;z-index:0;width:100%;height:100%;max-width:none;margin:0;padding:0;border-radius:0;overflow:hidden; }
.hero[data-layout="hero-brief-islands"] .hero-image > img,
.hero[data-layout="hero-brief-islands"] > .shell.row > img { width:100%;height:100%;max-width:none;object-fit:cover;border-radius:0;box-shadow:none; }
.hero[data-layout="hero-brief-islands"] :is(h1,h2,.lead,.content-copy,.button) { position:relative;z-index:1; }
.hero[data-layout="hero-brief-islands"] :is(h1,h2) { grid-row:1;background:var(--decision-paper);padding:1.25rem 1.25rem 1rem; }
.hero[data-layout="hero-brief-islands"] .lead { grid-row:2;background:var(--decision-paper);padding:0 1.25rem 1.25rem; }
.hero[data-layout="hero-brief-islands"] .content-copy { grid-row:3;background:var(--decision-paper);padding:1.25rem; }
.hero[data-layout="hero-brief-islands"] .button { grid-row:4;justify-self:stretch;width:100%;border-radius:0;padding:1.25rem; }
@container hero-decision (min-width:56em) {
 .hero[data-layout="hero-choice-working-stage"] > .shell.row { grid-template-columns:repeat(2,minmax(0,1fr));gap:1.5rem 3rem; }
 .hero[data-layout="hero-choice-working-stage"] :is(h1,h2,.lead,.button) { grid-column:1/-1; }
 .hero[data-layout="hero-choice-working-stage"] .content-copy { grid-column:1;grid-row:3;align-self:center;padding-block:1.25rem; }
 .hero[data-layout="hero-choice-working-stage"] > .shell.row > :is(.hero-image,img) { grid-column:2;grid-row:3; }
 .hero[data-layout="hero-choice-working-stage"] .button { grid-row:4; }
 .hero[data-layout="hero-choice-working-stage"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-column:1/-1;max-width:76ch; }
 .hero[data-layout="hero-brief-islands"] > .shell.row { grid-template-columns:repeat(2,minmax(0,1fr));grid-template-rows:auto auto minmax(4rem,6vw) auto auto;column-gap:4rem; }
 .hero[data-layout="hero-brief-islands"] :is(h1,h2) { grid-column:1;grid-row:1; }
 .hero[data-layout="hero-brief-islands"] .lead { grid-column:1;grid-row:2; }
 .hero[data-layout="hero-brief-islands"] .content-copy { grid-column:2;grid-row:4; }
 .hero[data-layout="hero-brief-islands"] .button { grid-column:2;grid-row:5; }
 .hero[data-layout="hero-brief-islands"] > .shell.row:not(:has(> :is(.hero-image,img))) { grid-template-rows:auto auto; }
 .hero[data-layout="hero-brief-islands"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:1; }
 .hero[data-layout="hero-brief-islands"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:2; }
}

/* The title sits on a paper tab, below the picture on phones and across its edge on wide screens. */
.hero[data-layout="hero-setting-title-plaque"] { container:setting/inline-size; --paper:#fffaf3; --builder-ink:#382420; --muted:#60453c; background:var(--paper); color:var(--builder-ink); }
.hero[data-layout="hero-setting-title-plaque"][data-tone="tint"] { --paper:#f8e9dd; }
.hero[data-layout="hero-setting-title-plaque"][data-tone="dark"] { --paper:#30201e; --builder-ink:#fff7ed; --muted:#edd6c9; }
.hero[data-layout="hero-setting-title-plaque"] > .shell.row { display:grid; grid-template-columns:minmax(0,1fr); margin:0 auto; padding-inline:min(1.25rem,5vw); gap:1rem; max-width:78rem; }
.hero[data-layout="hero-setting-title-plaque"] > .shell.row > * { margin:0; min-width:0; width:100%; max-width:100%; padding:0; }
.hero[data-layout="hero-setting-title-plaque"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-setting-title-plaque"] > .shell.row > :is(.hero-image,img) { grid-area:1/1; align-self:stretch; }
.hero[data-layout="hero-setting-title-plaque"] .hero-image > img, .hero[data-layout="hero-setting-title-plaque"] > .shell.row > img { display:block; width:100%; max-width:none; height:100%; min-height:17rem; object-fit:cover; border-radius:0; box-shadow:none; }
.hero[data-layout="hero-setting-title-plaque"] :is(h1,h2) { position:relative; grid-area:2/1; align-self:end; font-family:var(--sc-text-heading-family,Georgia,serif); font-size:var(--sc-text-heading-size,clamp(1.36rem,1rem + 5cqi,5.9rem)); font-weight:400; line-height:1.01; letter-spacing:-.046em; margin:0; overflow-wrap:anywhere; text-wrap:balance; }
.hero[data-layout="hero-setting-title-plaque"] > .shell.row:has(> :is(.hero-image,img)) :is(h1,h2) { background:var(--paper); margin-top:-4rem; width:fit-content; max-width:100%; padding:1rem min(1rem,4cqi) 0 0; border-radius:0 1.8rem 0 0; }
.hero[data-layout="hero-setting-title-plaque"] .lead { grid-column:1; grid-row:3; color:var(--builder-ink); font-weight:650; line-height:1.38; font-size:clamp(1rem,1.9cqi,1.35rem); margin:0; }
.hero[data-layout="hero-setting-title-plaque"] .content-copy { margin:0; max-width:53ch; line-height:1.65; }
.hero[data-layout="hero-setting-title-plaque"] .button { display:inline-flex; align-items:center; justify-content:center; min-height:46px; width:fit-content; max-width:100%; margin:0; padding:.8em 1.45em; border-radius:2em; text-align:center; white-space:normal; overflow-wrap:anywhere; font-weight:700; }
@container setting (min-width:50em) {
 .hero[data-layout="hero-setting-title-plaque"] > .shell.row:has(> :is(.hero-image,img)) { grid-template-columns:minmax(0,4fr) minmax(0,1fr) minmax(0,7fr); grid-template-rows:auto auto auto 1fr; gap:1.35rem 2.5rem; }
 .hero[data-layout="hero-setting-title-plaque"] > .shell.row > :is(.hero-image,img) { grid-column:2/-1; grid-row:1/-1; align-self:start; height:clamp(29rem,46cqi,38rem); }
 .hero[data-layout="hero-setting-title-plaque"] .hero-image > img { height:100%; min-height:0; }
 .hero[data-layout="hero-setting-title-plaque"] > .shell.row:has(> :is(.hero-image,img)) :is(h1,h2) { grid-column:1/3; grid-row:2; margin:0; padding:.36em .42em .4em 0; max-width:100%; border-radius:0 .48em .48em 0; }
 .hero[data-layout="hero-setting-title-plaque"] .lead { grid-area:1/1; align-self:end; border-top:1px solid currentColor; padding-top:.8em; margin-top:clamp(1rem,5cqi,4rem); }
 .hero[data-layout="hero-setting-title-plaque"] .content-copy { grid-column:1; grid-row:3; }
 .hero[data-layout="hero-setting-title-plaque"] .button { grid-column:1; grid-row:4; align-self:start; }
}
CSS;
 }
}
