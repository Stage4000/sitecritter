import {openLocalText} from './builder-canvas-local-text.js?v=1';

// The form owns validation, the request, its receipt and the leave guard.
// The visual editor reflects those decisions even if it opens mid-request.
export function connectCanvasSave({form, dialog, payload, read, close, commit, signal, missing, reviewInvalid}) {
    const submit = form.querySelector('#builder-save-button');
    const status = form.querySelector('#builder-save-status');
    const feedback = form.querySelector('#builder-draft-feedback');
    const nativeErrors = document.getElementById('builder-draft-errors');
    const button = dialog.querySelector('[data-canvas-save]');
    const state = dialog.querySelector('[data-canvas-save-state]');
    const issue = dialog.querySelector('[data-canvas-save-issue]');
    const message = dialog.querySelector('[data-canvas-save-message]');
    const review = dialog.querySelector('[data-canvas-review-save]');
    const copyLocal = dialog.querySelector('[data-canvas-copy-local]');
    copyLocal.addEventListener('click', () => {
        if (signal.aborted || !snapshot().paused) return;
        commit();
        openLocalText({dialog, payload, read, signal});
    }, {signal});
    let typing = false;

    function save() {
        if (signal.aborted || !submit || submit.disabled || form.getAttribute('aria-busy') === 'true' || form.dataset.draftPaused === 'true') return;
        commit();
        if (reviewInvalid()) return;
        const isNew = form.dataset.pageId === '0';
        // Keep missing page details beside the draft. The original fields own
        // validity and the native fallback still handles the rest of the form.
        if (isNew || form.dataset.inlineActive === 'true') {
            const name = ['title', 'slug'].find(key => form.elements.namedItem(key).validity.valueMissing);
            if (name) {
                missing(name);
                return;
            }
        }
        if (isNew) {
            const position = dialog.querySelector('#visual-section').selectedIndex + 1;
            close();
            // Keep the return position out of serialized drafts and subsequent
            // submissions from page setup, including after native validation.
            const resume = event => event.formData.set('canvas_position', String(position));
            form.addEventListener('formdata', resume);
            try { submit.click(); }
            finally { form.removeEventListener('formdata', resume); }
            return;
        }
        if (form.dataset.inlineActive !== 'true' || form.matches(':invalid')) close();
        submit.click();
    }

    // A live region should not repeat the same message on every keystroke.
    function announce(node, text) {
        if (node.textContent !== text) node.textContent = text;
    }

    function snapshot() {
        const paused = form.dataset.draftPaused === 'true';
        const busy = form.getAttribute('aria-busy') === 'true';
        const dirty = form.dataset.unsaved === 'true';
        const notice = feedback && !feedback.hidden ? feedback : null;
        const rejected = notice?.classList.contains('site-notice--danger');
        const confirmed = notice?.classList.contains('site-notice--success');
        const disabled = !submit || submit.disabled || paused;

        let label = form.dataset.pageId === '0' ? 'New page' : 'Saved';
        let kind = confirmed ? 'saved' : 'clean';
        if (paused) {
            kind = 'paused';
            label = 'Paused';
        } else if (busy) {
            kind = 'saving';
            label = 'Saving…';
        } else if (rejected) {
            kind = 'error';
            label = 'Not saved';
        } else if (typing || dirty) {
            kind = typing ? 'editing' : 'dirty';
            label = confirmed ? 'Newer edits unsaved' : 'Unsaved';
        }
        return {kind, label, disabled, paused, rejected, busy, notice};
    }

    function update() {
        const {kind, label, disabled, paused, rejected, busy, notice} = snapshot();
        const focusedSave = button.matches(':focus');
        // The real form still disables its submit while saving. The proxy
        // remains keyboard-focusable, advertises unavailability and uses the same guard.
        button.disabled = disabled && !busy;
        if (disabled && busy) button.setAttribute('aria-disabled', 'true');
        else button.removeAttribute('aria-disabled');
        state.dataset.state = kind;
        announce(state, label);

        copyLocal.hidden = !paused;
        issue.hidden = !paused && !rejected;
        if (!issue.hidden) {
            const reason = notice?.querySelector('[data-draft-errors] li span')
                || notice?.querySelector('[data-draft-message]') || nativeErrors?.querySelector('li');
            announce(message, reason?.textContent
                || 'Saving could not be confirmed. Keep your edits here and compare with the saved page.');
        }
        // Only a still-focused Save receives the now-available recovery action.
        // A customer who moved to another field keeps their chosen position.
        if (focusedSave && !busy && !issue.hidden && dialog.open &&
            (document.activeElement === button || document.activeElement === document.body)) review.focus();
    }

    review.addEventListener('click', () => {
        close();
        const target = feedback && !feedback.hidden
            ? feedback.querySelector('[data-draft-recovery]:not([hidden])') || feedback
            : nativeErrors?.querySelector('a') || nativeErrors;
        if (target && target === nativeErrors) target.tabIndex = -1;
        target?.focus({preventScroll: true});
        target?.scrollIntoView({block: 'center'});
    }, {signal});
    button.hidden = !submit;
    if (submit) {
        const label = submit.textContent.trim();
        const compact = document.createElement('span');
        compact.textContent = form.dataset.pageId === '0' ? 'Create' : 'Save';
        compact.dataset.saveCompact = '';
        const full = document.createElement('span');
        full.textContent = label;
        full.dataset.saveFull = '';
        button.append(full, compact);
        button.setAttribute('aria-label', label);
        button.title = label;
        button.setAttribute('aria-keyshortcuts', 'Control+S Meta+S');
        button.addEventListener('click', save, {signal});
    }
    const observer = new MutationObserver(update);
    observer.observe(status, {childList: true});
    if (submit) observer.observe(submit, {attributeFilter: ['disabled']});
    signal.addEventListener('abort', () => observer.disconnect(), {once: true});
    update();

    return {
        save, snapshot,
        editing(active) {
            typing = active;
            update();
        },
    };
}
