import {collectWriting, compareWriting, proposeWriting} from './builder-writing-review.js?v=1';

function eligible(form) {
    return window.BroadcastChannel && crypto.subtle && window.structuredClone && window.HTMLDialogElement?.prototype.showModal
        && /^[1-9]\d*(?::[1-9]\d*){3}$/.test(form.dataset.writingOwner || '') && form.dataset.inlineActive === 'true'
        && form.querySelector('[data-stack-mode]')?.value === 'blocks'
        && form.elements.namedItem('access_visibility')?.value !== 'members'
        && form.querySelector('#block-studio:not([hidden])') && location.pathname === form.getAttribute('action');
}

// A one-use rendezvous on the same origin. A different browser session, editor
// or account cannot join using the fragment alone. No token or prose in URLs,
// browser storage, postMessage to an opener, or request bodies.
async function channelScope(form) {
    const token = form.elements.namedItem('_csrf')?.value;
    if (!token) throw new Error('Missing session');
    const input = JSON.stringify(['builder-writing-v1', location.pathname, form.dataset.writingOwner, token]);
    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(input));
    return [...new Uint8Array(digest)].join('.') + '/';
}

export async function offerWriting({form, recovery, before, revision, current}) {
    if (!before || !eligible(form)) return;
    const scope = await channelScope(form);
    const payload = form.querySelector('[data-stack-input]');
    const original = JSON.parse(before);
    if (!current() || !Array.isArray(original) || !payload) return;
    const control = document.createElement('button');
    control.type = 'button';
    control.className = 'btn btn-primary text-wrap';
    control.style.minHeight = '44px';
    control.textContent = 'Recover writing in a new tab';
    control.setAttribute('aria-describedby', 'writing-rescue-note');
    const note = document.createElement('p');
    note.id = 'writing-rescue-note';
    note.className = 'small mt-2 mb-0';
    const hint = 'Compare changed passages with the saved page. Keep this tab open for settings, photos and anything you need to copy by hand.';
    note.textContent = hint;
    const end = new AbortController();
    const {signal} = end;
    let stop;
    const reset = () => {
        stop?.();
        control.remove();
        note.remove();
        end.abort();
    };
    window.addEventListener('pagehide', reset, {once:true, signal});
    const update = () => {
        const available = current() && eligible(form) && collectWriting(original, JSON.parse(payload.value));
        control.hidden = note.hidden = !available;
    };
    control.addEventListener('click', () => {
        stop?.();
        if (!current() || !eligible(form)) return;
        const local = payload.value;
        const packet = collectWriting(original, JSON.parse(local));
        if (!packet) return;
        const key = [...crypto.getRandomValues(new Uint8Array(16))].map(n => n.toString(16).padStart(2, '0')).join('');
        const failed = () => {
            stop?.();
            note.textContent = 'If the new tab did not open, use Review changes to copy your writing, then open the saved page to compare.';
        };
        try {
            note.textContent = hint;
            const channel = new BroadcastChannel(scope + key);
            const timer = setTimeout(failed, 45000);
            stop = () => { clearTimeout(timer); channel.close(); };
            channel.onmessage = event => {
                if (event.data !== 'ready') return;
                const valid = current() && eligible(form) && local === payload.value;
                channel.postMessage(valid ? {revision, packet} : null);
                stop();
            };
            window.open(location.pathname + '#rescue-' + key, '_blank', 'noopener,noreferrer');
        } catch { failed(); }
    });
    recovery.after(control);
    recovery.parentElement.after(note);
    form.addEventListener('builder:block-change', update, {signal});
    form.elements.namedItem('access_visibility')?.addEventListener('change', update, {signal});
    update();
}

function requestWriting(scope, key, signal) {
    return new Promise(resolve => {
        const channel = new BroadcastChannel(scope + key);
        const finish = value => {
            clearTimeout(timer);
            signal.removeEventListener('abort', cancel);
            channel.close();
            resolve(value);
        };
        const cancel = () => finish(null);
        const timer = setTimeout(cancel, 10000);
        signal.addEventListener('abort', cancel, {once:true});
        channel.onmessage = event => finish(event.data);
        channel.onmessageerror = cancel;
        channel.postMessage('ready');
    });
}

