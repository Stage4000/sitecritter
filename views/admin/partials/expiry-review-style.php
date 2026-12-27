<style>
.site-expiry-review { --review-accent: var(--dash-action, #b42332); }
.site-expiry-review .expiry-review-overview,
.site-expiry-review .expiry-review-record { border-color: var(--dash-edge, #d4d6da); }
.site-expiry-review .expiry-review-overview { border-inline-start: 4px solid var(--review-accent); container: expiry-review-overview / inline-size; }
/* Keep the exact count comfortably inside its outline, even on large queues. */
.site-expiry-review .expiry-review-count { display: grid; place-items: center; flex: 0 0 auto; inline-size: max-content; min-inline-size: 3.5rem; max-inline-size: 100%; min-block-size: 3.5rem; padding-inline: .5rem; overflow-wrap: anywhere; border: 2px solid var(--review-accent); border-radius: .85rem; color: var(--dash-ink); font-size: 1.5rem; font-weight: 750; }
.site-expiry-review .expiry-review-kicker { color: var(--dash-ink); font-weight: 750; }
.site-expiry-review .expiry-review-record { border-inline-start: 4px solid var(--review-accent); }
.site-expiry-review .expiry-review-record[data-tone="unknown"] { --review-accent: var(--dash-muted, #6b7280); }
.site-expiry-review .expiry-review-record[data-tone="upcoming"] { --review-accent: #a36c14; }
.site-expiry-review .expiry-review-record-head { display: flex; flex-wrap: wrap; align-items: start; justify-content: space-between; gap: .5rem 1rem; }
.site-expiry-review .expiry-review-record-head h2 { margin: 0; min-inline-size: 0; overflow-wrap: anywhere; }
.site-expiry-review .expiry-review-status { display: inline-flex; align-items: center; min-block-size: 2rem; padding: .2rem .65rem; border: 1px solid var(--review-accent); border-radius: 999px; color: var(--dash-ink); font-size: .875rem; font-weight: 650; }
.site-expiry-review .expiry-review-record p { max-inline-size: 72ch; }
.site-expiry-review .expiry-review-record a:focus-visible,
.site-expiry-review .expiry-review-filters a:focus-visible { outline: 3px solid var(--dash-action, #b42332); outline-offset: 3px; }
.domain-expiry-queue .domain-deadlines p,
.domain-expiry-queue .domain-expiry-row p { color: var(--dash-muted); font-size: .9rem; }
.domain-expiry-queue .domain-expiry-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 10.5rem) minmax(0, 15rem);
    gap: .8rem;
    align-items: center;
    justify-items: start;
    padding-block: 1rem;
    overflow-wrap: anywhere;
}
.domain-expiry-queue .domain-expiry-row .btn { justify-self: end; white-space: normal; max-width: 100%; }
.domain-expiry-queue .domain-expiry-row .expiry-review-status { max-width: 100%; }
.domain-expiry-queue .expiry-review-record[data-tone="critical"] .expiry-review-status {
    background: color-mix(in srgb, var(--review-accent) 8%, transparent);
}
@media (max-width: 60rem) {
    .domain-expiry-queue .domain-expiry-row { grid-template-columns: minmax(0, 1fr) auto; }
    .domain-expiry-queue .domain-expiry-row .btn { grid-column: 1 / -1; justify-self: start; }
}
@media (max-width: 36rem) {
    .domain-expiry-queue .domain-expiry-row { grid-template-columns: minmax(0, 1fr); gap: .6rem; }
    .domain-expiry-queue .domain-expiry-row .btn { justify-self: stretch; justify-content: center; }
}
.site-expiry-review .domain-deadlines > div {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: .65rem;
}
.site-expiry-review .domain-deadlines a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: .25rem .75rem;
    min-block-size: 48px;
    padding: .65rem .9rem;
    border: 1px solid var(--dash-edge, #ced4da);
    border-radius: .75rem;
    color: var(--dash-ink, inherit);
    text-decoration: none;
    overflow-wrap: anywhere;
}
.site-expiry-review .domain-deadlines a:is(:hover,[aria-current]) {
    border-color: var(--review-accent);
    background: color-mix(in srgb, var(--review-accent) 7%, transparent);
}
.site-expiry-review .domain-deadlines a[aria-current] { box-shadow: inset 0 -3px var(--review-accent); }
.site-expiry-review .domain-deadlines a:is(:hover,[aria-current]) span { text-decoration: underline; text-underline-offset: .2em; }
.site-expiry-review .domain-deadlines strong { font-size: 1.25rem; font-variant-numeric: tabular-nums; }
.site-expiry-review .domain-deadlines a:focus-visible { outline: 3px solid var(--review-accent); outline-offset: 2px; }
@media (max-width: 54rem) {
    .site-expiry-review .domain-deadlines > div { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 560px) {
    .site-expiry-review .domain-deadlines a { flex-direction: column; align-items: flex-start; padding: .6rem; }
}
/* The sidebar can leave a narrow overview at enlarged desktop text sizes. */
@media (min-width: 560px) {
    @container expiry-review-overview (min-width: 16rem) {
        .site-expiry-review .expiry-review-overview .card-body { display: grid !important; grid-template-columns: auto minmax(0, 1fr); align-items: center; }
    }
}
@media (max-width: 36rem) {
    .site-expiry-review .expiry-review-overview .card-body { align-items: start !important; }
    .site-expiry-review .expiry-review-filters > a { flex: 1 1 100%; justify-content: center; }
}
</style>
