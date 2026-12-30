import {labelProblem} from './builder-canvas-button-targets.js?v=2';
import {orderGuard} from './builder-canvas-order-tools.js?v=1';
import {answerLine, inquiryProposal, lineIssue, offerList, questionIssues} from './builder-inquiry-plan.js?v=1';
import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-stack-release-composed-20261230';
import {sameQuestion} from './builder-canvas-form-test.js?v=inquiry-release-composed-20261230';

const membersOnly = form => form.elements.namedItem('access_visibility')?.value === 'members';
const section = index => '[data-canvas-block="' + index + '"]';

function matches(doc, proposal) {
    const area = doc.querySelector(section(proposal.target) + '#contact .contact-form');
    const offers = doc.querySelector(section(proposal.index));
    if (!offers || !area?.querySelector('button[type="button"]:disabled')
        || doc.querySelector('iframe, input[type=hidden]') || !sameQuestion(area, proposal.form.choice)) return false;
    return proposal.additions.every(index => {
        const link = offers.querySelector('[data-canvas-entry="' + index + '"] a[href="#contact"]');
        return link?.textContent.trim() === proposal.button;
    });
}

export function connectInquiries(tools, limit) {
    const {dialog, form, payload, signal, read, prepare} = tools;
    const source = dialog.querySelector('[data-inquiry-tools]')?.content;
    if (!source) return () => {};
    const launch = source.querySelector('.inquiry-launch').cloneNode(true);
    dialog.querySelector('[data-panel-body="content"]').prepend(launch);
    launch.addEventListener('click', () => {
        prepare();
        if (membersOnly(form)) return;
        const snapshot = payload.value;
        const blocks = JSON.parse(snapshot);
        const {index} = read();
        const choices = blocks.map(offerList);
        if (blocks[index]?.type !== 'form' && !choices[index]) return;
        openSetup(tools, {source, snapshot, blocks, choices, index, limit});
    }, {signal});
    return (block, blocks) => {
        const offer = item => !item.draft && ['cards', 'pricing'].includes(item.kind);
        launch.hidden = !block || block.draft || membersOnly(form) || !(offer(block) || (block.kind === 'form' && blocks.some(offer)));
    };
}

