// Only typed addresses, restored drafts or an explicitly reviewed audience
// belong to the composer. Opening a letter never changes these fields.
export function draftRecipients(root) {
    const byId = id => document.getElementById(id);
    const to = byId('to');
    const rows = byId('cc-rows');
    const add = byId('add-cc');
    const review = byId('address-review');
    const error = byId('address-error');
    const limit = 5;
    const inputs = () => Array.from(rows.querySelectorAll('input'));
    const values = () => inputs().map(input => input.value);
    const changed = () => root.dispatchEvent(new Event('input', {bubbles: true}));

    function clearError() {
        const field = root.querySelector('[aria-invalid]');
        if (field) {
            field.removeAttribute('aria-invalid');
            if (field === to) field.removeAttribute('aria-describedby');
            else field.setAttribute('aria-describedby', 'cc-help');
        }
        error.hidden = true;
        error.textContent = '';
        if (error.parentElement !== root) root.append(error);
    }

    function refresh() {
        clearError();
        const copies = inputs();
        byId('copies').hidden = review.hidden = !copies.length;
        add.hidden = copies.length >= limit;
        add.querySelector('span').textContent = copies.length ? 'Add another Cc' : 'Add Cc';
        const list = review.querySelector('dl');
        list.replaceChildren();
        if (!copies.length) return;
        for (const [i, input] of [to, ...copies].entries()) {
            const label = i ? 'Cc ' + i : 'To';
            if (i) {
                const row = input.parentElement;
                input.id = 'cc-' + i;
                const name = row.querySelector('label');
                name.htmlFor = input.id;
                name.textContent = label;
                row.querySelector('button').setAttribute('aria-label', 'Remove ' + label);
            }
            const term = document.createElement('dt');
            const address = document.createElement('dd');
            term.textContent = label;
            address.dir = 'ltr';
            address.textContent = input.value || 'Address needed';
            list.append(term, address);
        }
    }

    function append(value) {
        const row = byId('cc-template').content.firstElementChild.cloneNode(true);
        const field = row.querySelector('input');
        field.value = value;
        row.querySelector('button').addEventListener('click', () => {
            const next = row.nextElementSibling?.querySelector('input');
            row.remove();
            refresh();
            changed();
            (next || add).focus();
        });
        rows.append(row);
        return field;
    }

    function restore(copies) {
        rows.replaceChildren();
        copies.forEach(append);
        refresh();
    }

    function reject(field, reason) {
        error.textContent = field.labels[0].textContent + ' — ' + reason;
        field.parentElement.append(error);
        error.hidden = false;
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-describedby', 'address-error');
        field.focus();
        return false;
    }

    function valid() {
        refresh();
        const seen = new Set();
        for (const field of [to, ...inputs()]) {
            const value = field.value;
            // One spare character beyond the export limit means pasting a
            // long address cannot silently export its first 254 characters.
            if (value.length > 254) return reject(field, 'Use an address of 254 characters or fewer.');
            if (!field.validity.valid || !/^[!-~]+$/.test(value) || /^\.|\.\.|\.@/.test(value)) {
                return reject(field, 'Enter one email address, like alex@example.com.');
            }
            const key = value.toLowerCase();
            if (seen.has(key)) return reject(field, 'This address is already listed. Change or remove this copy.');
            seen.add(key);
        }
        return true;
    }

    add.addEventListener('click', () => {
        if (rows.childElementCount >= limit) return;
        const input = append('');
        refresh();
        changed();
        input.focus();
    });
    root.addEventListener('input', event => {
        if (event.target instanceof HTMLInputElement) refresh();
    });
    byId('edit-addresses').addEventListener('click', () => to.focus());
    return {values, valid, restore, hasCopies: () => rows.childElementCount > 0};
}
