<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;

final class HeroOpenings
{
 public static function css(): string
 {
  return <<<'CSS'
.hero[data-layout="hero-reference-companion"] { container-type:inline-size;container-name:hero-opening;--opening-paper:#fff; }
.hero[data-layout="hero-reference-companion"][data-tone="tint"] { --opening-paper:#edf5fa; }
.hero[data-layout="hero-reference-companion"][data-tone="dark"] { --opening-paper:#152a36; }
.hero[data-layout="hero-reference-companion"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-reference-companion"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-reference-companion"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-reference-companion"] :is(h1,h2) { grid-row:1;max-width:25ch;margin:0;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-reference-companion"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-reference-companion"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-reference-companion"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;width:fit-content;max-width:100%;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-reference-companion"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-reference-companion"] > .shell.row > :is(.hero-image,img) { grid-row:3;min-width:0;margin:0;padding:0;border-radius:0; }
.hero[data-layout="hero-reference-companion"] .hero-image > img,.hero[data-layout="hero-reference-companion"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-reference-companion"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-reference-companion"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-inset-illustration"] { container-type:inline-size;container-name:hero-opening;--opening-paper:#fff; }
.hero[data-layout="hero-inset-illustration"][data-tone="tint"] { --opening-paper:#edf5fa; }
.hero[data-layout="hero-inset-illustration"][data-tone="dark"] { --opening-paper:#152a36; }
.hero[data-layout="hero-inset-illustration"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-inset-illustration"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-inset-illustration"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-inset-illustration"] :is(h1,h2) { grid-row:1;max-width:25ch;margin:0;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-inset-illustration"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-inset-illustration"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-inset-illustration"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;width:fit-content;max-width:100%;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-inset-illustration"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-inset-illustration"] > .shell.row > :is(.hero-image,img) { grid-row:3;min-width:0;margin:0;padding:0;border-radius:0; }
.hero[data-layout="hero-inset-illustration"] .hero-image > img,.hero[data-layout="hero-inset-illustration"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-inset-illustration"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-inset-illustration"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-picture-action-stage"] { container-type:inline-size;container-name:hero-opening;--opening-paper:#fff; }
.hero[data-layout="hero-picture-action-stage"][data-tone="tint"] { --opening-paper:#edf5fa; }
.hero[data-layout="hero-picture-action-stage"][data-tone="dark"] { --opening-paper:#152a36; }
.hero[data-layout="hero-picture-action-stage"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-picture-action-stage"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-picture-action-stage"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-picture-action-stage"] :is(h1,h2) { grid-row:1;max-width:25ch;margin:0;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-picture-action-stage"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-picture-action-stage"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-picture-action-stage"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;width:fit-content;max-width:100%;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-picture-action-stage"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-picture-action-stage"] > .shell.row > :is(.hero-image,img) { grid-row:3;min-width:0;margin:0;padding:0;border-radius:0; }
.hero[data-layout="hero-picture-action-stage"] .hero-image > img,.hero[data-layout="hero-picture-action-stage"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-picture-action-stage"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-picture-action-stage"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-enquiry-triptych"] { container-type:inline-size;container-name:hero-opening;--opening-paper:#fff; }
.hero[data-layout="hero-enquiry-triptych"][data-tone="tint"] { --opening-paper:#edf5fa; }
.hero[data-layout="hero-enquiry-triptych"][data-tone="dark"] { --opening-paper:#152a36; }
.hero[data-layout="hero-enquiry-triptych"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-enquiry-triptych"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-enquiry-triptych"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-enquiry-triptych"] :is(h1,h2) { grid-row:1;max-width:25ch;margin:0;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-enquiry-triptych"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-enquiry-triptych"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-enquiry-triptych"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;width:fit-content;max-width:100%;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-enquiry-triptych"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-enquiry-triptych"] > .shell.row > :is(.hero-image,img) { grid-row:3;min-width:0;margin:0;padding:0;border-radius:0; }
.hero[data-layout="hero-enquiry-triptych"] .hero-image > img,.hero[data-layout="hero-enquiry-triptych"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-enquiry-triptych"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-enquiry-triptych"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-frontispiece-brief"] { container-type:inline-size;container-name:hero-opening;--opening-paper:#fff; }
.hero[data-layout="hero-frontispiece-brief"][data-tone="tint"] { --opening-paper:#edf5fa; }
.hero[data-layout="hero-frontispiece-brief"][data-tone="dark"] { --opening-paper:#152a36; }
.hero[data-layout="hero-frontispiece-brief"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-frontispiece-brief"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-frontispiece-brief"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-frontispiece-brief"] :is(h1,h2) { grid-row:1;max-width:25ch;margin:0;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-frontispiece-brief"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-frontispiece-brief"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-frontispiece-brief"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;width:fit-content;max-width:100%;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-frontispiece-brief"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-frontispiece-brief"] > .shell.row > :is(.hero-image,img) { grid-row:3;min-width:0;margin:0;padding:0;border-radius:0; }
.hero[data-layout="hero-frontispiece-brief"] .hero-image > img,.hero[data-layout="hero-frontispiece-brief"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-frontispiece-brief"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-frontispiece-brief"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }

.hero[data-layout="hero-picture-action-stage"] .content-copy { grid-row:3;max-width:76ch; }
.hero[data-layout="hero-picture-action-stage"] > .shell.row > :is(.hero-image,img) { grid-row:4;grid-column:1;min-height:16rem;align-self:stretch; }
.hero[data-layout="hero-picture-action-stage"] .hero-image > img { height:100%;min-height:16rem;object-fit:cover; }
.hero[data-layout="hero-picture-action-stage"] .button { grid-row:4;grid-column:1;align-self:end;justify-self:center;position:relative;z-index:1;width:calc(100% - 2rem);margin:1rem;padding:1.25rem;border-radius:0; }
.hero[data-layout="hero-picture-action-stage"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { width:fit-content;margin:0;justify-self:start; }
@container hero-opening (min-width:56em) {
 .hero[data-layout="hero-reference-companion"] > .shell.row { grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:1.5rem 3rem;align-items:start; }
 .hero[data-layout="hero-reference-companion"] :is(h1,h2,.lead) { grid-column:1/-1; }
 .hero[data-layout="hero-reference-companion"] .content-copy { grid-column:1;grid-row:3; }
 .hero[data-layout="hero-reference-companion"] .button { grid-column:1;grid-row:4; }
 .hero[data-layout="hero-reference-companion"] > .shell.row > :is(.hero-image,img) { grid-column:2;grid-row:3/5;position:sticky;top:1.25rem;align-self:start; }
 .hero[data-layout="hero-reference-companion"] .hero-image > img { max-height:70vh;object-fit:contain; }
 .hero[data-layout="hero-reference-companion"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-column:1/-1;max-width:76ch; }
 .hero[data-layout="hero-inset-illustration"] .content-copy { grid-row:3;grid-column:1;display:flow-root; }
 .hero[data-layout="hero-inset-illustration"] .button { grid-row:4; }
 .hero[data-layout="hero-inset-illustration"] > .shell.row > :is(.hero-image,img) { grid-row:3;grid-column:1;justify-self:end;align-self:start;width:36%;height:12rem;position:relative;z-index:1;background:var(--opening-paper); }
 .hero[data-layout="hero-inset-illustration"] .hero-image > img { height:100%;object-fit:contain; }
 .hero[data-layout="hero-inset-illustration"] > .shell.row:has(> :is(.hero-image,img)) .content-copy::before { content:"";float:inline-end;width:36%;height:12rem;margin:0 0 1rem 1.5rem; }
 .hero[data-layout="hero-enquiry-triptych"] > .shell.row { grid-template-columns:minmax(0,1fr) minmax(0,1.5fr) minmax(8rem,.6fr);gap:1.25rem 2rem; }
 .hero[data-layout="hero-enquiry-triptych"] > .shell.row > :is(.hero-image,img) { grid-column:1;grid-row:1/4;align-self:stretch; }
 .hero[data-layout="hero-enquiry-triptych"] .hero-image > img { height:100%;object-fit:cover; }
 .hero[data-layout="hero-enquiry-triptych"] :is(h1,h2) { grid-column:2;grid-row:1;font-size:clamp(2rem,3.5vw,3.2rem); }
 .hero[data-layout="hero-enquiry-triptych"] .lead { grid-column:2;grid-row:2; }
 .hero[data-layout="hero-enquiry-triptych"] .content-copy { grid-column:2;grid-row:3; }
 .hero[data-layout="hero-enquiry-triptych"] .button { grid-column:3;grid-row:1/4;align-self:stretch;justify-self:stretch;width:100%;padding:1.5rem;border-radius:0; }
 .hero[data-layout="hero-enquiry-triptych"] > .shell.row:not(:has(> :is(.hero-image,img))) { grid-template-columns:minmax(0,3fr) minmax(9rem,1fr); }
 .hero[data-layout="hero-enquiry-triptych"] > .shell.row:not(:has(> :is(.hero-image,img))) :is(h1,h2,.lead,.content-copy) { grid-column:1; }
 .hero[data-layout="hero-enquiry-triptych"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
 .hero[data-layout="hero-enquiry-triptych"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-column:2;grid-row:1/4; }
 .hero[data-layout="hero-frontispiece-brief"] > .shell.row { grid-template-columns:minmax(0,2fr) minmax(0,3fr);gap:1.5rem 3rem; }
 .hero[data-layout="hero-frontispiece-brief"] > .shell.row > :is(.hero-image,img) { grid-column:1/-1;grid-row:1; }
 .hero[data-layout="hero-frontispiece-brief"] .hero-image > img { aspect-ratio:21/9;object-fit:cover; }
 .hero[data-layout="hero-frontispiece-brief"] .lead { grid-column:1;grid-row:2/5;padding-block-start:1rem;border-block-start:2px solid currentColor; }
 .hero[data-layout="hero-frontispiece-brief"] :is(h1,h2) { grid-column:2;grid-row:2; }
 .hero[data-layout="hero-frontispiece-brief"] .content-copy { grid-column:2;grid-row:3; }
 .hero[data-layout="hero-frontispiece-brief"] .button { grid-column:2;grid-row:4; }
 .hero[data-layout="hero-frontispiece-brief"] > .shell.row:not(:has(> :is(.hero-image,img))) :is(h1,h2) { grid-row:1; }
 .hero[data-layout="hero-frontispiece-brief"] > .shell.row:not(:has(> :is(.hero-image,img))) .lead { grid-row:1/4; }
 .hero[data-layout="hero-frontispiece-brief"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:2; }
 .hero[data-layout="hero-frontispiece-brief"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:3; }
}

CSS;
 }
}
