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
        function apply() {
            const compact = root.clientWidth <= 44 * parseFloat(getComputedStyle(document.documentElement).fontSize);
            toggle.hidden = !compact;
            filters.hidden = form.hidden = compact && !expanded;
            toggle.setAttribute('aria-expanded', String(!form.hidden));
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
        new ResizeObserver(apply).observe(root);
    }

    const dialog = root?.querySelector('.directory-dialog');
    if (!dialog || !window.ResizeObserver || !window.IntersectionObserver || navigator.connection?.saveData) return;

    const previewPath = /^(\/services\/[1-9]\d*\/builder\/pages\/[1-9]\d*)\/preview\?embedded=1&reviewed_revision=[1-9]\d*&preview_from=websites$/;
    const stage = dialog.querySelector('.directory-stage');
    const paper = stage.firstElementChild;
    const message = dialog.querySelector('[role="status"]');
    const devices = dialog.querySelectorAll('[data-width]');
    const desktop = 1200;
    let opener;
    let cancel;

    function loadFrame(parent, url, complete) {
        const frame = document.createElement('iframe');
        frame.setAttribute('sandbox', 'allow-same-origin');
        frame.setAttribute('aria-hidden', 'true');
        frame.setAttribute('inert', '');
        frame.referrerPolicy = 'no-referrer';
        frame.tabIndex = -1;
        frame.title = 'Saved homepage';
        frame.width = desktop;
        frame.height = 760;
        frame.style.visibility = 'hidden';
        const timer = setTimeout(() => finish(false), 15000);

        function stop() {
            clearTimeout(timer);
            frame.onload = frame.onerror = null;
            frame.remove();
        }

        function finish(ok) {
            clearTimeout(timer);
            frame.onload = frame.onerror = null;
            if (!ok) stop();
            complete(ok ? frame : null);
        }

        frame.onerror = () => finish(false);
        frame.onload = () => {
            // A sign-in redirect, stale revision, hold or HTML error is never a cover.
            let banner;
            try {
                const doc = frame.contentDocument;
                if (doc?.URL === url && doc.querySelector('body > main')) {
                    banner = doc.querySelector('body > .preview-banner');
                }
            } catch {
                // A different origin cannot be inspected or shown here.
            }
            if (banner) banner.remove();
            finish(Boolean(banner));
        };
        frame.src = url;
        parent.replaceChildren(frame);
        return stop;
    }

    function fit(frame, width, space) {
        const scale = Math.min(space / width, 1);
        frame.style.transform = 'scale(' + scale + ')';
        frame.style.visibility = 'visible';
        return scale;
    }

    const sizes = new ResizeObserver(entries => {
        for (const {target} of entries) {
            const frame = target.querySelector('iframe');
            if (frame) fit(frame, desktop, target.clientWidth);
        }
    });

    function resizePreview() {
        const frame = paper.querySelector('iframe');
        if (!frame || frame.style.visibility === 'hidden') return;
        const width = Number(dialog.querySelector('[aria-pressed="true"]').dataset.width);
        frame.width = width;
        frame.height = 760;
        const height = frame.contentDocument.documentElement.scrollHeight;
        frame.height = height;
        const scale = fit(frame, width, stage.clientWidth);
        paper.style.width = Math.floor(width * scale) + 'px';
        paper.style.height = Math.ceil(height * scale) + 'px';
    }

    const resizer = new ResizeObserver(resizePreview);
    for (const button of devices) {
        button.addEventListener('click', () => {
            for (const other of devices) other.setAttribute('aria-pressed', String(button === other));
            stage.scrollTop = 0;
            resizePreview();
        });
    }
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        resizer.disconnect();
        cancel?.();
        // Native dialogs restore focus before dispatching the asynchronous close event.
        // Only recover a lost trigger. A keyboard user may already be on another control.
        if (document.activeElement === document.body || dialog.contains(document.activeElement)) {
            opener?.focus({preventScroll: true});
        }
    });

    function inspect(button, url, editor, unavailable) {
        cancel?.();
        opener = button;
        dialog.querySelector('h2').textContent = button.closest('article').querySelector('h3').textContent;
        dialog.querySelector('footer [target]').href = url;
        dialog.querySelector('footer .btn').href = editor + '#design';
        dialog.querySelector('footer').hidden = false;
        message.textContent = 'Loading saved homepage…';
        paper.removeAttribute('style');
        stage.hidden = false;
        dialog.showModal();
        stage.scrollTop = 0;
        const initial = stage.clientWidth < 600 ? 390 : desktop;
        for (const option of devices) option.setAttribute('aria-pressed', String(Number(option.dataset.width) === initial));
        cancel = loadFrame(paper, url, frame => {
            if (!frame) {
                message.textContent = 'Preview unavailable. Refresh your websites to check for changes.';
                stage.hidden = true;
                dialog.querySelector('footer').hidden = true;
                opener = unavailable(button);
                return;
            }
            message.textContent = '';
            frame.style.visibility = 'visible';
            resizePreview();
            resizer.observe(stage);
        });
    }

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
            if (!match || link.origin !== location.origin) continue;
            const url = link.href;
            const image = cover.querySelector('.directory-image');
            const fallback = image.firstElementChild;
            function unavailable(trigger) {
                sizes.unobserve(image);
                image.replaceChildren(fallback);
                const refresh = document.createElement('a');
                refresh.className = 'directory-preview';
                refresh.href = location.pathname + location.search;
                refresh.textContent = 'Refresh websites';
                trigger.replaceWith(refresh);
                return refresh;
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
                    if (dialog.showModal && document.activeElement !== link) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'directory-preview';
                        button.setAttribute('aria-haspopup', 'dialog');
                        button.append(link.querySelector('svg'), 'Saved homepage');
                        const hint = link.querySelector('.visually-hidden');
                        hint.textContent = ' · ' + cover.closest('article').querySelector('h3').textContent;
                        button.append(hint);
                        button.addEventListener('click', () => inspect(button, url, match[1], unavailable));
                        link.replaceWith(button);
                    }
                }
                next();
            });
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
