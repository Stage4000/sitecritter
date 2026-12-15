<style>
    #builder-pages .page-view-switch {
        display: inline-flex;
        align-items: center;
        flex-wrap: wrap;
        gap: .125rem;
        padding: .18rem;
        border-radius: .75rem;
        background: var(--dash-canvas);
        border: 1px solid var(--dash-edge);
    }
    #builder-pages .page-view-switch button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .5rem;
        min-block-size: 44px;
        padding: .5rem .8rem;
        border: 1px solid transparent;
        border-radius: .55rem;
        font-size: .85rem;
        font-weight: 650;
        color: var(--dash-muted);
        background: transparent;
        overflow-wrap: anywhere;
    }
    #builder-pages .page-view-switch button:is(:hover, :focus-visible) { color: var(--dash-action); }
    #builder-pages .page-view-switch button[aria-pressed=true] {
        background: var(--dash-surface);
        border-color: var(--dash-edge);
        color: var(--dash-action);
        box-shadow: 0 1px 3px #25141d14;
    }
    #builder-page-filters #builder-page-feature { min-height: 44px; }
    #builder-page-filters .builder-filter-actions { margin-block-start: 1rem; gap: .5rem 1rem; }
    #builder-page-filter-state { flex: 1 1 auto; }
    #builder-pages .page-map, #builder-pages .page-structure { display: none; }
    #builder-pages .page-outline-info {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem .5rem;
        color: var(--dash-muted);
        font-size: .83rem;
    }
    #builder-pages .page-outline-info strong { color: var(--dash-ink); }
    #builder-pages .page-outline-info svg,
    #builder-pages .page-map svg {
        stroke: currentColor;
        stroke-linecap: round;
        stroke-linejoin: round;
        stroke-width: 2.4;
        fill: none;
    }
    #builder-pages [data-layout=cards] { display: block; width: 100%; }
    #builder-pages [data-layout=cards] > thead {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip-path: inset(50%);
    }
    #builder-pages [data-layout=cards] > tbody {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 20rem), 1fr));
        gap: 1rem;
    }
    #builder-pages [data-layout=cards] .builder-page-row {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: .25rem;
        min-width: 0;
        padding: clamp(.8rem, 2vw, 1.1rem);
        border: 1px solid var(--dash-edge);
        border-radius: 1rem;
        background: var(--dash-surface);
        box-shadow: 0 3px 8px #25141d06;
    }
    #builder-pages [data-layout=cards] .builder-page-row:focus-within { border-color: var(--dash-action); }
    #builder-pages [data-layout=cards] .builder-page-row > * {
        min-width: 0;
        padding: 0;
        color: var(--dash-ink);
        background: transparent;
        border: 0;
        box-shadow: none;
    }
    #builder-pages [data-layout=cards] .builder-page-row > th { display: flex; flex-direction: column; flex: auto; }
    #builder-pages [data-layout=cards] .builder-page-row > td {
        display: flex;
        gap: .1rem .6rem;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
    }
    #builder-pages [data-layout=cards] .builder-page-field-label {
        display: inline;
        margin: 0;
        color: var(--dash-muted);
        font-weight: 500;
    }
    #builder-pages [data-layout=cards] .page-map {
        display: flex;
        gap: .5rem;
        align-items: center;
        justify-content: center;
        min-height: 6rem;
        padding: 1rem;
        margin-bottom: .6rem;
        border-radius: .65rem;
        background-color: var(--dash-next);
        background-image: radial-gradient(color-mix(in srgb, var(--dash-action) 15%, transparent) .8px, transparent 1px);
        background-size: .7rem .7rem;
        color: var(--dash-action);
        font-weight: 650;
    }
    #builder-pages [data-layout=cards] .page-map svg {
        min-width: 0;
        padding: .42rem;
        width: min(23%, 3.6rem);
        height: auto;
        aspect-ratio: 1.25;
        background: var(--dash-surface);
        border: 1px solid var(--dash-edge);
        border-radius: .5rem;
        box-shadow: 0 2px 3px #241f2b12;
    }
    #builder-pages [data-layout=cards] .page-map svg:first-child {
        color: var(--dash-on-action);
        background: var(--dash-action);
        border-color: transparent;
    }
    #builder-pages [data-layout=cards] .builder-row-name { justify-content: space-between; margin-bottom: .125rem; }
    #builder-pages [data-layout=cards] [data-page-title] { font-size: 1.15rem; }
    #builder-pages [data-layout=cards] .builder-quick-view { order: 1; }
    #builder-pages [data-layout=cards] .page-structure { display: block; }
    #builder-pages [data-layout=cards] .page-outline-info { margin: 0 0 .8rem; }
    #builder-pages [data-layout=cards] .builder-page-checks { margin: 0 0 .75rem; }
    #builder-pages [data-layout=cards] .builder-row-actions {
        margin: auto 0 .45rem;
        padding-bottom: .9rem;
        border-bottom: 1px solid var(--dash-edge);
    }
    #builder-pages [data-layout=cards] .builder-row-actions .btn {
        flex: 1 1 auto;
        justify-content: center;
        overflow-wrap: anywhere;
        white-space: normal;
    }
    #builder-pages [data-layout=cards] .builder-page-row[hidden],
    #builder-pages .page-view-switch[hidden] { display: none; }
    #builder-pages .page-home-label { display: none; }
    #builder-pages [data-layout=cards] .builder-page-row > td[data-page-slug] {
        order: -1;
        align-items: center;
        justify-content: flex-start;
        gap: .2rem .5rem;
        margin-bottom: .4rem;
        font-size: .8rem;
        color: var(--dash-muted);
    }
    #builder-pages [data-layout=cards] [data-page-slug] .builder-page-field-label { display: none; }
    #builder-pages [data-layout=cards] .page-home-label {
        display: inline-flex;
        gap: .25rem;
        align-items: center;
        color: var(--dash-action);
    }
    #builder-pages [data-layout=cards] [data-page-slug] code {
        color: inherit;
        font-size: .8rem;
        overflow-wrap: anywhere;
        white-space: normal;
    }
    /* Preserve the table's headers and cells for assistive technology. */
    #builder-pages [data-layout=cards] .builder-page-row > [data-page-home] {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
        white-space: nowrap;
    }
    #builder-pages [data-layout=cards] .builder-page-row > td .badge {
        font-size: .78rem;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    #builder-pages [data-layout=cards] .builder-page-checks summary { font-size: .85rem; }
    #builder-pages [data-layout=cards] .builder-page-checks { font-size: .9rem; }
    #builder-pages .builder-row-name [data-page-title] { min-width: 0; }
    @container (max-width: 35rem) {
        #builder-page-filters .builder-filter-fields {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
        }
        #builder-page-filters .builder-filter-fields > :is(div:first-child, .builder-changes-filter) {
            grid-column: 1 / -1;
        }
        #builder-page-filters .builder-filter-actions { gap: .25rem .65rem; }
        #builder-page-filter-state { flex-basis: 100%; order: 3; }
        #builder-pages .page-view-switch button { padding-inline: .55rem; }
        #builder-pages [data-layout=cards] .page-map { min-height: 0; padding: .65rem; }
        #builder-pages [data-layout=cards] .builder-row-actions .btn { padding-inline: .4rem; }
        #builder-pages [data-layout=cards] .builder-page-row > td { padding: 0; }
    }
    @media (forced-colors: active) {
        #builder-pages .page-view-switch button[aria-pressed=true] { outline: 2px solid Highlight; }
    }
