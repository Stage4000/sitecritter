<style>
    /* The overview lives beside the website rail. Respond to its own width. */
    .site-builder-overview .builder-desk,
    .site-builder-overview #builder-pages {
        container-type: inline-size;
        min-inline-size: 0;
    }
    .site-builder-overview .builder-desk {
        border: 1px solid var(--dash-edge);
        border-radius: 1rem;
        background: var(--dash-surface);
        position: relative;
        isolation: isolate;
        margin-block-end: 1rem;
    }
    .builder-desk::before {
        content: "";
        position: absolute;
        z-index: -1;
        inset: 0 0 auto auto;
        inline-size: min(22rem, 53%);
        block-size: 8rem;
        border-start-end-radius: inherit;
        background: repeating-linear-gradient(118deg, transparent 0 12px, var(--dash-edge) 12px 13px),
                    linear-gradient(118deg, transparent 23%, var(--dash-next) 23% 84%, var(--dash-danger-paper) 84%);
        clip-path: polygon(17% 0, 100% 0, 100% 76%, 68% 76%, 60% 100%, 0 100%);
        mask-image: linear-gradient(210deg, black 8%, transparent 78%);
    }
    .builder-desk .site-builder-overview-header {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: .65rem;
        margin: 0;
        padding: 1.2rem 1.35rem .8rem;
    }
    .builder-desk .site-builder-overview-header > div { flex: 1 1 17rem; min-width: 0; }
    .builder-desk .site-builder-overview-header :is(h1, p) { margin: 0; }
    .site-builder-overview .builder-desk h1 { font-size: clamp(1.5rem, 4.1cqi, 2.15rem); }
    .builder-desk .site-module-eyebrow {
        display: flex;
        align-items: center;
        gap: .5rem;
        color: var(--dash-action);
        font-size: .71rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .08em;
    }
    .builder-desk .site-module-eyebrow::before {
        content: "";
        flex: none;
        width: .65rem;
        height: .65rem;
        background: currentColor;
        transform: skewX(-18deg);
    }
    .builder-desk .site-module-description { font-size: .94rem; color: var(--dash-muted); }
    .builder-desk .site-builder-overview-header > a.btn-primary::before {
        content: "";
        background: linear-gradient(currentColor 0 0) center / 100% 2px no-repeat,
                    linear-gradient(currentColor 0 0) center / 2px 100% no-repeat;
        width: .8rem;
        height: .8rem;
        flex: none;
    }
    .site-builder-overview .builder-desk .site-builder-overview-status {
        display: flex;
        gap: .4rem 1.5rem;
        align-items: center;
        margin: 0;
        padding: .1rem 1.35rem .85rem;
        border: 0;
        color: var(--dash-ink);
    }
    .site-builder-overview .builder-desk .site-builder-overview-status > div {
        display: flex;
        flex-wrap: wrap;
        gap: .3rem .55rem;
        align-items: center;
        border: 0;
        padding: 0;
        background: none;
    }
    .site-builder-overview .builder-desk .site-builder-overview-status dd { margin: 0; }
    .site-builder-overview .builder-desk .site-builder-overview-tools {
        display: flex;
        flex-wrap: wrap;
        gap: .2rem .6rem;
        margin: 0;
        border-top: 1px solid var(--dash-edge);
        padding: .15rem .85rem;
    }
    .site-builder-overview .builder-desk .site-builder-overview-tools a {
        min-height: 44px;
        padding: .3rem .5rem;
        border: 0;
        border-radius: .5rem;
        font-size: .85rem;
        color: var(--dash-action);
        text-decoration: none;
    }
    .site-builder-overview .builder-desk .site-builder-overview-tools a:is(:hover,:focus-visible) {
        background: var(--dash-next);
        text-decoration: underline;
    }
    .site-builder-overview .builder-review-clear {
        margin: 0 0 .9rem;
        display: flex;
        align-items: center;
        gap: .55rem;
        color: var(--dash-muted);
        font-size: .875rem;
    }
    .site-builder-overview .builder-review-clear::before {
        content: "";
        display: inline-block;
        width: .75rem;
        height: .4rem;
        border-left: 2px solid var(--dash-success-ink);
        border-bottom: 2px solid var(--dash-success-ink);
        transform: translateY(-.1rem) rotate(-45deg);
        flex: none;
    }
    .site-builder-overview #builder-pages-heading {
        font-size: 1.35rem;
        font-weight: 700;
        letter-spacing: -.025em;
    }
    .site-builder-overview #builder-pages > .card-body {
        padding: clamp(.8rem, 2.4cqi, 1.35rem);
    }
    #builder-pages [hidden], .builder-desk [hidden] { display: none !important; }
    .builder-filter-fields, .builder-filter-actions, .builder-row-actions {
        display: flex;
        align-items: end;
        flex-wrap: wrap;
        gap: .65rem;
    }
    .builder-filter-fields > div { flex: 1 1 10.5rem; min-width: 0; }
    .builder-filter-fields > div:first-child { flex: 1.65 1 15rem; }
    .builder-filter-fields :is(label,select) { font-size: .85rem; }
    .builder-filter-fields input[type=search] { font-size: 1rem; }
    .builder-filter-fields .builder-changes-filter {
        display: flex;
        align-items: center;
        gap: .6rem;
        cursor: pointer;
        min-height: 44px;
        min-width: 0;
        max-width: 100%;
        overflow-wrap: anywhere;
        padding-inline: .65rem;
        font-weight: 600;
        border-radius: .55rem;
        border: 1px solid var(--dash-edge);
        color: var(--dash-ink);
    }
    .builder-changes-filter:has(:checked) { background: var(--dash-next); }
    .builder-changes-filter span { min-width: 0; }
    .builder-changes-filter input { flex: none; width: 1.12rem; height: 1.12rem; margin: 0; }
    #builder-page-filters .builder-filter-actions {
        align-items: center;
        justify-content: space-between;
        margin-block-start: .4rem;
        min-height: 44px;
    }
    #builder-page-filters-clear { order: 2; }
    #builder-page-filters-clear:disabled { color: var(--dash-muted); border-color: transparent; background: none; opacity: 1; }
    #builder-pages .table-responsive { overflow: visible; }
    .site-builder-overview .builder-page-table { table-layout: fixed; color: var(--dash-ink); }
    .builder-page-table th, .builder-page-table td {
        font-size: .84rem;
        color: var(--dash-ink);
        overflow-wrap: anywhere;
    }
    .builder-page-table thead th {
        color: var(--dash-muted);
        font-size: .77rem;
        font-weight: 650;
        padding: .7rem .45rem;
        background: var(--dash-canvas);
    }
    .builder-page-table thead th:first-child { width: 40%; }
    .builder-page-table tbody > .builder-page-row > * { padding-block: 1rem; }
    .builder-row-name { display: flex; gap: .7rem; align-items: center; }
    .builder-row-name [data-page-title] { font-size: 1.02rem; letter-spacing: -.02em; }
    .builder-page-row .builder-quick-view {
        flex: 0 0 44px;
        display: grid;
        place-items: center;
        width: 44px;
        height: 44px;
        border: 1px solid transparent;
        background: var(--dash-next);
        color: var(--dash-action);
        border-radius: .7rem;
    }
    .builder-page-row .builder-quick-view:is(:hover,:focus-visible) { border-color: currentColor; }
    .builder-page-row .builder-revision { font-weight: 600; }
    .builder-page-row[data-page-changes="1"] .builder-revision { color: var(--dash-action); }
    .builder-page-row .builder-row-actions { align-items: center; margin-top: .4rem; gap: .35rem; }
    .site-builder-overview .builder-row-actions .btn { padding: .45rem .58rem; font-size: .8rem; }
    #builder-pages .builder-row-actions .btn:first-child {
        color: var(--dash-on-action);
        background: var(--dash-action);
        border-color: var(--dash-action);
    }
    #builder-pages .builder-row-actions .btn:first-child:hover { background: var(--dash-action-hover); }
    #builder-pages .builder-row-actions .btn:last-child { border-color: transparent; }
    #builder-pages .builder-row-actions .btn:last-child:is(:hover,:focus-visible) { text-decoration: underline; }
    #builder-pages :is(#builder-homepage-switch, #unpublish-homepage) {
        margin-block: 1rem 0 !important;
        border-color: var(--dash-edge) !important;
        font-size: .9rem;
    }
    /* Put a design kept during signup ahead of the empty page list, including
       on phones. The ordinary first-page actions remain the fallback. */
    .builder-desk:has(.kept-design:not([hidden])) .site-builder-overview-header > a.btn-primary,
    .builder-desk:has(.kept-design:not([hidden])) ~ #builder-pages .builder-empty-start > :is(.builder-welcome-scene, p) {
        display: none;
    }
    .builder-desk .kept-design {
        position: relative;
        isolation: isolate;
        margin: 0 clamp(.8rem, 2.5cqi, 1.35rem) 1rem;
        padding: clamp(.85rem, 2.75cqi, 1.5rem);
        gap: clamp(1rem, 3cqi, 2rem);
        background: var(--dash-subtle);
        color: var(--dash-ink);
        border-color: var(--dash-edge);
        border-radius: .9rem;
        overflow: hidden;
    }
    .builder-desk .kept-design::before {
        content: "";
        position: absolute;
        inset: 0;
        background: radial-gradient(color-mix(in srgb, var(--dash-action) 21%, transparent) 1px, transparent 1.3px) 0 0 / .9rem .9rem,
            var(--dash-next);
        clip-path: polygon(0 0, 46% 0, 31% 100%, 0 100%);
        z-index: -1;
    }
    .builder-desk .kept-design img {
        width: min(40%, 24rem);
        border: 1px solid var(--dash-edge);
        border-radius: .65rem;
        box-shadow: 0 .6rem 1.25rem rgb(0 0 0 / .14);
    }
    .builder-desk .kept-design > div { flex-basis: 14rem; }
    .builder-desk .kept-kicker {
        font-size: .72rem;
        font-weight: 750;
        letter-spacing: .09em;
        text-transform: uppercase;
        color: var(--dash-action);
    }
    .builder-desk .kept-design strong {
        font-size: clamp(1.4rem, 4cqi, 2rem);
        line-height: 1.12;
        letter-spacing: -.035em;
        margin: .4rem 0 .6rem;
    }
    .builder-desk .kept-design strong + span { color: var(--dash-muted); line-height: 1.55; }
    .builder-desk .kept-actions {
        margin-top: 1rem;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: .35rem .875rem;
    }
    .builder-desk .kept-actions [hidden] { display: none; }
    .builder-desk .kept-actions button { padding-inline: 0; }
    .builder-desk .kept-actions [data-compare-kept] { color: var(--dash-action); font-weight: 650; }
    @container (max-width: 34rem) {
        .builder-desk:has(.kept-design:not([hidden])) .site-builder-overview-header [data-show-designs] { display: none; }
        .builder-desk .kept-design::before { clip-path: polygon(0 0, 100% 0, 100% 24%, 0 41%); }
        .builder-desk .kept-design img { width: min(100%, 22rem); margin-inline: auto; }
        .builder-desk .kept-design > div { flex-basis: 100%; }
        .builder-desk .kept-actions { justify-content: space-between; gap: .5rem; }
        .builder-desk .kept-actions :is(a, [data-start-guide]) { width: 100%; justify-content: center; }
    }
    .builder-empty-start {
        display: flow-root;
        padding: clamp(.9rem, 3.2cqi, 2rem);
        background: linear-gradient(120deg, var(--dash-next) 0 68%, var(--dash-subtle) 68% 100%);
        border-radius: .8rem;
    }
    .builder-empty-start .builder-welcome-scene { width: min(38%, 180px); }
    .builder-empty-start > p:first-of-type { font-size: 1.4rem; letter-spacing: -.025em; }
    .builder-first-actions, .builder-first-options {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        align-items: center;
    }
    .builder-first-options { gap: 0 1.25rem; margin-top: .35rem; }
    .builder-desk .kept-actions [data-start-guide] {
        justify-content: center;
        gap: .45rem;
        padding-inline: .9rem;
        text-decoration: none;
        border: 1px solid var(--dash-muted);
        color: var(--dash-ink);
        background: var(--dash-surface);
    }
    .builder-desk .kept-actions [data-start-guide]:hover { background: var(--dash-next); }
    .builder-first-actions [data-start-guide] { gap: .45rem; }
    .site-builder-overview [data-start-guide][aria-busy="true"] { cursor: progress; }
    .site-builder-overview [data-guide-unavailable]:not([hidden]) { flex-basis: 100%; }
    .builder-empty-start :is(.builder-first-actions, .builder-first-options) a,
    .builder-first-actions [data-start-guide]:not([hidden]) {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 44px;
        max-width: 100%;
    }
    .builder-empty-start > details { clear: both; }
    @container (max-width: 52rem) {
        #builder-pages .builder-page-table, #builder-pages .builder-page-table > tbody { display: block; width: 100%; }
        #builder-pages .builder-page-table > thead {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip-path: inset(50%);
        }
        #builder-pages .builder-page-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr));
            gap: .4rem 1rem;
            border-block: 1px solid var(--dash-edge);
            padding-block: 1rem;
        }
        #builder-pages .builder-page-row + .builder-page-row { border-top: 0; }
        #builder-pages .builder-page-row > * {
            display: block;
            min-width: 0;
            padding: 0;
            border: 0;
        }
        #builder-pages .builder-page-row > th { grid-column: 1 / -1; }
        #builder-pages .builder-row-actions > a { flex: 1 1 10rem; }
        #builder-pages .builder-page-row > td {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            justify-content: space-between;
            gap: .1rem .4rem;
        }
        #builder-pages .builder-page-field-label { display: block; color: var(--dash-muted); font-size: .8rem; font-weight: 600; }
    }
    @container (max-width: 33rem) {
        .builder-desk .site-builder-overview-header { padding: .95rem .95rem .65rem; }
        .builder-desk .site-builder-overview-header > div { flex-basis: 100%; }
        .builder-desk .site-builder-overview-header .btn { flex: 1 1 8rem; padding-inline: .55rem; }
        .site-builder-overview .builder-desk .site-builder-overview-status { gap: .45rem .9rem; padding-inline: .95rem; }
        .site-builder-overview .builder-desk .site-builder-overview-tools { padding-inline: .45rem; gap: 0 .15rem; }
        .builder-empty-start .builder-welcome-scene { display: block; float: none; margin: 0 auto .9rem; width: min(80%, 180px); }
        .builder-first-actions :is(a, button) { flex: 1 1 12rem; }
    }

    .site-builder-overview .page-designs {
        container-type: inline-size;
        background: var(--dash-surface);
        color: var(--dash-ink);
        border: 1px solid var(--dash-edge);
        border-radius: 1rem;
        min-width: 0;
    }
    .page-designs > summary {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        padding: 1.1rem 1.25rem;
        font-size: 1.18rem;
        font-weight: 700;
        gap: .5rem;
        list-style: none;
        cursor: pointer;
        scroll-margin-block-start: 5rem;
    }
    .page-designs > summary::-webkit-details-marker { display: none; }
    .page-designs > summary::after {
        content: "";
        margin-inline-start: auto;
        width: .56rem;
        height: .56rem;
        border: solid currentColor;
        border-width: 0 2px 2px 0;
        transform: rotate(45deg);
    }
    .page-designs[open] > summary::after { transform: rotate(225deg); }
    .page-designs .design-count {
        background: var(--dash-next);
        color: var(--dash-action);
        border-radius: 2rem;
        font-size: .82rem;
        padding: .18rem .5rem;
    }
    .page-designs .design-body { padding: 0 1.25rem 1.25rem; }
    .page-designs .design-body > p { color: var(--dash-muted); max-width: 66ch; }
    .page-designs [hidden] { display: none !important; }
    .page-designs .design-search {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(10rem, 14rem) auto;
        align-items: center;
        gap: .65rem;
        margin-bottom: .8rem;
    }
    .design-search label { position: relative; min-width: 0; }
    .design-search svg {
        position: absolute;
        left: .875rem;
        top: calc(50% - 9.5px);
        color: var(--dash-muted);
        pointer-events: none;
    }
    .page-designs .design-search input { padding-left: 2.65rem; }
    .page-designs .design-search :is(input, select) { min-height: 44px; border-radius: .7rem; }
    .page-designs .design-pair {
        display: flex;
        flex-wrap: wrap;
        gap: .8rem 1rem;
        align-items: center;
        margin-bottom: 1rem;
        padding: .8rem 1rem;
        background: var(--dash-subtle);
        border: 1px solid var(--dash-edge);
        border-radius: .9rem;
        overflow-wrap: anywhere;
    }
    .design-pair.has-picks {
        background: var(--dash-next);
        border-color: color-mix(in srgb, var(--dash-action) 34%, var(--dash-edge));
    }
    .design-pair-art { display: flex; padding: .15rem .2rem; }
    .design-pair-art span {
        width: 4rem;
        aspect-ratio: 8/5;
        border: 2px solid var(--dash-surface);
        border-radius: .45rem;
        background: white var(--still) center top / cover no-repeat;
        transform: rotate(-8deg);
        box-shadow: 0 .15rem .4rem rgb(0 0 0 / .17);
    }
    .design-pair-art span + span { transform: rotate(6deg); margin-left: -1.4rem; }
    .design-pair-info { display: grid; flex: 1 1 11rem; min-width: 0; }
    .design-pair-info span { color: var(--dash-muted); font-size: .87rem; }
    .page-designs .design-pair button {
        display: inline-flex;
        gap: .5rem;
        align-items: center;
        justify-content: center;
        color: var(--dash-on-action);
        background: var(--dash-action);
        border-color: var(--dash-action);
    }
    .page-designs .design-pair button:enabled:hover {
        background: var(--dash-action-hover);
        color: var(--dash-on-action);
        border-color: var(--dash-action-hover);
    }
    .page-designs .design-no-match {
        padding: 2rem 1rem;
        border: 1px dashed var(--dash-edge);
        border-radius: 1rem;
        text-align: center;
    }
    .design-no-match p { margin: .4rem 0 1rem; color: var(--dash-muted); }
    @container (max-width: 38rem) {
        .page-designs .design-search { grid-template-columns: minmax(0, 1fr) auto; }
        .page-designs .design-search label { grid-column: 1 / -1; }
        .design-pair-art { display: none; }
    }
    @container (max-width: 28rem) {
        .page-designs .design-search { gap: .45rem; }
        .page-designs .design-search :is(select, button) { padding-inline-start: .55rem; font-size: .875rem; }
        .page-designs .design-pair button { width: 100%; }
        .design-pair-info { flex-basis: 100%; }
    }
    .page-designs .design-picker {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: .65rem 1.25rem;
        margin-bottom: 1.15rem;
        color: var(--dash-muted);
    }
    .design-picker [role="group"] {
        display: flex;
        align-items: center;
        gap: .25rem;
        flex-wrap: wrap;
    }
    .page-designs button {
        min-height: 44px;
        min-width: 44px;
        max-width: 100%;
        padding: .45rem .85rem;
        color: var(--dash-ink);
        background: var(--dash-surface);
        border: 1px solid var(--dash-edge);
        border-radius: .7rem;
        font-size: .875rem;
        font-weight: 650;
        overflow-wrap: anywhere;
    }
    .page-designs button:disabled { color: var(--dash-muted); }
    .page-designs button:is([aria-pressed="true"], :enabled:hover) {
        background: var(--dash-next);
        color: var(--dash-action);
        border-color: currentColor;
    }
    .page-designs button:focus-visible {
        outline: 3px solid var(--dash-action);
        outline-offset: 2px;
    }
    .page-designs .design-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .25rem;
        width: 100%;
        margin-block: -.35rem -.2rem;
        flex-wrap: wrap;
    }
    .page-designs [data-pick] { padding: .35rem; flex: none; border-color: transparent; }
    .page-designs [data-pick][aria-pressed="true"] svg { fill: currentColor; }
    .page-designs article:has([data-pick][aria-pressed="true"]) {
        border-color: var(--dash-action);
        box-shadow: inset 0 0 0 1px var(--dash-action);
    }
    .page-designs .design-shelf {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 16.5rem), 1fr));
        gap: 1rem;
    }
    .page-designs article {
        display: flex;
        flex-direction: column;
        background: var(--dash-surface);
        border: 1px solid var(--dash-edge);
        border-radius: .9rem;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .page-designs .design-preview {
        display: grid;
        color: var(--dash-ink);
        text-decoration: none;
        background: var(--dash-canvas);
        border-radius: .85rem .85rem 0 0;
        border-bottom: 1px solid var(--dash-edge);
        min-width: 0;
    }
    .page-designs .design-still {
        display: block;
        border-radius: inherit;
        aspect-ratio: 8 / 5;
        width: 100%;
        grid-area: 1/1;
    }
    .page-designs[open] .design-still { background: white var(--still) center top / cover no-repeat; }
    .page-designs .design-preview-label {
        grid-area: 1/1;
        place-self: end center;
        transform: translateY(50%);
        display: flex;
        align-items: center;
        gap: .4rem;
        padding: .35rem .8rem;
        border-radius: 2rem;
        border: 1px solid var(--dash-edge);
        box-shadow: 0 3px 12px rgb(20 16 21 / .1);
        background: var(--dash-surface);
        color: var(--dash-ink);
        font-size: .86rem;
        font-weight: 650;
    }
    .page-designs .design-preview:is(:hover,:focus-visible) .design-preview-label {
        background: var(--dash-next);
        color: var(--dash-action);
        border-color: currentColor;
    }
    .page-designs .design-content {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        padding: 1.65rem 1rem 1rem;
        flex: 1;
    }
    .page-designs .design-heading > span {
        color: var(--dash-action);
        font-size: .75rem;
        font-weight: 700;
        letter-spacing: .065em;
        text-transform: uppercase;
    }
    .page-designs h3 { margin: .3rem 0; font-size: 1.22rem; letter-spacing: -.025em; }
    .page-designs .design-content p { color: var(--dash-muted); font-size: .94rem; }
    .page-designs .design-content a { margin-top: auto; min-height: 44px; width: 100%; }
    @container (min-width: 49rem) {
        /* In the full gallery lead with two larger examples. Filtered
           results use equal widths for a direct visual comparison. */
        .page-designs:not([data-show]), .page-designs[data-show="all"]:not([data-searching]) {
            & .design-shelf { grid-template-columns: repeat(6, minmax(0, 1fr)); }
            & article { grid-column: span 2; }
            & article:nth-child(-n+2) { grid-column: span 3; }
        }
        .page-designs[data-show="picks"] .design-shelf { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @container (max-width: 31rem) {
        .page-designs .design-body { padding-inline: .8rem; }
        .page-designs .design-shelf { grid-template-columns: minmax(0, 1fr); }
        .design-picker [role="group"] { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 7rem), 1fr)); width: 100%; }
        .page-designs .design-picker button { padding-inline: .35rem; }
    }
    /* At enlarged text sizes the preview action needs its own line. */
    @container (max-width: 16rem) {
        .page-designs .design-search { grid-template-columns: minmax(0, 1fr); }
        .page-designs .design-pair { padding: .65rem; }
        .page-designs > summary { padding: 14px 10px; font-size: 1rem; }
        .page-designs .design-body { padding-inline: 8px; }
        .page-designs .design-preview { display: flex; flex-direction: column; }
        .page-designs .design-preview-label {
            transform: none;
            align-self: stretch;
            justify-content: center;
            min-height: 44px;
            margin: 6px;
            padding: 6px;
            border-radius: 10px;
            gap: 6px;
        }
        .page-designs .design-content { padding: 10px; }
        .page-designs .design-content > span { text-transform: none; letter-spacing: normal; }
        .page-designs .design-content h3 { font-size: 1rem; }
        .page-designs .design-content a { padding-inline: 6px; }
    }
    /* The catalog is nested inside Site tools. Keep the font names and
       paging labels whole when enlarged text leaves a narrow card. */
    #builder-font-picker { container: font-picker / inline-size; }
    @media (max-width: 767.98px) {
        .site-builder-overview .builder-tools-panel #builder-font-picker {
            padding-inline: min(.65rem, max(8px, calc((100% - 6rem) / 2))) !important;
        }
    }
    @container font-picker (max-width: 6rem) {
        #builder-font-picker .btn { padding-inline: .25rem; }
    }
