(() => {
    'use strict';

    const dialog = document.querySelector('dialog.section-browser');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const buttons = [...document.querySelectorAll('.section-choice [data-section-peek]')];
    const pane = dialog.querySelector('[data-section-window]');
    const caption = dialog.querySelector('[data-section-name]');
    const origin = dialog.querySelector('[data-section-origin]');
    const position = dialog.querySelector('[data-section-position]');
    const detail = dialog.querySelector('[data-section-open]');
    const close = dialog.querySelector('[data-section-close]');
    const phone = dialog.querySelector('[data-section-phone]');
    let selected = 0;

    function inspect(index) {
        selected = (index + buttons.length) % buttons.length;
        const button = buttons[selected];
        const card = button.closest('.section-choice');
        const action = card.querySelector('[data-section-detail]');
        const name = card.querySelector('h2').textContent.trim();
        caption.textContent = name;
        origin.textContent = card.querySelector('.section-origin').innerText.replace(/\n+/g, ' · ');
        position.textContent = 'Preview ' + (selected + 1) + ' of ' + buttons.length;
        detail.href = action.href;
        detail.hidden = true;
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
            page.addEventListener('keydown', event => {
                if (event.key === 'Escape') dialog.close();
            });
            message.remove();
            frame.hidden = false;
            detail.hidden = false;
        }, {once: true});

        // Only the selected, revision-pinned route is requested. Replace the
        // frame instead of adding entries to the page's navigation history.
        frame.src = button.dataset.sectionPeek;
        pane.replaceChildren(message, frame);
    }

    for (const [index, button] of buttons.entries()) {
        const action = button.closest('.section-choice').querySelector('[data-section-detail]');
        action.querySelector('span').textContent = action.dataset.sectionDetail;
        button.addEventListener('click', () => {
            inspect(index);
            dialog.showModal();
        });
        button.hidden = false;
    }
    dialog.querySelector('[data-section-switch]').hidden = buttons.length < 2;
    dialog.querySelector('[data-section-previous]').addEventListener('click', () => inspect(selected - 1));
    dialog.querySelector('[data-section-next]').addEventListener('click', () => inspect(selected + 1));
    phone.addEventListener('click', () => {
        const narrow = phone.getAttribute('aria-pressed') === 'false';
        phone.setAttribute('aria-pressed', String(narrow));
        pane.classList.toggle('section-browser-phone', narrow);
    });
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        // A queued close from an earlier inspection may arrive after reopening.
        if (dialog.open) return;
        pane.replaceChildren();
        buttons[selected].focus();
    });
    dialog.hidden = false;
})();
