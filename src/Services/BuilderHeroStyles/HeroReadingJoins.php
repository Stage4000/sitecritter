<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;

final class HeroReadingJoins
{
 public static function css(): string
 {
  return <<<'CSS'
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
 .hero[data-layout="hero-practical-reading-spread"] > .shell.row { grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1.5rem 3rem;align-items:start; }
 .hero[data-layout="hero-practical-reading-spread"] :is(h1,h2) { grid-column:1;grid-row:1;font-size:2.5em; }
 .hero[data-layout="hero-practical-reading-spread"] .lead { grid-column:1;grid-row:2;font-size:1.125em; }
 .hero[data-layout="hero-practical-reading-spread"] > .shell.row > :is(.hero-image,img) { grid-column:1;grid-row:3; }
 .hero[data-layout="hero-practical-reading-spread"] .content-copy { grid-column:2;grid-row:1 / 4;column-count:2;column-gap:2rem;column-rule:1px solid currentColor;max-width:none; }
 .hero[data-layout="hero-practical-reading-spread"] .button { grid-column:2;grid-row:4; }
 .hero[data-layout="hero-practical-reading-spread"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-column:2;grid-row:1 / 3; }
 .hero[data-layout="hero-practical-reading-spread"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-column:2;grid-row:3; }
}
/* The heading bridges the photograph and the type column. */
.hero[data-layout="hero-title-bridge"] { container:reading-bridge/inline-size; --join-paper:#fff; background:var(--join-paper); }
.hero[data-layout="hero-title-bridge"][data-tone="tint"] { --join-paper:#f4f0f7; }
.hero[data-layout="hero-title-bridge"][data-tone="dark"] { --join-paper:#201d2b; }
.hero[data-layout="hero-title-bridge"] > .shell.row { display:grid; grid-template-columns:minmax(0,1fr); margin:0 auto; padding-inline:min(1.25rem,5vw); gap:1.2rem; }
.hero[data-layout="hero-title-bridge"] > .shell.row > * { min-width:0; width:100%; max-width:100%; margin:0; padding:0; }
.hero[data-layout="hero-title-bridge"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-title-bridge"] :is(h1,h2) { margin:0; max-width:21ch; font-size:var(--sc-text-heading-size,clamp(1.38rem,1rem + 5cqi,5rem)); font-weight:750; letter-spacing:-.055em; line-height:1.03; text-wrap:balance; overflow-wrap:anywhere; }
.hero[data-layout="hero-title-bridge"] .lead { margin:0; font-weight:650; font-size:1.125rem; line-height:1.5; }
.hero[data-layout="hero-title-bridge"] .lead::before { content:""; display:block; width:4.75rem; max-width:100%; height:.54rem; margin-bottom:1rem; background:linear-gradient(90deg,var(--accent) 40%,transparent 40% 43%,#bd7443 43% 70%,transparent 70% 73%,#21635b 73%); }
.hero[data-layout="hero-title-bridge"] .content-copy { margin:0; max-width:43ch; line-height:1.72; }
.hero[data-layout="hero-title-bridge"] .button { display:inline-flex; align-items:center; justify-content:center; width:fit-content; max-width:100%; min-height:48px; margin:0; padding:.85em 1.4em; font-weight:700; line-height:1.35; white-space:normal; overflow-wrap:anywhere; text-align:center; border-radius:.45rem; }
.hero[data-layout="hero-title-bridge"] > .shell.row > :is(.hero-image,img) { grid-column:1; grid-row:3; }
.hero[data-layout="hero-title-bridge"] .hero-image > img, .hero[data-layout="hero-title-bridge"] > .shell.row > img { display:block; width:100%; max-width:none; height:auto; border-radius:0 0 3rem; object-fit:cover; box-shadow:none; }
@container reading-bridge (min-width:49em) {
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) { grid-template-columns:minmax(0,9fr) minmax(0,11fr); grid-template-rows:auto auto auto 1fr; column-gap:clamp(2rem,5cqi,4rem); }
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) :is(h1,h2) { position:relative; z-index:1; grid-column:1/-1; grid-row:1; width:fit-content; max-width:65%; padding:.35em .55em .42em 0; background:var(--join-paper); border-bottom-right-radius:.45em; }
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) :is(.lead,.content-copy,.button) { grid-column:1; align-self:start; }
 .hero[data-layout="hero-title-bridge"] > .shell.row:has(> :is(.hero-image,img)) .button { margin-block:.5rem 2rem; }
 .hero[data-layout="hero-title-bridge"] > .shell.row > :is(.hero-image,img) { grid-column:2; grid-row:1/-1; height:clamp(29rem,38cqi,36rem); align-self:start; }
 .hero[data-layout="hero-title-bridge"] .hero-image > img { height:100%; }
}
CSS;
 }
}
