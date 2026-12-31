<?php

declare(strict_types=1);

namespace App\Services;

/** Locally served grid utilities, opt-in for fixed, compatible block layouts. */
final class BuilderCatalogGrid
{
    public static function decorate(string $html, string $type, mixed $layout): string
    {
        if (BuilderAuthoredCatalog::supports($layout, $type)) return BuilderAuthoredCatalog::decorate($html, $type, $layout);
        if ($type === 'hero' && BuilderHeroCatalog::supports($layout, 'hero')) return BuilderHeroCatalog::decorate($html, $layout);
        if ($type === 'content' && $layout === 'margin-notes') {
            $root = '<div class="builder-block-copy">';
            $starts = strpos($html, $root);
            if ($starts === false) return $html;
            $start = $starts + strlen($root);
            $fragment = substr($html, $start);
            if (!str_contains($fragment, '<div class="content-copy"')) return $html;
            $styled = preg_replace('~<h2((?: [^>]*)?)>~', '<h2 class="col-md-4"$1>', $fragment, 1, $matched);
            if (!is_string($styled) || $matched !== 1) return $html;
            return substr($html, 0, $starts) . '<div class="builder-block-copy row g-3" data-builder-bootstrap-grid="">'
                . str_replace('<div class="content-copy"', '<div class="content-copy col-md-8"', $styled);
        }
        if ($type === 'form' && $layout === 'inquiry-sheet') {
            return str_replace('class="contact-form"', 'class="contact-form row g-3" data-builder-bootstrap-grid=""', $html);
        }
        $grid = match ([$type, $layout]) {
            ['cards', 'portfolio-mosaic'] => ['builder-structured-list', '<article class="builder-entry">', ['col-md-8','col-md-4','col-md-4','col-md-8']],
            ['facts', 'outcome-ledger'] => ['builder-fact-list', '<li>', ['col-md-6','col-md-6','col-md-12']],
            ['process', 'fulfillment-runbook'] => ['builder-structured-list', '<li class="builder-entry">', ['col-md-4','col-md-4','col-md-4','col-md-12']],
            ['testimonials', 'quote-casebook'] => ['builder-structured-list', '<figure class="builder-entry">', ['col-md-12','col-md-6','col-md-6']],
            ['features', 'workshop-board'] => ['feature-list', '<li>', ['col-md-12','col-md-6','col-md-6']],
            ['cards', 'partner-spotlight'] => ['builder-structured-list', '<article class="builder-entry">', ['col-md-6']],
            ['gallery', 'archive-storyboard'] => ['gallery-grid', '<div class="gallery-card">', ['col-md-6']],
            ['process', 'briefing-ribbon'] => ['builder-structured-list', '<li class="builder-entry">', ['col-md-3']],
            default => null,
        };
        if ($grid === null || $html === '') {
            return $html;
        }
        [$class, $item, $columns] = $grid;
        $split = explode('class="' . $class . '"', $html, 2);
        if (count($split) !== 2) return $html;
        [$before, $list] = $split;
        $index = 0;
        $list = preg_replace_callback('/' . preg_quote($item, '/') . '/', static function (array $match) use ($item, $columns, &$index): string {
            $col = $columns[$index++ % count($columns)];
            return $item === '<li>' ? '<li class="' . $col . '">' : substr($item, 0, -2) . ' ' . $col . '">';
        }, $list) ?? $list;
        return $before . 'class="' . $class . ' row g-3" data-builder-bootstrap-grid=""' . $list;
    }

