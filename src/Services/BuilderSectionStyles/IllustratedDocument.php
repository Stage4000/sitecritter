<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** The complete illustration spans the reading columns; no exclusion, rail or synthetic content. */
final class IllustratedDocument
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-content-sample-reading-band"]{container-type:inline-size}
[data-builder-block][data-layout="section-content-sample-reading-band"] > .shell.row{display:block;min-width:0;max-width:68rem;margin-inline:auto;margin-block:0;padding-inline:1.25rem}
[data-builder-block][data-layout="section-content-sample-reading-band"] .builder-block-copy{display:flow-root;width:100%;max-width:100%;min-width:0;margin:0;padding:0}
[data-builder-block][data-layout="section-content-sample-reading-band"] h2{margin:0 0 1.5rem;padding:0;font-size:clamp(1.45rem,2.6vw,2.3rem);line-height:1.25;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block][data-layout="section-content-sample-reading-band"] .content-copy{display:block;max-width:none;min-width:0;margin:0;padding:0;font-size:1rem;line-height:1.85;overflow-wrap:normal;word-break:normal;hyphens:manual;orphans:3;widows:3}
[data-builder-block][data-layout="section-content-sample-reading-band"] .hero-image{display:block;width:100%;max-width:48rem;min-width:0;margin:0 auto 1.75rem;padding:0;break-inside:avoid}
[data-builder-block][data-layout="section-content-sample-reading-band"] .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
@container(min-width:56em){
 [data-builder-block][data-layout="section-content-sample-reading-band"] .builder-block-copy{columns:2;column-gap:clamp(2rem,4vw,3rem);column-rule:1px solid currentColor}
 [data-builder-block][data-layout="section-content-sample-reading-band"] h2{column-span:all}
 [data-builder-block][data-layout="section-content-sample-reading-band"] .hero-image{column-span:all}
}
CSS;
    }
}