function openSetup(tools, {source, snapshot, blocks, choices, index, limit}) {
    const {dialog, form, render, saving, recovery, payload, signal} = tools;
    const panel = source.querySelector('dialog').cloneNode(true);
    const find = key => panel.querySelector('[data-i-' + key + ']');
    const title = panel.querySelector('h2');
    const error = find('error');
    const viewport = find('viewport');
    const target = blocks.findIndex(block => block.type === 'form');
    const contact = blocks[target];
    const previous = contact?.choice;
    const entries = [];
    let layout;
    let request;
    let reviewed;
    const current = orderGuard({form, payload, saving}, 'Set up inquiries');
    const invalid = proposal => current() || recovery.problem(proposal.blocks);
    function clearError() {
        error.hidden = true;
        for (const field of panel.querySelectorAll('[aria-invalid]')) {
            field.removeAttribute('aria-invalid');
            field.removeAttribute('aria-describedby');
        }
    }
    function issue(message, field) {
        error.hidden = false;
        error.textContent = message;
        if (field) {
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', error.id);
            (field.closest('label') || field).after(error);
        } else {
            panel.querySelector('.inquiry-body').prepend(error);
        }
        (field || error).focus();
    }
    function step(heading, text, status = '') {
        title.textContent = heading;
        find('intro').textContent = text;
        find('status').textContent = status;
        // On narrow or short screens the entire dialog scrolls instead of just its body.
        panel.scrollTop = 0;
        panel.querySelector('.inquiry-body').scrollTop = 0;
        if (panel.open) title.focus({preventScroll: true});
    }
    const name = i => (i + 1) + ' · ' + (blocks[i].heading?.trim() || (choices[i].pricing ? 'Pricing' : 'Cards'));

    function configure(i) {
        index = i;
        const {rows, skipped, pricing} = choices[index];
        find('sources').hidden = true;
        if (!rows.length) {
            step('Finish your offers first', pricing
                ? 'Add a name and price to a plan, then open setup again.'
                : 'Add a heading and description to a card, then open setup again.');
            return;
        }
        step('Set up inquiries', 'Use your offers as answers on a contact form. If an offer changes later, update the answer here too.');
        find('edit').hidden = find('check').hidden = false;
        panel.querySelector('#inquiry-source').textContent = name(index);
        find('skip').hidden = !skipped && rows.length > 1;
        find('skip').textContent = [
            skipped ? 'Incomplete offers are left out.' : '',
            rows.length === 1 ? 'Add a second offer to ask a multiple-choice question.' : '',
        ].join(' ').trim();
        if (previous) {
            find('previous').hidden = false;
            find('old').textContent = previous.label + (previous.required ? ' (required)' : ' (optional)');
            for (const option of previous.options) {
                const item = document.createElement('li');
                item.dir = 'auto';
                item.textContent = option;
                find('previous').querySelector('ul').append(item);
            }
        }
        find('ask-row').hidden = rows.length < 2;
        find('ask').checked = !previous && rows.length > 1;
        find('ask-title').textContent = previous ? 'Replace the current question and answers' : 'Ask visitors to choose an offer';
        find('label').value = pricing ? 'Which plan interests you?' : 'What are you interested in?';
        find('required').checked = Boolean(previous?.required);
        for (const row of rows) {
            const item = source.querySelector('.inquiry-item').cloneNode(true);
            item.querySelector('strong').textContent = row.heading;
            item.querySelector('.inquiry-price').textContent = row.price;
            const include = item.querySelector('input[type=checkbox]');
            include.onchange = update;
            const input = item.querySelector('input[type=text]');
            input.value = row.heading;
            entries.push({row, item, include, input});
            find('items').append(item);
        }
        panel.querySelector('#inquiry-destination').textContent = contact
            ? 'Use your existing form' : 'Add a contact form';
        find('action').textContent = contact
            ? 'Keep block ' + (target + 1) + ' in place with its design and confirmation message.'
            : 'Place a new form directly after block ' + (index + 1) + '.';
        find('layout-row').hidden = Boolean(contact);
        if (!contact) {
            const designs = dialog.querySelector('[data-contact-tools]').content
                .querySelector('.visual-contact-layouts').cloneNode(true);
            const options = designs.querySelectorAll('button');
            const pick = button => {
                layout = button.dataset.contactChoice;
                for (const option of options) option.setAttribute('aria-pressed', String(option === button));
            };
            options.forEach(option => { option.onclick = () => pick(option); });
            pick(options[0]);
            find('layout-row').append(designs);
        }
        find('buttons').checked = true;
        update();
    }

    function selectedEntries() {
        return entries.filter(entry => entry.include.checked);
    }

    function update() {
        clearError();
        const ask = find('ask').checked;
        const selected = selectedEntries();
        const empty = selected.filter(entry => entry.row.available).length;
        const buttons = empty > 0 && find('buttons').checked;
        find('buttons-row').hidden = !empty;
        find('buttons-title').textContent = empty === 1 ? 'Add 1 missing button' : 'Add ' + empty + ' missing buttons';
        find('prompt').hidden = find('required-row').hidden = !ask;
        find('extra-row').hidden = !ask;
        find('extra').disabled = selected.length === 6 && !find('extra').checked;
        find('extra-note').hidden = !find('extra').disabled;
        find('extra-label').hidden = !ask || !find('extra').checked;
        find('cta-row').hidden = !buttons;
        let number = 0;
        for (const {item, include, row} of entries) {
            const answer = item.querySelector('.inquiry-answer');
            answer.hidden = !include.checked || !ask;
            if (!answer.hidden) answer.querySelector('span').textContent = 'Answer ' + (++number);
            const link = item.querySelector('[data-i-link]');
            link.textContent = !include.checked ? 'Leave unchanged'
                : row.connected ? 'Already linked to form'
                    : !row.available ? 'Keep existing button'
                        : buttons ? 'Add form button' : 'No button';
        }
        const unchanged = contact && !ask && !buttons;
        find('check').hidden = Boolean(unchanged);
        find('target').hidden = !unchanged;
        find('status').textContent = unchanged ? 'No changes selected. Edit your form directly or choose a change above.' : '';
    }

    function proposal() {
        const selected = selectedEntries();
        const button = find('cta-row').hidden ? null : find('cta').value;
        let question;
        if (find('ask').checked) {
            const more = find('extra').checked;
            if (more && selected.length === 6) {
                return issue('A question can have six answers. Leave one offer out or remove the additional answer.', find('extra'));
            }
            if (selected.length < 2) {
                return issue('Include at least two offers, or turn off the question.', entries.find(entry => !entry.include.checked).include);
            }
            const inputs = selected.map(entry => entry.input);
            if (more) inputs.push(find('more'));
            const label = find('label').value;
            const values = inputs.map(input => input.value);
            const issues = questionIssues(label, values);
            const at = issues.findIndex(Boolean);
            if (at >= 0) return issue(issues[at], [find('label'), ...inputs][at]);
            question = {label: answerLine(label), required: find('required').checked, options: values.map(answerLine)};
        }
        if (button !== null) {
            const problem = lineIssue(button, 60)
                || labelProblem({key: choices[index].field, label: ''}, answerLine(button));
            if (problem) return issue(problem, find('cta'));
        }
        if (!question && !button && (contact || !selected.some(entry => entry.row.connected))) {
            return issue('Include an offer and choose a question or a new button to connect it to your form.');
        }
        if (!button && question && previous && question.label === previous.label
            && question.required === previous.required && JSON.stringify(question.options) === JSON.stringify(previous.options)) {
            return issue('These answers already match your form. Edit them here or cancel to keep the current question.');
        }
        return inquiryProposal(snapshot, index, {
            selected: new Set(selected.map(entry => entry.row.index)),
            layout, question, button: button && answerLine(button),
        });
    }

    function stop() {
        request?.abort();
        request = null;
        reviewed = null;
        viewport.replaceChildren();
    }
    function edit() {
        stop();
        clearError();
        find('apply').hidden = find('back').hidden = find('review').hidden = true;
        find('edit').hidden = find('check').hidden = false;
        find('step').textContent = 'Contact form';
        step('Set up inquiries', 'Review the offer names and button text. Existing links stay in place.');
        update();
    }
    function jump(i) {
        // Only move the example page. scrollIntoView also moves the outer
        // dialog on short screens and can push its Close button out of view.
        const doc = viewport.querySelector('iframe')?.contentDocument;
        const target = doc?.querySelector(section(i));
        const scroller = doc?.scrollingElement;
        if (target && scroller) scroller.scrollTop += target.getBoundingClientRect().top;
    }
    async function preview() {
        clearError();
        const next = proposal();
        if (!next) return;
        const problem = invalid(next);
        if (problem) return issue(problem);
        const controller = new AbortController();
        request = controller;
        const fail = message => {
            edit();
            issue(message || 'We couldn’t verify the page. Your choices are still here. Review changes to try again.');
        };
        const timer = setTimeout(() => fail(), 15000);
        controller.signal.addEventListener('abort', () => clearTimeout(timer), {once: true});
        find('edit').hidden = find('check').hidden = true;
        find('back').hidden = false;
        find('step').textContent = 'Page preview';
        step('Checking your page…', 'Your draft hasn’t changed.', 'Loading preview…');
        try {
            const result = await loadBlockFrame({
                render, signal: controller.signal, viewport, blocks: JSON.stringify(next.blocks),
                title: 'Inquiry page preview', inspect: doc => matches(doc, next),
            });
            if (controller.signal.aborted) return;
            if (!result.details) return fail(result.issue);
            const reason = invalid(next);
            if (reason) return fail(reason);
            reviewed = next;
            find('review').hidden = find('apply').hidden = result.frame.hidden = false;
            const count = next.additions.length;
            step('Review inquiries', (count === 1 ? '1 new button' : count + ' new buttons')
                + (contact ? ' · Existing form' : ' · New form')
                + (next.form.choice ? ' · ' + next.form.choice.options.length + ' answers' : ''),
            'One undo restores your page. Save and publish separately.');
            jump(index);
        } catch {
            if (!controller.signal.aborted) fail();
        } finally {
            clearTimeout(timer);
        }
    }

    function close() {
        stop();
        signal.removeEventListener('abort', close);
        panel.close();
        panel.remove();
    }
    panel.addEventListener('keydown', event => {
        event.stopPropagation();
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
    });
    panel.addEventListener('cancel', event => {
        if (!event.cancelable) return;
        event.preventDefault();
        if (request) edit();
        else close();
    });
    panel.addEventListener('close', close, {once: true});
    signal.addEventListener('abort', close, {once: true});
    find('close').onclick = find('cancel').onclick = close;
    find('extra').onchange = find('ask').onchange = find('buttons').onchange = update;
    find('check').onclick = preview;
    find('back').onclick = edit;
    find('offers').onclick = () => jump(index);
    find('form').onclick = () => jump(reviewed.target);
    find('apply').onclick = () => {
        if (!reviewed) return;
        const reason = invalid(reviewed);
        if (reason) return issue(reason);
        const next = reviewed;
        close();
        tools.apply(next.blocks, next.target);
    };
    find('target').onclick = () => {
        const problem = current();
        if (problem) return issue(problem);
        close();
        tools.select(target);
    };
    const reason = current();
    const sources = choices.flatMap((offers, i) => offers ? [i] : []);
    if (reason) {
        step('Check your draft', reason);
    } else if (contact && (!contact.enabled || contact.draft_only)) {
        step('This form is paused', 'Review the existing form and turn it on before connecting offers. No settings have changed.');
        find('target').hidden = false;
    } else if (!contact && blocks.length >= limit) {
        step('Make room for a form', 'This page has reached its block limit. Remove a block before adding the form.');
    } else if (!sources.length) {
        step('Choose a visible section', 'Finish a pricing or cards block and include it on the page before setting up inquiries.');
    } else if (choices[index] || sources.length === 1) {
        configure(choices[index] ? index : sources[0]);
    } else {
        step('Choose your offers', 'Which section should your form use?');
        find('sources').hidden = false;
        for (const i of sources) {
            const choose = document.createElement('button');
            choose.type = 'button';
            choose.className = 'studio-button';
            choose.textContent = name(i);
            choose.onclick = () => configure(i);
            find('sources').append(choose);
        }
    }
    dialog.append(panel);
    panel.showModal();
}