    public static function css(): string
    {
        return <<<'CSS'
/*! Bootstrap Grid v5.3.3 subset, scoped; Copyright 2011-2024 The Bootstrap Authors; MIT. */
[data-builder-bootstrap-grid].row{--bs-gutter-x:1.5rem;--bs-gutter-y:0;display:flex;flex-wrap:wrap;margin-top:calc(-1 * var(--bs-gutter-y));margin-right:calc(-.5 * var(--bs-gutter-x));margin-left:calc(-.5 * var(--bs-gutter-x))}
[data-builder-bootstrap-grid].row>*{box-sizing:border-box;flex-shrink:0;width:100%;max-width:100%;padding-right:calc(var(--bs-gutter-x) * .5);padding-left:calc(var(--bs-gutter-x) * .5);margin-top:var(--bs-gutter-y)}
[data-builder-bootstrap-grid].g-3{--bs-gutter-x:1rem;--bs-gutter-y:1rem}
@media (min-width:768px){
[data-builder-bootstrap-grid]> .col-md-3{flex:0 0 auto;width:25%}
[data-builder-bootstrap-grid]> .col-md-4{flex:0 0 auto;width:33.33333333%}
[data-builder-bootstrap-grid]> .col-md-5{flex:0 0 auto;width:41.66666667%}
[data-builder-bootstrap-grid]> .col-md-7{flex:0 0 auto;width:58.33333333%}
[data-builder-bootstrap-grid]> .col-md-6{flex:0 0 auto;width:50%}
[data-builder-bootstrap-grid]> .col-md-8{flex:0 0 auto;width:66.66666667%}
[data-builder-bootstrap-grid]> .col-md-12{flex:0 0 auto;width:100%}
}
/* Layout-specific composition, independent of the framework. */
[data-builder-block] [data-builder-bootstrap-grid].row{margin-inline:0;margin-block-start:0;gap:0}
[data-builder-block] [data-builder-composition].row{padding-inline:0}
/* Composition items carry their own card/details surfaces. Reserve real space between
   surfaces instead of using column padding as a gutter inside their borders. */
[data-builder-block] [data-builder-composition].row{column-gap:1rem;row-gap:1rem;margin:0}
[data-builder-block] [data-builder-composition].row > *{margin:0;min-width:0}
[data-builder-block] .feature-list[data-builder-composition] > li{list-style-position:inside}
[data-builder-block] .builder-fact-list[data-builder-composition] strong{font-size:clamp(1.55rem,3vw,2.15rem);line-height:1.15}
[data-builder-block] .builder-fact-list[data-builder-composition] span{margin-block-start:.75rem;line-height:1.6}
@media (min-width:768px){
[data-builder-block] [data-builder-composition] > .col-md-3{width:calc(25% - .75rem)}
[data-builder-block] [data-builder-composition] > .col-md-4{width:calc(33.33333333% - .66666667rem)}
[data-builder-block] [data-builder-composition] > .col-md-6{width:calc(50% - .5rem)}
[data-builder-block] [data-builder-composition] > .col-md-8{width:calc(66.66666667% - .33333333rem)}
[data-builder-block] [data-builder-composition] > .col-md-12{width:100%}
}
[data-layout="portfolio-mosaic"] .builder-entry{border:0;border-radius:0;background:transparent}
[data-layout="portfolio-mosaic"] .builder-entry-copy{border-block-start:2px solid currentColor;padding:1rem .25rem}
[data-layout="portfolio-mosaic"] .col-md-8 h3{font-size:clamp(1.25rem,4vw,2.1rem)}
[data-layout="outcome-ledger"] .builder-fact-list li{border:0;border-radius:0;padding-block:1rem}
[data-layout="outcome-ledger"] .builder-fact-list .col-md-12{border-block-start:1px solid currentColor}
[data-layout="outcome-ledger"] .builder-fact-list .col-md-12 strong{font-size:1rem}
[data-layout="fulfillment-runbook"] .builder-entry{border:0;border-radius:0;gap:.65rem}
[data-layout="fulfillment-runbook"] .builder-entry.col-md-12{border-block-start:1px dashed currentColor;padding-block:1rem}

/* Reader-friendly catalogue compositions; Bootstrap grid mechanics stay scoped. */
[data-layout="margin-notes"] .builder-block-copy{align-items:start}
[data-layout="margin-notes"] .builder-block-copy > h2{margin-block-start:.1rem;padding-block-start:.7rem;border-block-start:3px solid currentColor}
[data-layout="margin-notes"] .builder-block-copy > .content-copy{max-width:70ch;padding-block-start:.65rem}
[data-layout="quote-casebook"] .builder-entry{border:0;border-block-start:1px solid currentColor;border-radius:0;padding-block:1.15rem;min-width:0}
[data-layout="quote-casebook"] .builder-entry:first-child{background:transparent;display:grid;gap:1rem;border-block-start-width:3px}
[data-layout="quote-casebook"] .builder-entry:first-child blockquote{font-size:clamp(1.25rem,3vw,2.25rem);line-height:1.35}
[data-layout="quote-casebook"] .builder-entry img{width:3rem;height:3rem;aspect-ratio:1;border-radius:50%;object-fit:cover}
[data-layout="quote-casebook"] .builder-entry figcaption{font-size:.95rem}
[data-layout="workshop-board"] .feature-list{list-style:none;padding-inline:0;counter-reset:workshop}
[data-layout="workshop-board"] .feature-list li{counter-increment:workshop;display:grid;grid-template-columns:minmax(2.2rem,max-content) minmax(0,1fr);gap:.65rem;border-block-start:1px solid currentColor;padding-block:1rem}
[data-layout="workshop-board"] .feature-list li::before{content:counter(workshop,decimal-leading-zero);font-variant-numeric:tabular-nums;font-weight:700}
[data-layout="workshop-board"] .feature-list > .col-md-12{border-block-start-width:3px}
@media (min-width:768px){
[data-layout="quote-casebook"] .builder-entry:first-child{grid-template-columns:minmax(0,3fr) minmax(9rem,1fr)}
[data-layout="quote-casebook"] .builder-entry:first-child blockquote{grid-column:1;grid-row:1 / span 2}
[data-layout="quote-casebook"] .builder-entry:first-child img,[data-layout="quote-casebook"] .builder-entry:first-child figcaption{grid-column:2}
[data-layout="quote-casebook"] .builder-entry:first-child figcaption{align-self:end}
[data-layout="margin-notes"] .builder-block-copy > h2{padding-inline-end:1.75rem}
[data-layout="margin-notes"] .builder-block-copy > .content-copy{border-inline-start:1px solid currentColor;padding-inline-start:clamp(1rem,4vw,3rem)}
}


/* One shared catalog. These selectors apply only to the chosen layout, never the site or the industry. */
[data-layout="inquiry-sheet"] .contact-shell{grid-template-columns:minmax(0,1fr);max-width:none;margin-inline:auto}
[data-layout="inquiry-sheet"] .contact-shell > div:first-child{border-block-start:3px solid currentColor;padding-block-start:1rem}
[data-layout="inquiry-sheet"] .contact-form.row{display:grid;grid-template-columns:minmax(0,1fr);margin:0;border-radius:.5rem;min-width:0}
[data-layout="inquiry-sheet"] .contact-form.row > *{padding-inline:0;margin-block-start:0;width:auto}
[data-layout="inquiry-sheet"] .contact-form :is(label,p,button){grid-column:1/-1;min-width:0}
[data-layout="partner-spotlight"] .builder-entry{border:0;border-block-start:1px solid currentColor;border-radius:0;min-width:0}
[data-layout="partner-spotlight"] .builder-entry:first-child{border-block-start-width:3px}
[data-layout="partner-spotlight"] .builder-entry:first-child h3{font-size:clamp(1.4rem,4vw,2.45rem)}
[data-layout="archive-storyboard"] .gallery-card{min-width:0}
[data-layout="archive-storyboard"] .gallery-card img{display:block;width:100%;height:100%;min-height:0;aspect-ratio:4/3;object-fit:cover}
[data-layout="briefing-ribbon"] .builder-structured-list{border-block-start:2px solid currentColor;padding:0}
[data-layout="briefing-ribbon"] .builder-entry{border:0;border-radius:0;display:grid;grid-template-columns:2.25rem minmax(0,1fr);padding-block:1.15rem;min-width:0}
[data-layout="briefing-ribbon"] .builder-entry::before{border:1px solid currentColor;border-radius:50%;height:2rem;width:2rem;line-height:2rem;align-content:center}
[data-layout="briefing-ribbon"] .builder-entry-copy{padding:0}
@media (min-width:768px){
[data-layout="inquiry-sheet"] .contact-form.row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem}
[data-layout="inquiry-sheet"] .contact-form label:has(input[name="name"]),[data-layout="inquiry-sheet"] .contact-form label:has(input[name="email"]){grid-column:auto}
[data-layout="inquiry-sheet"] .contact-form button{justify-self:start}
[data-layout="partner-spotlight"] .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:1rem}
[data-layout="partner-spotlight"] .builder-structured-list.row > .builder-entry{width:auto}
[data-layout="partner-spotlight"] .builder-entry:first-child{grid-row:span 2;border-inline-end:1px solid currentColor;padding-inline-end:1.35rem}
[data-layout="partner-spotlight"] .builder-entry:only-child{grid-column:1/-1;grid-row:auto;border-inline-end:0}
[data-layout="archive-storyboard"] .gallery-grid.row{display:grid;grid-template-columns:minmax(0,7fr) minmax(0,5fr);gap:.75rem}
[data-layout="archive-storyboard"] .gallery-grid.row > .gallery-card{width:auto;padding:0;margin:0}
[data-layout="archive-storyboard"] .gallery-card:first-child{grid-row:span 2}
[data-layout="archive-storyboard"] .gallery-card:only-child{grid-column:1/-1;grid-row:auto}
[data-layout="archive-storyboard"] .gallery-card:first-child img{aspect-ratio:4/5}
[data-layout="archive-storyboard"] .gallery-card:only-child img{aspect-ratio:16/9}
[data-layout="briefing-ribbon"] .builder-entry{grid-template-columns:minmax(0,1fr);justify-items:start}
/* A short process should fill its row. Preserve the four-step wrap on longer lists. */
[data-layout="briefing-ribbon"] .builder-structured-list:has(>.builder-entry:nth-child(3):last-child)>.builder-entry{width:33.33333333%}
[data-layout="briefing-ribbon"] .builder-structured-list:has(>.builder-entry:nth-child(2):last-child)>.builder-entry{width:50%}
[data-layout="briefing-ribbon"] .builder-structured-list>.builder-entry:only-child{width:100%}
[data-layout="briefing-ribbon"] .builder-entry:not(:nth-child(4n + 1)){border-inline-start:1px dashed currentColor}
}

