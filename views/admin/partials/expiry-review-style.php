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
