<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;
final class HeroProposalStatement
{
 public static function css(): string
 {
  return <<<'CSS'
.hero[data-layout="hero-proposal-statement"] { container-type:inline-size;container-name:proposal-statement; }
.hero[data-layout="hero-proposal-statement"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:20px; }
.hero[data-layout="hero-proposal-statement"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-proposal-statement"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-proposal-statement"] :is(h1,h2) { grid-row:1;margin:0;font-size:1.125em;line-height:1.5;font-weight:700;letter-spacing:0;overflow-wrap:anywhere; }
.hero[data-layout="hero-proposal-statement"] .lead { grid-row:2;max-width:38ch;margin:0;font-size:1em;line-height:1.7;overflow-wrap:anywhere; }
.hero[data-layout="hero-proposal-statement"] .content-copy { grid-row:3;max-width:48ch;margin:0;font-size:1.35em;line-height:1.6;font-weight:500;color:var(--builder-ink);overflow-wrap:anywhere; }
.hero[data-layout="hero-proposal-statement"] > .shell.row > :is(.hero-image,img) { grid-row:4;width:100%;max-width:100%;margin:0;padding-block:1.25rem;border-block-start:1px solid currentColor; }
.hero[data-layout="hero-proposal-statement"] .hero-image > img,.hero[data-layout="hero-proposal-statement"] > .shell.row > img { display:block;width:100%;max-width:100%;height:auto;max-height:24rem;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
.hero[data-layout="hero-proposal-statement"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;width:fit-content;max-width:100%;min-height:44px;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-proposal-statement"] .button:focus-visible { outline:3px solid var(--builder-ink,currentColor);outline-offset:4px; }
.hero[data-layout="hero-proposal-statement"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
@container proposal-statement (min-width:64em) {
 .hero[data-layout="hero-proposal-statement"] > .shell.row { grid-template-columns:repeat(4,minmax(0,1fr));gap:2rem;align-items:start; }
 .hero[data-layout="hero-proposal-statement"] :is(h1,h2) { grid-column:1/-1;grid-row:1;padding-block-end:1rem;border-block-end:1px solid currentColor; }
 .hero[data-layout="hero-proposal-statement"] .lead { grid-column:1;grid-row:2; }
 .hero[data-layout="hero-proposal-statement"] .content-copy { grid-column:2/-1;grid-row:2;font-size:1.5em;max-width:48ch; }
 .hero[data-layout="hero-proposal-statement"] > .shell.row > :is(.hero-image,img) { grid-column:1/4;grid-row:3; }
 .hero[data-layout="hero-proposal-statement"] .button { grid-column:4;grid-row:3;align-self:center;justify-self:start; }
 .hero[data-layout="hero-proposal-statement"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-column:2/-1;grid-row:3;align-self:start; }
}
CSS;
 }
}