/* Editorial refinements to two existing compositions. Their stable picker IDs and
   native markup remain unchanged. Unselected compositions retain Bootstrap rows. */
[data-builder-block]:is([data-layout="composition-12_6-6_3-3-3-3"],[data-layout="composition-12_4-4-4_6-6_3-3-3-3"]) > .shell {
    container: editorial-composition / inline-size;
    --editorial-rule: color-mix(in srgb,currentColor 34%,transparent);
    --editorial-wash: color-mix(in srgb,currentColor 7%,transparent);
}
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] > .shell > h2 {
    border-block-start: 3px solid currentColor;
    margin: 0;
    max-width: 18ch;
    padding-block: .75rem 1.4rem;
    line-height: 1.08;
    letter-spacing: -.042em;
    text-wrap: balance;
}
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] .builder-faq-entries.row {
    display: block;
    min-width: 0;
    width: 100%;
    margin: 0;
}
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] .builder-faq-entries.row > details {
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 0;
    border: 0;
    border-block-end: 1px solid var(--editorial-rule,currentColor);
    border-radius: 0;
    background: transparent;
}
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] .builder-faq-entries.row > details:first-child {
    margin-block-end: .65rem;
    background: var(--editorial-wash,transparent);
    border-block-end: 0;
    border-inline-start: .25rem solid currentColor;
}
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] details > summary {
    min-block-size: 44px;
    padding: .9rem clamp(.65rem,3vw,1.5rem);
    margin: 0;
    line-height: 1.45;
    list-style-position: inside;
    overflow-wrap: anywhere;
}
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] details:first-child > summary {
    padding-block: 1.25rem;
    font-size: 1.22em;
    letter-spacing: -.016em;
}
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] details > summary:focus-visible {
    outline: 2px solid currentColor;
    outline-offset: -2px;
}
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] details > .content-copy {
    max-width: 62ch;
    padding: 0 clamp(.65rem,3vw,1.5rem) 1rem;
    margin: 0;
    line-height: 1.65;
    overflow-wrap: anywhere;
}
@media (min-width: 48em) {
    [data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] > .shell:has(> h2) {
        display: grid;
        grid-template-columns: minmax(0,1fr) minmax(0,2.15fr);
        gap: clamp(1.5rem,4vw,4.75rem);
        align-items: start;
    }
}

