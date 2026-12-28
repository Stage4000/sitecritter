<style>
    .site-builder-overview .publishing-hold {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: .85rem 1.1rem;
        margin-block: 1rem;
        padding: clamp(12px, 3vw, 18px);
        border: 1px solid var(--dash-edge);
        border-radius: .875rem;
        color: var(--dash-ink);
        background: var(--dash-surface);
        overflow-wrap: anywhere;
    }
    .publishing-hold .publishing-hold-copy { flex: 1 1 26rem; min-width: 0; max-width: 72ch; }
    .publishing-hold h2 {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: .25rem .55rem;
        margin: 0 0 .5rem;
        font-size: 1.1rem;
        font-weight: 700;
        line-height: 1.3;
    }
    .publishing-hold svg {
        background: var(--dash-warning-paper);
        color: var(--dash-warning-ink);
        flex: none;
        border-radius: .6rem;
        padding: 6px;
        width: 34px;
        height: 34px;
    }
    .publishing-hold .btn { min-height: 44px; max-width: 100%; white-space: normal; align-content: center; }
    @media (max-width: 480px) {
        .publishing-hold .btn { width: 100%; padding-inline: .4rem; }
    }
</style>
<section class="publishing-hold" id="publishing-setup" tabindex="-1" aria-labelledby="publishing-hold-heading">
    <div class="publishing-hold-copy">
        <h2 id="publishing-hold-heading">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="4" width="20" height="16" rx="3"/>
                <path d="M2 9h20M6 6.5h.1M9 6.5h.1M10 13v3M14 13v3"/>
            </svg>
            <span>Check publishing</span>
        </h2>
        <p class="mb-0">You can edit and preview pages. We can’t confirm what visitors see.
            Ask SiteCritter support to check service #<?= (int) $service['id'] ?>.</p>
    </div>
    <?php if ($directSiteVisit): ?>
    <a class="btn btn-outline-secondary" href="/services/<?= (int) $service['id'] ?>/builder/releases">Review releases</a>
    <?php endif; ?>
</section>
