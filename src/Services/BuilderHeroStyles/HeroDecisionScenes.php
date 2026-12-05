<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;

final class HeroDecisionScenes
{
 public static function css(): string
 {
  return <<<'CSS'
.hero[data-layout="hero-setting-title-plaque"] { container-type:inline-size;container-name:hero-decision;--decision-paper:#fff; }
.hero[data-layout="hero-setting-title-plaque"][data-tone="tint"] { --decision-paper:#edf5fa; }
.hero[data-layout="hero-setting-title-plaque"][data-tone="dark"] { --decision-paper:#152a36; }
.hero[data-layout="hero-setting-title-plaque"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-setting-title-plaque"] > .shell.row > * { min-width:0;width:100%;max-width:100%;margin:0;padding:0; }
.hero[data-layout="hero-setting-title-plaque"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-setting-title-plaque"] :is(h1,h2) { font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;margin:0;overflow-wrap:anywhere; }
.hero[data-layout="hero-setting-title-plaque"] .lead { font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;margin:0;overflow-wrap:anywhere; }
.hero[data-layout="hero-setting-title-plaque"] .content-copy { line-height:1.75;margin:0;max-width:none;overflow-wrap:anywhere; }
.hero[data-layout="hero-setting-title-plaque"] .button { display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;width:fit-content;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-setting-title-plaque"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-setting-title-plaque"] :is(.hero-image,img) { min-width:0;max-width:100%; }
.hero[data-layout="hero-setting-title-plaque"] .hero-image > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none; }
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

.hero[data-layout="hero-setting-title-plaque"] > .shell.row > :is(.hero-image,img) { grid-column:1;grid-row:1;min-height:22rem;align-self:stretch; }
.hero[data-layout="hero-setting-title-plaque"] .hero-image > img,
.hero[data-layout="hero-setting-title-plaque"] > .shell.row > img { height:100%;min-height:22rem;object-fit:cover; }
.hero[data-layout="hero-setting-title-plaque"] :is(h1,h2) { grid-column:1;grid-row:1;position:relative;z-index:1;align-self:end;width:calc(100% - 2rem);max-width:22ch;margin:1rem;padding:1.25rem;background:var(--decision-paper); }
.hero[data-layout="hero-setting-title-plaque"] .lead { grid-row:2; }
.hero[data-layout="hero-setting-title-plaque"] .content-copy { grid-row:3; }
.hero[data-layout="hero-setting-title-plaque"] .button { grid-row:4; }
.hero[data-layout="hero-setting-title-plaque"] > .shell.row:not(:has(> :is(.hero-image,img))) :is(h1,h2) { width:100%;max-width:24ch;margin:0;padding:0;background:transparent; }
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
 .hero[data-layout="hero-setting-title-plaque"] > .shell.row { grid-template-columns:minmax(0,2fr) minmax(0,3fr);gap:1.5rem 3rem; }
 .hero[data-layout="hero-setting-title-plaque"] > .shell.row > :is(.hero-image,img),
 .hero[data-layout="hero-setting-title-plaque"] :is(h1,h2) { grid-column:1/-1; }
 .hero[data-layout="hero-setting-title-plaque"] :is(h1,h2) { max-width:19ch;width:calc(70% - 3rem);margin:1.5rem;padding:1.5rem; }
 .hero[data-layout="hero-setting-title-plaque"] .lead { grid-column:1;grid-row:2/4; }
 .hero[data-layout="hero-setting-title-plaque"] .content-copy { grid-column:2;grid-row:2; }
 .hero[data-layout="hero-setting-title-plaque"] .button { grid-column:2;grid-row:3; }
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

CSS;
 }
}
