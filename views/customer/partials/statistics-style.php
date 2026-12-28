<style>
/* Keep the same values in both explicit and device appearance modes. */
.stats {
    --stats-ink: #292329;
    --stats-muted: #605760;
    --stats-line: #d9cdd3;
    --stats-surface: #fff;
    --stats-wash: #f7f2f4;
    --stats-canvas: #fbf9fa;
    --stats-accent: #a51d2e;
    --stats-accent-soft: #fff0f1;
    --stats-on-accent: #fff;
    --stats-prior: #62556c;
    --stats-input: #fff;
    --stats-input-edge: #817680;
    --stats-warning: #fff8e8;
    --stats-warning-ink: #472d12;
    --stats-warning-edge: #976025;
    --stats-help: var(--stats-ink);
    --stats-gap: clamp(.75rem, 1.3vw, 1.25rem);
    max-width: 1180px;
    margin: 0 auto;
    padding: 1rem clamp(12px,2vw,20px) 3rem;
    background: var(--stats-canvas);
    color: var(--stats-ink);
    line-height: 1.48;
    overflow-wrap: anywhere;
    container: statistics / inline-size;
}
:root[data-bs-theme="dark"] .stats {
    --stats-ink: #f6f1f3; --stats-muted: #d1c5cd; --stats-line: #6e606a;
    --stats-surface: #29252b; --stats-wash: #302a31; --stats-canvas: #1b181c;
    --stats-accent: #ff9baa; --stats-accent-soft: #3c282f; --stats-prior: #c8b4d1;
    --stats-input: #221e23; --stats-input-edge: #a498a2; --stats-on-accent: #32151d;
    --stats-warning: #392a19; --stats-warning-ink: #ffe3b4; --stats-warning-edge: #c7904e;
    --stats-help: var(--stats-muted);
    color-scheme: dark;
}
@media (prefers-color-scheme: dark) {
    :root:not([data-bs-theme]) .stats {
        --stats-ink: #f6f1f3; --stats-muted: #d1c5cd; --stats-line: #6e606a;
        --stats-surface: #29252b; --stats-wash: #302a31; --stats-canvas: #1b181c;
        --stats-accent: #ff9baa; --stats-accent-soft: #3c282f; --stats-prior: #c8b4d1;
        --stats-input: #221e23; --stats-input-edge: #a498a2; --stats-on-accent: #32151d;
        --stats-warning: #392a19; --stats-warning-ink: #ffe3b4; --stats-warning-edge: #c7904e;
        --stats-help: var(--stats-muted);
        color-scheme: dark;
    }
}
.stats * { box-sizing: border-box; }
.stats :is(a,input,select,button,summary):focus-visible { outline: 3px solid var(--stats-accent); outline-offset: 3px; }
.stats :is(a,summary) {
    color: var(--stats-accent);
    min-height: 44px;
    text-underline-offset: .2em;
    display: inline-flex;
    align-items: center;
}
.stats :is(button,summary,select) { cursor: pointer; }
.stats :is(button,a,summary) { font-weight: 650; }
.stats :is(p,h1,h2,h3,dl,dd) { margin: 0; }
.stats h2 { font-size: 1.15rem; font-weight: 720; letter-spacing: -.02em; line-height: 1.28; }
.stats p,.stats .stats-note,.stats caption { color: var(--stats-muted); font-size: .9rem; }
.stats :is(input,select,button) {
    font: inherit;
    min-height: 44px;
    padding: .55rem .65rem;
    background: var(--stats-input);
    border: 1px solid var(--stats-input-edge);
    border-radius: .6rem;
    color: var(--stats-ink);
    min-width: 0;
    max-width: 100%;
}
.stats :is(input,select) { width: 100%; }
.stats input[type="date"] { padding-inline: .4rem; }
.stats input[type="date"]::-webkit-date-and-time-value { text-align: start; }
.stats .site-navigation {
    --site-link-ink: var(--stats-accent);
    --site-link-paper: var(--stats-surface);
    --site-link-current: var(--stats-accent-soft);
    --dash-muted: var(--stats-muted);
    --dash-subtle: var(--stats-wash);
}
@media (min-width: 768px) {
    .stats .site-navigation .site-navigation-wide {
        display: grid;
        grid-template-columns: repeat(auto-fit,minmax(min(100%,14rem),1fr));
        gap: .5rem;
    }
    .stats .site-navigation-group { min-width: 0; }
    .stats .site-navigation .site-navigation-group-links { flex-direction: row; flex-wrap: wrap; gap: 0; }
    .stats .site-navigation .site-link { width: auto; padding: .35rem .55rem; font-size: .86rem; }
}
.stats-head,.stats-heading,.stats-periods,.stats-state-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: .3rem .85rem;
}
.stats-head { justify-content: space-between; margin-top: .8rem; }
.stats-heading { gap: .75rem; min-width: 0; flex-wrap: nowrap; }
.stats-heading > div { min-width: 0; }
.stats-symbol {
    flex: none;
    width: 3rem;
    height: 3rem;
    background: var(--stats-accent-soft);
    border-radius: .9rem;
    padding: .6rem;
    color: var(--stats-accent);
}
.stats .stats-head h1 { font-size: clamp(1.8rem,3vw,2.55rem); font-weight: 765; letter-spacing: -.05em; line-height: 1.08; }
.stats .stats-head a { font-size: .9rem; }
.stats .stats-sub { margin-top: .15rem; }
.stats .stats-warning {
    margin-top: .8rem;
    padding: .65rem .9rem;
    border: 1px solid var(--stats-warning-edge);
    border-radius: .65rem;
    color: var(--stats-warning-ink);
    background: var(--stats-warning);
}
.stats .stats-window {
    margin: var(--stats-gap) 0;
    border-block: 1px solid var(--stats-line);
    padding-block: .65rem;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .4rem 1rem;
}
.stats-dates { flex: 1 1 20rem; min-width: 0; }
.stats-dates strong { display: block; font-size: 1.12rem; color: var(--stats-ink); font-weight: 750; }
.stats-dates span { display: block; font-size: .84rem; margin-top: .15rem; }
.stats-periods { gap: .15rem .8rem; font-size: .85rem; }
.stats-periods span { color: var(--stats-muted); }
.stats-periods a { gap: .45rem; }
.stats .stats-toggle,.stats .stats-periods a {
    text-decoration: none;
    border-radius: .6rem;
    padding: .4rem .65rem;
    border: 1px solid var(--stats-line);
    background: var(--stats-surface);
    color: var(--stats-accent);
    font-weight: 650;
}
.stats .stats-toggle { border-color: var(--stats-accent); }
.stats .stats-toggle[aria-expanded=true],.stats .stats-toggle:hover,.stats .stats-periods a:hover { background: var(--stats-accent-soft); }
.stats .stats-filters {
    display: flex;
    flex: 1 0 100%;
    min-width: 0;
    gap: .75rem;
    flex-wrap: wrap;
    align-items: end;
    padding: .8rem;
    border: 1px solid var(--stats-line);
    background: var(--stats-wash);
    border-radius: .8rem;
}
.stats .stats-filters[hidden],.stats .stats-custom-dates[hidden],.stats [hidden] { display: none !important; }
.stats .stats-filters label {
    display: flex;
    flex: 1 1 10rem;
    min-width: 0;
    flex-direction: column;
    gap: .35rem;
    font-size: .88rem;
    color: var(--stats-ink);
    font-weight: 650;
}
.stats .stats-filters label:first-child { flex-basis: 14rem; }
.stats .stats-custom-dates { display: flex; flex: 2 1 21rem; min-width: 0; gap: .75rem; flex-wrap: wrap; }
.stats .stats-custom-dates label:first-child { flex-basis: 10rem; }
.stats .stats-filters button {
    background: var(--stats-accent);
    color: var(--stats-on-accent);
    border-color: var(--stats-accent);
    font-weight: 720;
    font-size: .9rem;
    padding-inline: 1rem;
}
.stats .stats-filters button:hover { text-decoration: underline; text-underline-offset: .24em; }
.stats .stats-state {
    margin-block: var(--stats-gap);
    border: 1px solid var(--stats-line);
    border-inline-start: .28rem solid var(--stats-accent);
    background: var(--stats-accent-soft);
    padding: 1rem 1.15rem;
    border-radius: .85rem;
}
.stats .stats-state p { margin-top: .25rem; color: var(--stats-ink); }
.stats .stats-state--illustrated { display: grid; grid-template-columns: minmax(0,1fr) minmax(10rem,16rem); align-items: center; gap: 1rem; }
.stats .stats-state-copy { min-width: 0; }
.stats .stats-state-scene { margin: 0; }
.stats .stats-state-scene img { display: block; width: 100%; height: auto; }
.stats .stats-complete { background: transparent; padding: 0; border: 0; }
.stats .stats-complete > div { display: flex; align-items: baseline; flex-wrap: wrap; gap: .25rem .85rem; }
.stats .stats-complete h2 { font-size: 1rem; }
.stats .stats-complete p { color: var(--stats-muted); margin: 0; font-size: .85rem; }
.stats .stats-complete #statistics-coverage { color: var(--stats-accent); }
.stats .stats-grid,.stats .stats-cards { display: grid; grid-template-columns: minmax(0,1.6fr) minmax(0,1fr); gap: var(--stats-gap); }
.stats .stats-cards { grid-template-columns: repeat(2,minmax(0,1fr)); }
.stats .stats-cards--peak { grid-template-columns: repeat(3,minmax(0,1fr)); }
.stats .stats-card {
    background: var(--stats-surface);
    border: 1px solid var(--stats-line);
    border-radius: .95rem;
    min-width: 0;
    padding: clamp(14px,1.5vw,22px);
    box-shadow: 0 4px 16px #38222c08;
    font-variant-numeric: tabular-nums;
}
.stats .stats-card > p { margin-top: .45rem; }
.stats .stats-cards h2 { font-size: .95rem; font-weight: 665; letter-spacing: -.005em; }
.stats .stats-cards .stats-value,.stats .stats-peak strong {
    display: block;
    color: var(--stats-ink);
    font-size: clamp(1.9rem,3vw,2.55rem);
    line-height: 1.14;
    font-weight: 770;
    margin-block: .4rem;
    letter-spacing: -.045em;
}
.stats .stats-cards p { font-size: .84rem; }
.stats .stats-cards article { position: relative; border-top: .24rem solid var(--stats-accent); }
.stats .stats-cards article:first-child { border-top-color: var(--stats-prior); }
.stats .stats-cards .stats-peak { background: var(--stats-accent-soft); }
.stats .stats-peak strong { font-size: clamp(1.55rem,2.5vw,2.1rem); }
.stats .stats-peak a { font-size: .9rem; }
.stats .stats-peak small { display: block; font-size: .85rem; }
.stats .stats-caption { display: flex; align-items: center; gap: .2rem 1rem; flex-wrap: wrap; margin-block: .45rem .7rem; }
.stats .stats-caption p { flex: 1 1 24rem; font-size: .84rem; }
.stats .stats-caption a { font-size: .87rem; }
.stats .stats-chart,.stats .stats-estimate-chart {
    display: flex;
    align-items: end;
    height: 172px;
    margin: .65rem 0 .25rem;
    border-bottom: 1px solid var(--stats-line);
}
.stats .stats-estimate-chart { height: 140px; }
.stats :is(.stats-day,.stats-estimate-day) {
    flex: 1;
    min-width: 0;
    height: 100%;
    display: flex;
    align-items: end;
    justify-content: center;
    position: relative;
}
.stats :is(.stats-bar,.stats-estimate-bar) {
    background: var(--stats-accent);
    min-height: 3px;
    border-radius: 5px 5px 0 0;
}
.stats .stats-chart-prior .stats-bar { background: var(--stats-prior); }
.stats :is(.stats-zero,.stats-estimate-zero) { border-top: 2px solid currentColor; }
.stats .stats-missing {
    height: 100%;
    border: 1px dashed var(--stats-muted);
    background: repeating-linear-gradient(135deg,var(--stats-wash),var(--stats-wash) 6px,var(--stats-line) 6px,var(--stats-line) 7px);
}
.stats .stats-estimate-missing { height: 100%; border: 1px dashed currentColor; }
.stats :is(.stats-day,.stats-estimate-day) > div { width: min(78%,5rem); }
.stats .stats-chart-label { font-weight: 720; margin-top: 1rem; }
.stats .stats-range { display: flex; justify-content: space-between; font-size: .8rem; color: var(--stats-muted); }
.stats .stats-ticks { display: none; }
@container report (min-width: 16rem) {
    .stats .stats-chart-wrap.is-interactive .stats-ticks {
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: minmax(0,1fr);
        color: var(--stats-muted);
        font-size: .78rem;
        text-align: center;
        margin-top: .15rem;
    }
    .stats .stats-chart-wrap.is-interactive .stats-ticks + .stats-range { display: none; }
}
@container report (max-width: 22rem) {
    .stats .stats-ticks small { display: block; color: var(--stats-ink); }
}
.stats .stats-ticks small { font-size: inherit; }
.stats .stats-empty-chart {
    margin-top: 1rem;
    background: var(--stats-wash);
    padding: 1rem;
    border-radius: .75rem;
    color: var(--stats-ink);
}
.stats .stats-empty-chart p { color: var(--stats-help); }
.stats :is(.stats-estimate-card, .stats-weekdays) { margin-top: var(--stats-gap); }
.stats .stats-method { margin-top: 1rem; border-top: 1px solid var(--stats-line); padding-top: .8rem; }
.stats .stats-method p { margin-block: .5rem; }
.stats .stats-chart-wrap { display: grid; grid-template-columns: minmax(0,1fr); }
.stats .stats-legend {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .4rem .75rem;
    margin-top: .75rem;
    font-size: .8rem;
    color: var(--stats-muted);
}
.stats .stats-day-controls {
    display: grid;
    grid-template-columns: auto minmax(0,1fr) auto;
    align-items: center;
    gap: .5rem;
    width: min(100%,17rem);
}
.stats .stats-legend b { display: inline-flex; align-items: center; gap: .4rem; color: var(--stats-ink); font-weight: 650; }
.stats .stats-legend b::before { content: ""; width: .75rem; height: .75rem; background: var(--stats-accent); border-radius: .2rem; }
.stats .stats-legend b + b::before { background: var(--stats-prior); }
.stats .stats-legend span { margin-inline-start: auto; }
.stats .stats-day-controls button { width: max(44px,2.75rem); height: max(44px,2.75rem); padding: 0; border-radius: 50%; line-height: 1; font-size: 1.1rem; color: var(--stats-accent); }
.stats .stats-day-controls button[aria-disabled=true] { color: var(--stats-muted); border-color: var(--stats-line); cursor: default; }
.stats .stats-day-controls select { font-size: .9rem; font-weight: 650; }
.stats .stats-day-controls button[aria-disabled=false]:hover { background: var(--stats-accent-soft); }
.stats .stats-inspection {
    font-size: .84rem;
    margin-top: .65rem;
    background: var(--stats-wash);
    border-radius: .75rem;
    padding: .8rem;
}
.stats .stats-inspection dl { display: flex; gap: .55rem 1rem; flex-wrap: wrap; }
.stats .stats-inspection dl div { flex: 1 1 auto; }
.stats .stats-inspection dt { color: var(--stats-muted); font-weight: 560; }
.stats .stats-inspection dd { font-size: 1.18rem; font-weight: 740; }
.stats .stats-inspection p { margin: .45rem 0 0; font-size: .84rem; }
.stats .stats-day-help > a { font-size: .88rem; }
.stats .stats-chart-wrap.is-interactive .stats-chart:not(.stats-chart-prior) .stats-day { cursor: pointer; }
.stats .stats-chart-wrap.is-interactive .stats-chart:not(.stats-chart-prior) {
    background: linear-gradient(to bottom,transparent calc(50% - .5px),var(--stats-line) calc(50% - .5px),var(--stats-line) calc(50% + .5px),transparent 0);
    border-block-start: 1px solid var(--stats-line);
}
.stats .stats-chart-wrap.is-interactive .stats-chart:not(.stats-chart-prior) .stats-day:hover::before,
.stats .stats-chart-wrap.is-interactive .stats-day.is-inspected::before {
    position: absolute;
    content: "";
    inset: 0;
    border-radius: .4rem .4rem 0 0;
    background: var(--stats-accent-soft);
    z-index: -1;
}
.stats .stats-chart-wrap.is-interactive .stats-day { isolation: isolate; }
.stats .stats-chart-wrap.is-interactive .stats-day.is-inspected { box-shadow: 0 3px var(--stats-ink); }
.stats .stats-chart-wrap.is-interactive .stats-day.is-inspected::after {
    content: "";
    position: absolute;
    width: min(.45rem,100%);
    aspect-ratio: 1;
    background: var(--stats-ink);
    top: -.48rem;
    border-radius: 50%;
    left: 50%;
    transform: translateX(-50%);
}
.stats .stats-chart-wrap.is-paired .stats-chart { grid-area: 1 / 1; }
.stats .stats-chart-wrap.is-paired .stats-chart-label,.stats .stats-chart-wrap.is-paired .stats-prior-range { display: none; }
.stats .stats-chart-wrap.is-paired .stats-chart-prior { pointer-events: none; border-block-start: 1px solid transparent; }
.stats .stats-chart-wrap.is-paired .stats-day { display: grid; grid-template: 100% / repeat(2,minmax(0,1fr)); column-gap: 4%; }
.stats .stats-chart-wrap.is-paired .stats-chart-prior .stats-day > div { grid-column: 2; justify-self: start; }
.stats .stats-chart-wrap.is-paired .stats-day > div { justify-self: end; width: min(88%,2.5rem); }
.stats .stats-exports { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,15rem),1fr)); gap: .5rem 1rem; }
.stats .stats-exports a { font-size: .87rem; }
.stats .stats-exports span { display: block; font-size: .82rem; }
.stats .stats-card details { border-top: 1px solid var(--stats-line); margin-top: .8rem; padding-top: .3rem; }
.stats .stats-card :is(details,summary) { min-width: 0; }
.stats .stats-card { container: report / inline-size; }
.stats details > summary { display: flex; gap: .65rem; font-size: .92rem; }
.stats details > summary::before { content: ""; flex: none; width: .48rem; height: .48rem; border: solid currentColor; border-width: 0 2px 2px 0; transform: rotate(-45deg); }
.stats details[open] > summary::before { transform: rotate(45deg); }
.stats details > summary::-webkit-details-marker { display: none; }
.stats .site-navigation summary::before { content: none; }
.stats table { width: 100%; border-collapse: collapse; font-size: .86rem; font-variant-numeric: tabular-nums; table-layout: fixed; }
.stats :is(td,th) { text-align: left; padding: .65rem .4rem; border-bottom: 1px solid var(--stats-line); vertical-align: top; }
.stats th:first-child { width: 40%; }
.stats th:last-child { width: 26%; }
.stats :is(td,th):last-child { text-align: right; }
.stats th .stats-note { display: inline-block; font-size: .78rem; font-weight: 500; }
.stats caption { text-align: left; font-size: .82rem; }
@container report (max-width: 24rem) {
    .stats :is(table,tbody,caption) { display: block; }
    .stats thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    .stats tbody tr { display: grid; gap: .45rem; grid-template-columns: repeat(auto-fit,minmax(min(100%,7rem),1fr)); padding-block: .8rem; border-bottom: 1px solid var(--stats-line); }
    .stats tbody tr :is(td,th) { display: block; text-align: left; width: auto; padding: 0; border: 0; }
    .stats tbody th { grid-column: 1/-1; }
    .stats tbody tr th:first-child { width: auto; }
    .stats td::before { content: attr(data-metric); display: block; font-size: .81rem; font-weight: 600; color: var(--stats-muted); }
}
@container report (max-width: 15rem) {
    .stats .stats-day-controls { grid-template-columns: 1fr 1fr; width: 100%; }
    .stats .stats-day-controls select { grid-column: 1/-1; grid-row: 1; }
    .stats .stats-day-controls button:last-child { justify-self: end; }
}
@container statistics (max-width: 53rem) {
    .stats .stats-grid { grid-template-columns: minmax(0,1fr); }
    .stats .stats-cards--peak { grid-template-columns: repeat(2,minmax(0,1fr)); }
    .stats .stats-peak { grid-column: 1/-1; }
    .stats .stats-cards .stats-peak { display: flex; flex-wrap: wrap; gap: .2rem 1rem; align-items: baseline; }
    .stats .stats-peak strong { font-size: 1.3rem; margin: 0; }
    .stats .stats-peak small { font-size: .9rem; }
}
@container statistics (max-width: 38rem) {
    .stats .stats-state--illustrated { grid-template-columns: minmax(0,1fr); }
    .stats .stats-state-scene { max-width: 12rem; justify-self: center; }
    .stats .stats-filters button { width: 100%; }
    .stats .stats-periods { gap: .4rem; }
    .stats .stats-periods span { order: 1; }
    .stats .stats-head { gap: .25rem; }
}
@container statistics (max-width: 20rem) {
    .stats .stats-cards { grid-template-columns: minmax(0,1fr); }
    .stats .stats-symbol { display: none; }
    .stats .stats-state,.stats .stats-filters { padding: .65rem; }
}
@media (forced-colors: active) {
    .stats :is(.stats-bar,.stats-estimate-bar),.stats .stats-legend b::before { background: CanvasText; forced-color-adjust: none; }
    .stats .stats-chart-prior .stats-bar,.stats .stats-legend b + b::before { background: Highlight; }
    .stats .stats-chart-wrap .stats-day.is-inspected { outline: 2px solid CanvasText; }
}
.stats .stats-page { display: flex; flex-wrap: wrap; gap: .3rem 1rem; }
.stats .stats-page strong { font-variant-numeric: tabular-nums; color: var(--stats-accent); }
.stats .stats-custom-site { margin-top: 1rem; }
.stats .stats-custom-site p { margin-top: .5rem; }
.stats .stats-custom-site a { font-size: .88rem; }
.stats .stats-filters .stats-filter-hint { flex-basis: 100%; font-size: .85rem; }
.stats .stats-card #statistics-inspect-hint { font-size: .83rem; margin-top: .4rem; }
.stats .stats-card:has(.stats-chart-wrap.is-paired) .stats-chart-description { display: none; }

