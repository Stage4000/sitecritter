<p class="small text-muted" id="builder-preview-notice" role="status"></p>
<div id="builder-page-previews" hidden>
    <div class="page-device-label">
        <strong>Saved drafts</strong>
        <span data-device-size></span>
    </div>
    <div role="group" aria-label="Preview size" class="page-view-switch">
        <button type="button" data-device="1200" aria-pressed="true">
            <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6">
                <rect x="1" y="2" width="18" height="13" rx="2"/><path d="M10 15v3M6 18h8"/>
            </svg>
            Desktop
        </button>
        <button type="button" data-device="768" aria-pressed="false">
            <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6">
                <rect x="3" y="1" width="14" height="18" rx="2"/><path d="M8 16h4"/>
            </svg>
            Tablet
        </button>
        <button type="button" data-device="390" aria-pressed="false">
            <svg width="17" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7">
                <rect x="5" y="1" width="10" height="18" rx="2"/><path d="M8.5 16h3"/>
            </svg>
            Phone
        </button>
    </div>
    <div class="page-preview-steps" hidden>
        <button type="button" class="btn btn-outline-secondary" data-move="-1" aria-label="Previous group of pages">
            <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12 4-6 6 6 6"/></svg>
        </button>
        <span role="status"></span>
        <button type="button" class="btn btn-outline-secondary" data-move="1" aria-label="Next group of pages">
            <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m8 4 6 6-6 6"/></svg>
        </button>
    </div>
</div>
<template id="builder-page-cover">
    <div class="page-shot">
        <div class="page-shot-screen"></div>
        <div class="page-shot-info">
            <svg width="44" height="32" viewBox="0 0 40 28" aria-hidden="true"><use href="#map-content"/></svg>
            <span role="status">Loading saved draft…</span>
            <button type="button" class="btn btn-outline-secondary btn-sm" hidden>Try again</button>
        </div>
    </div>
</template>
<style>
    #builder-page-refine { display: none; min-height: 44px; overflow-wrap: anywhere; }
    #builder-page-refine svg { margin-inline-end: .15rem; vertical-align: -.18rem; }
    #builder-page-refine[aria-expanded=true] { color: var(--dash-action); border-color: currentColor; background: var(--dash-next); }
    #builder-page-order { width: auto; max-width: 100%; min-width: 0; min-height: 44px; font-size: .85rem; }
    #builder-preview-notice:empty { margin: 0; }
    #builder-page-previews, #builder-pages .page-preview-steps {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: .5rem 1rem;
        color: var(--dash-muted);
        font-size: .85rem;
        font-variant-numeric: tabular-nums;
    }
    #builder-page-previews {
        justify-content: space-between;
        padding-block: .8rem;
        margin-bottom: 1rem;
        border-block: 1px solid var(--dash-edge);
    }
    #builder-page-previews .page-device-label { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .75rem; }
    #builder-page-previews strong { font-size: 1rem; color: var(--dash-ink); }
    #builder-pages .page-preview-steps { gap: .55rem; justify-content: center; }
    #builder-pages .page-preview-steps .btn { width: 44px; min-height: 44px; padding: 0; }
    #builder-pages .table-responsive + .page-preview-steps { margin-block: .85rem; }
    #builder-pages [data-layout=cards] tr[data-preview-outside], #builder-pages [data-device] .page-map { display: none; }
    #builder-pages .page-shot {
        position: relative;
        display: grid;
        place-items: center;
        overflow: hidden;
        isolation: isolate;
        aspect-ratio: 1200 / 760;
        min-height: 9rem;
        width: 100%;
        margin: 0 0 .8rem;
        border: 1px solid var(--dash-edge);
        border-radius: .7rem;
        background:
            radial-gradient(color-mix(in srgb, var(--dash-muted) 18%, transparent) .85px, transparent 1px) 50% 50%/.8rem .8rem,
            linear-gradient(135deg, var(--dash-canvas), var(--dash-next));
    }
    #builder-pages :is([data-device="390"], [data-device="768"]) .page-shot {
        aspect-ratio: 1.23;
        min-height: 16rem;
        max-height: 24rem;
    }
    #builder-pages .page-shot-info {
        display: grid;
        justify-items: center;
        gap: .5rem;
        padding: .8rem;
        text-align: center;
        text-wrap: balance;
        font-size: .9rem;
        font-weight: 550;
        color: var(--dash-ink);
    }
    #builder-pages .page-shot-info svg { fill: none; stroke: var(--dash-action); stroke-width: 2; stroke-linecap: round; }
    #builder-pages .page-shot-info .btn { min-height: 44px; background: var(--dash-surface); color: var(--dash-ink); }
    #builder-pages .page-shot-screen { position: absolute; overflow: hidden; pointer-events: none; }
    #builder-pages .page-shot-screen iframe {
        display: block;
        max-width: none;
        border: none;
        background: white;
        transform-origin: top left;
    }
    #builder-pages :is([data-device="390"], [data-device="768"]) .page-shot-screen {
        border-radius: .65rem;
        box-shadow: 0 0 0 4px #242129, 0 .65rem 1.1rem #27112030;
    }
    #builder-pages .page-shot .builder-quick-view {
        position: absolute;
        inset: 0;
        z-index: 1;
        display: flex;
        justify-content: flex-end;
        align-items: flex-end;
        padding: .6rem;
        width: 100%;
        height: 100%;
        cursor: zoom-in;
        background: transparent;
        border-radius: inherit;
    }
    #builder-pages .page-shot .builder-quick-view svg {
        box-sizing: content-box;
        padding: .58rem;
        border-radius: 50%;
        box-shadow: 0 .18rem .6rem #17111e33;
        background: var(--dash-surface);
        border: 1px solid var(--dash-edge);
        color: var(--dash-ink);
    }
    #builder-pages .page-shot .builder-quick-view:is(:hover, :focus-visible) svg {
        background: var(--dash-action);
        color: var(--dash-on-action);
        border-color: var(--dash-action);
    }
    #builder-pages .page-shot .builder-quick-view:focus-visible { outline: 3px solid var(--dash-action); outline-offset: -3px; }
    #builder-pages .page-view-switch { min-width: 0; max-width: 100%; }
    #builder-pages .page-view-switch button { min-width: 0; }
    @container (max-width: 36rem) {
        #builder-page-filters .builder-filter-fields {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, max-content);
            gap: .5rem;
        }
        #builder-page-filters .builder-filter-fields > div:first-child { grid-column: auto; }
        #builder-page-refine:not([hidden]) { display: inline-block; }
        #builder-page-refine[aria-expanded=false]:not([hidden]) ~ * { display: none; }
        #builder-page-refine ~ * { grid-column: 1 / -1; }
        #builder-page-filters .builder-filter-actions { margin-top: .6rem; }
        #builder-page-filters #builder-page-filter-state { flex: 1 1 auto; }
        #builder-pages .page-view-switch { width: 100%; }
        #builder-pages .page-view-switch button { flex: 1 1 auto; gap: .3rem; padding-inline: .32rem; }
        #builder-pages .page-view-switch svg { display: none; }
        #builder-page-previews .page-preview-steps { margin-inline: auto; }
        #builder-pages #builder-page-order { flex: 1 1 10rem; }
    }
    @container (max-width: 15rem) {
        #builder-page-filters .builder-filter-fields { grid-template-columns: minmax(0, 1fr); }
    }
</style>
