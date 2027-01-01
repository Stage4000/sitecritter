(() => {
    const review = document.querySelector('[data-review]');
    if (!review) return;
    const find = selector => review.querySelector(selector);
    const pane = find('.sr-preview');
    const caption = find('[data-now]');
    let frame = find('.sr-window iframe');
    const expand = find('[data-expand]');
    const dialog = find('.sr-dialog');
    const stage = find('.sr-stage');
    const sizes = [...dialog.querySelectorAll('[data-size]')];

    if (typeof dialog.showModal === 'function') {
        const size = pick => {
            for (const button of sizes) button.setAttribute('aria-pressed', String(button === pick));
            stage.dataset.width = pick.dataset.size;
        };
        for (const button of sizes) button.addEventListener('click', () => size(button));
        expand.hidden = false;
        expand.addEventListener('click', () => {
            find('#sr-full-heading').textContent = caption.textContent;
            size(sizes[0]);
            stage.replaceChildren(frame.cloneNode(false));
            dialog.showModal();
        });
        find('[data-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => stage.replaceChildren());
    }

    // Keep an explicit save boundary. The server also checks pending edits
    // on native submissions, including forms restored by Back.
    const inputs = [...review.querySelectorAll('[name^="revise_"]')];
    const refresh = find('[data-refresh]');
    const waiting = find('.sr-pending');
    function changed() {
        const edit = inputs.find(input => {
            const original = input.tagName === 'TEXTAREA'
                ? input.defaultValue
                : review.elements.namedItem(input.name.slice(7)).value;
            return input.value !== original;
        });
        const dirty = Boolean(edit);
        waiting.hidden = !dirty;
        if (dirty) {
            const target = edit.closest('.sr-card')?.querySelector('[data-page]') ?? find('[data-page][aria-pressed=true]');
            refresh.value = target.value;
        }
        expand.hidden = dirty || typeof dialog.showModal !== 'function';
        find('[data-add]').hidden = dirty;
        find('[data-update]').hidden = !dirty;
        return dirty;
    }

    review.addEventListener('input', changed);
    review.addEventListener('change', changed);
    window.addEventListener('pageshow', changed);

    // Only unchanged preview switches run in place. Edits and writes always
    // follow the server-rendered review flow.
    if (!window.fetch || !window.AbortController || !window.SubmitEvent || !('submitter' in SubmitEvent.prototype)) return;
    const pages = new Map([...review.querySelectorAll('[data-page]')].map(button => [button.value, button]));
    const order = [...pages.values()];
    const steps = [...review.querySelectorAll('[data-step]')];
    const notice = find('.sr-loading');
    const failure = find('.sr-failure');
    const retry = find('[data-retry]');
    let pending;
    let last;

    function cancel() {
        if (pending) {
            clearTimeout(pending.timer);
            pending.controller.abort();
            pending = null;
        }
        pane.removeAttribute('aria-busy');
        notice.hidden = true;
        expand.disabled = false;
        failure.hidden = true;
    }

    function failed(text, again) {
        cancel();
        failure.hidden = false;
        failure.querySelector('[role=alert]').textContent = text;
        retry.hidden = !again;
    }

    function seePage() {
        const bounds = pane.getBoundingClientRect();
        if (bounds.top < 0 || bounds.top > innerHeight * .55) {
            pane.focus({preventScroll: true});
            pane.scrollIntoView({block: 'start'});
        }
    }

    async function preview(button) {
        cancel();
        last = button;
        seePage();
        if (button.getAttribute('aria-pressed') === 'true') return;
        const label = button.querySelector('[data-title]').textContent;
        notice.textContent = 'Loading ' + label + '…';
        notice.hidden = false;
        expand.disabled = true;
        pane.setAttribute('aria-busy', 'true');
        const controller = new AbortController();
        const timer = setTimeout(() => failed('The preview took too long. Your selection is unchanged.', true), 15000);
        pending = {controller, timer};
        try {
            const body = new URLSearchParams(new FormData(review));
            body.set('action', button.value);
            const response = await fetch(review.getAttribute('action'), {
                method: 'POST', body, credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: {'X-Requested-With': 'StarterPreview'}, signal: controller.signal
            });
            if (controller.signal.aborted) return;
            if (response.status === 409) {
                failed('These pages changed. Use Change selection to review them again.', false);
                return;
            }
            if ([403, 404].includes(response.status)) {
                failed('This review is unavailable. Return to Builder and check your access.', false);
                return;
            }
            if (!response.ok) throw new Error('Preview unavailable');
            const result = await response.json();
            if (controller.signal.aborted) return;
            if (String(result.page) !== button.dataset.page || result.version !== body.get('version')
                || typeof result.html !== 'string' || !result.html) {
                throw new Error('Mismatched review');
            }
            // A fresh frame keeps the browser Back action out of the preview.
            const next = frame.cloneNode(false);
            next.srcdoc = result.html;
            frame.replaceWith(next);
            frame = next;
            caption.textContent = label;
            const index = order.indexOf(button);
            for (const page of order) page.setAttribute('aria-pressed', String(page === button));
            if (steps.length) {
                find('[data-index]').textContent = String(index + 1);
                for (const step of steps) {
                    step.value = order[(index + Number(step.dataset.step) + order.length) % order.length].value;
                }
            }
            cancel();
        } catch {
            if (!controller.signal.aborted) failed('Couldn’t open this page. Your previous preview is still here.', true);
        }
    }

    // Never replace the displayed proposal while the owner is editing it.
    review.addEventListener('input', cancel);
    retry.addEventListener('click', () => {
        pane.focus({preventScroll: true});
        preview(last);
    });
    review.addEventListener('submit', event => {
        const button = pages.get(event.submitter?.value);
        if (!button || changed()) {
            cancel();
            return;
        }
        event.preventDefault();
        preview(button);
    });
    window.addEventListener('pagehide', cancel);
})();
