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
.hero[data-layout="hero-captioned-reference"] { container-type:inline-size;container-name:hero-entryway; }
.hero[data-layout="hero-captioned-reference"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0 auto;padding-inline:1.25rem; }
.hero[data-layout="hero-captioned-reference"] > .shell.row > * { min-width:0;max-width:100%;width:100%;margin:0;padding:0; }
.hero[data-layout="hero-captioned-reference"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-captioned-reference"] :is(h1,h2) { grid-row:1;margin:0;max-width:24ch;font-size:clamp(2rem,4.5vw,3.75rem);line-height:1.1;letter-spacing:-.03em;overflow-wrap:anywhere; }
.hero[data-layout="hero-captioned-reference"] .lead { grid-row:2;margin:0;font-size:clamp(1.125rem,1.7vw,1.4rem);line-height:1.55;overflow-wrap:anywhere; }
.hero[data-layout="hero-captioned-reference"] .content-copy { grid-row:4;margin:0;max-width:none;line-height:1.75;overflow-wrap:anywhere; }
.hero[data-layout="hero-captioned-reference"] .button { grid-row:5;display:inline-flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;width:fit-content;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.hero[data-layout="hero-captioned-reference"] .button:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px; }
.hero[data-layout="hero-captioned-reference"] > .shell.row > :is(.hero-image,img) { grid-row:3;margin:0;padding:0; }
.hero[data-layout="hero-captioned-reference"] .hero-image > img,.hero[data-layout="hero-captioned-reference"] > .shell.row > img { display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.hero[data-layout="hero-captioned-reference"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-row:3; }
.hero[data-layout="hero-captioned-reference"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:4; }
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
 .hero[data-layout="hero-captioned-reference"] > .shell.row { grid-template-columns:repeat(2,minmax(0,1fr));gap:1.5rem 3rem; }
 .hero[data-layout="hero-captioned-reference"] > .shell.row > :is(.hero-image,img) { grid-column:1;grid-row:1; }
 .hero[data-layout="hero-captioned-reference"] .content-copy { grid-column:1;grid-row:2; }
 .hero[data-layout="hero-captioned-reference"] :is(h1,h2) { grid-column:2;grid-row:1;align-self:center; }
 .hero[data-layout="hero-captioned-reference"] .lead { grid-column:2;grid-row:2; }
 .hero[data-layout="hero-captioned-reference"] .button { grid-column:1/-1;grid-row:3;width:100%;justify-self:stretch;border-radius:0;padding:1.25rem; }
 .hero[data-layout="hero-captioned-reference"] > .shell.row:not(:has(> :is(.hero-image,img))) :is(h1,h2) { grid-column:1/-1; }
 .hero[data-layout="hero-captioned-reference"] > .shell.row:not(:has(> :is(.hero-image,img))) .lead { grid-column:1; }
 .hero[data-layout="hero-captioned-reference"] > .shell.row:not(:has(> :is(.hero-image,img))) .content-copy { grid-column:2;grid-row:2; }
 .hero[data-layout="hero-captioned-reference"] > .shell.row:not(:has(> :is(.hero-image,img))) .button { grid-row:3; }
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

CSS;
 }
}
