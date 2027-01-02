// An explicit IMAP save adds one copy. Never treat a timeout as permission
// to repeat an APPEND, even when the customer minimizes and resumes.
export function mailboxDrafts({composer, fields, recipients, request, expire, edit}) {
    const panel = document.querySelector('#mailbox-copy');
    if (!panel) return null;
    const button = panel.querySelector('#store-copy');
    const check = panel.querySelector('#check-copy');
    const feedback = panel.querySelector('#copy-status');
    const saved = document.querySelector('#saved-copy');
    const editButton = saved.querySelector('#edit-draft');
    const context = document.querySelector('#organize').dataset.context;
    let state = null;
    let waiting = false;
    let controls = [];

    function busy(value) {
        waiting = value;
        if (value) {
            controls = [...composer.querySelectorAll('button:enabled, input:enabled, textarea:enabled')];
            for (const node of controls) node.disabled = true;
            button.textContent = 'Saving…';
        } else {
            for (const node of controls) node.disabled = false;
            controls = [];
            button.textContent = 'Save a copy';
        }
    }

    // Remember only the last submitted revision of this unlocked tab draft.
    // Input is also fired for Undo, or for adding and then removing a Cc row.
    function revision() {
        const [to, subject, body] = fields.map(field => field.value);
        return {to, subject, body, cc: recipients.values()};
    }

    function matches({to, subject, body, cc}) {
        const last = state?.revision;
        return last && last.to === to && last.subject === subject && last.body === body
            && last.cc.length === cc.length && last.cc.every((value, i) => value === cc[i]);
    }

    function refresh() {
        const same = state && matches(revision());
        const message = !state ? '' : same ? state.message : state.unknown
            ? 'Edited since the unconfirmed save. Check your drafts folder before adding another copy.'
            : 'Edited since the last save. Saving again adds a separate copy.';
        if (feedback.textContent !== message) feedback.textContent = message;
        feedback.toggleAttribute('data-error', Boolean(state?.unknown));
        button.setAttribute('aria-disabled', String(Boolean(same)));
        check.hidden = !state;
    }

    function restore(next = null) {
        busy(false);
        state = next;
        refresh();
    }

    function result(revision, message, unknown) {
        restore({revision, message, unknown});
        button.focus();
        feedback.scrollIntoView({block: 'nearest'});
    }

    composer.addEventListener('input', () => { if (!waiting) refresh(); });
    button.addEventListener('click', () => {
        if (waiting || expire()) return;
        const submitted = revision();
        if (matches(submitted)) return refresh();
        const {to, subject, body, cc} = submitted;
        if (![to, subject, body, ...cc].some(value => value.trim())) {
            feedback.textContent = 'Enter a recipient, subject or message before saving.';
            fields[2].focus();
            return;
        }
        busy(true);
        request({action: 'save-draft', context, to, cc: JSON.stringify(cc), subject, body}, feedback, data => {
            if (!data.uid || !data.validity || !data.label || !data.folder) throw Error('Incomplete draft receipt');
            result(submitted, 'Copy saved in ' + data.label + '.', false);
        }, reason => {
            if (['quota', 'invalid_draft', 'no_drafts'].includes(reason)) {
                busy(false);
                button.focus();
                feedback.scrollIntoView({block: 'nearest'});
            } else {
                result(submitted, 'Save not confirmed. Check your drafts folder before saving again. You can still download this copy.', true);
            }
        });
    });

    return {
        busy: () => waiting, state: () => state, restore,
        show(copy) {
            saved.querySelector('bdi').textContent = (copy.to ? 'To ' + copy.to : 'No To address yet') +
                (copy.cc.length ? ' · Cc (' + copy.cc.length + ')' : '');
            saved.hidden = false;
            editButton.onclick = () => edit(copy);
        },
        clearLetter() {
            saved.hidden = true;
            saved.querySelector('bdi').textContent = '';
            editButton.onclick = null;
        },
    };
}
