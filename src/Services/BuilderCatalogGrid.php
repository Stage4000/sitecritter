<?php

declare(strict_types=1);

namespace App\Services;

/** Locally served grid utilities, opt-in for three fixed, compatible block layouts. */
final class BuilderCatalogGrid
{
    public static function decorate(string $html, string $type, mixed $layout): string
    {
        $grid = match ([$type, $layout]) {
            ['cards', 'portfolio-mosaic'] => ['builder-structured-list', '<article class="builder-entry">', ['col-md-8','col-md-4','col-md-4','col-md-8']],
            ['facts', 'outcome-ledger'] => ['builder-fact-list', '<li>', ['col-md-6','col-md-6','col-md-12']],
            ['process', 'fulfillment-runbook'] => ['builder-structured-list', '<li class="builder-entry">', ['col-md-4','col-md-4','col-md-4','col-md-12']],
            default => null,
        };
        if ($grid === null || $html === '') {
            return $html;
        }
        [$class, $item, $columns] = $grid;
        [$before, $list] = explode('class="' . $class . '"', $html, 2);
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
CSS;
    }
}
