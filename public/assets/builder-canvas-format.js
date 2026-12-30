import {bodyPhrases, formatBody, phrase} from './builder-body-text.js?v=1';
import {scrollSelection} from './builder-canvas-match.js?v=3';

const help = 'Select words to format or link them.';
const keys = {b: 'bold', i: 'italic', k: 'link'};

// The same field and selection are used for inspector and on-page edits.
// Nothing is written while the destination picker is open.
export function mountFormatting({dialog, input, binding, sections, choose, problem}) {
    const {block, picker, sync} = binding;
    binding.trackTyping();
    const template = dialog.querySelector('[data-format-tools]');
    const limit = Number(template.dataset.formatTools);
    const tools = template.content.firstElementChild.cloneNode(true);
    const control = key => tools.querySelector('[data-format="' + key + '"]');
    const note = tools.querySelector('[data-format-note]');
    const details = tools.querySelector('details');
    const list = tools.querySelector('[data-format-ranges]');
    const lifetime = new AbortController();
    const {signal} = lifetime;
    const links = !dialog.classList.contains('visual-no-links');
    let last, body, rejection = null;

    function selected() {
        if (input.value !== block.body) return null;
        return phrase(block, input.selectionStart, input.selectionEnd);
    }

    function state() {
        const words = selected();
        for (const key of ['bold', 'italic']) control(key).setAttribute('aria-pressed', String(!!words?.[key]));
        control('link').hidden = !links;
        control('link').toggleAttribute('data-current', !!words?.href);
        control('unlink').hidden = !words?.linked;
        control('clear').disabled = !words?.marked;
        const label = words?.text.length > 80 ? [...words.text].slice(0, 78).join('') + '…' : words?.text;
        const message = words?.href || (words ? '“' + label + '”' : links ? help : 'Select words to format them.');
        if (rejection && (!words || rejection.start !== words.start || rejection.end !== words.end
            || rejection.body !== block.body || rejection.marks !== block.body_marks)) rejection = null;
        // Selection events can arrive after an attempted action. Keep a rejection
        // visible for the same selection until the words, content or action changes.
        const feedback = rejection ? rejection.message : message;
        if (note.textContent !== feedback) note.textContent = feedback;
        note.title = feedback;
    }

    function select(start, end) {
        input.focus({preventScroll: true});
        input.setSelectionRange(start, end);
        scrollSelection(input);
        input.scrollIntoView({block: 'nearest'});
        state();
    }

    function refresh() {
        state();
        if (last === block.body_marks && body === block.body) return;
        last = block.body_marks;
        body = block.body;
        const ranges = bodyPhrases(block);
        details.hidden = !ranges.length;
        details.querySelector('summary').textContent = ranges.length + (ranges.length === 1 ? ' formatted phrase' : ' formatted phrases');
        list.replaceChildren();
        for (const range of ranges) {
            const row = document.createElement('button');
            row.type = 'button';
            const text = document.createElement('bdi');
            for (const part of range.parts) {
                const span = document.createElement('span');
                span.textContent = part.text;
                span.classList.toggle('is-bold', !!part.bold);
                span.classList.toggle('is-italic', !!part.italic);
                text.append(span);
            }
            const description = document.createElement('small');
            const styles = [range.parts.some(part => part.bold) && 'Bold', range.parts.some(part => part.italic) && 'Italic'];
            description.textContent = [...styles, range.href].filter(Boolean).join(' · ');
            row.append(text, description);
            row.addEventListener('click', () => select(range.start, range.end));
            list.append(row);
        }
    }

    function act(key) {
        rejection = null;
        const words = selected();
        if (!words) {
            input.focus();
            note.textContent = 'Select some words in Body text first.';
            return;
        }
        if (key === 'link' && !links) return;
        const page = sections.start();
        function apply(href, close, destination) {
            const next = structuredClone(page.original);
            const updated = next[page.index];
            const property = key === 'unlink' || key === 'link' ? 'href' : key;
            formatBody(updated, words, property, property === 'href' ? href : !words[key]);
            if (updated.body_marks?.length > limit) return 'Use up to ' + limit + ' formatted phrases in a block. Clear some formatting first.';
            if (close) {
                if (destination !== undefined && next[destination].type !== 'form') {
                    next[destination].anchor = page.names[destination];
                }
                return page.commit(next, close, {start: words.start, end: words.end});
            }
            const issue = problem(next);
            if (issue) return issue;
            if (updated.body_marks) block.body_marks = updated.body_marks;
            else delete block.body_marks;
            sync();
            select(words.start, words.end);
            return '';
        }
        if (key === 'link') {
            choose(input, words.text, picker(), {href: words.href || '', apply});
            return;
        }
        const issue = apply();
        if (issue) {
            rejection = {start: words.start, end: words.end, body: block.body, marks: block.body_marks, message: issue};
            state();
        }
    }

    for (const button of tools.querySelectorAll('[data-format]')) {
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => act(button.dataset.format));
    }
    for (const name of ['select', 'keyup', 'pointerup', 'focus', 'selectionchange']) {
        input.addEventListener(name, state, {signal});
    }
    input.addEventListener('keydown', event => {
        if (event.isComposing || event.altKey || event.shiftKey || !(event.ctrlKey || event.metaKey)) return;
        const key = keys[event.key.toLowerCase()];
        if (!key || (key === 'link' && (!links || !selected()))) return;
        event.preventDefault();
        event.stopPropagation();
        if (!event.repeat) act(key);
    }, {signal});
    input.closest('.studio-body-field').after(tools);
    return {refresh, release() { lifetime.abort(); tools.remove(); }};
}