export async function receiveWriting({form, key, recovery, read, focus}) {
    const revision = form.elements.namedItem('access_revision');
    const opening = revision.value;
    const source = read();
    const snapshot = JSON.stringify(source);
    const fresh = () => eligible(form) && form.dataset.unsaved === 'false' && form.dataset.draftPaused !== 'true'
        && form.getAttribute('aria-busy') === 'false' && opening === revision.value
        && read() === source && JSON.stringify(source) === snapshot;
    if (!fresh() || document.querySelector('dialog[open]')) throw new Error('Comparison unavailable');

    const panel = document.querySelector('[data-writing-comparison]').content.querySelector('dialog').cloneNode(true);
    const find = selector => panel.querySelector(selector);
    find('[data-writing-title]').textContent = form.elements.namedItem('title').value;
    const list = find('ol');
    const status = find('[role="status"]');
    const apply = find('[data-writing-apply]');
    const close = find('[data-writing-close]');
    const lifetime = new AbortController();
    const {signal} = lifetime;
    let destination;
    const dismiss = () => panel.close();
    window.addEventListener('pagehide', dismiss, {once:true, signal});
    close.addEventListener('click', dismiss);
    panel.addEventListener('close', () => {
        lifetime.abort();
        panel.remove();
        if (destination !== undefined) focus(destination);
        else form.querySelector('[data-canvas-open]:not([hidden])')?.focus();
    }, {once:true});
    form.after(panel);
    panel.showModal();
    const scope = await channelScope(form);
    if (!panel.open) return;
    const reply = await requestWriting(scope, key, signal);
    if (!panel.open) return;
    if (!reply || !fresh() || !/^[1-9]\d{0,18}$/.test(reply.revision) || BigInt(opening) <= BigInt(reply.revision)) {
        status.textContent = 'Could not compare tabs. Check the saved page and use Review changes in the other tab to copy your writing.';
        return;
    }
    const rows = compareWriting(source, reply.packet);
    if (!rows.length) {
        status.textContent = 'No matching fields. The sections may have changed. Copy your writing from Review changes in the other tab.';
        return;
    }
    const options = new Map();
    for (const row of rows) {
        const {field, value, reason} = row;
        const item = find('template').content.firstElementChild.cloneNode(true);
        const check = item.querySelector('input');
        const label = (field.index + 1) + '. ' + recovery.names[source[field.index].type] + ' · ' + field.label;
        item.querySelector('strong').textContent = label;
        const descriptions = [];
        for (const [name, text] of [['saved', field.value], ['local', value]]) {
            const target = item.querySelector('[data-writing-' + name + ']');
            target.textContent = text;
            target.parentElement.id = 'writing-' + name + '-' + list.childElementCount;
            descriptions.push(target.parentElement.id);
        }
        if (reason) {
            check.remove();
            item.querySelector('small').textContent = reason;
            item.classList.add('is-protected');
        } else {
            options.set(check, row);
            check.setAttribute('aria-label', 'Use unsaved ' + label);
            check.setAttribute('aria-describedby', descriptions.join(' '));
        }
        list.append(item);
    }
    const selected = () => [...options].filter(([check]) => check.checked).map(([, row]) => row);
    const update = () => {
        const count = selected().length;
        const held = rows.length - options.size;
        status.textContent = options.size
            ? count + ' of ' + options.size + ' selected' + (held ? ' · ' + held + ' kept as saved' : '')
            : 'The saved page is protected. Copy any wording you still need by hand.';
        apply.disabled = !count;
    };
    list.addEventListener('change', update);
    find('[data-writing-guidance]').hidden = false;
    apply.hidden = !options.size;
    update();
    apply.addEventListener('click', () => {
        if (!fresh()) {
            status.textContent = 'This editor changed. Close this comparison and review your page before trying again.';
            apply.disabled = true;
            return;
        }
        const chosen = selected();
        if (!chosen.length) return;
        const {next, problem} = proposeWriting(source, chosen);
        const warning = problem || recovery.problem(next);
        if (warning) {
            status.textContent = warning;
            return;
        }
        destination = chosen[0].field.index;
        recovery.apply(next, destination);
        dismiss();
    });
}
