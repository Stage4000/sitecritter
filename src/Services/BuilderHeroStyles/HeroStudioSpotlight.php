<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;
final class HeroStudioSpotlight
{
    public static function css(): string
    {
        return <<<'CSS'
.hero[data-layout="hero-invitation-running-start"]{--spotlight-paper:#f8f5ef;--spotlight-grid:rgba(24,43,54,.15);background:var(--spotlight-paper);padding-block:clamp(2.75rem,6vw,6rem);container-type:inline-size;container-name:studio-spotlight;overflow:clip}
.hero[data-layout="hero-invitation-running-start"][data-tone="tint"]{--spotlight-paper:#edf4f5}
.hero[data-layout="hero-invitation-running-start"][data-tone="dark"]{--spotlight-paper:#13252f;--spotlight-grid:rgba(255,255,255,.17)}
.hero[data-layout="hero-invitation-running-start"]>.shell.row{display:grid;grid-template-columns:minmax(0,1fr);align-items:center;gap:2.75rem;max-width:75rem;margin:0 auto;padding-inline:clamp(1.25rem,4vw,3rem)}
.hero[data-layout="hero-invitation-running-start"] .builder-block-copy{display:flex;flex-direction:column;align-items:flex-start;gap:1.5rem;width:100%;max-width:none;min-width:0;margin:0;padding:0}
.hero[data-layout="hero-invitation-running-start"] :is(h1,h2){order:2;max-width:12ch;margin:0;font-size:clamp(2.5rem,5.8vw,5.5rem);font-weight:800;line-height:.99;letter-spacing:-.055em;overflow-wrap:anywhere}
.hero[data-layout="hero-invitation-running-start"] .lead{order:1;display:block;float:none;width:fit-content;max-width:100%;margin:0;padding:.6rem .85rem;border:1px solid currentColor;border-radius:100vmax;font-size:.75rem;font-weight:700;line-height:1.5;letter-spacing:.08em;text-transform:uppercase;color:inherit}
.hero[data-layout="hero-invitation-running-start"] .lead::before{content:"";display:inline-block;width:.5rem;height:.5rem;margin-inline-end:.65rem;border-radius:50%;background:var(--accent);vertical-align:middle}
.hero[data-layout="hero-invitation-running-start"] .content-copy{order:3;max-width:39ch;margin:0;font-size:1.0625rem;line-height:1.75;overflow-wrap:anywhere}
.hero[data-layout="hero-invitation-running-start"] .button{order:4;display:inline-flex;align-items:center;justify-content:center;gap:1.75rem;clear:both;width:fit-content;max-width:100%;min-height:48px;margin:.25rem 0 0;padding:1rem 1.4rem;border-radius:100vmax;font-weight:700;line-height:1.5;white-space:normal;text-align:start;box-shadow:0 .4rem 1rem rgba(0,0,0,.08)}
.hero[data-layout="hero-invitation-running-start"] .button::after{content:"";flex:0 0 .5rem;width:.5rem;height:.5rem;border-block-start:2px solid currentColor;border-inline-end:2px solid currentColor;transform:rotate(45deg)}
.hero[data-layout="hero-invitation-running-start"] .button:focus-visible{outline:3px solid var(--builder-ink);outline-offset:5px}
.hero[data-layout="hero-invitation-running-start"]>.shell.row>.hero-image{position:relative;isolation:isolate;width:100%;max-width:100%;min-width:0;margin:0;padding:1rem .6rem 1.5rem 1rem;background:radial-gradient(var(--spotlight-grid) 1px,transparent 1px) right top/16px 16px}
.hero[data-layout="hero-invitation-running-start"] .hero-image::before{content:"";position:absolute;z-index:-1;inset:10% 5% 3% 9%;background:var(--accent);border-radius:46% 46% 7% 7%;transform:rotate(-7deg);pointer-events:none}
.hero[data-layout="hero-invitation-running-start"] .hero-image>img{position:relative;display:block;width:100%;max-width:100%;height:auto;max-height:none;aspect-ratio:1.08;object-fit:cover;object-position:50% 50%;margin:0;border:5px solid var(--spotlight-paper);border-radius:47% 47% 4% 4%;box-shadow:0 1rem 2rem rgba(0,0,0,.09)}
.hero[data-layout="hero-invitation-running-start"] .hero-image::after{content:"";position:absolute;z-index:2;width:5rem;height:5rem;inset-inline-start:-.25rem;inset-block-end:.2rem;background:var(--accent);clip-path:polygon(50% 0,61% 29%,85% 15%,75% 40%,100% 50%,75% 60%,85% 85%,60% 75%,50% 100%,40% 75%,15% 85%,25% 60%,0 50%,25% 40%,15% 15%,40% 25%);transform:rotate(10deg);pointer-events:none}
@container studio-spotlight (min-width:52em){
 .hero[data-layout="hero-invitation-running-start"]>.shell.row{grid-template-columns:minmax(0,5fr) minmax(0,6fr);gap:clamp(2rem,5vw,4.5rem)}
 .hero[data-layout="hero-invitation-running-start"]>.shell.row:not(:has(>.hero-image)){grid-template-columns:minmax(0,1fr)}
 .hero[data-layout="hero-invitation-running-start"]>.shell.row:not(:has(>.hero-image)) .builder-block-copy{max-width:55rem}
 .hero[data-layout="hero-invitation-running-start"]>.shell.row:not(:has(>.hero-image)) :is(h1,h2){max-width:17ch}
}
@container studio-spotlight (max-width:18em){
 .hero[data-layout="hero-invitation-running-start"]>.shell.row{padding-inline:.5rem;gap:2rem}
 .hero[data-layout="hero-invitation-running-start"] :is(h1,h2){font-size:1.5rem;line-height:1.1;letter-spacing:-.035em}
 .hero[data-layout="hero-invitation-running-start"] .lead{padding:.45rem .6rem;letter-spacing:.04em}
 .hero[data-layout="hero-invitation-running-start"] .button{gap:.6rem;padding:.8rem .9rem}
}
CSS;
    }
}
