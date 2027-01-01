// Group replies are available only for a complete, visible audience. Never
// guess an alias, fill in a missing recipient or infer the delivery envelope.
function groupAudience(message, mailbox) {
    const {to, cc, reply, from} = message;
    if (!reply || reply !== from || to?.incomplete !== false || cc?.incomplete !== false ||
        !Array.isArray(to.addresses) || !Array.isArray(cc.addresses)) return null;
    const input = document.createElement('input');
    input.type = 'email';
    function usable(value) {
        if (typeof value !== 'string' || value.length > 254 ||
            !/^[!-~]+$/.test(value) || /^\.|\.\.|\.@/.test(value)) return false;
        input.value = value;
        return input.value === value && input.validity.valid;
    }
    const visible = [...to.addresses, ...cc.addresses];
    if (![reply, mailbox, ...visible].every(usable)) return null;
    const self = mailbox.toLowerCase();
    if (reply.toLowerCase() === self || !visible.some(value => value.toLowerCase() === self)) return null;

    const seen = new Set([self, reply.toLowerCase()]);
    const copies = [];
    for (const address of visible) {
        const key = address.toLowerCase();
        if (seen.has(key)) continue;
        seen.add(key);
        copies.push(address);
    }
    return copies.length && copies.length <= 5 ? {to: reply, copies} : null;
}

export function reviewDrafts(mailbox, available, compose, subjectLimit, bodyLimit) {
    const id = name => document.getElementById(name);
    const group = id('group-reply');
    const forward = id('forward-text');
    const review = id('draft-review');
    const title = id('draft-review-title');
    const help = id('draft-review-help');
    const note = id('draft-review-note');
    const list = id('draft-audience');
    const confirm = id('create-reviewed-draft');
    let pending = null;

    function close() {
        pending = null;
        if (review.open) review.close();
        list.replaceChildren();
        title.textContent = help.textContent = note.textContent = confirm.textContent = '';
    }

    function clear() {
        close();
        group.hidden = forward.hidden = true;
        group.onclick = forward.onclick = null;
    }

    function recipients(label, values) {
        const term = document.createElement('dt');
        const row = document.createElement('dd');
        term.textContent = label;
        for (const value of values) {
            const line = document.createElement('bdi');
            line.textContent = value;
            row.append(line);
        }
        list.append(term, row);
    }

    function open(draft) {
        if (!available() || review.open) return;
        pending = draft;
        const all = draft.copies.length > 0;
        list.hidden = !all;
        if (all) {
            title.textContent = 'Review ' + (1 + draft.copies.length) + ' recipients';
            help.textContent = 'Everyone listed will see all To and Cc addresses.';
            recipients('To', [draft.to]);
            recipients('Cc', draft.copies);
            note.textContent = 'Check these addresses before writing. Your draft starts without the original text, files or thread headers.';
            confirm.textContent = 'Create group draft';
        } else {
            title.textContent = 'Forward this text?';
            help.textContent = 'Start a new draft with the subject and displayed message text. You choose the recipient.';
            note.textContent = 'Attachments, address fields and thread headers stay out. Check the text for private details before sharing.';
            confirm.textContent = 'Create forwarding draft';
        }
        review.showModal();
    }

    id('close-draft-review').addEventListener('click', close);
    review.addEventListener('cancel', event => {
        event.preventDefault();
        close();
    });
    confirm.addEventListener('click', () => {
        if (!pending || !review.open || !available()) return;
        const draft = pending;
        close();
        compose(draft);
    });

    function show(message) {
        clear();
        if (message.draft || message.isDraft) return;
        const subject = message.subject || '';
        const audience = groupAudience(message, mailbox);
        const replyTitle = /^re:/i.test(subject) ? subject : 'Re: ' + subject;
        if (audience && replyTitle.length <= subjectLimit) {
            group.hidden = false;
            group.onclick = () => open({...audience, subject: replyTitle, body: ''});
        }
        const forwardTitle = /^fwd?:/i.test(subject) ? subject : 'Fwd: ' + subject;
        if (!message.shortened && message.text?.trim() && forwardTitle.length <= subjectLimit) {
            const body = '\n\n-------- Forwarded text --------\n' + message.text;
            if (body.length > bodyLimit) return;
            forward.hidden = false;
            forward.onclick = () => open({to: '', copies: [], subject: forwardTitle, body});
        }
    }
    return {show, clear};
}
