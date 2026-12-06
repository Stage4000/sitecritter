<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Requires the reviewed media_before_body presentation hook; typed content stays unchanged. */
final class IllustratedReading
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-content-workspace-field-note"],[data-layout="section-content-decision-reading-spread"],[data-layout="section-content-shared-work-context"]){container-type:inline-size}
[data-builder-block]:is([data-layout="section-content-workspace-field-note"],[data-layout="section-content-decision-reading-spread"],[data-layout="section-content-shared-work-context"]) > .shell.row{display:block;max-width:72rem;min-width:0;margin-inline:auto;margin-block:0;padding-inline:1.25rem}
[data-builder-block]:is([data-layout="section-content-workspace-field-note"],[data-layout="section-content-decision-reading-spread"],[data-layout="section-content-shared-work-context"]) .builder-block-copy{display:flow-root;width:100%;max-width:100%;min-width:0;margin:0;padding:0;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block]:is([data-layout="section-content-workspace-field-note"],[data-layout="section-content-decision-reading-spread"],[data-layout="section-content-shared-work-context"]) h2{margin:0 0 1.5rem;font-size:clamp(1.45rem,2.7vw,2.35rem);line-height:1.25;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block]:is([data-layout="section-content-workspace-field-note"],[data-layout="section-content-decision-reading-spread"],[data-layout="section-content-shared-work-context"]) .content-copy{display:block;max-width:none;min-width:0;margin:0;padding:0;font-size:1rem;line-height:1.85;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block]:is([data-layout="section-content-workspace-field-note"],[data-layout="section-content-decision-reading-spread"],[data-layout="section-content-shared-work-context"]) .builder-block-copy > .hero-image{display:block;width:100%;max-width:42rem;min-width:0;margin:0 0 1.5rem;padding:0;break-inside:avoid}
[data-builder-block]:is([data-layout="section-content-workspace-field-note"],[data-layout="section-content-decision-reading-spread"],[data-layout="section-content-shared-work-context"]) .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}

/* A single, substantial image exclusion ends; the prose continues at full measure. */
@container(min-width:52em){
 [data-builder-block][data-layout="section-content-workspace-field-note"] .builder-block-copy > .hero-image{float:inline-start;width:44%;max-width:30rem;margin:.25rem 2rem 1.1rem 0}
}

/* The image and passage belong to the same source-ordered column flow. */
[data-builder-block][data-layout="section-content-decision-reading-spread"] > .shell.row{max-width:68rem}
@container(min-width:56em){
 [data-builder-block][data-layout="section-content-decision-reading-spread"] .builder-block-copy{columns:2;column-gap:clamp(2rem,4vw,3rem);column-rule:1px solid currentColor}
 [data-builder-block][data-layout="section-content-decision-reading-spread"] h2{column-span:all;margin-block-end:1.75rem}
 [data-builder-block][data-layout="section-content-decision-reading-spread"] .builder-block-copy > .hero-image{width:100%;max-width:none;break-inside:avoid;margin:0 0 1.25rem}
 [data-builder-block][data-layout="section-content-decision-reading-spread"] .content-copy{break-inside:auto;orphans:3;widows:3}
}

/* Two opening exclusions release their measures independently as the prose continues. */
@container(min-width:66em){
 [data-builder-block][data-layout="section-content-shared-work-context"] h2{float:inline-start;width:25%;max-width:none;margin:0 1.75rem 1.2rem 0;padding-block-start:.8rem;border-block-start:3px solid var(--accent,currentColor);font-size:clamp(1.55rem,2.4vw,2rem)}
 [data-builder-block][data-layout="section-content-shared-work-context"] .builder-block-copy > .hero-image{float:inline-end;width:32%;max-width:none;margin:.25rem 0 1.2rem 1.75rem}
}
CSS;
    }
}
