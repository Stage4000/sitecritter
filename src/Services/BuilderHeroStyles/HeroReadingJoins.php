<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;

final class HeroReadingJoins
{
 public static function css(): string
 {
  return <<<'CSS'
.hero[data-layout="hero-title-bridge"] { container-type:inline-size;container-name:hero-reading-join;--join-paper:#fff; }
.hero[data-layout="hero-title-bridge"][data-tone="tint"] { --join-paper:#edf5fa; }
.hero[data-layout="hero-title-bridge"][data-tone="dark"] { --join-paper:#152a36; }
.hero[data-layout="hero-title-bridge"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:20px; }
.hero[data-layout="hero-title-bridge"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-title-bridge"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-title-bridge"] :is(h1,h2) { grid-row:1;margin:0;font-size:clamp(2rem,4.5vw,3.5rem);line-height:1.15;letter-spacing:-.025em;overflow-wrap:anywhere; }
.hero[data-layout="hero-title-bridge"] .lead { grid-row:2;margin:0;max-width:68ch;font-size:1.2em;line-height:1.6;overflow-wrap:anywhere; }
.hero[data-layout="hero-title-bridge"] .content-copy { grid-row:4;margin:0;max-width:76ch;line-height:1.8;overflow-wrap:anywhere; }
.hero[data-layout="hero-title-bridge"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;width:fit-content;max-width:100%;min-height:44px;margin:0;white-space:normal;text-align:center;overflow-wrap:anywhere; }
.hero[data-layout="hero-title-bridge"] .button:focus-visible { outline:3px solid var(--builder-ink,currentColor);outline-offset:4px; }
.hero[data-layout="hero-title-bridge"] > .shell.row > :is(.hero-image,img) { grid-row:3;min-width:0;margin:0;padding:0; }
.hero[data-layout="hero-title-bridge"] .hero-image > img,.hero[data-layout="hero-title-bridge"] > .shell.row > img { display:block;width:100%;height:auto;max-width:100%;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
.hero[data-layout="hero-title-bridge"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-title-bridge"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
.hero[data-layout="hero-practical-reading-spread"] { container-type:inline-size;container-name:hero-reading-join;--join-paper:#fff; }
.hero[data-layout="hero-practical-reading-spread"][data-tone="tint"] { --join-paper:#edf5fa; }
.hero[data-layout="hero-practical-reading-spread"][data-tone="dark"] { --join-paper:#152a36; }
.hero[data-layout="hero-practical-reading-spread"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:20px; }
.hero[data-layout="hero-practical-reading-spread"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-practical-reading-spread"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-practical-reading-spread"] :is(h1,h2) { grid-row:1;margin:0;font-size:clamp(2rem,4.5vw,3.5rem);line-height:1.15;letter-spacing:-.025em;overflow-wrap:anywhere; }
.hero[data-layout="hero-practical-reading-spread"] .lead { grid-row:2;margin:0;max-width:68ch;font-size:1.2em;line-height:1.6;overflow-wrap:anywhere; }
.hero[data-layout="hero-practical-reading-spread"] .content-copy { grid-row:4;margin:0;max-width:76ch;line-height:1.8;overflow-wrap:anywhere; }
.hero[data-layout="hero-practical-reading-spread"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;width:fit-content;max-width:100%;min-height:44px;margin:0;white-space:normal;text-align:center;overflow-wrap:anywhere; }
.hero[data-layout="hero-practical-reading-spread"] .button:focus-visible { outline:3px solid var(--builder-ink,currentColor);outline-offset:4px; }
.hero[data-layout="hero-practical-reading-spread"] > .shell.row > :is(.hero-image,img) { grid-row:3;min-width:0;margin:0;padding:0; }
.hero[data-layout="hero-practical-reading-spread"] .hero-image > img,.hero[data-layout="hero-practical-reading-spread"] > .shell.row > img { display:block;width:100%;height:auto;max-width:100%;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
.hero[data-layout="hero-practical-reading-spread"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-practical-reading-spread"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
@container hero-reading-join (min-width:64em) {
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) { grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:1.5rem 2.5rem; }
 .hero[data-layout="hero-title-bridge"] :is(h1,h2) { max-width:22ch; }
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) :is(h1,h2) { grid-column:1 / -1;grid-row:1;z-index:1;position:relative;width:76%;max-width:none;padding:24px 32px 24px 0;background:var(--join-paper); }
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) .lead { grid-column:1;grid-row:2; }
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) .content-copy { grid-column:1;grid-row:3; }
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) .button { grid-column:1;grid-row:4;align-self:start; }
 .hero[data-layout="hero-title-bridge"] > .shell.row > :is(.hero-image,img) { grid-column:2;grid-row:1 / 5;align-self:stretch;min-height:30rem; }
 .hero[data-layout="hero-title-bridge"] .hero-image > img,.hero[data-layout="hero-title-bridge"] > .shell.row > img { height:100%;object-fit:cover; }
 .hero[data-layout="hero-practical-reading-spread"] > .shell.row { grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1.5rem 3rem;align-items:start; }
 .hero[data-layout="hero-practical-reading-spread"] :is(h1,h2) { grid-column:1;grid-row:1;font-size:2.5em; }
 .hero[data-layout="hero-practical-reading-spread"] .lead { grid-column:1;grid-row:2;font-size:1.125em; }
 .hero[data-layout="hero-practical-reading-spread"] > .shell.row > :is(.hero-image,img) { grid-column:1;grid-row:3; }
 .hero[data-layout="hero-practical-reading-spread"] .content-copy { grid-column:2;grid-row:1 / 4;column-count:2;column-gap:2rem;column-rule:1px solid currentColor;max-width:none; }
 .hero[data-layout="hero-practical-reading-spread"] .button { grid-column:2;grid-row:4; }
 .hero[data-layout="hero-practical-reading-spread"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-column:2;grid-row:1 / 3; }
 .hero[data-layout="hero-practical-reading-spread"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-column:2;grid-row:3; }
}
CSS;
 }
}
