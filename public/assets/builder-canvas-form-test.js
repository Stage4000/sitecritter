import {previewFrame} from './builder-canvas-preview.js?v=6';

// The canvas renderer only receives the owner's block. Trial input lives in
// a sandboxed document with no form, POST target, attempt token or scripts.
export function connectFormTest({dialog, signal, payload, render, prepare, saving}) {
    const source = dialog.querySelector('[data-contact-tools]').content;
    dialog.addEventListener('click', event => {
        if (!event.target.closest('[data-contact-try]') || saving.snapshot().busy) return;
        prepare();
        const snapshot = payload.value;
        const block = JSON.parse(snapshot).find(item => item.type === 'form');
        if (!block?.enabled) return;
        const trial = source.querySelector('.contact-test').cloneNode(true);
        const get = selector => trial.querySelector(selector);
        const paper = get('[data-test-paper]');
        const status = get('[data-test-status]');
        const retry = get('[data-test-retry]');
        const back = get('[data-test-back]');
        const sizes = get('[data-test-size]');
        const results = get('[data-test-results]');
        const inbox = get('[data-test-inbox]');
        const [fit, phone] = sizes.querySelectorAll('button');
        const [confirmation, answer] = results.querySelectorAll('button');
        const controller = new AbortController();
        const close = () => trial.close();
        signal.addEventListener('abort', close, {once: true});
        trial.addEventListener('close', () => {
            controller.abort();
            signal.removeEventListener('abort', close);
            trial.remove();
        }, {once: true});
        trial.addEventListener('keydown', e => e.stopPropagation());
        get('[data-test-close]').addEventListener('click', close);
        dialog.append(trial);
        trial.showModal();

        function setSize(narrow) {
            paper.classList.toggle('test-phone', narrow);
            fit.setAttribute('aria-pressed', String(!narrow));
            phone.setAttribute('aria-pressed', String(narrow));
        }
        fit.onclick = () => setSize(false);
        phone.onclick = () => setSize(true);

        function start(doc, frame) {
            const area = doc.querySelector('#contact .contact-form');
            const send = area?.querySelector('button[type="button"]:disabled');
            if (!send || doc.querySelector('form,script,input[type=hidden]')) throw new Error();
            doc.querySelectorAll('a').forEach(link => link.removeAttribute('href'));
            const field = name => area.querySelector('[name="' + name + '"]');
            const fields = [...area.querySelectorAll('input,textarea')];
            fields.forEach(input => {
                input.disabled = false;
                input.autocomplete = 'off';
            });
            field('name').value = 'Sample visitor';
            field('email').value = 'visitor@example.invalid';
            field('message').value = 'Could you tell me more?';
            send.disabled = false;
            frame.hidden = false;
            sizes.hidden = false;
            const hint = 'Use “' + send.textContent.trim() + '” to preview the confirmation and inbox message.';
            status.textContent = hint;
            area.addEventListener('input', () => { status.textContent = hint; });
            doc.addEventListener('keydown', e => {
                if (e.key === 'Escape' && !e.isComposing) {
                    e.preventDefault();
                    close();
                }
            });

            const receipt = previewFrame('Sample visitor confirmation');
            receipt.hidden = true;
            receipt.srcdoc = source.querySelector('.contact-receipt iframe').dataset.receiptHtml;
            receipt.addEventListener('load', () => {
                const note = receipt.contentDocument?.querySelector('.site-note');
                if (note && block.success_message?.trim()) note.textContent = block.success_message.trim();
            });
            paper.append(receipt);
            function review(showInbox) {
                inbox.hidden = !showInbox;
                receipt.hidden = showInbox;
                confirmation.setAttribute('aria-pressed', String(!showInbox));
                answer.setAttribute('aria-pressed', String(showInbox));
                inbox.scrollTop = 0;
            }
            confirmation.onclick = () => review(false);
            answer.onclick = () => review(true);
            back.onclick = () => {
                receipt.hidden = inbox.hidden = back.hidden = results.hidden = true;
                frame.hidden = sizes.hidden = status.hidden = false;
                send.focus();
            };
            send.onclick = () => {
                for (const input of fields) {
                    if (!input.reportValidity()) return;
                    if (input.required && input.type !== 'radio' && !input.value.trim()) {
                        input.focus();
                        status.textContent = 'Fill in the required field to try your form.';
                        return;
                    }
                }
                const selected = area.querySelector('input[type=radio]:checked');
                const label = selected?.value ? selected.closest('label').querySelector('span').textContent : '';
                get('[data-sender]').textContent = field('name').value.trim();
                get('[data-contact-details]').textContent = [field('email').value.trim(), field('phone')?.value.trim()].filter(Boolean).join(' · ');
                get('[data-message-copy]').textContent = field('message').value.trim();
                get('.sample-answer').hidden = !label;
                get('.sample-answer dt').textContent = label ? block.choice.label : '';
                get('.sample-answer dd').textContent = label;
                frame.hidden = sizes.hidden = status.hidden = true;
                back.hidden = results.hidden = false;
                review(false);
                confirmation.focus();
                receipt.contentWindow?.scrollTo(0, 0);
            };
            return field('name');
        }

        let loading = false;
        async function load(retrying = false) {
            if (loading) return;
            loading = true;
            sizes.hidden = true;
            if (retrying) retry.setAttribute('aria-disabled', 'true');
            else retry.hidden = true;
            status.textContent = 'Loading your draft…';
            const failed = message => {
                paper.querySelectorAll('iframe').forEach(frame => frame.remove());
                status.textContent = message || 'Couldn’t open this form. Your edits are still here.';
                retry.removeAttribute('aria-disabled');
                retry.hidden = false;
                loading = false;
            };
            try {
                const {html, issue} = await render(controller.signal, {blocks: JSON.stringify([block])});
                if (!trial.open) return;
                if (!html || issue) return failed(issue);
                const frame = previewFrame('Try the visitor form');
                frame.hidden = true;
                frame.srcdoc = html;
                frame.addEventListener('load', () => {
                    if (!trial.open) return;
                    if (snapshot !== payload.value) return failed('The draft changed. Close the test and open it again.');
                    try {
                        const first = start(frame.contentDocument, frame);
                        const restoreFocus = retrying && document.activeElement === retry;
                        retry.hidden = true;
                        retry.removeAttribute('aria-disabled');
                        loading = false;
                        if (restoreFocus) first.focus();
                    } catch { failed(); }
                }, {once: true});
                paper.append(frame);
            } catch {
                if (trial.open) failed();
            }
        }
        retry.onclick = () => load(true);
        load();
    }, {signal});
}
