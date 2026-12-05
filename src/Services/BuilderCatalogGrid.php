<?php

declare(strict_types=1);

namespace App\Services;

/** Locally served grid utilities, opt-in for three fixed, compatible block layouts. */
final class BuilderCatalogGrid
{
    public static function decorate(string $html, string $type, mixed $layout): string
    {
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
        $grid = match ([$type, $layout]) {
            ['cards', 'portfolio-mosaic'] => ['builder-structured-list', '<article class="builder-entry">', ['col-md-8','col-md-4','col-md-4','col-md-8']],
            ['facts', 'outcome-ledger'] => ['builder-fact-list', '<li>', ['col-md-6','col-md-6','col-md-12']],
            ['process', 'fulfillment-runbook'] => ['builder-structured-list', '<li class="builder-entry">', ['col-md-4','col-md-4','col-md-4','col-md-12']],
            ['testimonials', 'quote-casebook'] => ['builder-structured-list', '<figure class="builder-entry">', ['col-md-12','col-md-6','col-md-6']],
            ['features', 'workshop-board'] => ['feature-list', '<li>', ['col-md-12','col-md-6','col-md-6']],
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
[data-builder-bootstrap-grid]> .col-md-4{flex:0 0 auto;width:33.33333333%}
[data-builder-bootstrap-grid]> .col-md-6{flex:0 0 auto;width:50%}
[data-builder-bootstrap-grid]> .col-md-8{flex:0 0 auto;width:66.66666667%}
[data-builder-bootstrap-grid]> .col-md-12{flex:0 0 auto;width:100%}
}
/* Layout-specific composition, independent of the framework. */
[data-builder-block] [data-builder-bootstrap-grid].row{margin-inline:0;margin-block-start:0;gap:0}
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

CSS;
    }
}