/* Preserve the space for link text and whole action labels when the two
   dashboard rails, a phone or enlarged text make the review narrow. */
#link-review { container: link-review / inline-size; }
#link-review .list-group-item { overflow-wrap: anywhere; }
#link-review .review-actions .btn { max-width: 100%; white-space: normal; line-height: 1.35; }
#link-review .review-actions svg { flex: none; }
@container link-review (max-width: 30rem) {
    #link-review > .card-body { padding-inline: clamp(8px, 3cqi, 1rem); }
    #link-review .list-group-item { padding-inline: clamp(8px, 3cqi, 1rem); }
    #link-review .row { --bs-gutter-x: 0; }
    #link-review .btn { padding-inline: .45rem; }
}
@container link-review (max-width: 17rem) {
    #link-review .review-actions .btn { width: 100%; justify-content: center; padding-inline: 5px; }
    #link-review .review-actions svg { display: none; }
}
/* Settings can sit in a narrow column on desktop as well as on phones.
   Avoid spending the reading width on three nested layers of padding. */
.builder-site-options { container: site-options / inline-size; }
#builder-settings-comparison {
    padding: min(1rem, 4cqi);
    background: var(--bs-tertiary-bg);
    overflow-wrap: anywhere;
}
#builder-settings-comparison summary { line-height: 1.3; }
#builder-settings-comparison dd { grid-template-columns: minmax(0, 1fr); }
#builder-settings-comparison .btn { padding-inline: min(.75rem, 3cqi); }
@container site-options (max-width: 21rem) {
    .site-builder-overview .builder-tools-panel .builder-site-options > .card-body { padding-inline: 0; }
    #builder-site-settings .btn { padding-inline: 6px; }
    #builder-settings-comparison { padding-inline: 7px; }
}
@media (max-width: 480px) {
    .site-builder-overview details.builder-tools-panel { padding-inline: 5px; }
}
</style>
