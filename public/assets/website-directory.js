import {createInspector, fit, loadFrame} from './saved-page-preview.js?v=review-painted-section-20261231';

// Only the owner's revision-bound, embedded preview can become a thumbnail.
// Keep ordinary links usable without scripting, on metered networks and in old browsers.
(() => {
    'use strict';

    const root = document.querySelector('.site-directory');
    const toggle = root?.querySelector('.directory-toggle');
    if (toggle && window.ResizeObserver) {
        const form = root.querySelector('#directory-search-form');
        const filters = root.querySelector('#directory-filters');
        const search = form.querySelector('input[type="search"]');
        let expanded = Boolean(search.value || form.querySelector('[name="show"]')
            || form.querySelector('select').value !== 'overview' || location.hash === '#directory-search');
        let wasCompact;
        function apply() {
            const compact = root.clientWidth <= 44 * parseFloat(getComputedStyle(document.documentElement).fontSize);
            const focused = document.activeElement;
            // A responsive transition must not close the search or filters
            // while a customer is using them. Keep an explicit collapse
            // when focus is elsewhere.
            if (compact && !wasCompact && (form.contains(focused) || filters.contains(focused))) {
                expanded = true;
            }
            toggle.hidden = !compact;
            filters.hidden = form.hidden = compact && !expanded;
            toggle.setAttribute('aria-expanded', String(!form.hidden));
            wasCompact = compact;
            if (!compact && focused === toggle) search.focus();
        }
        toggle.addEventListener('click', () => {
            expanded = !expanded;
            apply();
            if (expanded) search.focus();
        });
        root.querySelector('a[href="#directory-search"]')?.addEventListener('click', () => {
            expanded = true;
            apply();
        });
        apply();
        // Showing the filters changes the directory's height. Keep that layout write
        // outside the observer's delivery cycle and re-read the latest width and focus.
        let scheduled = false;
        new ResizeObserver(() => {
            if (scheduled) return;
            scheduled = true;
            requestAnimationFrame(() => {
                scheduled = false;
                apply();
            });
        }).observe(root);
    }

    const dialog = root?.querySelector('.directory-dialog');
    if (!dialog || !window.ResizeObserver || !window.IntersectionObserver || navigator.connection?.saveData) return;

    const pages = root.classList.contains('directory-library');
    const label = pages ? 'Saved page' : 'Saved homepage';
    const previewPath = /^(\/services\/[1-9]\d*\/builder\/pages\/[1-9]\d*)\/preview\?embedded=1&reviewed_revision=[1-9]\d*&preview_from=(websites|pages)$/;
    const desktop = 1200;
    const inspect = createInspector(dialog, label, pages
        ? 'Preview unavailable. Refresh saved pages to check for changes.'
        : 'Preview unavailable. Refresh your websites to check for changes.');

    const sizes = new ResizeObserver(entries => {
        for (const {target} of entries) {
            const frame = target.querySelector('iframe');
            if (frame) fit(frame, desktop, target.clientWidth);
        }
    });

    const waiting = new Set();
    let active = 0;
    function next() {
        while (active < 2 && waiting.size) {
            const cover = waiting.values().next().value;
            waiting.delete(cover);
            observer.unobserve(cover);
            const link = cover.querySelector('a.directory-preview');
            const path = link.getAttribute('href');
            const match = previewPath.exec(path);
            if (!match || match[2] !== (pages ? 'pages' : 'websites') || link.origin !== location.origin) continue;
            const url = link.href;
            const image = cover.querySelector('.directory-image');
            const fallback = image?.firstElementChild;
            function unavailable(trigger) {
                if (image) {
                    sizes.unobserve(image);
                    image.replaceChildren(fallback);
                }
                const refresh = document.createElement('a');
                refresh.className = 'directory-preview';
                refresh.href = location.pathname + location.search;
                refresh.textContent = pages ? 'Refresh saved pages' : 'Refresh websites';
                trigger.replaceWith(refresh);
                return refresh;
            }
            function offerInspector() {
                if (dialog.showModal && document.activeElement !== link) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'directory-preview';
                    button.setAttribute('aria-haspopup', 'dialog');
                    button.append(link.querySelector('svg'), pages ? 'Preview' : label);
                    const title = link.dataset.previewTitle || cover.closest('article').querySelector('h3').textContent;
                    const hint = link.querySelector('.visually-hidden');
                    hint.textContent = ' · ' + title;
                    button.append(hint);
                    button.addEventListener('click', () => inspect(button, url, match[1], title, unavailable));
                    link.replaceWith(button);
                }
            }
            // List view loads a preview only on request.
            if (!image) {
                offerInspector();
                continue;
            }
            active++;
            loadFrame(image, url, frame => {
                active--;
                if (!frame) {
                    const focused = document.activeElement === link;
                    const refresh = unavailable(link);
                    if (focused) refresh.focus({preventScroll: true});
                } else {
                    fit(frame, desktop, image.clientWidth);
                    sizes.observe(image);
                    offerInspector();
                }
                next();
            }, label);
        }
    }

    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (entry.isIntersecting) waiting.add(entry.target);
            else waiting.delete(entry.target);
        }
        next();
    }, {rootMargin: '150px 0px'});
    for (const link of root.querySelectorAll('a.directory-preview')) observer.observe(link.closest('.directory-cover'));
})();
