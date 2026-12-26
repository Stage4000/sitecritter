<style>
.site-customer-directory {
    container: accounts / inline-size;
    min-inline-size: 0;
    overflow-wrap: anywhere;
    --account-space: clamp(.875rem, 2.2cqi, 1.45rem);
}
.site-customer-directory :is(.account-search-panel, .account-directory-results) {
    background: var(--dash-surface);
    border: 1px solid var(--dash-edge);
    border-radius: 1rem;
}
.site-customer-directory .account-search-panel {
    margin-bottom: 1rem;
    padding: var(--account-space);
    background: linear-gradient(126deg, transparent 80%, var(--dash-next) 80% 84%, transparent 84% 85%, var(--dash-next) 85%) var(--dash-surface);
}
.site-customer-directory :is(.account-search-heading, .account-admin-actions, .site-customer-search-controls, .site-customer-list-heading, .account-review-actions) {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .6rem;
}
.site-customer-directory .account-search-heading { margin-bottom: .85rem; gap: 1rem; justify-content: space-between; }
.site-customer-directory h1 { font-weight: 750; letter-spacing: -.04em; margin: .1rem 0 0; font-size: clamp(1.7rem, 4cqi, 2.3rem); }
.site-customer-directory .site-module-eyebrow { margin-bottom: 0; color: var(--dash-action); }
.site-customer-directory .account-search-heading img { inline-size: auto; block-size: 6.5rem; margin-block: -.7rem -.3rem; object-fit: contain; }
.site-customer-directory .account-admin-actions, .site-customer-directory .account-no-services { margin-inline-start: auto; }
.site-customer-directory .account-subset-count { display: none; }
.site-customer-directory :is(a, button, input[type=search]) {
    max-inline-size: 100%;
    min-block-size: 44px;
    scroll-margin-block: 6rem;
}
.site-customer-directory a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 650;
    text-underline-offset: .2em;
}
.site-customer-directory a:not(.btn) { color: var(--dash-action); }
.site-customer-directory :is(a, button, input):focus-visible { outline: 3px solid var(--dash-action); outline-offset: 2px; }
.site-customer-directory .site-customer-search-controls input { flex: 1 1 14rem; min-inline-size: 0; }
.site-customer-directory .form-label { font-size: .9rem; margin-bottom: .4rem; }
.site-customer-directory #customer-search-help { font-size: .875rem; color: var(--dash-muted); margin: .45rem 0 0; }
.site-customer-directory .site-customer-search-error { color: var(--dash-danger); font-weight: 650; margin: .5rem 0 0; }
.site-customer-directory .site-customer-list-heading {
    padding: .5rem var(--account-space);
    min-block-size: 4rem;
    gap: .25rem .75rem;
}
.site-customer-directory .site-customer-list-heading h2 { margin: 0; font-weight: 700; font-size: 1.125rem; }
.site-customer-directory .site-customer-list-heading p { margin: 0; color: var(--dash-muted); font-size: .875rem; }
.site-customer-directory .account-no-services {
    display: none;
    gap: .5rem;
    align-items: center;
    font-size: .9rem;
    font-weight: 600;
    min-block-size: 44px;
    cursor: pointer;
}
.site-customer-directory .account-no-services input { inline-size: 1.15rem; block-size: 1.15rem; flex: none; accent-color: var(--dash-action); }
@supports selector(:has(*)) {
    .site-customer-directory .account-no-services { display: inline-flex; }
    .site-customer-list-heading:has(#account-no-services:checked) p:not(.account-subset-count) { display: none; }
    .site-customer-list-heading:has(#account-no-services:checked) .account-subset-count { display: block; }
    .account-directory-results:has(#account-no-services:checked) .site-customer-item:not(:has([data-services="0"])) { display: none; }
}
.site-customer-directory .site-customer-list { list-style: none; margin: 0; padding: 0; }
.site-customer-directory .site-customer-item {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, .28fr) minmax(0, .28fr) auto;
    align-items: center;
    justify-items: start;
    gap: .6rem 1rem;
    padding: .85rem var(--account-space);
    border-block-start: 1px solid var(--dash-edge);
}
.site-customer-directory .site-customer-item:last-child { border-radius: 0 0 1rem 1rem; }
.site-customer-directory .site-customer-item > * { min-inline-size: 0; }
.site-customer-directory .site-customer-item:focus-within { background: var(--dash-next); box-shadow: inset .22rem 0 var(--dash-action); }
.site-customer-directory .account-identity h3 {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: .25rem .5rem;
    font-size: 1rem;
    font-weight: 700;
    margin: 0 0 .2rem;
}
.site-customer-directory .account-identity h3 span {
    font-variant-numeric: tabular-nums;
    font-size: .8rem;
    background: var(--dash-subtle);
    color: var(--dash-ink);
    border-radius: .4rem;
    padding: .15rem .4rem;
}
.site-customer-directory .account-identity > bdi { color: var(--dash-muted); font-size: .875rem; }
.site-customer-directory .status-pill { max-inline-size: 100%; white-space: normal; }
.site-customer-directory .account-service-count { margin: 0; display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem .45rem; }
.site-customer-directory .account-service-count dt { font-size: .8rem; font-weight: 550; color: var(--dash-muted); }
.site-customer-directory .account-service-count dd { margin: 0; font-weight: 700; font-variant-numeric: tabular-nums; }
.site-customer-directory .account-review-actions { font-size: .9rem; gap: .5rem 1.1rem; }
.site-customer-directory :is(.site-customer-empty, .account-no-longer-listed) { padding: var(--account-space); margin: 0; border-top: 1px solid var(--dash-edge); }
.site-customer-directory .site-customer-empty h3 { font-size: 1.1rem; font-weight: 700; }
@container accounts (max-width: 50rem) {
    .site-customer-directory .site-customer-item { grid-template-columns: minmax(0, 1fr) auto; }
    .site-customer-directory .site-customer-item > :is(.status-pill, .account-review-actions) { justify-self: end; }
    .site-customer-directory .account-search-heading { gap: .6rem; }
    .site-customer-directory .account-search-heading img { display: none; }
}
@container accounts (max-width: 34rem) {
    .site-customer-directory .account-search-panel { background: linear-gradient(225deg, var(--dash-next) 1.4rem, transparent 1.4rem) var(--dash-surface); }
    .site-customer-directory .site-customer-search-controls input { flex-basis: 100%; }
    .site-customer-directory :is(.site-customer-search-controls, .account-admin-actions) .btn { flex: 1 1 auto; }
    .site-customer-directory .account-admin-actions { margin-inline-start: 0; flex-basis: 100%; }
    .site-customer-directory .site-customer-list-heading { padding-block-start: .85rem; }
    .site-customer-directory .account-no-services { margin-inline-start: 0; }
    .site-customer-directory .site-customer-item { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: .45rem; }
    .site-customer-directory :is(.account-identity, .account-review-actions) { grid-column: 1 / -1; }
    .site-customer-directory .site-customer-item .account-review-actions { justify-self: stretch; justify-content: space-between; }
    .site-customer-directory .site-customer-item > .status-pill { justify-self: start; }
    .site-customer-directory .account-service-count { justify-self: end; }
}
@container accounts (max-width: 19rem) {
    .site-customer-directory .site-customer-item { grid-template-columns: minmax(0, 1fr); }
    .site-customer-directory .account-service-count { justify-self: start; }
}
@container accounts (max-width: 10rem) {
    .site-customer-directory .account-search-panel { padding-inline: .5rem; }
}
</style>
