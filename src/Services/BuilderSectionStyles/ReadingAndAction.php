<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Reading and action relationships within the existing content and CTA fields. */
final class ReadingAndAction
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-content-run-in-story"] > .shell,
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta > .shell,
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta > .shell,
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta > .shell {
    min-width:0; margin-inline:auto; margin-block-start:0; padding-inline:1.25rem;
}
[data-builder-block][data-layout="section-content-run-in-story"] > .shell > .builder-block-copy,
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta > .shell > .builder-block-copy,
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta > .shell > .builder-block-copy,
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta > .shell > .builder-block-copy {
    min-width:0; width:100%; max-width:none; margin:0; padding:0;
}
[data-builder-block][data-layout="section-content-run-in-story"] h2,
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta h2,
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta h2,
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta h2 {
    margin:0; line-height:1.2; overflow-wrap:anywhere;
}
[data-builder-block][data-layout="section-content-run-in-story"] .content-copy,
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta .content-copy,
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta .content-copy,
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta .content-copy {
    min-width:0; max-width:none; line-height:1.8; overflow-wrap:anywhere;
}
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta .builder-cta-button,
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta .builder-cta-button,
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta .builder-cta-button {
    min-height:44px; max-width:100%; width:auto; margin:0; box-sizing:border-box;
    white-space:normal; line-height:1.45; overflow-wrap:anywhere;
}

/* The passage begins beside its heading and then returns beneath that heading. */
[data-builder-block][data-layout="section-content-run-in-story"] > .shell {
    display:block;
}
[data-builder-block][data-layout="section-content-run-in-story"] .builder-block-copy {
    display:flow-root;
}
[data-builder-block][data-layout="section-content-run-in-story"] h2 {
    max-width:24ch; margin-block-end:1.25rem;
    font-size:clamp(1.8rem,3.4vw,2.6rem); letter-spacing:-.025em;
}
[data-builder-block][data-layout="section-content-run-in-story"] > .shell > .hero-image {
    display:block; width:100%; max-width:42rem; margin:1.75rem auto 0; padding:0;
}
[data-builder-block][data-layout="section-content-run-in-story"] .hero-image img {
    display:block; width:100%; max-width:none; height:auto; margin:0;
    object-fit:contain; border-radius:.4rem; box-shadow:none;
}
@media (min-width:768px) {
    [data-builder-block][data-layout="section-content-run-in-story"] h2 {
        float:inline-start; width:34%; max-width:16rem; margin:0 clamp(1.5rem,4vw,3rem) 1rem 0;
        padding-block-start:.85rem; border-block-start:3px solid var(--accent,currentColor);
    }
}

/* The action bridges the visitor's question and the information that helps answer it. */
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta > .shell {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem;
    grid-template-areas:"question" "preparation" "action";
}
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta .builder-block-copy {
    display:contents;
}
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta h2 {
    grid-area:question; font-size:clamp(1.75rem,3.2vw,2.6rem); max-width:18ch;
}
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta .content-copy {
    grid-area:preparation;
}
[data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta .builder-cta-button {
    grid-area:action; justify-self:start;
}
@media (min-width:900px) {
    [data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta > .shell {
        grid-template-columns:minmax(0,1fr) minmax(10rem,14rem) minmax(0,1.2fr);
        grid-template-areas:"question action preparation"; gap:clamp(1.5rem,3.5vw,3rem);
        align-items:center;
    }
    [data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta .content-copy {
        border-inline-start:1px solid currentColor; padding-inline-start:1.5rem;
    }
    [data-builder-block][data-layout="section-cta-product-question-bridge"].builder-cta .builder-cta-button {
        justify-self:center; justify-content:center; padding:1.1rem 1.25rem; text-align:center;
    }
}

/* Both halves of the group brief finish at one shared, full-width action band. */
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta > .shell {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem;
}
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta .builder-block-copy {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem;
}
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta h2 {
    font-size:clamp(1.8rem,3vw,2.75rem); max-width:18ch;
}
[data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta .builder-cta-button {
    justify-self:stretch; justify-content:center; width:100%; min-height:56px;
    padding:1rem 1.25rem; text-align:center; border-radius:0;
}
@media (min-width:768px) {
    [data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta .builder-block-copy {
        grid-template-columns:minmax(0,5fr) minmax(0,7fr); gap:clamp(1.5rem,5vw,4rem);
    }
    [data-builder-block][data-layout="section-cta-group-enquiry-close"].builder-cta .content-copy {
        border-inline-start:1px solid currentColor; padding-inline-start:clamp(1.5rem,4vw,3rem);
    }
}

/* The action completes the final reading line instead of becoming a separate panel. */
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta > .shell {
    display:block; max-width:52rem;
}
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta .builder-block-copy {
    display:contents;
}
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta h2 {
    display:block; max-width:30ch; margin-block-end:1rem;
    font-size:clamp(1.7rem,2.6vw,2.2rem);
}
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta .content-copy {
    display:inline;
}
[data-builder-block][data-layout="section-cta-reference-conversation"].builder-cta .builder-cta-button {
    display:inline-flex; vertical-align:baseline; margin-inline-start:.35em; padding:.2rem 0;
    color:inherit; background:transparent; border:0; border-radius:0;
    text-decoration:underline; text-underline-offset:.3em;
}
CSS;
    }
}
