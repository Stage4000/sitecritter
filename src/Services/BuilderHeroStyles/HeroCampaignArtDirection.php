<?php

declare(strict_types=1);

namespace App\Services\BuilderHeroStyles;

/** Art direction for existing editable campaign and event heroes; no new block identities. */
final class HeroCampaignArtDirection
{
    public static function css(): string
    {
        return <<<'CSS'
.hero[data-layout="hero-campaign-poster"]{
    --poster-paper:#f9f5e9;--poster-ink:#173c33;--poster-quiet:#35534a;--poster-rule:#b0b8a5;
    background:var(--poster-paper);color:var(--poster-ink);container:campaign-poster/inline-size;
    padding-block:clamp(2.5rem,6vw,5.5rem);overflow:clip
}
.hero[data-layout="hero-campaign-poster"][data-tone="tint"]{--poster-paper:#e8f1ee;--poster-quiet:#334d50;--poster-rule:#b8d3ce}
.hero[data-layout="hero-campaign-poster"][data-tone="dark"]{--poster-paper:#13252e;--poster-ink:#f9f6ed;--poster-quiet:#d8e3e1;--poster-rule:#536b6b}
.hero[data-layout="hero-campaign-poster"]>.shell.row{
    position:relative;isolation:isolate;display:grid;grid-template-columns:minmax(0,1fr);
    gap:clamp(1rem,2.6cqi,1.8rem);align-items:start;max-width:78rem;
    margin:0 auto;padding:clamp(1rem,4cqi,3rem) min(4cqi,3rem);border-block-start:5px solid var(--accent)
}
.hero[data-layout="hero-campaign-poster"]>.shell.row>*{min-width:0;width:auto;max-width:100%;margin:0;padding:0}
.hero[data-layout="hero-campaign-poster"] .builder-block-copy{display:contents}
.hero[data-layout="hero-campaign-poster"] :is(h1,h2,.lead,.content-copy,.button){min-width:0;margin:0;overflow-wrap:anywhere}
.hero[data-layout="hero-campaign-poster"] .lead{
    order:1;max-width:35ch;padding-inline-start:1rem;border-inline-start:4px solid var(--accent);
    color:var(--poster-quiet);font-size:clamp(.9rem,1.5cqi,1.1rem);font-weight:700;
    letter-spacing:.07em;line-height:1.45;text-transform:uppercase
}
.hero[data-layout="hero-campaign-poster"] :is(h1,h2){
    order:2;max-width:13ch;color:var(--poster-ink);font-size:var(--sc-text-heading-size,clamp(1.22rem,.55rem + 8cqi,7.2rem));
    font-weight:850;letter-spacing:-.062em;line-height:1.01;text-wrap:balance
}
.hero[data-layout="hero-campaign-poster"] .content-copy{
    order:4;max-width:48ch;padding-block-start:1rem;border-block-start:1px solid var(--poster-rule);
    color:var(--poster-quiet);font-size:clamp(1rem,1.65cqi,1.2rem);line-height:1.7
}
.hero[data-layout="hero-campaign-poster"] .button{
    order:5;display:inline-flex;align-items:center;justify-content:space-between;gap:min(1.5rem,5cqi);
    justify-self:start;min-height:52px;max-width:100%;padding:.75rem min(1.15rem,4cqi);
    border-radius:0;background:var(--accent);color:var(--accent-text);font-weight:750;
    white-space:normal;text-align:start
}
.hero[data-layout="hero-campaign-poster"] .button::after{
    content:"";flex:0 0 .5rem;width:.5rem;height:.5rem;border-block-start:2px solid currentColor;
    border-inline-end:2px solid currentColor;transform:rotate(45deg)
}
.hero[data-layout="hero-campaign-poster"]>.shell.row>.hero-image{
    order:3;position:relative;isolation:isolate;min-width:0;padding:.65rem 0 0 .65rem;
    background:radial-gradient(var(--poster-rule) 1px,transparent 1px) 0 0/16px 16px
}
.hero[data-layout="hero-campaign-poster"]>.shell.row>.hero-image::before{
    content:"";position:absolute;z-index:-1;inset:1.25rem .6rem -.6rem 0;background:var(--accent);pointer-events:none
}
.hero[data-layout="hero-campaign-poster"] .hero-image>img{
    position:relative;display:block;width:100%;max-width:100%;height:auto;aspect-ratio:5/4;
    object-fit:cover;object-position:center;border-radius:48% 48% 0 0;box-shadow:none
}
.hero[data-layout="hero-campaign-poster"]>.shell.row:not(:has(>.hero-image))::after{
    content:"";position:absolute;z-index:-1;inset-inline-end:clamp(1rem,4cqi,3rem);
    inset-block-end:clamp(1rem,4cqi,3rem);width:clamp(6rem,24cqi,18rem);aspect-ratio:1;
    border:clamp(.8rem,2cqi,1.5rem) solid var(--poster-rule);border-radius:50%;pointer-events:none
}
@container campaign-poster (max-width:18em){
    .hero[data-layout="hero-campaign-poster"] .lead{padding-inline-start:3cqi;letter-spacing:normal;text-transform:none}
}
@container campaign-poster (min-width:52em){
    .hero[data-layout="hero-campaign-poster"]>.shell.row{grid-template-columns:repeat(12,minmax(0,1fr));gap:1.35rem min(2rem,3.2cqi);min-height:36rem}
    .hero[data-layout="hero-campaign-poster"] .lead{grid-column:1/7;grid-row:1;align-self:end}
    .hero[data-layout="hero-campaign-poster"] :is(h1,h2){grid-column:1/7;grid-row:2/4;align-self:start;position:relative;z-index:1}
    .hero[data-layout="hero-campaign-poster"]>.shell.row:has(>.hero-image) :is(h1,h2){
        font-size:var(--sc-text-heading-size,clamp(2.75rem,7.15cqi,6.45rem))
    }
    .hero[data-layout="hero-campaign-poster"] .content-copy{grid-column:1/7;grid-row:4;align-self:end}
    .hero[data-layout="hero-campaign-poster"] .button{grid-column:1/7;grid-row:5}
    .hero[data-layout="hero-campaign-poster"]>.shell.row>.hero-image{grid-column:7/-1;grid-row:1/6;align-self:start;height:100%;min-height:31rem;max-height:42rem}
    .hero[data-layout="hero-campaign-poster"] .hero-image>img{height:100%;min-height:31rem;aspect-ratio:auto;max-height:41rem}
    .hero[data-layout="hero-campaign-poster"]>.shell.row:not(:has(>.hero-image)) :is(h1,h2){grid-column:1/12;max-width:14ch}
    .hero[data-layout="hero-campaign-poster"]>.shell.row:not(:has(>.hero-image)) .content-copy{grid-column:2/8;max-width:55ch}
    .hero[data-layout="hero-campaign-poster"]>.shell.row:not(:has(>.hero-image)) .button{grid-column:2/7}
}
.hero[data-layout="hero-event-billboard"]{
    --billboard-paper:#173039;--billboard-ink:#f8f7ef;--billboard-quiet:#d9e7e3;
    background:var(--billboard-paper);color:var(--billboard-ink);
    container:event-billboard/inline-size;overflow:clip;padding-block:clamp(2.5rem,6vw,5rem)
}
.hero[data-layout="hero-event-billboard"][data-tone="tint"]{--billboard-paper:#24433f;--billboard-quiet:#e3eee5}
.hero[data-layout="hero-event-billboard"][data-tone="dark"]{--billboard-paper:#101f29;--billboard-quiet:#d9e1e6}
.hero[data-layout="hero-event-billboard"]>.shell.row{
    position:relative;isolation:isolate;display:grid;grid-template-columns:minmax(0,1fr);
    gap:clamp(1rem,2cqi,1.5rem);align-items:start;max-width:78rem;margin:0 auto;
    padding:clamp(1.25rem,4cqi,3rem)
}
.hero[data-layout="hero-event-billboard"]>.shell.row::before{
    content:"";position:absolute;z-index:-1;inset:0 auto auto 0;width:clamp(4rem,12cqi,8rem);
    aspect-ratio:1;border-block-start:6px solid var(--accent);border-inline-start:6px solid var(--accent)
}
.hero[data-layout="hero-event-billboard"]>.shell.row>*{min-width:0;width:auto;max-width:100%;margin:0;padding:0}
.hero[data-layout="hero-event-billboard"] .builder-block-copy{display:contents}
.hero[data-layout="hero-event-billboard"] :is(h1,h2,.lead,.content-copy,.button){min-width:0;margin:0;overflow-wrap:anywhere}
.hero[data-layout="hero-event-billboard"] :is(h1,h2){
    order:1;max-width:13ch;justify-self:start;text-align:start;color:var(--billboard-ink);
    font-size:clamp(2.7rem,7.5cqi,6.4rem);font-weight:850;letter-spacing:-.055em;line-height:.95
}
.hero[data-layout="hero-event-billboard"] .lead{
    order:2;justify-self:start;max-width:28ch;text-align:start;color:var(--billboard-ink);
    font-size:clamp(1.3rem,2.4cqi,2rem);font-weight:650;line-height:1.25
}
.hero[data-layout="hero-event-billboard"] .content-copy{
    order:3;max-width:47ch;padding-block-start:1rem;border-block-start:1px solid #76918d;
    color:var(--billboard-quiet);font-size:clamp(1rem,1.5cqi,1.15rem);line-height:1.65
}
.hero[data-layout="hero-event-billboard"] .button{
    order:4;display:inline-flex;align-items:center;justify-content:space-between;gap:1.5rem;
    justify-self:start;min-height:52px;max-width:100%;padding:.75rem 1.15rem;
    border-radius:0;background:var(--accent);color:var(--accent-text);font-weight:750;white-space:normal;text-align:start
}
.hero[data-layout="hero-event-billboard"] .button::after{
    content:"";flex:0 0 .5rem;width:.5rem;height:.5rem;border-block-start:2px solid currentColor;
    border-inline-end:2px solid currentColor;transform:rotate(45deg)
}
.hero[data-layout="hero-event-billboard"]>.shell.row>.hero-image{
    order:5;position:relative;width:100%;max-width:none;padding-block-start:.8rem;border-block-start:1px solid #76918d
}
.hero[data-layout="hero-event-billboard"] .hero-image>img{
    display:block;width:100%;height:auto;aspect-ratio:21/8;object-fit:cover;object-position:center;box-shadow:none
}
.hero[data-layout="hero-event-billboard"]>.shell.row>.hero-image::after{
    content:"";position:absolute;inset:auto 0 0 auto;width:clamp(2rem,7cqi,5rem);aspect-ratio:1;
    border-block-end:clamp(.4rem,1cqi,.75rem) solid var(--accent);
    border-inline-end:clamp(.4rem,1cqi,.75rem) solid var(--accent);pointer-events:none
}
@container event-billboard (min-width:52em){
    .hero[data-layout="hero-event-billboard"]>.shell.row{grid-template-columns:repeat(12,minmax(0,1fr));gap:1.3rem 2rem}
    .hero[data-layout="hero-event-billboard"] :is(h1,h2){grid-column:1/9;grid-row:1/4;align-self:center}
    .hero[data-layout="hero-event-billboard"] .lead{grid-column:9/-1;grid-row:1}
    .hero[data-layout="hero-event-billboard"] .content-copy{grid-column:9/-1;grid-row:2}
    .hero[data-layout="hero-event-billboard"] .button{grid-column:9/-1;grid-row:3;width:100%}
    .hero[data-layout="hero-event-billboard"]>.shell.row>.hero-image{grid-column:1/-1;grid-row:4;margin-block-start:1rem}
}
CSS;
    }
}