/* A museum route reads as a guide: a broad invitation followed by numbered
   choices, not an equal-weight set of cards. Ornaments carry no information. */
[data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3-3"] > .shell > h2 {
    max-width: 22ch;
    margin: 0 0 clamp(.9rem,3vw,1.5rem);
    letter-spacing: -.04em;
    line-height: 1.12;
    text-wrap: balance;
}
[data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3-3"] .feature-list.row {
    display: grid;
    grid-template-columns: minmax(0,1fr);
    gap: 0;
    margin: 0;
    counter-reset: editorial-route;
}
[data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3-3"] .feature-list.row > li {
    display: grid;
    grid-template-columns: minmax(1.8rem,max-content) minmax(0,1fr);
    align-items: baseline;
    gap: .6rem;
    width: 100%;
    max-width: none;
    margin: 0;
    border-block-start: 1px solid var(--editorial-rule,currentColor);
    padding: .8rem .5rem;
    list-style-position: inside;
    line-height: 1.55;
    overflow-wrap: anywhere;
    counter-increment: editorial-route;
}
[data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3-3"] .feature-list > li::before {
    content: counter(editorial-route,decimal-leading-zero) / "";
    font: 700 .75em / 1.3 ui-monospace,monospace;
    color: var(--builder-ink,currentColor);
}
[data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3-3"] .feature-list.row > li:first-child {
    grid-column: 1 / -1;
    margin-block-end: .9rem;
    padding: clamp(1rem,4vw,2.1rem);
    border-block-start: 3px solid currentColor;
    background: var(--editorial-wash,transparent);
    color: var(--builder-ink,currentColor);
    font-size: 1.28em;
    font-weight: 680;
    letter-spacing: -.018em;
    line-height: 1.35;
}
@container editorial-composition (min-width: 40em) {
    [data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3-3"] .feature-list.row {
        grid-template-columns: repeat(2,minmax(0,1fr));
        column-gap: clamp(1rem,3vw,2rem);
    }
    [data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3-3"] .feature-list.row > li:first-child {
        grid-template-columns: minmax(2.4rem,max-content) minmax(0,46rem);
        font-size: 1.5em;
    }
}

/* The reading panels take their hue from the site without using it for text. */
[data-builder-block][data-layout="composition-12_6-6_3-3-3-3"] .builder-faq-entries.row > details:first-child {
    border-inline-start-color: var(--accent,currentColor);
    background: linear-gradient(105deg,color-mix(in srgb,var(--accent,currentColor) 13%,transparent),transparent 82%),var(--editorial-wash,transparent);
}
[data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3"] .feature-list.row > li:first-child {
    border-block-start-color: var(--accent,currentColor);
    background: linear-gradient(135deg,color-mix(in srgb,var(--accent,currentColor) 16%,transparent),transparent 76%),var(--editorial-wash,transparent);
}
[data-builder-block][data-layout="composition-12_4-4-4_6-6_3-3-3"] .feature-list > li:first-child::before {
    display: grid;
    place-items: center;
    inline-size: 1.7rem;
    aspect-ratio: 1;
    border: 1px solid var(--editorial-rule,currentColor);
    border-radius: 50%;
    align-self: start;
}

CSS;
    }
}
