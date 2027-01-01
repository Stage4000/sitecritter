<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;
final class CoverageHeroes
{
 public static function css(): string
 {
  return <<<'CSS'
.hero[data-layout="hero-invitation-broadside"] { container-type:inline-size;container-name:coverage-hero;--coverage-paper:#fff; }
.hero[data-layout="hero-invitation-broadside"][data-tone="tint"] { --coverage-paper:#edf5fa; }
.hero[data-layout="hero-invitation-broadside"][data-tone="dark"] { --coverage-paper:#152a36; }
.hero[data-layout="hero-invitation-broadside"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:20px; }
.hero[data-layout="hero-invitation-broadside"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-invitation-broadside"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-invitation-broadside"] :is(h1,h2) { grid-row:1;margin:0;font-size:clamp(2rem,4vw,3rem);line-height:1.2;letter-spacing:-.02em;overflow-wrap:anywhere; }
.hero[data-layout="hero-invitation-broadside"] .lead { grid-row:2;margin:0;max-width:64ch;font-size:1.125em;line-height:1.6;overflow-wrap:anywhere; }
.hero[data-layout="hero-invitation-broadside"] .content-copy { grid-row:3;margin:0;max-width:74ch;font-size:1em;line-height:1.8;overflow-wrap:anywhere; }
.hero[data-layout="hero-invitation-broadside"] > .shell.row > :is(.hero-image,img) { grid-row:4;min-width:0;max-width:100%;margin:0;padding:0; }
.hero[data-layout="hero-invitation-broadside"] .hero-image > img,.hero[data-layout="hero-invitation-broadside"] > .shell.row > img { display:block;width:100%;height:auto;max-width:100%;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
.hero[data-layout="hero-invitation-broadside"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;width:fit-content;min-height:44px;max-width:100%;margin:0;white-space:normal;text-align:center;overflow-wrap:anywhere; }
.hero[data-layout="hero-invitation-broadside"] .button:focus-visible { outline:3px solid var(--builder-ink,currentColor);outline-offset:4px; }
.hero[data-layout="hero-invitation-broadside"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-picture-caption-opening"] { container-type:inline-size;container-name:coverage-hero;--coverage-paper:#fff; }
.hero[data-layout="hero-picture-caption-opening"][data-tone="tint"] { --coverage-paper:#edf5fa; }
.hero[data-layout="hero-picture-caption-opening"][data-tone="dark"] { --coverage-paper:#152a36; }
.hero[data-layout="hero-picture-caption-opening"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:20px; }
.hero[data-layout="hero-picture-caption-opening"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-picture-caption-opening"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-picture-caption-opening"] :is(h1,h2) { grid-row:1;margin:0;font-size:clamp(2rem,4vw,3rem);line-height:1.2;letter-spacing:-.02em;overflow-wrap:anywhere; }
.hero[data-layout="hero-picture-caption-opening"] .lead { grid-row:2;margin:0;max-width:64ch;font-size:1.125em;line-height:1.6;overflow-wrap:anywhere; }
.hero[data-layout="hero-picture-caption-opening"] .content-copy { grid-row:3;margin:0;max-width:74ch;font-size:1em;line-height:1.8;overflow-wrap:anywhere; }
.hero[data-layout="hero-picture-caption-opening"] > .shell.row > :is(.hero-image,img) { grid-row:4;min-width:0;max-width:100%;margin:0;padding:0; }
.hero[data-layout="hero-picture-caption-opening"] .hero-image > img,.hero[data-layout="hero-picture-caption-opening"] > .shell.row > img { display:block;width:100%;height:auto;max-width:100%;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
.hero[data-layout="hero-picture-caption-opening"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;width:fit-content;min-height:44px;max-width:100%;margin:0;white-space:normal;text-align:center;overflow-wrap:anywhere; }
.hero[data-layout="hero-picture-caption-opening"] .button:focus-visible { outline:3px solid var(--builder-ink,currentColor);outline-offset:4px; }
.hero[data-layout="hero-picture-caption-opening"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-invitation-broadside"] .lead,.hero[data-layout="hero-picture-caption-opening"] :is(h1,h2) { color:var(--builder-ink);font-weight:500;font-size:var(--sc-text-heading-size,clamp(1.625rem,5.2cqi,4rem));line-height:1.08;font-family:var(--sc-text-heading-family,Georgia,serif);letter-spacing:-.04em;text-wrap:balance; }
.hero[data-layout="hero-invitation-broadside"] :is(h1,h2),.hero[data-layout="hero-picture-caption-opening"] .lead { font-size:1rem;letter-spacing:.052em;font-weight:700;line-height:1.5;color:var(--builder-ink); }
.hero[data-layout="hero-invitation-broadside"][data-tone="light"],.hero[data-layout="hero-picture-caption-opening"][data-tone="light"] { --builder-ink:#3b2922;--coverage-paper:#fcf7ed;background:var(--coverage-paper);color:var(--builder-ink); }
.hero[data-layout="hero-invitation-broadside"] :is(.content-copy,.content-copy p),.hero[data-layout="hero-picture-caption-opening"] :is(.content-copy,.content-copy p) { color:inherit; }
.hero[data-layout="hero-invitation-broadside"] .button,.hero[data-layout="hero-picture-caption-opening"] .button { min-height:3rem;padding:.9rem 1.35rem;border-radius:.2rem; }
.hero[data-layout="hero-invitation-broadside"] > .shell.row:not(:has(> :is(.hero-image,img))) { row-gap:1.25rem;padding-block:1.25rem; }
.hero[data-layout="hero-invitation-broadside"] > .shell.row:not(:has(> :is(.hero-image,img))) .lead { border-block:double currentColor;padding-block:1rem; }
.hero[data-layout="hero-picture-caption-opening"] > .shell.row > :is(.hero-image,img) { grid-row:3; }
.hero[data-layout="hero-picture-caption-opening"] .content-copy { grid-row:4; }
.hero[data-layout="hero-picture-caption-opening"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
@container coverage-hero (min-width:64em) {
 .hero[data-layout="hero-invitation-broadside"] > .shell.row { grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:2rem;align-items:start; }
 .hero[data-layout="hero-invitation-broadside"] :is(h1,h2) { grid-column:1;grid-row:1;align-self:center; }
 .hero[data-layout="hero-invitation-broadside"] .button { grid-column:2;grid-row:1;justify-self:end; }
 .hero[data-layout="hero-invitation-broadside"] .lead { grid-column:1/-1;grid-row:2;max-width:none;padding-block:1.5rem;border-block:1px solid currentColor; }
 .hero[data-layout="hero-invitation-broadside"] > .shell.row > :is(.hero-image,img) { grid-column:1;grid-row:3; }
 .hero[data-layout="hero-invitation-broadside"] .hero-image > img { max-height:26rem;object-fit:contain; }
 .hero[data-layout="hero-invitation-broadside"] .content-copy { grid-column:2;grid-row:3;align-self:center; }
 .hero[data-layout="hero-invitation-broadside"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-column:1/-1; }
 .hero[data-layout="hero-invitation-broadside"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-column:2;grid-row:1; }
 .hero[data-layout="hero-picture-caption-opening"] > .shell.row:has(> :is(.hero-image,img)) { grid-template-columns:repeat(3,minmax(0,1fr));grid-template-rows:minmax(22rem,auto) auto auto auto;gap:0 2rem; }
 .hero[data-layout="hero-picture-caption-opening"] > .shell.row > :is(.hero-image,img) { grid-column:1/-1;grid-row:1/3;align-self:stretch; }
 .hero[data-layout="hero-picture-caption-opening"] > .shell.row > .hero-image { position:relative;min-height:0;height:100%; }
 .hero[data-layout="hero-picture-caption-opening"] .hero-image > img { position:absolute;inset:0;height:100%;object-fit:cover; }
 .hero[data-layout="hero-picture-caption-opening"] > .shell.row:has(> :is(.hero-image,img)) :is(h1,h2) { grid-column:2/-1;grid-row:2;position:relative;z-index:1;max-width:none;padding:24px 24px 0;background:var(--coverage-paper); }
 .hero[data-layout="hero-picture-caption-opening"] > .shell.row:has(> :is(.hero-image,img)) .lead { grid-column:2/-1;grid-row:3;position:relative;z-index:1;max-width:none;padding:16px 24px 24px;background:var(--coverage-paper); }
 .hero[data-layout="hero-picture-caption-opening"] > .shell.row:has(> :is(.hero-image,img)) .content-copy { grid-column:1/3;grid-row:4;max-width:70ch;padding-block-start:1.5rem; }
 .hero[data-layout="hero-picture-caption-opening"] > .shell.row:has(> :is(.hero-image,img)) .button { grid-column:3;grid-row:4;align-self:center;justify-self:end; }
}
CSS;
 }
}
