<?php
// The tab carries a built-in design ID only. Never add it to a plan, form or order.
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
    .kept-design img { width: min(6rem, 100%); height: auto; border-radius: .5rem; }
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
    .builder-empty-start .kept-design {
        background: none; border: none; padding: 0; margin: 0 0 1rem;
    }
    .builder-empty-start .kept-design img {
        width: min(18rem, 100%); border: 1px solid var(--dash-edge);
        box-shadow: 0 8px 18px rgb(0 0 0 / .1);
    }
    .builder-empty-start .kept-design strong { font-size: 1.5rem; letter-spacing: -.025em; }
    .builder-empty-start .kept-design div { flex-basis: 13rem; }
    .builder-empty-start .kept-design .btn { margin-top: .75rem; margin-right: .5rem; }
    .builder-empty-start .kept-design button { margin-top: .75rem; }
    .builder-empty-start:has(.kept-design:not([hidden])) > :is(.builder-welcome-scene, p) { display: none; }
</style>
<aside class="kept-design" data-design-memory="sitecritter.start-design" aria-label="Design kept in this tab" hidden>
    <div>
        <strong></strong>
        <?php if (($template ?? '') === 'customer/builder-index'): ?>
            <span>Your pick for this tab. Edit any section and save a draft before publishing.</span>
            <div>
                <a class="btn btn-primary" data-use-kept>Start with this design</a>
                <button type="button">Forget design</button>
            </div>
        <?php else: ?>
            Kept in this tab for your first page in Builder.
        <?php endif; ?>
    </div>
    <?php if (($template ?? '') === 'home'): ?>
        <a class="site-home-text-link" href="#page-designs">Change design</a>
    <?php endif; ?>
    <?php if (($template ?? '') !== 'customer/builder-index'): ?>
        <button type="button">Forget design</button>
    <?php endif; ?>
</aside>
<script>
(() => {
    const hint = document.currentScript.previousElementSibling;
    const titles = <?= json_encode($designTitles, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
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
        const blank = hint.parentElement.querySelector('[data-start-blank]');
        if (blank) {
            blank.classList.toggle('btn-primary', !visible);
            blank.classList.toggle('btn-outline-secondary', visible);
            blank.textContent = visible ? 'Start from scratch' : 'Create your first page';
        }
    }

    function refresh() {
        show(false);
        if (current && !current.querySelector('[data-includes-builder="1"]')) return;
        let key;
        try {
            key = sessionStorage.getItem(hint.dataset.designMemory);
        } catch {
            return;
        }
        if (!Object.hasOwn(titles, key)) return;
        if (use) {
            // Reuse the current website's own create link. Never navigate to a stored URL.
            const card = [...document.querySelectorAll('[data-page-design]')].find(item => item.dataset.pageDesign === key);
            const link = card?.querySelector('[data-use-design]');
            if (!link) return;
            use.href = link.href;
        }
        hint.querySelector('strong').textContent = titles[key];
        thumbnail.src = '/assets/builder-demos/start-' + key + '.webp';
        hint.prepend(thumbnail);
        show(true);
    }

    hint.querySelector('button').addEventListener('click', () => {
        try {
            sessionStorage.removeItem(hint.dataset.designMemory);
        } catch {
            // Still dismiss this suggestion if storage permissions have changed.
        }
        show(false);
        const target = current || document.querySelector('#website-plans, [data-signup-choice], #builder-pages-heading');
        target?.focus({preventScroll: true});
    });
    current?.addEventListener('change', refresh);
    hint.addEventListener('change', refresh);
    window.addEventListener('pageshow', refresh);
    document.addEventListener('DOMContentLoaded', refresh);
})();
</script>
