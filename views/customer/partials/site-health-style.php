<style>
/* The launch checklist also appears in narrow customer workspaces beside both sidebars. */
.site-launch-checklist { overflow-wrap: anywhere; }
.site-launch-checklist > summary .health-preview { font-weight: 600; }
.site-health { container: launch-checks / inline-size; overflow-wrap: anywhere; scroll-margin-top: 5rem; }
.site-launch-checklist[open] > summary .health-preview { display: none; }
.site-product-panel .site-launch-checklist .site-health > .card-body { padding: .25rem .25rem 0; }
.site-health #site-health-heading { font-weight: 730; letter-spacing: -.025em; margin: 0 0 .32rem; }
.site-health .health-overview {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-items: center;
    gap: .75rem 1rem;
    margin-bottom: 1.15rem;
}
.site-health .health-site { font-size: clamp(1.18rem, 3cqi, 1.5rem); font-weight: 740; line-height: 1.25; letter-spacing: -.025em; margin: 0 0 .25rem; }
.site-health .health-intro { font-size: .9rem; color: var(--dash-muted, #635d66); margin: 0; text-wrap: pretty; }
.site-health .health-resource { border-top: 1px solid var(--dash-edge, #d8d3da); }
.site-health .health-resource[open] { padding-block-end: 1rem; }
.site-health .health-resource > summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    min-height: 3.25rem;
    font-size: .94rem;
}
.site-health .health-resource > summary::-webkit-details-marker { display: none; }
.site-health .health-resource > summary::after {
    content: "";
    flex: none;
    width: .55rem;
    height: .55rem;
    margin-inline-end: .5rem;
    border: solid var(--dash-action, #b42332);
    border-width: 0 2px 2px 0;
    transform: rotate(45deg);
}
.site-health .health-resource[open] > summary::after { transform: rotate(225deg); }
.site-health .health-resource > summary:is(:hover, :focus-visible) { color: var(--dash-action, #b42332); }
.site-health .health-launch-pair {
    --selection-paper: var(--dash-surface, var(--health-panel, #fff));
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-items: stretch;
    margin-bottom: 1rem;
    background: var(--selection-paper);
    border: 1px solid var(--dash-edge, #d8d3da);
    border-radius: .85rem;
}
.site-health .health-launch-pair .site-health-priority,
.site-health .health-selection {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-content: space-between;
    gap: .6rem;
    margin: 0;
    padding: 1rem 1.15rem;
}
.site-health .health-launch-pair .site-health-priority {
    border: 0;
    border-radius: 0;
    border-top: 1px solid var(--dash-edge, #d8d3da);
}
.site-health .health-selection-lead {
    display: grid;
    grid-template-columns: 4.5rem minmax(0, 1fr);
    align-items: center;
    gap: .85rem;
}
.site-health .health-selection-lead svg { color: var(--dash-action, #b42332); width: 100%; height: auto; }
.site-health .health-selection h3 { font-size: 1.15rem; font-weight: 720; line-height: 1.3; margin: 0; text-wrap: balance; }
.site-health .health-selection .health-next { justify-self: start; font-size: .925rem; font-weight: 650; gap: .5rem; min-width: 0; }
.site-health .health-launch-pair a svg { flex: none; }
.site-health :is(.health-selection p, .health-drafts p, .health-page-label span) {
    display: block;
    font-size: .875rem;
    margin: .2rem 0 0;
    color: var(--dash-muted, #635d66);
}
.site-health .health-drafts {
    grid-column: 1 / -1;
    padding: .25rem 1.15rem;
    border-top: 1px solid var(--dash-edge, #d8d3da);
}
.site-health .health-drafts summary { font-size: .925rem; display: list-item; border-radius: .35rem; }
.site-health .health-drafts summary span {
    display: inline-block;
    margin-inline-start: .5rem;
    padding: .12rem .5rem;
    font-size: .85rem;
    background: var(--dash-warning-paper, #fff3d5);
    border-radius: .4rem;
}
.site-health .health-drafts :is(summary span, .health-selection-diff) {
    color: var(--dash-warning-ink, #6c4208);
    font-weight: 600;
}
.site-health #site-health-drafts { margin: .6rem 0 .8rem; max-width: 78ch; scroll-margin-top: 9rem; }
.site-health #site-health-drafts:focus-visible { outline: 2px solid var(--dash-action, #b42332); outline-offset: 3px; }
.site-health .health-drafts li {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-items: center;
    padding: .6rem 0;
    border-top: 1px solid var(--dash-edge, #d8d3da);
}
.site-health .health-drafts [hidden] { display: none; }
.site-health .health-page-filters {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem .75rem;
    margin: 0 0 .8rem;
    font-size: .925rem;
    --filter-ink: var(--health-focus, var(--dash-action, #b42332));
}
.site-health .health-page-filters fieldset {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: .45rem;
    flex: 1 0 100%;
}
.site-health .health-page-filters label {
    display: flex;
    align-items: center;
    gap: .5rem;
    min-width: 0;
    min-height: 44px;
    padding: .45rem .75rem;
    border: 1px solid var(--dash-edge, #d8d3da);
    border-radius: .55rem;
    cursor: pointer;
    font-weight: 600;
}
.site-health .health-page-filters fieldset span { margin-inline-start: auto; font-size: .85rem; font-variant-numeric: tabular-nums; }
.site-health .health-page-filters fieldset input { accent-color: var(--filter-ink); flex: none; }
.site-health .health-page-filters label:hover { border-color: currentColor; }
.site-health .health-page-filters label:has(:checked) {
    background: color-mix(in srgb, var(--filter-ink) 7%, transparent);
    border-color: currentColor;
    color: var(--filter-ink);
}
.site-health .health-page-filters :is(label:focus-within, button:focus-visible) {
    outline: 2px solid var(--filter-ink);
    outline-offset: 2px;
}
.site-health .health-page-filters .health-page-search {
    flex: 1 1 12.5rem;
    cursor: text;
    font-size: 1rem;
    font-weight: 400;
    border-color: var(--dash-muted, #635d66);
}
.site-health .health-page-search input { width: 100%; min-width: 0; padding: 0; border: 0; outline: 0; background: transparent; color: inherit; }
.site-health .health-page-search input::placeholder { color: var(--dash-muted, #635d66); opacity: 1; }
.site-health .health-page-filters button {
    min-height: 44px;
    padding: .25rem;
    border: 0;
    color: var(--filter-ink);
    background: transparent;
    font-weight: 600;
    text-decoration: underline;
}
.site-health .health-page-filters p { flex: 1 0 100%; }
.site-health .health-page-filters button:disabled { color: var(--dash-muted, #635d66); text-decoration: none; }
@container launch-checks (min-width: 27rem) {
    .site-health .health-page-filters fieldset { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@container launch-checks (min-width: 51rem) {
    .site-health .health-page-filters fieldset { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
.site-health .health-page-actions { display: flex; flex-wrap: wrap; gap: 0 1.25rem; font-size: .925rem; }
.site-health .health-page-actions a { min-width: 0; gap: .3rem; }
@container launch-checks (min-width: 34rem) {
    .site-health .health-drafts li { grid-template-columns: minmax(0, 1fr) auto; gap: 1rem; }
}
@container launch-checks (min-width: 42rem) {
    .site-health .health-launch-pair { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .site-health .health-launch-pair .site-health-priority {
        border-top: 0;
        border-inline-start: 1px solid var(--dash-edge, #d8d3da);
        border-start-end-radius: .8rem;
    }
    .site-health .health-page-label { display: grid; grid-template-columns: minmax(0, 1fr) 10rem; align-items: center; gap: 1rem; }
}
@container launch-checks (max-width: 20rem) {
    .site-health .health-launch-pair :is(.health-selection, .site-health-priority) { padding: .85rem; }
    .site-health .health-selection-lead { grid-template-columns: 3rem minmax(0, 1fr); gap: .5rem; }
    .site-health .health-selection h3 { font-size: 1rem; }
    .site-health .health-drafts { padding-inline: .85rem; }
    .site-health .health-drafts summary span { display: block; margin: .35rem 0 0; width: fit-content; }
    .site-health .health-page-actions { column-gap: .65rem; }
}
@container launch-checks (max-width: 14rem) {
    .site-health .health-selection-lead { grid-template-columns: minmax(0, 1fr); }
    .site-health .health-selection-lead svg { display: none; }
}
.site-health :is(.site-health-priority,.site-health-coverage-notice) {
    display: grid;
    gap: .75rem 1.25rem;
    align-items: center;
    grid-template-columns: minmax(0, 1fr);
    padding: 1rem;
    margin-bottom: 1rem;
    border: 1px solid var(--dash-edge, #d8d3da);
    border-radius: .85rem;
}
.site-health .site-health-priority {
    border-inline-start: .25rem solid var(--dash-action, #b42332);
    background: var(--dash-next, var(--health-priority, #fff0f1));
    background-image: linear-gradient(45deg, transparent 66%, color-mix(in srgb, var(--dash-action, #b42332) 8%, transparent) 66%);
    background-position: right top;
    background-size: 4.25rem 4.25rem;
    background-repeat: no-repeat;
}
.site-health :is(.site-health-priority,.site-health-coverage-notice) h3 {
    margin: 0 0 .35rem;
    font-size: 1.05rem;
    line-height: 1.35;
    font-weight: 700;
    text-wrap: pretty;
}
.site-health :is(.site-health-priority,.site-health-coverage-notice) p {
    margin: 0;
    font-size: .925rem;
    line-height: 1.5;
    max-width: 68ch;
}
.site-health .site-health-priority .health-context { margin-bottom: .3rem; font-size: .85rem; }
.site-health .site-health-priority .health-next {
    justify-self: start;
    gap: .65rem;
    font-size: .925rem;
    font-weight: 650;
    border: 1px solid currentColor;
    background: var(--dash-surface, var(--health-panel, #fff));
    border-radius: .6rem;
    padding: .65rem .85rem;
    text-decoration: none;
}
.site-health .site-health-priority .health-next svg { flex: none; }
.site-health .site-health-priority .health-next:is(:hover, :focus-visible) span { text-decoration: underline; }
.site-health :is(.site-health-priority,.site-health-coverage-notice) .health-next { min-width: 0; }
.site-health .site-health-coverage-notice { border-inline-start: .25rem solid var(--dash-warning-ink, #6c4208); }
.site-health .health-check-index { scroll-margin-top: 5rem; }
.site-health .health-check-index:focus-visible { outline: 3px solid var(--health-focus,var(--dash-action,#b42332)); outline-offset: 4px; }
.site-health .health-check-index ul { display: grid; gap: .65rem; grid-template-columns: minmax(0,1fr); }
.site-health .health-check-index .health-next {
    display: grid;
    grid-template-columns: auto minmax(0,1fr) auto;
    align-items: center;
    gap: .14rem .6rem;
    height: 100%;
    padding: .85rem;
    border-radius: .75rem;
    border: 1px solid var(--dash-edge,#d8d3da);
    text-decoration: none;
    background: var(--dash-surface,var(--health-panel,#fff));
}
.site-health .health-check-index .health-next:is(:hover,:focus-visible) { border-color: currentColor; }
.site-health .health-check-index svg {
    align-self: center;
    grid-row: 1 / 3;
    width: 2.4rem;
    height: 2.4rem;
    padding: .55rem;
    border-radius: .7rem;
    background: var(--dash-next, #fff0f1);
}
.site-health .health-check-index .health-next > span {
    color: var(--dash-ink,var(--health-label,#242126));
    font-weight: 650;
    line-height: 1.35;
}
.site-health .health-check-index .health-next:is(:hover,:focus-visible) > span { text-decoration: underline; }
.site-health .health-check-index small {
    color: var(--dash-muted,#635d66);
    grid-column: 2;
    font-size: .825rem;
    line-height: 1.4;
}
.site-health .health-check-index strong { grid-column: 3; grid-row: 1 / 3; }
@container launch-checks (min-width: 46rem) {
    .site-health .health-overview { grid-template-columns: minmax(0, 1fr) auto; }
    .site-health :is(.health-check-index ul, .health-records) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .site-health .health-records { column-gap: 2rem; }
    .site-health :is(.site-health-priority,.site-health-coverage-notice) { grid-template-columns: minmax(0, 1fr) fit-content(36%); }
}
@container launch-checks (max-width: 26rem) {
    .site-health .health-check-index .health-next { gap: .25rem .5rem; padding: .7rem; }
    .site-health .health-check-index svg { grid-row: 1; width: 1.2rem; height: 1.2rem; padding: 0; background: none; }
    .site-health .health-check-index strong { grid-row: 1; }
    .site-health .health-check-index small { grid-column: 2 / -1; }
}
@container launch-checks (max-width: 17rem) {
    .site-health .health-check-index .health-next { grid-template-columns: minmax(0,1fr) auto; }
    .site-health .health-check-index svg { display: none; }
    .site-health .health-check-index strong { grid-column: 2; }
    .site-health .health-check-index small { grid-column: 1 / -1; }
    .site-health .site-health-priority .health-next svg { display: none; }
    .site-health :is(.site-health-priority,.site-health-coverage-notice) { padding: .85rem; }
}
@container launch-checks (max-width: 13.5rem) {
    .site-health .health-check-index .health-next { grid-template-columns: minmax(0,1fr); padding: .65rem; }
    .site-health .health-check-index :is(strong,small) { grid-column: 1; grid-row: auto; justify-self: start; }
    .site-health .site-health-priority .health-next { padding-inline: .25rem; }
}
.site-health .health-record {
    padding-block: 1.15rem;
    border-top: 1px solid var(--dash-edge,#d8d3da);
    font-size: .95rem;
}
.site-health .health-record .health-check-target { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; font-weight: 700; }
.site-health .health-record p { max-width: 75ch; margin-bottom: .5rem; }
.site-health .health-record > .small { color: var(--dash-muted,#635d66); }
.site-health .health-record > .health-next { font-weight: 650; }
.site-health .health-record:has(> .health-check-target:target) { border-top-color: var(--dash-action,#b42332); }
.site-health #site-health-manual-steps { scroll-margin-top: 5rem; }
.site-health #site-health-manual-steps:focus-visible { outline: 3px solid var(--dash-action,#b42332); outline-offset: 3px; }
@media (max-width: 47.999rem) {
    .site-product-panel .site-launch-checklist { padding-inline: .8rem; }
    .site-launch-checklist > summary .health-preview { margin-top: .4rem; width: fit-content; max-width: 100%; }
}
@media (forced-colors: active) {
    .site-health .health-check-index .health-next,
    .site-health .site-health-priority .health-next { border-color: LinkText; }
    .site-health .site-health-priority { border-color: Highlight; }
}
:is(.site-health, .site-launch-checklist > summary) [data-health-tone] {
    color:var(--dash-muted,#635d66); background:var(--dash-subtle,#f5f3f6);
    font-size:.85rem; line-height:1.4; padding:.2rem .6rem; border-radius:.5rem;
}
:is(.site-health, .site-launch-checklist > summary) [data-health-tone="danger"] { color:var(--dash-danger,#b42338); background:var(--dash-danger-paper,#fff0f1); }
:is(.site-health, .site-launch-checklist > summary) [data-health-tone="warning"] { color:var(--dash-warning-ink,#6c4208); background:var(--dash-warning-paper,#fff3d5); }
:is(.site-health, .site-launch-checklist > summary) [data-health-tone="success"] { color:var(--dash-success-ink,#125950); background:var(--dash-success-paper,#def5ee); }
.site-health .health-return { font-size:.875rem; }
.site-health .health-check-target, #site-dns-nameservers { scroll-margin-top: 5rem; }
#site-dns-nameservers:target:focus-visible { outline: 3px solid var(--dash-action, #b42332); outline-offset: 3px; }
.site-health:target:focus-visible { outline: none; }
.site-health .health-overview > div:first-child { padding-inline-start: .8rem; border-inline-start: .25rem solid var(--dash-edge, #d8d3da); }
.site-health:target:focus-visible .health-overview > div:first-child { border-color: var(--dash-action, #b42332); }
@media (forced-colors: active) {
    .site-health:target:focus-visible .health-overview > div:first-child { outline: 2px solid Highlight; outline-offset: 2px; }
}
.site-health .health-check-target:target:focus-visible { outline: 3px solid var(--health-focus, var(--dash-action, #b42332)); outline-offset: 3px; }
.site-health .badge { white-space: normal; }
.site-health .health-next, .site-health .health-manual-next { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 2px; text-decoration: underline; }
.site-health .health-manual-summary { min-height: 44px; padding: 8px 2px; cursor: pointer; font-weight: 600; }
.site-health .health-status-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .5rem; }
.site-health .health-status-grid > div { border: 1px solid var(--bs-border-color, #d0d5dd); border-inline-start: 3px solid var(--dash-action, #b42332); border-radius: .5rem; padding: .75rem; }
.site-health .health-status-grid dt { margin-bottom: .25rem; }
.site-health .health-status-grid dd { margin-bottom: 0; font-size: .875rem; }
.site-health .health-next:focus-visible,
.site-health .health-manual-next:focus-visible,
.site-health .health-manual-summary:focus-visible { outline: 3px solid var(--health-focus, var(--dash-action, #b42332)); outline-offset: 3px; }

/* Keep this read-only checklist legible without changing other workspace panels. */
@media (prefers-color-scheme: dark) {
    :root:not([data-bs-theme]) .site-health.card {
        --health-priority: #35242a;
        --health-panel: #302b33;
        --health-label: #f6f3f5;
        --bs-border-color: var(--dash-edge, #655c68);
        --bs-card-border-color: var(--bs-border-color);
        --health-focus: var(--dash-action, #ff9ba8);
        color: var(--dash-ink, #f6f3f5);
        background-color: var(--dash-surface, #242227);
    }
    :root:not([data-bs-theme]) .site-health :is(.health-next, .health-manual-next) {
        color: var(--dash-action, #ff9ba8);
    }
    :root:not([data-bs-theme]) .site-health :is(.health-next, .health-manual-next):hover {
        color: var(--dash-action-hover, #ffbdc6);
    }
}

:root[data-bs-theme="dark"] .site-health.card {
    --health-priority: #35242a;
    --health-panel: #302b33;
    --health-label: #f6f3f5;
    --bs-border-color: var(--dash-edge, #655c68);
    --bs-card-border-color: var(--bs-border-color);
    --health-focus: var(--dash-action, #ff9ba8);
    color: var(--dash-ink, #f6f3f5);
    background-color: var(--dash-surface, #242227);
}
:root[data-bs-theme="dark"] .site-health :is(.health-next, .health-manual-next) {
    color: var(--dash-action, #ff9ba8);
}
:root[data-bs-theme="dark"] .site-health :is(.health-next, .health-manual-next):hover {
    color: var(--dash-action-hover, #ffbdc6);
}

</style>