</style>
<svg class="position-absolute" aria-hidden="true" width="0" height="0" xmlns="http://www.w3.org/2000/svg">
    <symbol id="map-hero" viewBox="0 0 40 28">
        <path d="M3 7h14M3 11h9M3 20h6"/><path fill="currentColor" opacity=".22" d="M23 3h14v22H23z"/>
        <path d="m24 20 7-8 5 6"/><circle cx="27" cy="9" r="1"/>
    </symbol>
    <symbol id="map-content" viewBox="0 0 40 28"><path d="M4 5h17M4 12h32M4 17h32M4 22h19"/></symbol>
    <symbol id="map-features" viewBox="0 0 40 28"><path d="m3 6 2 2 3-4m-5 10 2 2 3-4m-5 10 2 2 3-4M14 6h22M14 14h19M14 22h22"/></symbol>
    <symbol id="map-gallery" viewBox="0 0 40 28">
        <path fill="currentColor" opacity=".2" d="M3 3h20v22H3zM28 3h9v8h-9zM28 17h9v8h-9z"/>
        <path d="m5 21 7-9 9 10M30 6h5m-5 14h5"/><circle cx="18" cy="8" r="1"/>
    </symbol>
    <symbol id="map-form" viewBox="0 0 40 28"><rect x="5" y="3" width="30" height="6" rx="2"/><rect x="5" y="13" width="30" height="6" rx="2"/><path d="M5 24h9"/></symbol>
    <symbol id="map-cta" viewBox="0 0 40 28"><path d="M8 5h24m-20 5h16"/><rect x="11" y="16" width="18" height="8" rx="3" fill="currentColor"/></symbol>
    <symbol id="map-faq" viewBox="0 0 40 28"><path d="M4 6h18M4 14h22M4 22h18M31 6h5m-2.5-2.5v5M31 14h5M31 22h5m-2.5-2.5v5"/></symbol>
    <symbol id="map-facts" viewBox="0 0 40 28"><path stroke-width="5" d="M7 17V9m13 8V4m13 13v-5"/><path d="M3 24h8m5 0h8m5 0h8"/></symbol>
    <symbol id="map-cards" viewBox="0 0 40 28"><path fill="currentColor" opacity=".2" d="M3 3h14v11H3zM23 3h14v11H23z"/><path d="M3 19h14m-14 5h9m11-5h14m-14 5h9"/></symbol>
    <symbol id="map-process" viewBox="0 0 40 28"><circle cx="6" cy="14" r="3"/><path d="m10 14h5m10 0h5"/><circle cx="20" cy="14" r="3"/><circle cx="34" cy="14" r="3"/></symbol>
    <symbol id="map-testimonials" viewBox="0 0 40 28"><path d="M8 4Q3 6 3 12h5V8H4m13-4q-5 2-5 8h5V8h-4M4 18h32M4 23h21"/></symbol>
    <symbol id="map-pricing" viewBox="0 0 40 28"><path d="M3 7h8v16H3zM16 3h8v20h-8zM29 7h8v16h-8zM5 18h4m9 0h4m9 0h4"/></symbol>
    <symbol id="map-lock" viewBox="0 0 40 28"><path d="M14 11V8a6 6 0 0 1 12 0v3m-6 6v3"/><rect x="10" y="11" width="20" height="14" rx="3"/></symbol>
</svg>
