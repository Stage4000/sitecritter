// These are the only mailto fields Builder can round-trip. Leave links with
// other headers entirely in the author's hands until they choose Replace.
const invalidRecipient = address => /[\s?#%&,;\\]/.test(address);

function readEmail(url) {
    if (!/^mailto:/i.test(url)) return {address: '', subject: '', body: ''};
    const parts = url.slice(7).split('?');
    const address = parts[0];
    if (parts.length > 2 || !address || invalidRecipient(address)) return null;
    const fields = new Map();
    // In a mailto URI, a literal + is a plus sign, including in a subject.
    for (const pair of parts.length === 2 ? parts[1].split('&') : []) {
        const match = /^(subject|body)=([^#]*)$/i.exec(pair);
        if (!match) return null;
        const name = match[1].toLowerCase();
        if (fields.has(name)) return null;
        try {
            const value = decodeURIComponent(match[2]);
            if (invalidText(value, name === 'body')) return null;
            fields.set(name, value.replace(/\r\n/g, '\n'));
        } catch {
            return null;
        }
    }
    return {address, subject: fields.get('subject') || '', body: fields.get('body') || ''};
}

function invalidText(value, multiline) {
    const text = multiline ? value.replace(/\r?\n/g, '') : value;
    return /[\u0000-\u001f\u007f]|[\ud800-\udfff]/u.test(text);
}

export function emailDestination(panel, address, original, update) {
    const find = key => panel.querySelector('[data-email-' + key + ']');
    const region = panel.querySelector('[data-link-email]');
    const existing = find('existing');
    const fields = find('fields');
    const subject = find('subject');
    const body = find('body');
    const replace = find('replace');
    const seed = readEmail(original);
    address.value = seed?.address || '';
    if (!seed || !address.validity.valid || address.value !== seed.address) {
        existing.hidden = false;
        fields.hidden = true;
        address.value = '';
    } else {
        subject.value = seed.subject;
        body.value = seed.body;
    }

    replace.addEventListener('click', () => {
        existing.hidden = true;
        fields.hidden = false;
        update();
        address.focus();
    });
    for (const field of [subject, body]) field.addEventListener('input', update);

    function choice() {
        if (fields.hidden) return {url: '', hint: 'Your original email link is unchanged.'};
        const to = address.value.trim();
        find('to').textContent = to || 'Your email address';
        find('title').textContent = subject.value || 'No subject';
        find('message').textContent = body.value || 'The visitor writes their message here.';
        const invalid = !address.validity.valid || invalidRecipient(to);
        address.setAttribute('aria-invalid', String(invalid));
        const badSubject = invalidText(subject.value, false);
        const badBody = invalidText(body.value, true);
        subject.setAttribute('aria-invalid', String(badSubject));
        body.setAttribute('aria-invalid', String(badBody));
        if (!to) return {url: '', hint: 'Enter a public email address. Everything in this link will be visible to visitors.'};
        if (invalid) return {url: '', hint: 'Enter one email address without any extra options.'};
        if (badSubject || badBody) {
            return {url: '', hint: 'Remove control characters from the ' + (badSubject ? 'subject.' : 'message.')};
        }
        const hint = 'The address and draft will be public when you publish. Visitors can edit the email before sending.';
        if (to === seed?.address && subject.value === seed.subject && body.value === seed.body) {
            return {url: original, hint};
        }
        // Encode each value separately. Only a body may contain line breaks.
        const options = [];
        if (subject.value) options.push('subject=' + encodeURIComponent(subject.value));
        if (body.value) options.push('body=' + encodeURIComponent(body.value.replace(/\n/g, '\r\n')));
        return {url: 'mailto:' + to + (options.length ? '?' + options.join('&') : ''), hint};
    }

    return {
        show(visible) { region.hidden = !visible; },
        field: () => fields.hidden ? replace : address,
        choice,
    };
}