.stats .stats-page-ranking{list-style:none;counter-reset:rank;margin:1rem 0;padding:0}
.stats .stats-page-ranking li{counter-increment:rank;position:relative;padding:0 0 .9rem 2rem;margin:0 0 .9rem;border-bottom:1px solid var(--stats-line)}
.stats .stats-page-ranking li::before{content:counter(rank, decimal-leading-zero);position:absolute;inset-inline-start:0;inset-block-start:0;color:var(--stats-muted);font-size:.8rem;font-weight:750;font-variant-numeric:tabular-nums}
.stats .stats-page-ranking .stats-page{align-items:baseline;min-width:0}
.stats .stats-page-ranking .stats-page strong{margin-inline-start:auto}
.stats .stats-page-track,.stats .stats-coverage-track{display:flex;overflow:hidden;block-size:.5rem;border-radius:99px;background:var(--stats-wash);margin-block-start:.55rem}
.stats .stats-page-fill{display:block;background:var(--stats-accent);border-radius:99px}
.stats .stats-coverage-track{block-size:1rem;margin-block:.75rem 1rem}
.stats .stats-coverage-track span{display:block;min-inline-size:0}
.stats .stats-coverage-listed{background:var(--stats-accent)}
.stats .stats-coverage-other{background:var(--stats-prior)}
.stats .stats-coverage-unassigned{background:var(--stats-line)}
.stats .stats-coverage-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,9rem),1fr));gap:.7rem;margin:0}
.stats .stats-coverage-list div{padding:.75rem;border:1px solid var(--stats-line);border-radius:.65rem;min-width:0}
.stats .stats-coverage-list dt{font-size:.8rem;line-height:1.35;color:var(--stats-muted)}
.stats .stats-coverage-list dd{margin:.35rem 0 0;font-size:1.2rem;font-weight:750;font-variant-numeric:tabular-nums}
.stats .stats-coverage-card{margin-top:1.2rem;padding:1.2rem}
.stats .stats-coverage-card > summary{font-weight:700}
@media(max-width:540px){.stats .stats-coverage-list{grid-template-columns:1fr}}

