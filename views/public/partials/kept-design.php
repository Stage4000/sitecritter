<?php
// Only catalog IDs travel in the tab. Never add them to a plan, form or order.
$keptSections = array_map(static fn (array $item): array => $item['sections'], \App\Services\BuilderPageDesigns::directory(true));
$keptInBuilder = ($template ?? '') === 'customer/builder-index';
$keptInDashboard = isset($dashboardDesignPath);
$designTitles = array_map(static fn (array $item): string => $item['title'], \App\Services\BuilderPageDesigns::directory());
?>
<style>
    .kept-design {
        display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .875rem; min-width: 0;
        margin-block: .75rem; padding: .75rem; border: 1px solid color-mix(in srgb, currentColor 24%, transparent);
        background: color-mix(in srgb, currentColor 4%, transparent); border-radius: .875rem;
        font-size: .875rem; text-align: start; overflow-wrap: anywhere;
    }
    .kept-design[hidden], #website-plans:has([value="custom"]:checked) .kept-design { display: none; }
    .kept-design[data-customized] [data-compare-kept], .kept-design button[hidden] { display: none; }
    .dashboard-designs .kept-design {
        margin: 0; gap: .875rem; border-color: var(--dash-edge); background: var(--dash-surface);
    }
    .dashboard-designs .kept-design img { width: min(100%, 9rem); }
    .dashboard-designs .kept-design .kept-actions {
        display: flex; flex-wrap: wrap; gap: .2rem .75rem; margin-top: .5rem;
    }
    .dashboard-designs .kept-design .kept-actions button { padding-inline: 0; }
    .dashboard-designs:has(.kept-design:not([hidden])) .dashboard-design-stills { display: none; }
    @container dashboard-home (min-width: 53em) {
        .dashboard-designs:not(.dashboard-designs-side) .kept-design { grid-area: 1 / 2 / 3; align-self: center; }
    }
    .kept-design img { width: min(6rem, 100%); height: auto; border-radius: .5rem; }
    /* These three covers also show the next section's heading, which may
       have moved or disappeared in a customized layout. Keep just the opening. */
    .kept-design[data-customized] img:is([src$="/start-rooms.webp"], [src$="/start-advisory.webp"], [src$="/start-materials.webp"]) {
        aspect-ratio: 2.15; object-fit: cover; object-position: center top;
    }
    .kept-design > div { flex: 1 1 10rem; min-width: 0; }
    .kept-design strong { display: block; font-size: 1rem; }
    .kept-design :is(button, a) { min-height: 44px; display: inline-flex; align-items: center; }
    .kept-design button {
        background: none; border: none; padding: .375rem; color: inherit;
        text-decoration: underline; text-underline-offset: .2em;
    }
    .kept-design :focus-visible { outline: 3px solid currentColor; outline-offset: 2px; }
    :is(.site-auth-plan, .site-catalog-plan) .kept-design {
        margin: .625rem 0 0; padding: .625rem 0 0; gap: .25rem .625rem;
        border: 0; border-top: 1px solid color-mix(in srgb, currentColor 24%, transparent);
        border-radius: 0; background: transparent;
    }
    :is(.site-auth-plan, .site-catalog-plan) .kept-design img { width: 4.5rem; }
    :is(.site-auth-plan, .site-catalog-plan) .kept-design > div { flex-basis: 7.5rem; }
    :is(.site-auth-plan, .site-catalog-plan) .kept-design button { padding-inline: 0; }
    .site-catalog-plan .catalog-checkout .kept-design {
        margin: 0 0 .75rem; padding: 0 0 .25rem; border-top: none;
        border-bottom: 1px solid var(--dash-edge);
    }
