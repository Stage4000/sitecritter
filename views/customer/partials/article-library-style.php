<style>
/* Keep the website rail intact. The list adapts to the space left beside it. */
.article-library { overflow-wrap: anywhere; }
.article-library :is(.article-library-header, .article-library-tools, .article-library-row, .article-library-list, .article-comparison) :is(a, button, summary) {
    min-height: 44px;
    max-width: 100%;
    white-space: normal;
}
.article-library :is(a, button, input, summary, h2, h3):focus-visible {
    outline: 3px solid var(--dash-action, currentColor);
    outline-offset: 3px;
}
.article-library :is(.article-library-title, .article-website, .article-library-tools, .article-filter-extras, .article-library-row, .article-comparison header, .article-kicker, .article-open) {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: .25rem .85rem;
}
.article-library :is(.article-library-title, .article-filter-extras, .article-library-row, .article-comparison header) {
    justify-content: space-between;
}
.article-library .article-website { color: var(--dash-muted); font-size: .87rem; gap: 0 .6rem; }
.article-library .article-website span { display: flex; align-items: center; gap: .55rem; }
.article-library .article-website span::before {
    content: "";
    height: .8rem;
    border-inline-start: 1px solid currentColor;
    transform: skew(-16deg);
}
.article-library .article-library-title h1 { margin: 0; }
.article-library .article-library-title .btn { font-size: .94rem; font-weight: 650; }
.article-library .article-library-title .btn::before {
    content: "";
    width: .8rem;
    aspect-ratio: 1;
    flex-shrink: 0;
    margin-right: .55rem;
    background: linear-gradient(currentColor 0 0) center / 100% 2px no-repeat,
                linear-gradient(currentColor 0 0) center / 2px 100% no-repeat;
}
.article-library .article-library-header { margin-bottom: .85rem; }
.article-library .site-module-tabs { margin-block: .5rem .65rem; gap: 0 .85rem; }
.article-library .site-module-help { margin: 0; min-width: 0; }
.article-library .site-module-help summary { cursor: pointer; font-size: .9rem; font-weight: 600; }
.article-library .site-module-help[open] { flex-basis: 100%; }
.article-library .site-filter-disclosure > summary {
    display: flex;
    width: fit-content;
    align-items: center;
    gap: .5rem;
    padding-inline: .8rem;
    background: var(--dash-surface);
    border: 1px solid var(--dash-edge);
    border-radius: .65rem;
    color: var(--dash-ink);
    list-style: none;
}
.article-library .site-filter-disclosure > summary::-webkit-details-marker { display: none; }
.article-library .site-filter-disclosure > summary svg { flex-shrink: 0; }
.article-library .site-filter-disclosure[open] > summary {
    margin-bottom: .5rem;
    background: var(--dash-next);
    color: var(--dash-action);
    border-color: currentColor;
}
.article-library .site-filter-disclosure[open] > p { margin-block: .5rem; }
.article-library-tools .site-filter-toolbar {
    align-items: end;
    padding: .85rem .95rem .35rem;
    margin: 0;
    row-gap: .375rem;
}
.article-library-tools .site-filter-field { gap: .25rem; }
.article-library-tools :is(input, button) { min-height: 44px; }
.article-library-tools .article-filter-extras { flex-basis: 100%; }
.article-library-tools .article-filter-extras details { min-width: 0; }
.article-library-tools .article-filter-extras summary { padding-block: .65rem; font-size: .825rem; }
.article-library-tools .article-filter-extras p { margin-block: 0 .5rem; }
.article-library .article-library-tools .check-article-release {
    gap: .45rem;
    margin-inline-start: auto;
    font-size: .9rem;
    font-weight: 650;
    background: var(--dash-surface);
    border-color: var(--dash-edge);
    border-radius: .65rem;
    text-decoration: none;
}
.article-library .check-article-release svg { flex-shrink: 0; }
.article-library .article-comparison {
    container: release-summary / inline-size;
    margin-block: .7rem;
    padding: .55rem 1rem .85rem;
    border: 1px solid var(--dash-edge);
    border-radius: .9rem;
    background: var(--dash-surface);
}
.article-library .article-comparison h2 { font-size: 1.12rem; margin: 0; }
.article-library .article-comparison-actions {
    display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; margin-top: .85rem;
}
.article-library .article-comparison-actions a {
    display: inline-flex; align-items: center; justify-content: center; min-height: 44px; max-width: 100%; white-space: normal;
}
.article-library .article-comparison p { font-size: .85rem; color: var(--dash-muted); margin: .5rem 0 0; }
.article-library .article-comparison nav {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
    gap: .5rem;
    margin-block: .375rem .75rem;
}
.article-library .article-comparison nav a {
    display: flex;
    gap: .35rem;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    padding: .6rem .75rem;
    color: var(--dash-ink);
    border: 1px solid var(--dash-edge);
    border-radius: .65rem;
    background: var(--dash-surface);
    font-weight: 600;
    font-size: .9rem;
    text-decoration: none;
}
.article-library .article-comparison nav a strong { font-size: 1.35rem; font-variant-numeric: tabular-nums; }
.article-library .article-comparison nav a[aria-current] {
    color: var(--dash-action);
    background: var(--dash-next);
    border-color: currentColor;
    box-shadow: inset 0 0 0 1px currentColor;
}
@container release-summary (min-width: 14rem) and (max-width: 24rem) {
    .article-library .article-comparison nav { grid-template-columns: repeat(2, minmax(0,1fr)); }
    .article-library .article-comparison nav a { padding: .45rem .5rem; }
}
@container release-summary (min-width: 14rem) and (max-width: 18rem) {
    .article-library .article-comparison nav a { display: grid; gap: 0; }
}
.article-library .article-library-row { margin-block: .9rem .55rem; }
.article-library .article-library-row h2 { margin: 0; font-size: 1.2rem; font-weight: 675; }
.article-library :is(#article-selected-release, #draft-results) { scroll-margin-top: 5rem; }
.article-library :is(.article-comparison header, .article-library-row, .article-filter-extras) .site-link {
    font-size: .85rem;
    padding-inline: .2rem;
    border-color: transparent;
}
.article-library .article-library-list {
    container: article-list / inline-size;
    background: var(--dash-surface);
    border: 1px solid var(--dash-edge);
    border-radius: 1rem;
    margin-bottom: .85rem;
}
.article-library .article-library-list .message-card {
    display: grid;
    align-items: start;
    grid-template-columns: minmax(0, 1fr);
    gap: .75rem 1.1rem;
    margin: 0;
    padding: .65rem 1.15rem 1.15rem;
    border: none;
    border-radius: inherit;
    color: var(--dash-ink);
    background: var(--dash-surface);
}
.article-library .article-library-list .message-card + .message-card { border-block-start: 1px solid var(--dash-edge); border-start-start-radius: 0; border-start-end-radius: 0; }
.article-library .article-library-list .message-card:has(h3:target) { box-shadow: inset .25rem 0 var(--dash-action); }
.article-library .article-summary {
    display: grid;
    grid-template-columns: minmax(0,1fr);
    align-content: center;
}
.article-library .article-summary .article-cover {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-start;
    gap: .4rem;
    border-radius: .65rem;
    padding: .25rem;
    background: var(--dash-canvas);
    border: 1px solid var(--dash-edge);
    color: var(--dash-muted);
    font-size: .8rem;
    font-weight: 600;
    text-decoration: none;
    text-align: center;
}
.article-library .article-summary .article-cover:hover { border-color: var(--dash-action); color: var(--dash-action); }
.article-library .article-summary .article-cover img { width: min(100%, 3.25rem); height: 2.85rem; object-fit: cover; border-radius: .45rem; }
.article-library .article-summary h3 {
    scroll-margin-top: 5rem;
    color: var(--dash-ink);
    font-size: 1.16rem;
    font-weight: 675;
    line-height: 1.32;
    letter-spacing: -.025em;
    margin: 0;
}
.article-library .article-summary p { color: var(--dash-ink); margin: .35rem 0 0; font-size: .94rem; }
.article-library .article-summary :is(.article-kicker, .article-stamp) {
    color: var(--dash-muted);
    font-size: .8125rem;
    font-variant-numeric: tabular-nums;
}
.article-library .article-summary .article-stamp { margin-top: .6rem; }
.article-library .article-kicker { gap: 0 .65rem; min-height: 2.3rem; }
.article-library .article-topic {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
    font-weight: 650;
    text-decoration: none;
}
.article-library .article-topic::before { content: ""; width: .3rem; aspect-ratio: 1; border-radius: 50%; background: currentColor; }
.article-library .article-release-note { align-self: center; }
.article-library .article-release-note span {
    display: inline-block;
    width: fit-content;
    color: var(--dash-ink);
    background: var(--dash-subtle);
    border-radius: .45rem;
    padding: .3rem .6rem;
    font-size: .82rem;
    font-weight: 675;
}
.article-library .article-release-note [data-group="matching"] { color: var(--dash-success-ink); background: var(--dash-success-paper); }
.article-library .article-release-note [data-group="changed"] { color: var(--dash-warning-ink); background: var(--dash-warning-paper); }
.article-library .article-release-note p { color: var(--dash-muted); font-size: .85rem; margin: .35rem 0 0; }
.article-library .article-open { gap: .45rem; align-self: center; }
.article-library .article-open .site-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--dash-ink);
    font-size: .88rem;
    font-weight: 600;
    padding: .55rem .75rem;
    border: 1px solid var(--dash-edge);
    border-radius: .65rem;
    text-decoration: none;
    flex: 1 0 auto;
}
.article-library .article-open a.site-link:first-child { color: var(--dash-action); background: var(--dash-next); border-color: transparent; }
.article-library :is(.article-topic, .article-open a.site-link, .article-comparison nav a, .site-module-help summary, .check-article-release):hover {
    text-decoration: underline;
    text-underline-offset: .2em;
}
.article-library .article-time-plan {
    grid-column: 1 / -1;
    border-inline-start: .22rem solid var(--dash-edge);
    padding-inline-start: 1rem;
    margin-block-start: .25rem;
}
@container article-list (min-width: 19rem) {
    .article-library .article-summary { grid-template-columns: clamp(5.5rem, 25%, 7.5rem) minmax(0, 1fr); column-gap: .9rem; }
    .article-library .article-summary .article-cover { grid-row: 1 / span 4; max-width: 7.5rem; min-height: 6rem; align-self: start; margin-top: .6rem; align-content: center; justify-content: center; padding-block: .25rem .4rem; }
    .article-library .article-summary .article-cover img { width: 100%; height: 4.65rem; }
    .article-library .article-summary .article-cover svg { width: 100%; }
}
@container article-list (min-width: 38rem) {
    .article-library .article-library-list .message-card { grid-template-columns: minmax(0, 1fr) 10rem; }
    .article-library .article-library-list .message-card:has(.article-release-note) { grid-template-columns: minmax(0, 1fr) minmax(9rem, 23%) 10rem; }
    .article-library .article-open { display: grid; }
}
@media (max-width: 42rem) {
    .article-library .article-library-header { margin-bottom: .5rem; }
    .article-library .article-library-tools { gap: .5rem; }
    .article-library .site-filter-disclosure > summary { padding-inline: .5rem; }
    .article-library .article-library-tools .check-article-release { margin-inline-start: 0; }
    .article-library .site-module-tabs { column-gap: .55rem; }
    .article-library .article-comparison { padding-inline: .75rem; }
    .article-library .article-library-list .message-card { padding-inline: .9rem; }
}
@media (forced-colors: active) {
    .article-library .article-comparison nav a[aria-current] { outline: 2px solid Highlight; text-decoration: underline; }
    .article-library .article-release-note span { border: 1px solid; }
}
</style>
