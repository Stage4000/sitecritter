<?php
// Only catalog IDs travel in the tab. Never add them to a plan, form or order.
$keptDirectory = \App\Services\BuilderPageDesigns::directory();
$keptChoices = \App\Services\BuilderPageDesigns::choices();
$keptCovers = [];
foreach (array_keys($keptDirectory) as $keptKey) {
    $keptCovers[$keptKey] = $keptChoices[$keptKey . '.hero']['image_url'] ?? '';
}
$keptInBuilder = ($template ?? '') === 'customer/builder-index';
$keptInDashboard = isset($dashboardDesignPath);
$keptSample = !$keptInBuilder && !$keptInDashboard;
$designTitles = array_map(static fn (array $item): string => $item['title'], $keptDirectory);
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
    .kept-design img.kept-photo {
        object-fit: cover; aspect-ratio: 1.8; border-bottom: .3rem solid var(--kept-color);
    }
    .kept-design .kept-style {
        display: flex; align-items: center; gap: .4em; font-size: .8125rem; font-weight: 600;
        margin-top: .15rem;
    }
    .kept-design:not(.kept-sample) .kept-style { margin-bottom: .5rem; }
    .kept-design .kept-style::before {
        content: ""; width: .8em; height: .8em; flex: none; border-radius: 50%;
        background: var(--kept-color); border: 1px solid color-mix(in srgb, currentColor 30%, transparent);
    }
    .kept-design :is(button, a) { min-height: 44px; display: inline-flex; align-items: center; }
    .kept-design button {
        background: none; border: none; padding: .375rem; color: inherit;
        text-decoration: underline; text-underline-offset: .2em;
    }
    .kept-design :focus-visible { outline: 3px solid currentColor; outline-offset: 2px; }
    <?php if ($keptSample): ?>
    .kept-sample {
        --pick-accent: var(--auth-accent, var(--dash-action, var(--home-accent, currentColor)));
        --pick-line: color-mix(in srgb, currentColor 18%, transparent);
        padding: .875rem 1rem; gap: .25rem 1rem; container: kept-sample / inline-size;
    }
    .kept-sample .kept-intro {
        position: relative; display: grid; grid-template-columns: clamp(6rem, 23%, 10.5rem) minmax(0, 1fr) auto;
        align-items: center; gap: .125rem 1rem;
    }
    .kept-sample .kept-cover {
        box-sizing: border-box; width: 100%; border-radius: .625rem;
        box-shadow: 0 3px 10px rgb(25 15 22 / .1); background: #faf9fb;
        border: 1px solid var(--pick-line); overflow: hidden;
    }
    .kept-sample .kept-cover::before {
        content: ""; display: block; height: .75rem;
        background: radial-gradient(circle, #a7a0a8 1.5px, transparent 2px) left center / .45rem 100% repeat-x;
        margin-left: .375rem; width: 1.35rem;
    }
    .kept-sample .kept-cover img { display: block; width: 100%; border-radius: 0; }
    .kept-sample .kept-caption { min-width: 0; }
    .kept-sample .kept-caption small {
        display: block; font-size: .79rem; line-height: 1.4; font-weight: 600; margin-bottom: .15rem;
    }
    .kept-sample strong { line-height: 1.3; letter-spacing: -.018em; }
    .kept-sample strong span { display: inline-block; max-width: 100%; font-size: .8125rem; font-weight: 500; }
    .kept-sample button[data-mix-design] {
        gap: .4rem; color: var(--pick-accent); font-weight: 650; text-decoration: none;
    }
    .kept-sample button[data-mix-design]::after { content: ""; position: absolute; inset: 0; }
    .kept-sample button[data-mix-design]:focus-visible { border-radius: .375rem; outline-offset: 0; }
    .kept-sample button[data-mix-design]:is(:hover, :focus-visible) { text-decoration: underline; }
    .kept-sample button svg { flex: none; }
    .kept-sample .kept-links {
        display: flex; gap: 0 1rem; min-width: 0; flex-wrap: wrap; align-items: center;
    }
    .kept-sample .kept-links button { font-size: .875rem; padding-inline: 0; }
    .kept-sample .kept-links :is([data-forget], a) { position: relative; font-size: .8125rem; }
    .kept-sample [data-mix-design]:not([hidden]) ~ a:not([data-resume-picks]) { display: none; }
    :is(.site-auth-plan, .site-catalog-plan) .kept-sample {
        margin: .625rem 0 0; padding: .75rem 0 0;
        border: 0; border-top: 1px solid var(--pick-line); border-radius: 0; background: transparent;
    }
    .site-catalog-plan .catalog-checkout .kept-sample {
        margin: 0 0 .75rem; padding: 0 0 .875rem; border-top: none;
        border-bottom: 1px solid var(--pick-line);
    }
    @container kept-sample (max-width: 39rem) {
        .kept-sample .kept-intro { grid-template-columns: 29% minmax(0, 1fr); gap: .125rem .8rem; }
        .kept-sample .kept-cover { grid-row: span 2; }
        .kept-sample .kept-caption { align-self: end; }
        .kept-sample .kept-links { align-self: start; margin-bottom: -.375rem; }
    }
    @container kept-sample (max-width: 22rem) {
        .kept-sample .kept-cover { grid-row: auto; }
        .kept-sample .kept-caption { align-self: center; }
        .kept-sample .kept-links { grid-column: 1 / -1; gap: 0 .875rem; justify-content: space-between; }
    }
    @container kept-sample (max-width: 15rem) {
        .kept-sample button svg { display: none; }
    }
    @container kept-sample (max-width: 12rem) {
        .kept-sample .kept-intro { grid-template-columns: minmax(0, 1fr); }
        .kept-sample .kept-cover { width: min(100%, 10rem); }
    }
    @media (forced-colors: active) {
        .kept-sample .kept-cover { border-color: CanvasText; }
        .kept-sample button[data-mix-design] { color: ButtonText; text-decoration: underline; }
    }
    <?php endif; ?>
</style>
<aside class="kept-design<?= $keptSample ? ' kept-sample' : '' ?>" data-design-memory="sitecritter.start-design" aria-label="Design kept in this tab" hidden>
    <?php if ($keptSample): ?>
        <div class="kept-intro">
            <span class="kept-cover"></span>
            <div class="kept-caption">
                <small role="status">Kept in this tab</small>
                <strong></strong>
            </div>
            <div class="kept-links">
                <button type="button" data-mix-design="resume" aria-haspopup="dialog" hidden>
                    Review layout
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 9h18m-6 0v11"/></svg>
                </button>
                <?php if (($template ?? '') === 'home'): ?>
                    <a class="site-home-text-link" href="#page-designs">Change design</a>
                <?php endif; ?>
                <button type="button" data-forget>Forget design</button>
            </div>
        </div>
    <?php else: ?>
        <div>
            <span class="kept-kicker">Your pick for this tab</span>
            <strong></strong>
            <span>Customize the layout, photos and text. Your first save creates a draft.</span>
            <div class="kept-actions">
                <a class="btn btn-primary" data-use-kept<?= $keptInDashboard ? ' data-create="' . e($dashboardDesignPath) . '"' : '' ?>>Start with this design</a>
                <?php if ($keptInBuilder): ?>
                    <button type="button" data-compare-kept aria-haspopup="dialog" hidden>Compare with another</button>
                <?php endif; ?>
                <button type="button" data-mix-design="kept" aria-haspopup="dialog" hidden>Review sections &amp; styles</button>
                <button type="button" data-forget>Forget design</button>
            </div>
        </div>
    <?php endif; ?>
</aside>
<script>
(() => {
    const hint = document.currentScript.previousElementSibling;
    const titles = <?= json_encode($designTitles, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const sections = <?= json_encode(array_keys($keptChoices), JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const covers = <?= json_encode($keptCovers, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const options = <?= json_encode(\App\Services\BuilderDesignStyle::options(), JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const presets = <?= json_encode(array_flip(\App\Services\BuilderDesignStyle::PRESETS), JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const colors = <?= json_encode(\App\Services\BuilderDesignStyle::ACCENTS, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const original = <?= json_encode(array_map(static fn (array $item): string => $item['accent'], $keptDirectory), JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const current = hint.closest('.site-auth-plan')?.querySelector('[data-current-plan]');
    const use = hint.querySelector('[data-use-kept]');
    const resume = hint.querySelector('[data-mix-design="resume"]');
    const pick = hint.closest('.dashboard-order')?.querySelector('[data-mix-design="pick"]');
    const canReview = window.HTMLDialogElement?.prototype.showModal && window.ResizeObserver;
    const thumbnail = new Image(800, 500);
    thumbnail.alt = '';

    function show(visible) {
        if (pick) pick.hidden = true;
        hint.hidden = !visible;
        if (!visible) {
            thumbnail.remove();
            if (resume) delete resume.dataset.preview;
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
        if (stored === null && pick && canReview) {
            pick.dataset.preview = new URL('/designs/' + Object.keys(titles)[0] + '/preview', location.origin).href;
            pick.hidden = false;
        }
        if (!stored || stored.length > 1100) return;
        const [layout, style, tail] = stored.split('~');
        const values = style?.split('.');
        if (tail !== undefined || (values && (values.length !== options.length || values.every(v => v === 'base')
            || !values.every((v, index) => options[index].includes(v))))) return;
        const [key, selection, extra] = layout.split(':');
        if (extra !== undefined || !Object.hasOwn(titles, key)) return;
        const ids = selection?.split(',');
        if (ids && (selection.length > 1024 || ids.length < 2 || ids.length > <?= \App\Services\BuilderBlockStack::MAX_BLOCKS ?>
            || new Set(ids).size !== ids.length || !ids.every((id, i) => {
                const role = id.split('.')[1];
                return sections.includes(id)
                    && (role === 'hero') === (i === 0) && (role === 'form') === (i === ids.length - 1);
            }))) return;
        hint.toggleAttribute('data-customized', Boolean(ids || style));
        if (use) {
            // Reuse the current website's own create link. Never navigate to a stored URL.
            const card = [...document.querySelectorAll('[data-page-design]')].find(item => item.dataset.pageDesign === key);
            const link = card?.querySelector('[data-use-design]');
            if (!link && !use.dataset.create) return;
            const target = new URL(link?.href || use.dataset.create, location.origin);
            target.searchParams.set('design', key);
            target.hash = 'design';
            if (ids) target.searchParams.set('design_sections', selection);
            if (style) target.searchParams.set('design_style', style);
            use.href = target.href;
            hint.querySelector('[data-mix-design]').hidden = !canReview;
        }
        const title = hint.querySelector('strong');
        title.textContent = titles[key];
        if (ids) {
            const count = document.createElement('span');
            count.textContent = '· ' + ids.length + ' custom sections';
            title.append(' ', count);
        }
        hint.querySelector('.kept-style')?.remove();
        hint.style.removeProperty('--kept-color');
        if (style) {
            const badge = document.createElement('span');
            badge.className = 'kept-style';
            badge.textContent = Object.hasOwn(presets, style) ? presets[style] + ' style' : 'Custom style';
            hint.style.setProperty('--kept-color', colors[values[0]] || original[key]);
            title.after(badge);
        }
        if (resume) {
            hint.querySelector('[role=status]').textContent = 'Kept in this tab';
            // Always reopen a catalog sample, even on signed-in checkout pages.
            const sample = new URL('/designs/' + key + '/preview', location.origin);
            if (ids) sample.searchParams.set('design_sections', selection);
            if (style) sample.searchParams.set('design_style', style);
            resume.dataset.preview = sample.href;
            resume.hidden = !canReview;
        }
        const cover = ids ? ids[0].split('.')[0] : key;
        // A stock screenshot would show the wrong colors and heading treatment.
        const photo = style && covers[cover];
        thumbnail.classList.toggle('kept-photo', Boolean(photo));
        thumbnail.src = photo || '/assets/builder-demos/start-' + cover + '.webp';
        (hint.querySelector('.kept-cover') || hint).prepend(thumbnail);
        show(true);
    }

    hint.querySelector('[data-forget]').addEventListener('click', () => {
        show(false);
        try {
            sessionStorage.removeItem(hint.dataset.designMemory);
            if (pick) refresh();
        } catch {
            // Still dismiss this suggestion if storage permissions have changed.
        }
        const target = (pick && !pick.hidden ? pick : null) || current || hint.closest('.dashboard-order')
            || document.querySelector('#website-plans, [data-signup-choice], .site-builder-overview-header a.btn-primary, .dashboard-design-link');
        target?.focus({preventScroll: true});
    });
    current?.addEventListener('change', refresh);
    hint.addEventListener('change', refresh);
    window.addEventListener('pageshow', refresh);
    document.addEventListener('DOMContentLoaded', refresh);
})();
</script>
<?php if ($keptSample && ($template ?? '') !== 'home') require __DIR__ . '/design-layout.php'; ?>
