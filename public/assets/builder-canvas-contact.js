// Inputs in the canvas are inert. Map the surrounding label (and the
// submit button's painted bounds) to the real control in Block settings.
export function contactControl(event, fields) {
    const target = event.target;
    const form = target.closest('.contact-form');
    if (!form) return;
    const name = target.closest('label')?.querySelector('[name]')?.name;
    const setting = slot => fields.querySelector('[data-contact-setting="' + slot + '"] input');
    if (target.closest('.contact-choice')) {
        const option = target.closest('label')?.querySelector('input')?.value;
        if (/^[0-5]$/.test(option)) return fields.querySelector('[data-choice-option="' + option + '"]');
        return fields.querySelector('[data-choice-label]');
    }
    if (name === 'message') return setting(target.closest('small') ? 'message_hint' : 'message_label');
    if (name === 'phone') return setting('phone');
    const box = form.querySelector('button')?.getBoundingClientRect();
    if (box && event.clientX >= box.left && event.clientX <= box.right &&
        event.clientY >= box.top && event.clientY <= box.bottom) return setting('submit');
    return fields.querySelector('[data-contact-required]');
}

function showReceipt(dialog, source, message) {
    const preview = source.cloneNode(true);
    const frame = preview.querySelector('iframe');
    const close = () => preview.close();
    preview.querySelector('[data-close-receipt]').addEventListener('click', close);
    preview.addEventListener('keydown', event => event.stopPropagation());
    preview.addEventListener('close', () => preview.remove(), {once: true});
    frame.addEventListener('load', () => {
        if (!preview.open) return;
        const note = frame.contentDocument?.querySelector('.site-note');
        if (note && message) note.textContent = message;
    });
    // Only the inert server template enters srcdoc. The note is plain text,
    // including when the author pastes markup into a draft.
    frame.srcdoc = frame.dataset.receiptHtml;
    dialog.append(preview);
    preview.showModal();
}

export function mountContact({dialog, content, settings, layout, mount}) {
    const fragment = dialog.querySelector('[data-contact-tools]').content.cloneNode(true);
    const group = fragment.querySelector('.visual-contact');
    const designs = fragment.querySelector('.visual-contact-layouts');
    const receipt = fragment.querySelector('.contact-receipt');
    const restore = [];
    for (const control of content.querySelectorAll('[data-contact-setting]')) {
        const slot = group.querySelector('[data-contact-slot="' + control.dataset.contactSetting + '"]');
        restore.push(mount(control, slot));
    }
    const select = layout.querySelector('select');
    const options = designs.querySelectorAll('button');
    const shown = group.querySelector('[data-contact-slot=enabled] input');
    const phone = group.querySelector('[data-contact-slot=phone] input');
    const message = group.querySelector('[data-contact-slot=receipt] textarea');
    const required = group.querySelector('[data-contact-required]');
    const status = group.querySelector('[data-contact-status]');
    function sync() {
        const choice = group.querySelector('.studio-question.has-question');
        const count = 3 + Number(phone.checked) + Number(!!choice);
        group.querySelector('[data-contact-count]').textContent = count + ' fields';
        required.textContent = 'Name, email and message are required.' + (phone.checked ? ' Phone is optional.' : '')
            + (choice?.querySelector('input[type=checkbox]')?.checked ? ' Visitors must also choose an answer.' : '');
        group.querySelector('[data-contact-try]').hidden = !shown.checked;
        status.textContent = shown.checked ? 'Test with sample details before publishing.'
            : 'Hidden on this draft. Check any buttons that link to this form before publishing.';
        group.classList.toggle('contact-off', !shown.checked);
        for (const button of options) {
            button.setAttribute('aria-pressed', String(select.value === button.dataset.contactChoice));
        }
    }
    for (const button of options) {
        button.addEventListener('click', () => {
            if (button.dataset.contactChoice === select.value) return;
            select.value = button.dataset.contactChoice;
            select.dispatchEvent(new Event('change', {bubbles: true}));
        });
    }
    group.addEventListener('change', sync);
    group.querySelector('[data-contact-slot=choice]').addEventListener('click', sync);
    select.addEventListener('change', sync);
    group.querySelector('[data-contact-preview]').addEventListener('click', () => showReceipt(dialog, receipt, message.value.trim()));
    settings.prepend(designs);
    content.append(group);
    sync();
    return () => {
        select.removeEventListener('change', sync);
        for (const reset of restore) reset();
        group.remove();
        designs.remove();
    };
}
