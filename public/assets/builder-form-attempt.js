(() => {
    function watchMessage(form) {
        const field = form.elements.namedItem('message');
        const limit = form.querySelector('.message-limit[aria-hidden="true"]');
        const note = form.querySelector('.small-note');
        if (!(field instanceof HTMLTextAreaElement) || field.maxLength < 1 || !limit || !note) return;

        // Leave the author's label, hint and native limit intact. Announce the
        // boundary or a refused paste, not every keystroke in the counter.
        const initial = limit.textContent;
        const feedback = document.createElement('strong');
        feedback.setAttribute('role', 'status');
        note.prepend(feedback);
        function inform(text) {
            if (feedback.textContent !== text) feedback.textContent = text;
        }
        function update() {
            const left = field.maxLength - field.value.length;
            limit.textContent = left > 250 ? initial : left === 1 ? '1 character left'
                : Math.max(0, left) + ' characters left';
            inform(left <= 0 ? 'Message limit reached. Check the end before sending. ' : '');
        }
        field.addEventListener('paste', event => {
            if (!event.cancelable || event.defaultPrevented || !event.clipboardData) return;
            // Textareas use LF line endings and count UTF-16 units. Pasting
            // over a selection frees that space before the new text goes in.
            const length = event.clipboardData.getData('text/plain').replace(/\r\n?/g, '\n').length;
            const available = field.maxLength - field.value.length + field.selectionEnd - field.selectionStart;
            if (length <= available) return;
            event.preventDefault();
            inform('Paste too long. Your message is unchanged. Paste a shorter selection. ');
        });
        field.addEventListener('input', update);
        form.addEventListener('reset', () => requestAnimationFrame(update));
        window.addEventListener('pageshow', update);
        update();
    }

    // Chromium may restore the visible fields but drop the hidden attempt on
    // Back. Keep only the opaque operation ID on this history entry. Never
    // replace another script's state or persist any text from the form.
    function entryKey(form) {
        const script = document.currentScript?.src;
        if (!script || !/^https?:/.test(script) || form.method !== 'post' || (form.target && form.target !== '_self')) return null;
        const base = new URL('../forms/submit/', script).href;
        if (!form.action.startsWith(base)) return null;
        const route = form.action.slice(base.length);
        return /^[1-9]\d*\/[1-9]\d*$/.test(route) ? 'sitecritter:inquiry:' + route : null;
    }

    function savedAttempt(key) {
        try {
            const state = history.state;
            const value = state?.[key];
            return typeof value === 'string' && /^[a-f0-9]{32}$/.test(value)
                && Object.keys(state).length === 1 ? value : '';
        } catch {
            return '';
        }
    }

    function focusCorrection(form) {
        if (document.activeElement !== document.body) return;
        // Only known, restored whitespace failures. Blank fields may mean the
        // browser did not restore the form, or this is a different visit.
        for (const name of ['name', 'message']) {
            const field = form.elements.namedItem(name);
            if (!field?.required || !/^[ \t\r\n\v]+$/.test(field.value)) continue;
            const hint = document.createElement('strong');
            hint.id = 'contact-correction-' + name;
            hint.textContent = name === 'name' ? 'Enter your name. Spaces alone leave it blank.'
                : 'Write a message. Spaces and line breaks alone leave it blank.';
            const description = field.getAttribute('aria-describedby');
            const label = field.closest('label')?.querySelector('span');
            if (label && !field.hasAttribute('aria-labelledby')) {
                if (!label.id) label.id = hint.id + '-label';
                field.setAttribute('aria-labelledby', label.id);
            }
            field.after(hint);
            field.setAttribute('aria-describedby', [description, hint.id].filter(Boolean).join(' '));
            field.setAttribute('aria-invalid', 'true');
            const clear = () => {
                hint.remove();
                field.removeAttribute('aria-invalid');
                if (description) field.setAttribute('aria-describedby', description);
                else field.removeAttribute('aria-describedby');
                field.removeEventListener('input', clear);
                form.removeEventListener('reset', clear);
                window.removeEventListener('pagehide', clear);
            };
            field.addEventListener('input', clear);
            form.addEventListener('reset', clear);
            window.addEventListener('pagehide', clear);
            field.focus();
            field.select();
            return;
        }
    }

    if (!window.crypto?.getRandomValues) return;
    for (const form of document.querySelectorAll('form.contact-form')) {
        const attempt = form.elements.namedItem('form_attempt');
        if (!(attempt instanceof HTMLInputElement)) continue;
        const key = entryKey(form);
        let edited = false;
        function changed() {
            attempt.value = '';
            if (edited) return;
            edited = true;
            try {
                if (key && savedAttempt(key)) history.replaceState(null, '');
            } catch { /* History is optional. The edited message still gets a fresh ID. */ }
        }
        form.addEventListener('input', event => {
            if (event.target !== attempt) changed();
        });
        form.addEventListener('reset', changed);
        form.addEventListener('submit', () => {
            if (!attempt.value && key && !edited) attempt.value = savedAttempt(key);
            if (!attempt.value) attempt.value = Array.from(crypto.getRandomValues(new Uint8Array(16)),
                byte => byte.toString(16).padStart(2, '0')).join('');
            edited = false;
            try {
                if (key && /^[a-f0-9]{32}$/.test(attempt.value) && (history.state === null || savedAttempt(key))) {
                    history.replaceState({[key]:attempt.value}, '');
                }
            } catch { /* Native submission and same-document retries still work. */ }
        });
        if (key) window.addEventListener('pageshow', () => {
            requestAnimationFrame(() => {
                const previous = savedAttempt(key);
                if (edited || !previous || (attempt.value && attempt.value !== previous)) return;
                attempt.value = previous;
                focusCorrection(form);
            });
        });
        watchMessage(form);
    }
})();
