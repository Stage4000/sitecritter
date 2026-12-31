// An explicit IMAP save adds one copy. Never treat a timeout as permission
// to repeat an APPEND, even when the customer minimizes and resumes.
export function mailboxDrafts({composer, fields, recipients, request, expire, edit}) {
    const panel = document.querySelector('#mailbox-copy');
    if (!panel) return null;
    const button = panel.querySelector('#store-copy');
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

    function restore(next = null) {
        busy(false);
        state = next;
        feedback.textContent = state?.message || '';
        feedback.toggleAttribute('data-error', Boolean(state?.unknown));
        button.setAttribute('aria-disabled', String(Boolean(state)));
    }

    function result(message, unknown) {
        restore({message, unknown});
        button.focus();
        feedback.scrollIntoView({block: 'nearest'});
    }

    composer.addEventListener('input', () => { if (!waiting) restore(); });
    button.addEventListener('click', () => {
        if (waiting || state || expire()) return;
        const [to, subject, body] = fields.map(field => field.value);
        const cc = recipients.values();
        if (![to, subject, body, ...cc].some(value => value.trim())) {
            feedback.textContent = 'Enter a recipient, subject or message before saving.';
            fields[2].focus();
            return;
        }
        busy(true);
        request({action: 'save-draft', context, to, cc: JSON.stringify(cc), subject, body}, feedback, data => {
            if (!data.uid || !data.validity || !data.label || !data.folder) throw Error('Incomplete draft receipt');
            result('Copy saved in ' + data.label + '. Reopen it from Browse folders.', false);
        }, reason => {
            if (['quota', 'invalid_draft', 'no_drafts'].includes(reason)) {
                busy(false);
                button.focus();
                feedback.scrollIntoView({block: 'nearest'});
            } else {
                result('Save not confirmed. Check your drafts folder before saving again. You can still download this copy.', true);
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