</style>
<aside class="kept-design" data-design-memory="sitecritter.start-design" aria-label="Design kept in this tab" hidden>
    <div>
        <?php if ($keptInBuilder || $keptInDashboard): ?>
            <span class="kept-kicker">Your pick for this tab</span>
        <?php endif; ?>
        <strong></strong>
        <?php if ($keptInBuilder || $keptInDashboard): ?>
            <span>Customize the layout, photos and text. Your first save creates a draft.</span>
            <div class="kept-actions">
                <a class="btn btn-primary" data-use-kept<?= $keptInDashboard ? ' data-create="' . e($dashboardDesignPath) . '"' : '' ?>>Start with this design</a>
                <?php if ($keptInBuilder): ?>
                    <button type="button" data-compare-kept aria-haspopup="dialog" hidden>Compare with another</button>
                <?php endif; ?>
                <button type="button" data-mix-design="kept" aria-haspopup="dialog" hidden>Review sections</button>
                <button type="button">Forget design</button>
            </div>
        <?php else: ?>
            Kept in this tab for your first page in Builder.
        <?php endif; ?>
    </div>
    <?php if (($template ?? '') === 'home'): ?>
        <a class="site-home-text-link" href="#page-designs">Change design</a>
    <?php endif; ?>
    <?php if (!$keptInBuilder && !$keptInDashboard): ?>
        <button type="button">Forget design</button>
    <?php endif; ?>
</aside>
<script>
(() => {
    const hint = document.currentScript.previousElementSibling;
    const titles = <?= json_encode($designTitles, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const sections = <?= json_encode($keptSections, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const current = hint.closest('.site-auth-plan')?.querySelector('[data-current-plan]');
    const use = hint.querySelector('[data-use-kept]');
    const thumbnail = new Image(800, 500);
    thumbnail.alt = '';

    function show(visible) {
        hint.hidden = !visible;
        if (!visible) {
            thumbnail.remove();
            use?.removeAttribute('href');
        }
        const blank = hint.closest('.site-builder-overview')?.querySelector('[data-start-blank]');
        if (blank) {
            blank.classList.toggle('btn-primary', !visible);
            blank.classList.toggle('btn-outline-secondary', visible);
            blank.textContent = visible ? 'Start from scratch' : 'Create your first page';
        }
    }

    function refresh() {
        show(false);
        if (current && !current.querySelector('[data-includes-builder="1"]')) return;
        let stored;
        try {
            stored = sessionStorage.getItem(hint.dataset.designMemory);
        } catch {
            return;
        }
        if (!stored || stored.length > 1100) return;
        const [key, selection, extra] = stored.split(':');
        if (extra !== undefined || !Object.hasOwn(titles, key)) return;
        const ids = selection?.split(',');
        if (ids && (selection.length > 1024 || ids.length < 2 || ids.length > <?= \App\Services\BuilderBlockStack::MAX_BLOCKS ?>
            || new Set(ids).size !== ids.length || !ids.every((id, i) => {
                const [design, role, rest] = id.split('.');
                return rest === undefined && Object.hasOwn(sections, design) && sections[design].includes(role)
                    && (role === 'hero') === (i === 0) && (role === 'form') === (i === ids.length - 1);
            }))) return;
        hint.toggleAttribute('data-customized', Boolean(ids));
        if (use) {
            // Reuse the current website's own create link. Never navigate to a stored URL.
            const card = [...document.querySelectorAll('[data-page-design]')].find(item => item.dataset.pageDesign === key);
            const link = card?.querySelector('[data-use-design]');
            if (!link && !use.dataset.create) return;
            const target = new URL(link?.href || use.dataset.create, location.origin);
            target.searchParams.set('design', key);
            target.hash = 'design';
            if (ids) target.searchParams.set('design_sections', selection);
            use.href = target.href;
            hint.querySelector('[data-mix-design]').hidden = !ids && !use.dataset.create;
        }
        hint.querySelector('strong').textContent = titles[key] + (ids ? ' · ' + ids.length + ' custom sections' : '');
        const cover = ids ? ids[0].split('.')[0] : key;
        thumbnail.src = '/assets/builder-demos/start-' + cover + '.webp';
        hint.prepend(thumbnail);
        show(true);
    }

    hint.querySelector('button:not([data-compare-kept], [data-mix-design])').addEventListener('click', () => {
        try {
            sessionStorage.removeItem(hint.dataset.designMemory);
        } catch {
            // Still dismiss this suggestion if storage permissions have changed.
        }
        show(false);
        const target = current || document.querySelector('#website-plans, [data-signup-choice], .site-builder-overview-header a.btn-primary, .dashboard-design-link');
        target?.focus({preventScroll: true});
    });
    current?.addEventListener('change', refresh);
    hint.addEventListener('change', refresh);
    window.addEventListener('pageshow', refresh);
    document.addEventListener('DOMContentLoaded', refresh);
})();
</script>
