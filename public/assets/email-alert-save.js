(() => {
    'use strict';
    const root = document.querySelector('[data-forms-settings]');
    if (!root || root.dataset.savePaused === 'true' || !window.fetch || !window.AbortController || !window.FormData || !window.URLSearchParams) return;
    const form = root.querySelector('.email-settings-form');
    const recipient = form?.elements.namedItem('recipient');
    const enabled = form?.elements.namedItem('enabled');
    const revision = form?.elements.namedItem('revision');
    const identity = form?.elements.namedItem('settings_identity');
    const button = form?.querySelector('button[type=submit]');
    const discard = form?.querySelector('[data-discard-alert-edits]');
    const status = root.querySelector('#forms-settings-status');
    const feedback = root.querySelector('[data-settings-feedback]');
    const error = root.querySelector('#recipient-error');
    const correction = feedback?.querySelector('[data-recipient-link]');
    const interruption = root.querySelector('[data-settings-interruption]');
    const reason = interruption?.querySelector('p');
    const comparison = root.querySelector('[data-settings-comparison]');
    const recovery = root.querySelector('[data-settings-recovery]');
    const inactive = root.querySelector('[data-sending-inactive]');
    const confirmedPreference = root.querySelector('[data-confirmed-alert-preference]');
    const confirmedRecipient = root.querySelector('[data-confirmed-alert-recipient]');
    const confirmedHeading = root.querySelector('[data-confirmed-alert-heading]');
    const confirmedRecipientHeading = root.querySelector('[data-confirmed-alert-recipient-heading]');
    if (!form || !recipient || !enabled || !revision || !identity || !button || !status || !feedback || !error || !correction || !interruption || !reason || !comparison || !recovery || !inactive) return;
    const valid = value => value && typeof value === 'object' && value.identity === identity.value
        && typeof value.revision === 'string' && /^(0|[1-9][0-9]{0,18})$/.test(value.revision)
        && (value.revision.length < 19 || value.revision <= '9223372036854775807')
        && value.values && typeof value.values.recipient === 'string' && typeof value.values.enabled === 'boolean'
        && typeof value.sending_active === 'boolean';
    let saved;
    try { saved = JSON.parse(root.querySelector('[data-settings-snapshot]').textContent); } catch { return; }
    if (!valid(saved) || saved.revision !== revision.value) return;
    const read = () => ({ recipient: recipient.value, enabled: enabled.checked });
    const equal = (a, b) => a.recipient === b.recipient && a.enabled === b.enabled;
    const atLeast = (a, b) => a.length > b.length || (a.length === b.length && a >= b);
    let pending = null;
    let paused = false;
    let uncertain = false;
    let generation = 0;
    const clearError = () => {
        recipient.removeAttribute('aria-invalid');
        recipient.setAttribute('aria-describedby', 'recipient-help forms-settings-status');
        feedback.hidden = true;
    };
    const changed = () => !equal(read(), saved.values);
    const update = () => {
        // A pending acknowledgement must not remove the focused Save from the keyboard sequence.
        const moveToRecovery = paused && document.activeElement === button;
        button.disabled = paused;
        if (pending && !paused) button.setAttribute('aria-disabled', 'true');
        else button.removeAttribute('aria-disabled');
        if (moveToRecovery) recovery.querySelector('a[href]')?.focus();
        if (discard) discard.hidden = !!pending || paused || uncertain || !changed();
        root.dataset.unsaved = changed() || uncertain || !!pending ? 'true' : 'false';
        root.dataset.savePaused = paused ? 'true' : 'false';
        if (paused) status.textContent = 'Saving is paused. Keep this page open while you compare your edits with a fresh copy.';
        else if (pending) status.textContent = 'Saving email settings… You can keep editing.';
        else if (!feedback.hidden) status.textContent = 'Check the email address before saving.';
        else status.textContent = changed() ? 'You have unsaved email settings. Choose Save email settings when ready.' : 'Email settings are saved.';
    };
    const pause = (message, current) => {
        paused = true;
        uncertain = true;
        if (confirmedHeading) confirmedHeading.textContent = 'Last confirmed in this tab';
        if (confirmedRecipientHeading) confirmedRecipientHeading.textContent = 'Last confirmed recipient';
        clearError();
        reason.textContent = message;
        interruption.hidden = false;
        recovery.hidden = false;
        if (current && valid(current)) {
            comparison.textContent = 'Currently saved address: ' + (current.values.recipient || 'No address saved')
                + '. Email alerts are ' + (current.values.enabled ? 'requested' : 'off') + '. Your edits remain below.';
            comparison.hidden = false;
        }
    };
    const revealIfClipped = target => {
        if (feedback.hidden || document.activeElement !== target) return;
        const end = target === button ? feedback : target;
        if (target.getBoundingClientRect().top < 6 || end.getBoundingClientRect().bottom > innerHeight - 6) {
            target.scrollIntoView({ block: target === button ? 'start' : 'center' });
        }
    };
    const revealCorrection = target => {
        revealIfClipped(target);
        // A pending viewport change can reflow the panel after the response.
        requestAnimationFrame(() => revealIfClipped(target));
    };
    correction.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        // Repeated corrections can target the same fragment. Reveal the field each time.
        event.preventDefault();
        recipient.focus({ preventScroll: true });
        revealCorrection(recipient);
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending || paused || !form.reportValidity()) return;
        const sent = read();
        const sentRevision = revision.value;
        const controller = new AbortController();
        const operation = { controller, generation: ++generation };
        const body = new URLSearchParams(new FormData(form));
        const timer = setTimeout(() => controller.abort(), 30000);
        pending = operation;
        clearError();
        update();
        try {
            const response = await fetch(form.action, {
                method: 'POST', credentials: 'same-origin', redirect: 'error',
                headers: { Accept: 'application/json' }, body, signal: controller.signal,
            });
            if (!response.headers.get('content-type')?.toLowerCase().includes('application/json')) throw new Error('Unverified response');
            const result = await response.json();
            if (operation.generation !== generation) return;
            if (response.ok && result?.ok === true && valid(result.snapshot)
                && atLeast(result.snapshot.revision, sentRevision)
                && result.snapshot.values.recipient === sent.recipient.trim() && result.snapshot.values.enabled === sent.enabled) {
                // A receipt updates the baseline, while typing made during the request stays in the fields.
                if (recipient.value === sent.recipient) recipient.value = result.snapshot.values.recipient;
                if (enabled.checked === sent.enabled) enabled.checked = result.snapshot.values.enabled;
                saved = result.snapshot;
                revision.value = saved.revision;
                recipient.defaultValue = saved.values.recipient;
                enabled.defaultChecked = saved.values.enabled;
                inactive.hidden = saved.sending_active;
                if (confirmedPreference) confirmedPreference.textContent = saved.values.enabled ? 'Email alerts requested' : 'Email alerts off';
                if (confirmedRecipient) confirmedRecipient.textContent = saved.values.recipient || 'No address saved';
                uncertain = false;
                comparison.hidden = true;
            } else if (response.status === 422 && result?.ok === false && typeof result.errors?.recipient === 'string') {
                // Required-address errors depend on the enabled preference as well as the address.
                if (equal(read(), sent)) {
                    recipient.setAttribute('aria-invalid', 'true');
                    recipient.setAttribute('aria-describedby', 'recipient-error recipient-help forms-settings-status');
                    error.textContent = result.errors.recipient;
                    feedback.hidden = false;
                } else {
                    clearError();
                }
            } else {
                pause(response.status === 409 ? 'These settings changed in another tab. Compare a fresh copy before making another change.'
                    : 'Saving could not be confirmed. Keep your edits and review a fresh copy before making another change.',
                response.status === 409 ? result.current : null);
            }
        } catch {
            if (operation.generation === generation) pause('Saving could not be confirmed. Keep your edits and review a fresh copy before making another change.');
        } finally {
            clearTimeout(timer);
            if (operation.generation === generation) {
                pending = null;
                update();
                // Keep focus on Save and the next Tab on the correction link.
                if (!feedback.hidden) revealCorrection(button);
            }
        }
    });
    discard?.addEventListener('click', () => {
        if (pending || paused || uncertain || !changed()) return;
        recipient.value = saved.values.recipient;
        enabled.checked = saved.values.enabled;
        clearError();
        update();
        recipient.focus();
        status.textContent = 'Unsaved edits discarded. Your saved settings did not change.';
    });
    const input = () => { if (!paused) clearError(); update(); };
    form.addEventListener('input', input);
    form.addEventListener('change', input);
    window.addEventListener('beforeunload', event => {
        if (!changed() && !pending && !uncertain) return;
        event.preventDefault(); event.returnValue = '';
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        ++generation;
        pending?.controller.abort();
        pending = null;
        pause('This page was restored from browser history. Keep your edits and compare a fresh copy before saving.');
        update();
    });
    form.dataset.inlineActive = 'true';
    update();
})();
