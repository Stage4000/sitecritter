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
.hero[data-layout="hero-invitation-broadside"] :is(h1,h2) { font-size:1.125em;line-height:1.5;letter-spacing:0; }
.hero[data-layout="hero-invitation-broadside"] .lead { font-size:1.45em;line-height:1.5;color:var(--builder-ink); }
.hero[data-layout="hero-picture-caption-opening"] > .shell.row > :is(.hero-image,img) { grid-row:3; }
.hero[data-layout="hero-picture-caption-opening"] .content-copy { grid-row:4; }
.hero[data-layout="hero-picture-caption-opening"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
@container coverage-hero (min-width:64em) {
 .hero[data-layout="hero-invitation-broadside"] > .shell.row { grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:2rem;align-items:start; }
 .hero[data-layout="hero-invitation-broadside"] :is(h1,h2) { grid-column:1;grid-row:1;align-self:center; }
 .hero[data-layout="hero-invitation-broadside"] .button { grid-column:2;grid-row:1;justify-self:end; }
 .hero[data-layout="hero-invitation-broadside"] .lead { grid-column:1/-1;grid-row:2;font-size:2em;max-width:none;padding-block:1.5rem;border-block:1px solid currentColor; }
 .hero[data-layout="hero-invitation-broadside"] > .shell.row > :is(.hero-image,img) { grid-column:1;grid-row:3; }
 .hero[data-layout="hero-invitation-broadside"] .hero-image > img { max-height:26rem;object-fit:contain; }
 .hero[data-layout="hero-invitation-broadside"] .content-copy { grid-column:2;grid-row:3;align-self:center; }
 .hero[data-layout="hero-invitation-broadside"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-column:1/-1; }
 .hero[data-layout="hero-invitation-broadside"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-column:2;grid-row:1; }
 .hero[data-layout="hero-picture-caption-opening"] > .shell.row:has(> :is(.hero-image,img)) { grid-template-columns:repeat(3,minmax(0,1fr));grid-template-rows:minmax(18rem,auto) auto auto auto;gap:0 2rem; }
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
