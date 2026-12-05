<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;
final class WorkshopReview
{
 public static function css(): string
 {
  return <<<'CSS'
.hero[data-layout="hero-captioned-afterbrief"] { container-type:inline-size;container-name:workshop-review;--workshop-panel:#11161c;--workshop-white:#f5f6f8;--workshop-copy:#ccd2d9;--workshop-surround:#e7e9ed;background:var(--workshop-surround); }
.hero[data-layout="hero-captioned-afterbrief"][data-tone="tint"] { --workshop-panel:#172027;--workshop-surround:#dce6ec; }
.hero[data-layout="hero-captioned-afterbrief"][data-tone="dark"] { --workshop-panel:#101419;--workshop-surround:#080b0f; }
.hero[data-layout="hero-captioned-afterbrief"] > .shell.row { display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;position:relative;isolation:isolate;width:calc(100% - 32px);max-width:1200px;min-width:0;margin:0 auto;padding:24px;background:var(--workshop-panel);border-block-start:6px solid var(--accent,#cf1d32);color:var(--workshop-white); }
.hero[data-layout="hero-captioned-afterbrief"] > .shell.row > * { width:100%;max-width:100%;min-width:0;margin:0;padding:0; }
.hero[data-layout="hero-captioned-afterbrief"] .builder-block-copy { display:contents; }
.hero[data-layout="hero-captioned-afterbrief"] :is(h1,h2) { grid-row:2;position:relative;z-index:2;margin:0;font-family:inherit;font-size:1.6rem;font-weight:900;font-stretch:condensed;line-height:.94;letter-spacing:-.055em;white-space:pre-line;text-transform:uppercase;color:var(--workshop-white);overflow-wrap:anywhere; }
.hero[data-layout="hero-captioned-afterbrief"] .lead { grid-row:1;position:relative;z-index:2;width:fit-content;max-width:34ch;margin:0;padding-inline-start:14px;border-inline-start:4px solid var(--accent,#cf1d32);font-size:.8em;font-weight:700;line-height:1.6;letter-spacing:.12em;text-transform:uppercase;color:var(--workshop-white);overflow-wrap:anywhere; }
.hero[data-layout="hero-captioned-afterbrief"] .content-copy { grid-row:4;position:relative;z-index:2;max-width:38ch;margin:0;font-size:1em;line-height:1.7;color:var(--workshop-copy);overflow-wrap:anywhere; }
.hero[data-layout="hero-captioned-afterbrief"] > .shell.row > .hero-image { grid-row:3;position:relative;z-index:0;width:calc(100% + 48px);max-width:none;margin:0 -24px;padding:0;border-block:1px solid #303741; }
.hero[data-layout="hero-captioned-afterbrief"] .hero-image > img { display:block;width:100%;max-width:none;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
.hero[data-layout="hero-captioned-afterbrief"] .button { grid-row:5;position:relative;z-index:2;display:flex;align-items:center;justify-content:space-between;gap:.5rem;width:100%;max-width:100%;min-height:52px;margin:0;padding:1rem .5rem;border:1px solid transparent;border-radius:0;background:var(--accent,#cf1d32);color:var(--accent-text,#fff);font-size:.85em;font-weight:800;line-height:1.5;letter-spacing:.045em;text-transform:uppercase;white-space:normal;text-decoration:none;overflow-wrap:anywhere; }
.hero[data-layout="hero-captioned-afterbrief"] .button::after { content:"";flex:0 0 9px;width:9px;height:9px;border-block-start:2px solid currentColor;border-inline-end:2px solid currentColor;transform:rotate(45deg); }
.hero[data-layout="hero-captioned-afterbrief"] .button:focus-visible { outline:3px solid var(--workshop-white);outline-offset:5px; }
.hero[data-layout="hero-captioned-afterbrief"] > .shell.row:not(:has(>.hero-image)) .content-copy { grid-row:3; }
.hero[data-layout="hero-captioned-afterbrief"] > .shell.row:not(:has(>.hero-image)) .button { grid-row:4; }
@container workshop-review (max-width:29.99em) {
 .hero[data-layout="hero-captioned-afterbrief"] > .shell.row { padding-inline:12px; }
 .hero[data-layout="hero-captioned-afterbrief"] > .shell.row > .hero-image { width:calc(100% + 24px);margin-inline:-12px; }
 .hero[data-layout="hero-captioned-afterbrief"] .button { gap:.25rem;padding:.85rem .25rem;letter-spacing:.02em; }
 .hero[data-layout="hero-captioned-afterbrief"] .lead { letter-spacing:.04em; }
 .hero[data-layout="hero-captioned-afterbrief"] :is(h1,h2) { font-size:max(1rem,10cqi);line-height:1.08; }
}
@container workshop-review (min-width:30em) {
 .hero[data-layout="hero-captioned-afterbrief"] :is(h1,h2) { font-size:clamp(2.25rem,9vw,7rem); }
}
@container workshop-review (min-width:64em) {
 .hero[data-layout="hero-captioned-afterbrief"] > .shell.row { grid-template-columns:repeat(12,minmax(0,1fr));grid-template-rows:auto auto auto auto;gap:1.5rem 0;min-height:38rem;padding:40px; }
 .hero[data-layout="hero-captioned-afterbrief"] .lead { grid-column:1/6;grid-row:1;align-self:start;margin-block-start:.25rem; }
 .hero[data-layout="hero-captioned-afterbrief"] :is(h1,h2) { grid-column:1/9;grid-row:2;align-self:start;width:fit-content;max-width:12ch;padding:.08em .25em .1em 0;background:var(--workshop-panel);font-size:clamp(4.5rem,8vw,7rem);line-height:.88; }
 .hero[data-layout="hero-captioned-afterbrief"] :is(h1,h2)::after { content:"";position:absolute;inset-block:0;inset-inline-end:-26px;width:27px;background:var(--workshop-panel);clip-path:polygon(0 0,100% 0,0 100%);pointer-events:none; }
 .hero[data-layout="hero-captioned-afterbrief"] .content-copy { grid-column:1/5;grid-row:3;align-self:start;padding-inline-end:24px; }
 .hero[data-layout="hero-captioned-afterbrief"] .button { grid-column:1/5;grid-row:4;align-self:start;width:fit-content;max-width:calc(100% - 24px); }
 .hero[data-layout="hero-captioned-afterbrief"] > .shell.row > .hero-image { grid-column:5/-1;grid-row:1/5;position:relative;align-self:stretch;width:100%;height:100%;min-height:30rem;max-width:none;margin:0;padding:0;border:0;clip-path:polygon(12% 0,100% 0,100% 100%,0 100%); }
 .hero[data-layout="hero-captioned-afterbrief"] .hero-image > img { position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:58% 50%; }
 .hero[data-layout="hero-captioned-afterbrief"] .hero-image::before { content:"";position:absolute;z-index:1;inset:0;background:linear-gradient(105deg,var(--accent,#cf1d32) 0 14px,transparent 15px);pointer-events:none; }
 .hero[data-layout="hero-captioned-afterbrief"] .hero-image::after { content:"";position:absolute;z-index:1;inset-inline-end:20px;inset-block-end:20px;width:104px;height:12px;background:repeating-linear-gradient(135deg,var(--accent,#cf1d32) 0 8px,transparent 8px 15px);pointer-events:none; }
 .hero[data-layout="hero-captioned-afterbrief"] > .shell.row:not(:has(>.hero-image)) :is(h1,h2) { grid-column:1/-1; }
 .hero[data-layout="hero-captioned-afterbrief"] > .shell.row:not(:has(>.hero-image)) .content-copy { grid-column:1/9;grid-row:3;max-width:60ch; }
 .hero[data-layout="hero-captioned-afterbrief"] > .shell.row:not(:has(>.hero-image)) .button { grid-column:1/5;grid-row:4; }
}
CSS;
 }
}
