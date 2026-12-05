<?php

declare(strict_types=1);

namespace App\Services;

/** Structural public styles for the first independent catalog designs. */
final class BuilderCatalogLayouts
{
    public static function css(): string
    {
        return <<<'CSS'
        .builder-facts[data-layout="ledger"] .builder-fact-list { display:block; border-block-start:1px solid currentColor; }
        .builder-facts[data-layout="ledger"] .builder-fact-list li { border:0; border-block-end:1px solid currentColor; border-radius:0; display:grid; gap:.45rem; padding-block:1rem; }
        .builder-facts[data-layout="ledger"] .builder-fact-list li strong { font-size:1.1rem; }
        .builder-facts[data-layout="ledger"] .builder-fact-list li span { margin:0; }
        .builder-process[data-layout="timeline"] .builder-structured-list { grid-template-columns:minmax(0,1fr); gap:0; margin-inline-start:1.5rem; border-inline-start:2px solid currentColor; }
        .builder-process[data-layout="timeline"] .builder-entry { margin-inline-start:1.5rem; position:relative; overflow:visible; border:0; border-radius:0; padding:0 0 2rem; min-height:4rem; }
        .builder-process[data-layout="timeline"] .builder-entry::before { position:absolute; inset-inline-start:-2.75rem; inset-block-start:.25rem; margin:0; }
        .builder-process[data-layout="timeline"] .builder-entry-copy { padding:0; }
        .builder-cards[data-layout="featured-deck"] .builder-structured-list { grid-template-columns:minmax(0,1fr); gap:1.25rem; }
        .builder-cards[data-layout="featured-deck"] .builder-entry:first-child { border-width:2px; }
        .builder-cards[data-layout="featured-deck"] .builder-entry:first-child h3 { font-size:clamp(1.5rem,4vw,2.4rem); }
        @media (min-width: 44rem) {
            .builder-facts[data-layout="ledger"] .builder-fact-list li { grid-template-columns:minmax(0,1fr) minmax(0,2fr); }
            .builder-cards[data-layout="featured-deck"] .builder-structured-list { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .builder-cards[data-layout="featured-deck"] .builder-entry:first-child { grid-column:1/-1; }
        }
CSS;
    }
}