.stats .stats-grid { align-items: start; }
.stats .stats-related { min-width: 0; }
.stats .stats-chart-head,.stats .stats-day-help,.stats .stats-reading {
    display: flex;
    gap: .6rem 1rem;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
}
.stats .stats-chart-head p { margin-top: .25rem; }
.stats .stats-chart-wrap.is-interactive .stats-chart-label:first-child { display: none; }
.stats .stats-chart-wrap.is-interactive { margin-top: .25rem; }
.stats .stats-day-help { gap: 0 1rem; }
.stats .stats-day-help p { flex: 1 1 13rem; }
.stats .stats-day-help a { text-decoration: underline; text-underline-offset: .2em; }
.stats .stats-spark { width: 36%; max-width: 7rem; color: var(--stats-accent); }
.stats .stats-cards article:first-child .stats-spark { color: var(--stats-prior); }
.stats .stats-cards .stats-reading { flex-wrap: nowrap; }
.stats .stats-cards .stats-reading .stats-value { min-width: 0; }
@container report (max-width: 14rem) {
    .stats .stats-spark { display: none; }
}
@container statistics (min-width: 20.01rem) and (max-width: 30rem) {
    .stats .stats-cards article:not(.stats-peak) { display: grid; grid-row: span 3; grid-template-rows: subgrid; row-gap: 0; }
}
.stats .stats-weekdays:focus-visible { outline: 3px solid var(--stats-accent); outline-offset: 3px; }
.stats .stats-weekday-key {
    display: flex;
    flex-wrap: wrap;
    gap: .25rem 1rem;
    margin-block: .7rem .5rem;
    font-size: .82rem;
}
.stats .stats-weekday-key b { display: inline-flex; align-items: center; gap: .375rem; }
.stats .stats-weekday-key b::before {
    content: "";
    width: 1rem;
    height: .5rem;
    background: var(--stats-accent);
    border-radius: 1rem;
}
.stats .stats-weekday-key b + b::before {
    height: .25rem;
    background: var(--stats-prior);
}
.stats .stats-weekdays details { margin: 0; padding: 0; }
.stats .stats-weekdays summary {
    display: grid;
    grid-template-columns: auto 6.4rem minmax(0, 1fr);
    align-items: center;
    padding: .5rem .25rem;
    gap: .35rem .6rem;
    color: var(--stats-ink);
    scroll-margin-top: 5rem;
}
.stats .stats-weekdays summary::before { color: var(--stats-accent); }
.stats .stats-weekdays summary:hover, .stats .stats-weekdays details[open] summary {
    background: var(--stats-accent-soft);
}
.stats .stats-weekday-chart { display: grid; gap: .15rem; }
.stats .stats-weekday-series {
    display: grid;
    grid-template-columns: minmax(0, 1fr) min(75%, var(--weekday-width));
    align-items: center;
    gap: .15rem .6rem;
    text-align: end;
    line-height: 1.3;
    color: var(--stats-accent);
}
.stats .stats-weekday-track {
    height: .5rem;
    background: var(--stats-wash);
    border-radius: 1rem;
}
.stats .stats-weekday-track span { display: block; height: 100%; background: currentColor; border-radius: inherit; }
.stats .stats-weekday-series + .stats-weekday-series { font-weight: 550; color: var(--stats-prior); }
.stats .stats-weekday-series + .stats-weekday-series .stats-weekday-track { height: .25rem; }
.stats .stats-weekday-dates { padding: .875rem .6rem .45rem; background: var(--stats-wash); }
.stats .stats-weekday-dates p { font-size: .85rem; }
.stats .stats-weekday-dates strong { color: var(--stats-ink); }
.stats .stats-weekday-dates ul { list-style: none; margin: .3rem 0; padding: 0; }
.stats .stats-weekday-dates li {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 0 .6rem;
    min-height: 2rem;
    font-size: .9rem;
}
@container report (max-width: 17rem) {
    .stats .stats-weekdays summary { grid-template-columns: auto minmax(0, 1fr); }
    .stats .stats-weekday-chart { grid-column: 1 / -1; }
}
@media (forced-colors: active) {
    .stats .stats-weekday-key b::before, .stats .stats-weekday-track span { background: CanvasText; forced-color-adjust: none; }
    .stats .stats-weekday-key b + b::before,
    .stats .stats-weekday-series + .stats-weekday-series .stats-weekday-track span { background: Highlight; }
}
</style>
