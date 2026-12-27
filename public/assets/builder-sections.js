(() => {
    'use strict';

    const dialog = document.querySelector('dialog.section-browser');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const buttons = [...document.querySelectorAll('.section-choice [data-section-peek]')];
    const pair = dialog.querySelector('.section-browser-pair');
    const template = dialog.querySelector('[data-section-sample]');
    const close = dialog.querySelector('[data-section-close]');
    const phone = dialog.querySelector('[data-section-phone]');
    const compare = dialog.querySelector('[data-section-compare]');
    const sides = dialog.querySelector('.section-browser-toggle');
    const steps = dialog.querySelector('[data-section-switch]');
    const hint = dialog.querySelector('[data-section-hint]');
    let first, second, active, lastFocused;
    const narrow = window.matchMedia('(width < 56rem)');

    // A responsive layout can hide the focused pane or its side switch.
    // Keep keyboard focus in the dialog without remounting either preview.
    dialog.addEventListener('focusin', event => { lastFocused = event.target; });
    narrow.addEventListener('change', () => {
        if (!dialog.open || !second) return;
        const visible = el => el && dialog.contains(el) && el.getClientRects().length > 0;
        if (visible(document.activeElement)) return;
        const previous = lastFocused;
        if (narrow.matches) {
            const slot = [first, second].find(item => item.root.contains(previous));
            if (slot) show(slot);
            if (visible(previous)) previous.focus();
            else sides.querySelector('[aria-pressed="true"]').focus();
        } else {
            const slot = sides.contains(previous)
                ? (previous.dataset.sectionShow === 'first' ? first : second)
                : active;
            (visible(slot.detail) ? slot.detail : compare).focus();
        }
    });

    // Keep a reference mounted while browsing alternatives. Moving an iframe
    // between parents reloads it, which can lose the visitor's reading position.
    function show(sample) {
        active = sample;
        for (const slot of [first, second]) {
            if (slot) slot.root.toggleAttribute('data-selected', active === slot);
        }
        for (const control of sides.children) {
            const slot = control.dataset.sectionShow === 'first' ? first : second;
            control.setAttribute('aria-pressed', String(active === slot));
            control.textContent = slot ? slot.name : '';
        }
        sides.hidden = !second;
        dialog.classList.toggle('is-comparing', Boolean(second));
        compare.hidden = buttons.length < 2;
        compare.disabled = !second && first.detail.hidden;
        compare.setAttribute('aria-pressed', String(Boolean(second)));
        compare.textContent = second ? 'End comparison' : 'Compare';
        steps.hidden = buttons.length < (second ? 3 : 2);
        hint.textContent = second ? 'Keep the first section and change the second.' : 'Browse this list without leaving the page.';
    }

    function inspect(index) {
        const button = buttons[index];
        const card = button.closest('.section-choice');
        const action = card.querySelector('[data-section-detail]');
        const name = card.querySelector('h2').textContent.trim();
        const root = template.content.firstElementChild.cloneNode(true);
        const pane = root.querySelector('[data-section-window]');
        const caption = root.querySelector('[data-section-name]');
        const detail = root.querySelector('[data-section-open]');
        const sample = {index, name, root, detail};
        caption.id = 'section-preview-name-' + index;
        caption.textContent = name;
        root.setAttribute('aria-labelledby', caption.id);
        root.querySelector('[data-section-origin]').textContent = card.querySelector('.section-origin').innerText.replace(/\n+/g, ' · ');
        root.querySelector('[data-section-position]').textContent = 'Preview ' + (index + 1) + ' of ' + buttons.length;
        detail.href = action.href;
        detail.setAttribute('aria-describedby', caption.id);
        detail.textContent = action.dataset.sectionDetail;

        const message = document.createElement('p');
        message.setAttribute('role', 'status');
        message.textContent = 'Loading preview…';
        const frame = document.createElement('iframe');
        frame.title = 'Quick preview of ' + name;
        frame.setAttribute('sandbox', 'allow-same-origin');
        frame.referrerPolicy = 'no-referrer';
        frame.hidden = true;
        frame.addEventListener('load', () => {
            if (!frame.isConnected) return;
            const page = frame.contentDocument;
            // An expired session, changed revision or deleted file can return
            // a recovery page. Never show it as the requested saved section.
            if (!page?.querySelector('.preview-banner')) {
                frame.remove();
                message.textContent = 'Preview unavailable. Close this preview and reload the list to check for changes.';
                return;
            }
            // Review is read-only, including links in the site header and footer.
            for (const link of page.querySelectorAll('a[href]')) link.removeAttribute('href');
            for (const form of page.querySelectorAll('form')) form.inert = true;
            page.addEventListener('keydown', event => {
                if (event.key === 'Escape') dialog.close();
            });
            message.remove();
            frame.hidden = false;
            detail.hidden = false;
            if (sample === first) compare.disabled = false;
        }, {once: true});

        // Only server-rendered quick preview triggers qualify. A card with
        // linked images has no trigger and cannot become either side.
        frame.src = button.dataset.sectionPeek;
        pane.append(message, frame);
        return sample;
    }

    function browse(direction) {
        const current = second || first;
        const next = index => (index + direction + buttons.length) % buttons.length;
        let index = next(current.index);
        if (second && index === first.index) index = next(index);
        if (index === current.index) return;
        const replacement = inspect(index);
        if (second) second = replacement;
        else first = replacement;
        current.root.replaceWith(replacement.root);
        show(replacement);
    }

    for (const [index, button] of buttons.entries()) {
        const action = button.closest('.section-choice').querySelector('[data-section-detail]');
        action.querySelector('span').textContent = action.dataset.sectionDetail;
        button.addEventListener('click', () => {
            first = inspect(index);
            second = null;
            pair.replaceChildren(first.root);
            show(first);
            dialog.showModal();
        });
        button.hidden = false;
    }
    compare.addEventListener('click', () => {
        if (second) {
            // An unavailable alternative must never displace the verified one.
            const keep = active.detail.hidden ? first : active;
            (keep === first ? second : first).root.remove();
            first = keep;
            second = null;
            show(first);
        } else if (buttons.length > 1 && !first.detail.hidden) {
            second = inspect((first.index + 1) % buttons.length);
            pair.append(second.root);
            show(second);
        }
    });
    for (const control of sides.children) {
        control.addEventListener('click', () => show(control.dataset.sectionShow === 'first' ? first : second));
    }
    dialog.querySelector('[data-section-previous]').addEventListener('click', () => browse(-1));
    dialog.querySelector('[data-section-next]').addEventListener('click', () => browse(1));
    phone.addEventListener('click', () => {
        const narrow = phone.getAttribute('aria-pressed') === 'false';
        phone.setAttribute('aria-pressed', String(narrow));
        pair.classList.toggle('section-browser-phone', narrow);
    });
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        // A queued close from an earlier inspection may arrive after reopening.
        if (dialog.open || !active) return;
        const trigger = buttons[active.index];
        pair.replaceChildren();
        active = first = second = lastFocused = null;
        trigger.focus();
    });
    dialog.hidden = false;
})();
