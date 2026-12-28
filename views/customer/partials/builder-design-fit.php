<style>
    .page-designs .design-fit {
        display: grid;
        grid-template-columns: minmax(9rem, 1fr) minmax(0, 2fr);
        gap: 1.25rem;
        padding: 1.25rem;
        align-items: center;
        border: 1px solid var(--dash-edge);
        border-radius: 1rem;
        background: var(--dash-surface);
        overflow-wrap: anywhere;
    }
    .page-designs .design-fit[hidden] { display: none; }
    .design-fit-art {
        display: grid;
        place-items: center;
        background: var(--dash-next);
        padding: 1.25rem 12%;
        border-radius: .75rem;
    }
    .design-fit-art > span {
        width: 100%;
        aspect-ratio: 8 / 5;
        background: white var(--still) center top / cover no-repeat;
        border: 2px solid white;
        border-radius: .45rem;
        box-shadow: 0 4px 12px rgb(0 0 0 / 12%);
        transform: rotate(-3deg);
    }
    .design-fit-art strong {
        position: relative;
        margin-top: -.6rem;
        display: flex;
        gap: .35rem;
        align-items: center;
        padding: .4rem .75rem;
        background: var(--dash-surface);
        border: 1px solid var(--dash-edge);
        border-radius: .55rem;
        color: var(--dash-action);
        font-size: .875rem;
    }
    .design-fit-art svg { flex-shrink: 0; }
    .design-fit h3 { font-size: 1.125rem; font-weight: 700; margin: 0; }
    .design-fit p { color: var(--dash-muted); margin: .4rem 0 1rem; }
    .design-fit-fields, .design-fit-actions { display: flex; flex-wrap: wrap; gap: .75rem; }
    .design-fit label { flex: 1 1 11rem; min-width: 0; font-size: .875rem; font-weight: 650; }
    .design-fit select { min-height: 44px; border-radius: .7rem; margin-top: .35rem; text-overflow: ellipsis; }
    .design-fit-actions { margin-top: 1rem; }
    .page-designs .design-fit [data-mix-design] {
        color: var(--dash-on-action);
        background: var(--dash-action);
        border-color: transparent;
    }
    .page-designs .design-fit [data-mix-design]:enabled:hover { background: var(--dash-action-hover); }
    @container (max-width: 38rem) {
        .page-designs .design-fit { grid-template-columns: minmax(0,1fr); gap: .95rem; padding: .85rem; }
        .design-fit-art { padding-block: 1rem; }
        .design-fit-art > span { max-width: 12rem; }
        .design-fit-actions button { flex: 1 1 auto; }
    }
</style>
<section class="design-fit" hidden aria-labelledby="design-fit-title">
    <div class="design-fit-art" aria-hidden="true">
        <span></span>
        <strong>
            <svg width="16" height="16" fill="none" viewBox="0 0 16 16" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round"><path d="M8 2v12M2 8h12"/></svg>
            <span data-fit-type></span>
        </strong>
    </div>
    <div>
        <h3 id="design-fit-title">Combine two designs</h3>
        <p>Try a section from another design above your contact form. You can edit the text and layout before saving.</p>
        <div class="design-fit-fields">
            <label>
                Start with
                <select class="form-select" data-fit-start></select>
            </label>
            <label>
                <span data-fit-source></span>
                <select class="form-select" data-fit-extra></select>
            </label>
        </div>
        <div class="design-fit-actions">
            <a data-use-design hidden></a>
            <button type="button" data-mix-design="fit" hidden aria-haspopup="dialog">Preview mix</button>
            <button type="button" data-show-all-designs>Show all designs</button>
        </div>
    </div>
</section>
