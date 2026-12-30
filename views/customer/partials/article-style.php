<style>
[data-article-draft] [hidden]{display:none!important}
.article-form label{display:block;font-weight:700;margin-top:20px}.article-form input,.article-form textarea,.article-form select{display:block;width:100%;box-sizing:border-box;padding:12px;min-height:48px;font:inherit;border:1px solid #566474;border-radius:6px;background:var(--bs-body-bg,white);color:var(--bs-body-color,#182230)}.article-form textarea{min-height:140px}.article-form .article-body{min-height:320px}.article-form button{min-height:48px;padding:12px 20px;background:#124a83;color:white;border:2px solid #124a83;border-radius:6px;font:inherit;cursor:pointer}.article-form :focus-visible{outline:3px solid var(--bs-emphasis-color,#182230);outline-offset:3px}.article-form small{display:block;color:var(--bs-secondary-color,#344054)}.article-form details{margin:20px 0;padding:16px;border:1px solid #63758a;border-radius:6px}.article-form summary{cursor:pointer;min-height:44px;font-weight:700}.article-notice{padding:16px;border-left:5px solid #9b4d00;background:#fff4e5;color:#452400;margin:16px 0}.article-preview-body{white-space:pre-wrap;overflow-wrap:anywhere}.article-photo{max-width:100%;max-height:420px;height:auto;object-fit:contain}.article-actions{display:flex;flex-wrap:wrap;gap:16px;align-items:center;margin:24px 0}
</style>
<style>
.blog-editor-workspace .site-module-header { margin-bottom: .5rem; }
.blog-editor-workspace .site-module-description { max-width: 62ch; }
.blog-editor-workspace .site-module-tabs { margin-bottom: 1.25rem; }
.blog-editor-workspace__draft-note {
    max-width: 52rem; margin: 1.25rem 0; padding: 1rem 1.25rem;
    border: 1px solid var(--dash-edge, #d0d5dd); border-inline-start: 4px solid var(--dash-action, #af2336);
    border-radius: .75rem; background: var(--dash-subtle, #f8f9fa); color: var(--dash-ink, #182230);
}
.blog-editor-workspace .article-form {
    width: 100%; max-width: 52rem; min-width: 0; margin: 1.25rem 0;
    padding: clamp(1rem, 3vw, 2rem); border: 1px solid var(--dash-edge, #d0d5dd);
    border-radius: 1rem; background: var(--dash-surface, #fff); box-shadow: 0 8px 28px rgb(18 31 42 / .05);
}
.blog-editor-workspace .article-form > label:first-of-type { margin-top: 0; }
.blog-editor-workspace .article-form .article-implicit-save {
    position: absolute; inline-size: 1px !important; block-size: 1px !important;
    min-height: 0 !important; padding: 0 !important; border: 0 !important;
    overflow: hidden; clip-path: inset(50%); white-space: nowrap;
}
.blog-editor-workspace .article-form label { color: var(--dash-ink, #182230); }
.blog-editor-workspace .article-form :is(input, textarea, select) { max-width: 100%; }
.blog-editor-workspace .article-form details {
    border-color: var(--dash-edge, #d0d5dd); border-radius: .75rem;
    background: var(--dash-subtle, #f8f9fa);
}
.blog-editor-workspace .article-form summary { padding-block: .35rem; }
.blog-editor-workspace .article-form .article-address {
    padding: .375rem 1rem; margin-block: .75rem 1.25rem; overflow-wrap: anywhere;
    container-type: inline-size;
}
.blog-editor-workspace .article-form .article-address[open] { padding-bottom: 1.25rem; }
.blog-editor-workspace .article-length-errors { margin: .5rem 0 0; padding-inline-start: 1.25rem; }
.article-length-errors a { display: inline-block; padding-block: .5rem; overflow-wrap: anywhere; }
.article-form label[id^="article-correct-"] { scroll-margin-block: 5rem; }
.article-form label[id^="article-correct-"]:focus { outline: 2px solid currentColor; outline-offset: .25rem; }
.blog-editor-workspace [aria-errormessage] { border-color: var(--bs-danger, #ac2035); scroll-margin-block: 5rem; }
.article-address-input, .article-search-pair { display: grid; grid-template-columns: minmax(0, 1fr); }
.article-address-input span { display: none; }
.article-address-input [data-article-text-size] { grid-column: 1 / -1; }
.article-address-input input { min-width: 0; scroll-margin-block: 5rem; }
.article-search-pair { margin-top: 1.25rem; }
.blog-editor-workspace .article-address label { margin-bottom: .5rem; line-height: 1.4; }
.blog-editor-workspace .article-address label[for="article-slug"] { margin-top: .5rem; }
.blog-editor-workspace .article-search-fields label:first-child { margin-top: 0; }
.blog-editor-workspace .article-search-fields textarea { min-height: max(140px, 9rem); }
@container (min-width: 18rem) {
    .article-address-input { grid-template-columns: auto minmax(0, 1fr); }
    .article-address-input span {
        display: flex; align-items: center; padding-inline: .875rem;
        font-family: var(--bs-font-monospace, monospace); font-size: .95rem;
        border: 1px solid var(--dash-edge, #d0d5dd); border-right: 0;
        border-radius: .375rem 0 0 .375rem; background: var(--dash-surface, #fff);
    }
    .blog-editor-workspace .article-address-input input { border-radius: 0 .375rem .375rem 0; }
}
@container (min-width: 39rem) {
    .article-search-pair:has(.article-listing:not([hidden])) {
        grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 1.5rem;
    }
    .article-search-pair > * { min-width: 0; }
    .blog-editor-workspace .article-search-pair .article-listing { margin: 0; }
}
.blog-editor-workspace .article-address summary {
    min-block-size: 44px; padding-block: .625rem; line-height: 1.5;
}
.article-address-path, .article-listing-url {
    display: block; margin-top: .25rem; font-size: .875rem; font-weight: 500;
    color: var(--dash-muted, var(--bs-secondary-color, #495768)); overflow-wrap: anywhere;
}
.article-address-path { font-family: var(--bs-font-monospace, monospace); }
.article-address-attention .article-address-path {
    font-family: inherit; font-weight: 700; color: var(--dash-ink, #182230);
}
.blog-editor-workspace .article-address small { display: block; margin-top: .5rem; line-height: 1.55; }
.blog-editor-workspace #article-address-note {
    border-inline-start: .25rem solid var(--dash-action, #af2336);
    padding: .75rem 1rem; margin: .75rem 0 0; background: var(--dash-surface, #fff);
    color: var(--dash-ink, #182230);
}
.blog-editor-workspace .article-listing { margin-top: 1.5rem; }
.blog-editor-workspace .article-listing h2 {
    display: flex; align-items: center; gap: .4rem; font-size: 1rem; margin: 0;
    font-weight: 700; line-height: 1.5;
}
.article-listing h2 svg { flex: none; color: var(--dash-action, #af2336); }
.article-listing-copy {
    display: grid; gap: .35rem; margin-block: .5rem; min-width: 0;
    padding: clamp(.875rem, 3vw, 1.375rem); line-height: 1.5;
    border: 1px solid var(--dash-edge, #d0d5dd); border-radius: .625rem;
    background: var(--dash-surface, #fff); color: var(--dash-ink, #182230); overflow-wrap: anywhere;
}
.article-listing-copy > * { min-width: 0; margin: 0; }
.article-listing-copy strong { font-size: 1.25rem; font-weight: 650; line-height: 1.3; }
.article-listing-copy .article-listing-url { margin-top: 0; }
.blog-editor-workspace .article-form #article-save-status {
    margin: 1.5rem 0 0; padding: .8rem 1rem; border-radius: .6rem;
    background: var(--dash-subtle, #f8f9fa); color: var(--dash-ink, #182230); font-weight: 650;
}
.blog-editor-workspace .article-actions { align-items: stretch; gap: .75rem; }
.blog-editor-workspace .article-actions > :is(a, button) { display: inline-flex; align-items: center; min-height: 44px; }
.blog-editor-workspace .article-form :is(button[name="body_action"], button[data-article-discard]) {
    color: var(--dash-action, #af2336); background: var(--dash-surface, #fff);
    border-color: var(--dash-action, #af2336);
}
.blog-editor-workspace .article-form button:is(:disabled,[aria-disabled=true]) { opacity: .65; cursor: default; }
.blog-editor-workspace .article-form :is(button[name="body_action"], button[data-article-discard]):hover {
    color: var(--dash-on-action, #fff); background: var(--dash-action, #af2336);
}
.blog-editor-workspace > section[aria-labelledby="article-time-heading"] {
    max-width: 52rem; padding: 1.25rem; border: 1px solid var(--dash-edge, #d0d5dd);
    border-radius: .75rem; background: var(--dash-surface, #fff);
}
.blog-editor-workspace > section[aria-labelledby="article-time-heading"] h2 { font-size: 1.2rem; }
@media (max-width: 36rem) {
    .blog-editor-workspace .article-form { padding: 1rem; }
    .blog-editor-workspace .article-actions > :is(a, button) { width: 100%; }
}
</style>
<style>
.article-draft-preview { margin-top: 24px; padding-top: 16px; }
.article-preview-workspace > details > summary { box-sizing: border-box; min-height: 44px; padding: 8px; cursor: pointer; }
.article-preview-workspace > details > summary:focus-visible { outline: 3px solid #182230; outline-offset: 3px; }
.article-preview-intro { margin-bottom: 20px; }
.article-preview-intro .article-photo { display: block; margin: 12px 0 0; }
.blog-index-drafts { display: grid; gap: 16px; margin-top: 24px; }
.blog-index-drafts article { border: 1px solid #d0d5dd; border-top: 4px solid var(--blog-accent); }
.blog-index-drafts h2 a, .blog-topic-link { display: inline-flex; min-height: 44px; align-items: center; }
@media (min-width: 48rem) {
    .article-preview-intro-feature { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 24px; align-items: start; }
    .article-preview-intro-feature .article-photo { width: 100%; margin: 0; }
    .blog-index-drafts-feature { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
