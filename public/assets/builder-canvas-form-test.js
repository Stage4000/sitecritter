import {canEditPreview} from './builder-canvas-preview-controls.js?v=photo-compare-composed-20270101';
import {previewFrame} from './builder-canvas-preview.js?v=photo-contact-checked-20261231';

// Compare the displayed options before combining a sample answer with the
// question from the draft. An older response can contain different choices.
export function sameQuestion(area, choice) {
    const legend = area.querySelector('.contact-choice legend');
    const options = [...area.querySelectorAll('input[type=radio]')];
    if (!choice) return !legend && !options.length;
    if (!legend || options.length !== choice.options.length + (choice.required ? 0 : 1)) return false;
    const text = value => value.trim().replace(/\s+/g, ' ');
    return text(legend.firstChild.textContent) === text(choice.label) && options.every((item, index) => {
        if (item.name !== 'choice_answer' || item.required !== choice.required) return false;
        if (index === choice.options.length) return item.value === '';
        return item.value === String(index)
            && text(item.closest('label').querySelector('span').textContent) === text(choice.options[index]);
    });
}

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
        const outside = get('[data-test-outside]');
        const sizes = get('[data-test-size]');
        const results = get('[data-test-results]');
        const inbox = get('[data-test-inbox]');
        const [fit, phone] = sizes.querySelectorAll('button');
        const [confirmation, answer, compare] = results.querySelectorAll('button');
        const details = get('[data-test-details]');
        const fill = get('[data-test-fill]');
        const clear = get('[data-test-clear]');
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

        function escape(event) {
            if (event.key === 'Escape' && !event.isComposing) {
                event.preventDefault();
                close();
            }
        }

        function start(doc, frame) {
            const area = doc.querySelector('#contact .contact-form');
            const send = area?.querySelector('button[type="button"]:disabled');
            if (!send || doc.querySelector('form,script,input[type=hidden],iframe')
                || !sameQuestion(area, block.choice)
                || (block.submit_label?.trim() && send.textContent.trim() !== block.submit_label.trim())) throw new Error();
            doc.querySelectorAll('a').forEach(link => link.removeAttribute('href'));
            const field = name => area.querySelector('[name="' + name + '"]');
            const fields = [...area.querySelectorAll('input,textarea')];
            fields.forEach(input => {
                input.disabled = false;
                input.autocomplete = 'off';
            });
            // As on the main canvas, some engines keep the preview scriptless
            // even for listeners installed by this parent document.
            const direct = canEditPreview(doc);
            const action = direct ? send : outside.querySelector('button');
            const hint = direct ? 'Use “' + send.textContent.trim() + '” to see the confirmation and inbox message.'
                : 'Fill in the form, then choose Preview result below.';
            function announce(text, issue = false) {
                status.toggleAttribute('data-issue', issue);
                status.textContent = text;
            }
            function sample() {
                field('name').value = 'Sample visitor';
                field('email').value = 'visitor@example.invalid';
                field('message').value = 'Could you tell me more?';
            }
            // The first rehearsal leaves the owner's question open. An explicit
            // sample fills required answers as well, ready to try from scratch.
            function reset(useSample) {
                for (const input of fields) {
                    if (input.type === 'radio') input.checked = false;
                    else input.value = '';
                }
                if (useSample) {
                    sample();
                    const choice = area.querySelector('input[type=radio]:required');
                    if (choice) choice.checked = true;
                }
                announce(useSample ? hint : 'Try the form as a new visitor. Use sample details only.');
                field('name').focus();
                field('name').select();
            }
            sample();
            send.disabled = !direct;
            outside.hidden = direct;
            frame.hidden = details.hidden = sizes.hidden = false;
            clear.onclick = () => reset(false);
            fill.onclick = () => reset(true);
            announce(hint);
            // Firefox can activate only the frame on the first click from the
            // dialog toolbar. Enter the field without cancelling native selection.
            area.addEventListener('pointerdown', event => {
                if (event.button !== 0 || !fields.includes(event.target) || doc.activeElement === event.target) return;
                frame.focus();
                event.target.focus({preventScroll: true});
            });
            area.addEventListener('input', () => announce(hint));
            doc.addEventListener('keydown', escape);

            const receipt = previewFrame('Sample visitor confirmation');
            receipt.hidden = true;
            receipt.srcdoc = source.querySelector('.contact-receipt iframe').dataset.receiptHtml;
            receipt.addEventListener('load', () => {
                receipt.contentDocument?.addEventListener('keydown', escape);
                const note = receipt.contentDocument?.querySelector('.site-note');
                if (note && block.success_message?.trim()) note.textContent = block.success_message.trim();
            });
            paper.append(receipt);
            function review(active) {
                const both = active === compare;
                inbox.hidden = active === confirmation;
                receipt.hidden = active === answer;
                paper.toggleAttribute('data-compare', both);
                get('[data-test-visitor]').hidden = get('[data-test-owner]').hidden = !both;
                for (const option of [confirmation, answer, compare]) {
                    option.setAttribute('aria-pressed', String(option === active));
                }
                inbox.scrollTop = 0;
                receipt.contentWindow?.scrollTo(0, 0);
            }
            for (const option of [confirmation, answer, compare]) option.onclick = () => review(option);
            function resize() {
                const em = parseFloat(getComputedStyle(trial).fontSize);
                const small = paper.clientWidth < Math.max(840, 54 * em) || paper.classList.contains('test-phone');
                if (small && paper.hasAttribute('data-compare')) {
                    review(confirmation);
                    if (compare === document.activeElement) confirmation.focus();
                }
                compare.hidden = small;
            }
            const observer = new ResizeObserver(resize);
            observer.observe(paper);
            controller.signal.addEventListener('abort', () => observer.disconnect(), {once: true});
            back.onclick = () => {
                review(confirmation);
                receipt.hidden = inbox.hidden = back.hidden = results.hidden = true;
                frame.hidden = sizes.hidden = details.hidden = status.hidden = false;
                // Retain entries only in the visitor form between attempts.
                for (const item of inbox.querySelectorAll('[data-sender],[data-contact-details],dt,dd,[data-message-copy]')) {
                    item.textContent = '';
                }
                outside.hidden = direct;
                action.focus();
            };
            action.onclick = () => {
                if (snapshot !== payload.value || saving.snapshot().paused) {
                    announce('The draft changed. Close the test and open it again.', true);
                    return;
                }
                for (const input of fields) {
                    if (input.validity.valid && (!input.required || input.type === 'radio' || input.value.trim())) continue;
                    const problem = {
                        name: 'Enter a sample name.',
                        email: 'Enter a valid sample email address.',
                        choice_answer: 'Choose an answer to try your form.',
                        message: 'Enter a sample message.',
                    }[input.name] || 'Check the highlighted field.';
                    announce(problem, true);
                    input.focus();
                    input.reportValidity();
                    return;
                }
                const selected = area.querySelector('input[type=radio]:checked');
                const label = selected?.value ? selected.closest('label').querySelector('span').textContent : '';
                get('[data-sender]').textContent = field('name').value.trim();
                get('[data-contact-details]').textContent = [field('email').value.trim(), field('phone')?.value.trim()].filter(Boolean).join(' · ');
                get('[data-message-copy]').textContent = field('message').value.trim();
                get('.sample-answer').hidden = !label;
                get('.sample-answer dt').textContent = label ? block.choice.label : '';
                get('.sample-answer dd').textContent = label;
                outside.hidden = true;
                frame.hidden = sizes.hidden = details.hidden = status.hidden = true;
                back.hidden = results.hidden = false;
                resize();
                const initial = compare.hidden ? confirmation : compare;
                review(initial);
                initial.focus();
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
                outside.hidden = true;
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
                        if (restoreFocus) {
                        frame.focus();
                        first.focus();
                    }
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
