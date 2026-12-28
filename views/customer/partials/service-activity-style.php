<style>
#service-activity {
    container: activity / inline-size;
    scroll-margin-block-start: 1.5rem;
    overflow-wrap: anywhere;
    font-variant-numeric: tabular-nums;
}
#service-activity:target:focus-visible {
    outline: 2px solid var(--dash-action);
    outline-offset: 3px;
}
#service-activity :is(a, button, input, select) {
    min-height: 44px;
    min-width: 0;
    max-width: 100%;
    font-size: .875rem;
}
#service-activity a {
    display: inline-flex;
    gap: .4rem;
    align-items: center;
    font-weight: 600;
    text-underline-offset: .2em;
}
.activity-head, .activity-meta, .activity-jump, .activity-select, .activity-pager {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: .5rem;
}
.activity-head, .activity-meta { justify-content: space-between; }
.activity-head { margin-bottom: .8rem; }
.activity-head h2 { font-size: 1.45rem; font-weight: 720; margin: 0; }
.activity-head p, .activity-range, .activity-time, .activity-entry p, .activity-pager {
    color: var(--dash-muted);
    font-size: .875rem;
    margin: 0;
}
.activity-head p { margin-top: .2rem; }
.activity-jump { font-size: .875rem; }
#service-activity .activity-jump input { width: 4.25rem; }
.activity-types { display: none; }
.activity-select { margin-bottom: 1rem; }
.activity-select label { font-size: .875rem; font-weight: 650; flex-basis: 100%; }
.activity-select select { flex: 1 1 14rem; }
.activity-day {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin: 1.15rem 0 .2rem;
    font-weight: 680;
    font-size: .9rem;
}
.activity-day::after { content: ""; flex: 1; border-bottom: 1px solid var(--dash-edge); }
.activity-entry {
    --icon: 2.25rem;
    display: grid;
    grid-template-columns: var(--icon) minmax(0, 1fr) auto;
    align-items: start;
    gap: .2rem .9rem;
    position: relative;
    padding: .8rem 0;
}
.activity-entry h4 { font-size: 1rem; font-weight: 650; margin: 0 0 .25rem; }
li:not(:last-child) > .activity-entry::after {
    position: absolute;
    content: "";
    left: calc(var(--icon) / 2);
    top: calc(.8rem + var(--icon));
    bottom: -.8rem;
    border-left: 1px solid var(--dash-edge);
}
.activity-icon {
    display: grid;
    place-items: center;
    width: var(--icon);
    height: var(--icon);
    border-radius: 50%;
    color: var(--dash-muted);
    background: var(--dash-subtle);
}
.activity-icon svg { fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
.activity-entry[data-group="web"] .activity-icon { background: var(--dash-next); color: var(--dash-action); }
.activity-entry[data-group="backup"] .activity-icon { background: var(--dash-info-paper); color: var(--dash-info-ink); }
.activity-pager { justify-content: space-between; border-top: 1px solid var(--dash-edge); margin-top: 1rem; padding-top: .5rem; }
.activity-pager > span { margin-inline: auto; }
@container activity (min-width: 36rem) {
    .activity-types { display: flex; flex-wrap: wrap; margin: 0 0 .65rem; }
    .activity-types + .activity-select { display: none; }
    #service-activity .activity-types a {
        color: var(--dash-muted);
        border-radius: .5rem;
        font-size: .84rem;
        gap: .3rem;
        padding: .35rem .42rem;
        text-decoration: none;
    }
    .activity-types span {
        min-width: 1.4rem;
        padding: .1rem .35rem;
        text-align: center;
        background: var(--dash-subtle);
        border-radius: 1rem;
        font-size: .8rem;
    }
    #service-activity .activity-types a[aria-current] { color: var(--dash-action); background: var(--dash-next); }
    .activity-types [aria-current] span { background: var(--dash-action); color: var(--dash-on-action); }
    #service-activity .activity-types a:is(:hover, :focus-visible) { text-decoration: underline; color: var(--dash-action); }
}
@container activity (max-width: 35.999rem) {
    .activity-entry { grid-template-columns: var(--icon) minmax(0, 1fr); gap: .3rem .75rem; }
    .activity-time { grid-column: 2; font-size: .82rem; }
    .activity-pager { justify-content: center; }
    .activity-pager > span { order: -1; width: 100%; text-align: center; }
}
@container activity (max-width: 20rem) {
    .activity-entry { --icon: 1.85rem; gap: .3rem .55rem; }
    .activity-icon svg { width: 17px; }
    .activity-select select { flex-basis: 100%; }
    .activity-select { justify-content: space-between; }
    .activity-select .btn:last-child { width: 100%; }
    #service-activity .btn { padding-inline: .55rem; min-width: 44px; }
}
@media (forced-colors: active) {
    #service-activity .activity-types [aria-current] { outline: 2px solid Highlight; }
}
</style>
