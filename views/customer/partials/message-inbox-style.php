<style>
.site-inbox .site-module-header { margin-bottom: .75rem; }
.site-inbox .site-inbox-context { display: flex; flex-wrap: wrap; align-items: center; gap: 0 .75rem; }
.site-inbox .site-inbox-context .site-inbox-home { gap: .4rem; text-decoration: none; font-size: .875rem; }
.site-inbox .site-inbox-context .site-inbox-home:hover { text-decoration: underline; }
.site-inbox .site-module-eyebrow { border-inline-start: 1px solid var(--dash-edge); padding-inline-start: .75rem; }
.site-inbox .site-module-tabs { margin: 0 0 .5rem; }
.site-inbox .site-module-tabs .site-link:not([aria-current]) { color: var(--dash-muted); }
.site-inbox .site-module-tabs .site-link:hover { color: var(--dash-action); }
.site-inbox .site-inbox-toolbar { container-type: inline-size; margin-bottom: 1.25rem; }
.site-inbox .site-inbox-filter-options > summary { min-height: 44px; padding-block: .65rem; font-size: .875rem; font-weight: 600; }
.site-inbox .site-inbox-welcome {
    display: flex;
    flex-wrap: wrap;
    flex-direction: row-reverse;
    align-items: center;
    gap: 1.25rem;
    padding: clamp(1rem, 3vw, 2rem);
}
.site-inbox .site-inbox-welcome > div { flex: 1 1 21rem; min-width: 0; }
.site-inbox .site-inbox-welcome img { width: min(11rem, 55%); height: auto; margin-inline: auto; }
.site-inbox .site-inbox-welcome h2 { font-size: 1.45rem; }
.site-inbox .site-inbox-welcome .site-inbox-form-label { color: var(--dash-ink); font-weight: 650; overflow-wrap: anywhere; margin-block: .65rem .35rem; }
.site-inbox .site-inbox-get-started { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem .75rem; }
.site-inbox .site-inbox-filters { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .35rem .75rem; }
.site-inbox .site-inbox-filters .site-inbox-alert-filter {
    min-width: 0;
    max-width: 100%;
    gap: .2rem;
    margin: 0;
    border-radius: .625rem;
    background: var(--dash-subtle);
    padding: .2rem;
}
.site-inbox .site-inbox-filters .site-link {
    flex: 1 1 auto;
    justify-content: center;
    line-height: 1.3;
    padding: .35rem .65rem;
    color: var(--dash-muted);
    text-align: center;
    overflow-wrap: anywhere;
    font-weight: 600;
    text-decoration: none;
}
.site-inbox .site-inbox-filters .site-link[aria-current] {
    background: var(--dash-surface);
    box-shadow: 0 1px 4px rgb(29 20 32 / .12);
    color: var(--dash-ink);
    font-weight: 700;
}
.site-inbox .site-inbox-filters .site-link:hover { color: var(--dash-action); text-decoration: underline; }
.site-inbox .site-inbox-filters [aria-hidden] { font-variant-numeric: tabular-nums; }
.site-inbox .site-inbox-toolbar > p:not(.visually-hidden) { margin: .5rem 0; }
.site-inbox .site-inbox-search {
    display: flex;
    align-items: center;
    gap: .25rem 1rem;
    margin: .75rem 0 0;
    padding: 0;
    border: 0;
    background: transparent;
}
.site-inbox .site-inbox-search-row { display: flex; gap: .5rem; flex: 1 1 20rem; min-width: 0; }
.site-inbox .site-inbox-search-row .form-control { background-color: var(--dash-surface); min-height: 44px; }
.site-inbox .site-inbox-search-row .btn { width: auto; flex-shrink: 0; }
.site-inbox .site-inbox-search .site-inbox-links,
.site-inbox .site-inbox-date-filter[open] { flex-basis: 100%; }
.site-inbox .site-inbox-page-filter {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0 1rem;
    margin-block: .5rem;
    padding: .2rem .75rem;
    border-inline-start: 3px solid var(--dash-action);
    background: var(--dash-next);
    border-radius: .25rem .6rem .6rem .25rem;
    font-size: .875rem;
    overflow-wrap: anywhere;
}
.site-inbox .site-inbox-page-filter > div { padding-block: .5rem; }
.site-inbox .site-inbox-page-filter strong { margin-inline-start: .3rem; }
.site-inbox .site-inbox-page-filter .site-link { border: 0; padding-inline: 0; }
.site-inbox .site-form-pages-link {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    gap: .4rem;
    font-size: .875rem;
    font-weight: 600;
    margin-inline-start: auto;
    text-underline-offset: .2em;
}
.site-inbox .site-inbox-date-filter { min-width: 0; }
.site-inbox .site-inbox-date-filter > summary { font-weight: 600; }
.site-inbox .site-inbox-date-filter[open] { padding: 0 1rem 1rem; background: var(--dash-surface); border: 1px solid var(--dash-edge); border-radius: .65rem; }
.site-inbox .site-inbox-list-heading { margin-bottom: .625rem; }
.site-inbox .site-inbox-list-heading h2 { font-weight: 650; font-size: 1.25rem; }
.site-inbox .site-inbox-list-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
.site-inbox .site-inbox-complete { color: var(--dash-action); margin-bottom: .75rem; }
.site-inbox .site-inbox-list .message-card {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    column-gap: 1rem;
    padding: 1.1rem 1.25rem;
    text-decoration: none;
}
.site-inbox .site-inbox-envelope {
    grid-row: 1 / span 4;
    background: var(--dash-subtle);
    color: var(--dash-muted);
    border-radius: .7rem;
    padding: .55rem;
}
.site-inbox .message-card:has(.site-inbox-needs-review) .site-inbox-envelope,
.site-inbox .site-inbox-list .site-inbox-row-foot .site-inbox-needs-review { background: var(--dash-next); color: var(--dash-action); }
.site-inbox .site-inbox-list .site-inbox-row-head { gap: .1rem .75rem; }
.site-inbox .site-inbox-list .site-inbox-row-foot { gap: .45rem .8rem; justify-content: flex-start; align-items: center; }
.site-inbox .site-inbox-row-foot .site-inbox-review { border-radius: .35rem; padding: .2rem .5rem; background: var(--dash-subtle); font-size: .8rem; font-weight: 650; }
.site-inbox .site-inbox-row-foot .site-inbox-open { margin-inline-start: auto; }
.site-inbox .site-inbox-list .message-card:is(:hover, :focus-visible) .site-inbox-open { text-decoration: underline; }
.site-inbox .site-inbox-list li:has(:checked) .message-card { box-shadow: inset 4px 0 var(--dash-action); background: var(--dash-next); }
@container (max-width: 47rem) {
    .site-inbox .site-inbox-filters .site-inbox-alert-filter { flex: 1 1 100%; }
}
@container (max-width: 32rem) {
    .site-inbox .site-inbox-filters .site-link { padding-inline: .2rem; }
    .site-inbox .site-inbox-search-row { position: relative; }
    .site-inbox .site-inbox-search-row .form-control { min-height: 48px; padding-inline-end: 3.25rem; }
    .site-inbox .site-inbox-search-row .btn {
        position: absolute;
        inset-inline-end: 2px;
        inset-block: 2px;
        width: 44px;
        border: 0;
        padding: 0;
    }
    .site-inbox .site-inbox-search-row .btn span { display: none; }
    .site-inbox .site-inbox-search { margin-top: .5rem; gap: 0 .5rem; }
    .site-inbox .site-inbox-date-filter { width: auto; }
    .site-inbox .site-inbox-search-row { flex-basis: 100%; }
}
@container (max-width: 20rem) {
    .site-inbox .site-inbox-filters .site-inbox-alert-filter {
        display: grid;
        align-items: stretch;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.35fr) minmax(0, 1.2fr);
    }
    .site-inbox .site-inbox-filters .site-inbox-alert-filter:first-child { grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); }
    .site-inbox .site-inbox-filters .site-link { display: block; align-content: center; }
    .site-inbox .site-inbox-search-row .form-control::placeholder { font-size: .82rem; }
}
@media (max-width: 40rem) {
    .site-workspace.site-inbox { container: inbox / inline-size; }
    .site-inbox .site-module-header { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .35rem .5rem; }
    .site-product-panel .site-messages.site-inbox > .site-navigation { margin-block: .35rem .65rem; }
    .site-inbox .site-module-header > div:first-child { display: contents; }
    .site-inbox .site-module-header .site-module-tools { grid-column: 2; grid-row: 1; }
    .site-inbox .site-module-header h1 { grid-column: 1 / -1; margin: 0 !important; overflow-wrap: anywhere; }
    .site-inbox .site-module-eyebrow { border: 0; padding: 0; }
    .site-inbox .site-inbox-context { min-width: 0; overflow-wrap: anywhere; }
    .site-inbox .site-inbox-toolbar { margin-bottom: .5rem; }
    .site-inbox .site-inbox-get-started { justify-content: center; }
    .site-inbox .site-inbox-get-started .btn { width: 100%; }
    .site-inbox .site-inbox-get-started .site-inbox-home { font-size: .85rem; }
    .site-inbox .site-inbox-list-heading { display: flex; }
    .site-inbox .site-inbox-list-heading > div:first-child { display: flex; align-items: baseline; flex-wrap: wrap; gap: 0 .6rem; }
    .site-inbox .site-inbox-list-heading h2 { font-size: 1.1rem; }
    .site-inbox .site-inbox-list-actions { flex: 1 1 auto; justify-content: flex-end; }
    .site-inbox .site-inbox-list-actions .btn { padding-inline: .65rem; }
    .site-inbox .site-inbox-list .message-card { display: block; padding: .85rem; }
    .site-inbox .site-inbox-envelope { display: none; }
    .site-inbox .site-inbox-row-foot .site-inbox-delivery { flex-basis: 100%; order: 1; }
}
@container inbox (max-width: 15rem) {
    .site-inbox .site-module-header .site-inbox-context,
    .site-inbox .site-module-header .site-module-tools { grid-column: 1 / -1; grid-row: auto; }
    .site-inbox .site-module-tools > div { position: static; min-width: 0; }
    .site-inbox .site-navigation-compact summary { padding-inline: .45rem; }
    .site-inbox .site-navigation-current { gap: .3rem; }
    .site-inbox .site-inbox-welcome { padding: .45rem; gap: .6rem; }
    .site-inbox .site-inbox-welcome h2 { font-size: 1.1rem; }
    .site-inbox .site-inbox-filters .site-inbox-alert-filter,
    .site-inbox .site-inbox-filters .site-inbox-alert-filter:first-child { grid-template-columns: minmax(0,1fr); }
}
@media (forced-colors: active) {
    .site-inbox .site-inbox-filters .site-link[aria-current],
    .site-inbox .site-inbox-list .message-card:target { outline: 2px solid Highlight; outline-offset: -2px; }
}
</style>
