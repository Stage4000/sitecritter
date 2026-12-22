<style>
    #builder-support-widget {
        --widget-ink: var(--dash-ink, var(--bs-body-color, #242126));
        --widget-paper: var(--dash-surface, var(--bs-body-bg, white));
        --widget-edge: var(--dash-edge, var(--bs-border-color, #d8d3da));
        --widget-secondary: var(--dash-muted, color-mix(in srgb, var(--widget-ink) 75%, var(--widget-paper)));
        --widget-accent: var(--dash-action, #b42332);
        --widget-on-accent: var(--dash-on-action, white);
        container: widget / inline-size;
        min-width: 0;
        border: 1px solid var(--widget-edge);
        border-radius: 1rem;
        background: var(--widget-paper);
        color: var(--widget-ink);
        overflow-wrap: anywhere;
        line-height: 1.5;
    }
    :root[data-bs-theme="dark"] #builder-support-widget {
        --widget-accent: var(--dash-action, #ff9ba8);
        --widget-on-accent: var(--dash-on-action, #32151d);
    }
    #builder-support-widget [hidden] { display: none !important; }
    #builder-support-widget > header,
    #builder-support-widget .visitor-grid {
        display: grid;
        align-items: center;
        gap: .875rem;
        grid-template-columns: minmax(0, 1fr);
        padding: clamp(1rem, 3cqi, 1.6rem);
    }
    #builder-support-widget h2 {
        font-size: 1.2rem;
        font-weight: 700;
        margin: 0 0 .25rem;
        color: var(--widget-ink);
    }
    #builder-support-widget p {
        margin: 0;
        color: var(--widget-secondary);
        font-size: .9rem;
    }
    #builder-support-widget a {
        color: var(--widget-accent);
        font-size: .875rem;
        font-weight: 650;
        text-underline-offset: .18em;
    }
    #builder-support-widget .visitor-grid {
        border-top: 1px solid var(--widget-edge);
        align-items: stretch;
    }
    #builder-support-widget .visitor-preview {
        background: color-mix(in srgb, var(--widget-accent) 5%, var(--widget-paper));
        border-radius: .75rem;
        padding: 1rem;
        display: grid;
        align-content: center;
        justify-items: center;
        gap: .4rem;
        text-align: center;
        min-width: 0;
    }
    #builder-support-widget .visitor-scene { width: min(100%, 15rem); height: auto; }
    #builder-support-widget:not([data-preview="enabled"]) .visitor-launcher { display: none; }
    #builder-support-widget #builder-support-origin { font-size: .825rem; font-weight: 600; }
    #builder-support-widget #builder-support-detail { max-width: 41ch; }
    #builder-support-widget form { min-width: 0; display: grid; align-content: center; gap: .875rem; }
    #builder-support-widget form > * { min-width: 0; }
    #builder-support-widget .visitor-saved {
        display: flex;
        align-items: baseline;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: .25rem .75rem;
        border-bottom: 1px solid var(--widget-edge);
        padding-bottom: .75rem;
        font-size: .9rem;
    }
    #builder-support-widget .visitor-saved span { color: var(--widget-secondary); }
    #builder-support-widget label { font-size: .9rem; font-weight: 650; }
    #builder-support-widget :is(input, select) {
        color: var(--widget-ink);
        background-color: var(--widget-paper);
        border: 1px solid var(--widget-edge);
        border-radius: .55rem;
        width: 100%;
        min-height: 44px;
        font-size: 1rem;
        text-overflow: ellipsis;
        margin-block: .25rem;
    }
    #builder-support-widget #builder-support-note { font-size: .825rem; }
    #builder-support-widget #builder-support-status {
        border-inline-start: 3px solid var(--widget-edge);
        padding-inline-start: .7rem;
    }
    #builder-support-widget #builder-support-status[role="alert"] {
        border-color: var(--widget-accent);
        color: var(--widget-ink);
        font-weight: 600;
    }
    #builder-support-widget .visitor-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
    #builder-support-widget button {
        font: inherit;
        font-size: .875rem;
        font-weight: 600;
        border-radius: .55rem;
        min-height: 44px;
        margin: 0;
        padding: .5rem .85rem;
        background: var(--widget-paper);
        border: 1px solid var(--widget-edge);
        color: var(--widget-ink);
        cursor: pointer;
    }
    #builder-support-widget button[type="submit"] {
        background: var(--widget-accent);
        color: var(--widget-on-accent);
        border-color: transparent;
    }
    #builder-support-widget button:disabled { opacity: .65; cursor: wait; }
    #builder-support-widget button:enabled:hover { border-color: currentColor; text-decoration: underline; }
    #builder-support-widget :focus-visible { outline: 3px solid var(--widget-accent); outline-offset: 3px; }
    @container widget (min-width: 44rem) {
        #builder-support-widget > header { grid-template-columns: 1fr minmax(12rem, auto); }
        #builder-support-widget .visitor-grid { gap: 1.6rem; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }
    }
    @container widget (max-width: 27rem) {
        #builder-support-widget .visitor-scene { width: min(100%, 10rem); }
        #builder-support-widget button { width: 100%; }
    }
</style>
