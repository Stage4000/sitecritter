import {bodyPhrases, updateBody} from './builder-body-text.js?v=1';
import {textFields} from './builder-canvas-find-text.js?v=4';
import {sampleError} from './builder-canvas-sample-text.js?v=2';
import {textGroupError} from './builder-canvas-text-limits.js?v=1';

// All paths come from the typed copy inventory. A revision supplies text,
// never a destination, a new list item, a media reference or a link.
function destinations(source, blocks) {
    const fields = textFields([source]).filter(field => !field.description
        && !['photo_settings', 'choice'].includes(field.path[0]) && !sampleError(field, field.value));
    const targets = new Map();
    for (const [index, block] of blocks.entries()) {
        if (block.type !== source.type) continue;
        const changes = [];
        for (const {label, path, value} of fields) {
            const parent = path.slice(0, -1);
            const read = object => parent.reduce((node, key) => node?.[key], object);
            const current = read(block);
            const previous = current?.[path.at(-1)];
            if (typeof previous !== 'string' || previous === value) continue;
            // A label from an old action can misdescribe a different destination.
            if (parent.at(-1) === 'button' && (!current.url || current.url !== read(source).url)) continue;
            if (path.length === 1 && path[0] === 'body' && current.body_marks) {
                // Restoring words alone must never remove a destination or
                // silently give an existing link a different label.
                const linked = item => bodyPhrases(item).filter(part => part.href).map(part => [part.text, part.href]);
                const candidate = {...current};
                updateBody(candidate, value);
                if (JSON.stringify(linked(current)) !== JSON.stringify(linked(candidate))) continue;
            }
            changes.push({label, path, previous, value});
        }
        targets.set(index, changes);
    }
    return targets;
}

// A single changed passage is easier to spot with just its surrounding
// words. Work in whole tokens so neither emoji nor combining marks split.
function passage(previous, value) {
    const split = text => text.match(/\s+|\S+/gu) || [];
    const before = split(previous);
    const after = split(value);
    const limit = Math.min(before.length, after.length);
    let start = 0, end = 0;
    while (start < limit && before[start] === after[start]) start++;
    while (end < limit - start && before.at(-1 - end) === after.at(-1 - end)) end++;
    const first = before.slice(0, start);
    const last = before.slice(before.length - end);
    const shortenFirst = start > 12 && first.join('').length > 90;
    const shortenLast = end > 12 && last.join('').length > 90;
    return {
        short: shortenFirst || shortenLast,
        render(node, saved, full) {
            const words = saved ? after : before;
            const middle = words.slice(start, words.length - end).join('');
            if (!start && !end) {
                node.textContent = middle || 'Empty';
                return;
            }
            const mark = document.createElement('mark');
            mark.textContent = middle;
            node.replaceChildren(
                !full && shortenFirst ? '…' + first.slice(-10).join('') : first.join(''),
                mark,
                !full && shortenLast ? last.slice(0, 10).join('') + '…' : last.join(''),
            );
        },
    };
}

function fieldRow({label, previous, value}, version, index) {
    const row = document.createElement('label');
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.setAttribute('aria-label', label);
    const title = document.createElement('strong');
    title.textContent = label;
    const detail = document.createElement('span');
    detail.id = 'history-text-pair-' + index;
    checkbox.setAttribute('aria-describedby', detail.id);
    const diff = passage(previous, value);
    for (const name of ['In editor', version]) {
        const key = document.createElement('small');
        key.textContent = name;
        const words = document.createElement('bdi');
        diff.render(words, name === version, false);
        detail.append(key, words);
    }
    row.append(checkbox, title, detail);
    if (!diff.short) return row;
    const group = document.createElement('div');
    const more = document.createElement('button');
    more.type = 'button';
    more.textContent = 'Show full text';
    more.setAttribute('aria-controls', detail.id);
    more.setAttribute('aria-expanded', 'false');
    more.addEventListener('click', () => {
        const full = more.getAttribute('aria-expanded') !== 'true';
        more.setAttribute('aria-expanded', String(full));
        more.textContent = full ? 'Show changes only' : 'Show full text';
        detail.querySelectorAll('bdi').forEach((node, i) => diff.render(node, i === 1, full));
        more.scrollIntoView({block: 'nearest'});
    });
    group.append(more, row);
    return group;
}

// Use the same version, original editor snapshot and abortable preview as
// whole-block recovery. Only a completed preview can arm the Apply button.
export function historyText({panel, blocks, labels, problem, preview, apply, back}) {
    const find = selector => panel.querySelector(selector);
    const open = find('[data-history-text]');
    const section = find('.history-text');
    const target = find('#history-text-target');
    const list = find('[data-text-fields]');
    const fixed = find('[data-text-fixed]');
    const origin = find('#history-text-origin');
    const guide = find('[data-text-guide]');
    const status = find('[data-text-status]');
    const reset = find('[data-text-reset]');
    const accept = find('[data-text-apply]');
    const compare = find('[data-history-text-switch]');
    const views = compare.querySelectorAll('[data-text-view]');
    const fields = () => Array.from(list.querySelectorAll('input'));
    let targets, version, proposal, privateSource;

    function display(withEdits) {
        proposal = null;
        accept.disabled = true;
        const focus = target.value === '' ? null : Number(target.value);
        const changes = targets.get(focus);
        const inputs = fields();
        const picked = changes?.filter((_, i) => inputs[i].checked) || [];
        reset.disabled = !picked.length;
        const candidate = picked.length ? structuredClone(blocks) : blocks;
        for (const {path, value} of picked) {
            const owner = path.slice(0, -1).reduce((node, key) => node[key], candidate[focus]);
            if (path.length === 1 && path[0] === 'body') updateBody(owner, value);
            else owner[path.at(-1)] = value;
        }
        const issue = picked.length ? textGroupError(candidate[focus], focus) || problem(candidate) : '';
        const proposed = withEdits && picked.length > 0 && !issue;
        for (const button of views) {
            const after = button.dataset.textView === 'proposed';
            button.disabled = after && (!picked.length || !!issue);
            button.setAttribute('aria-pressed', String(after === proposed));
        }
        const count = picked.length + (picked.length === 1 ? ' field' : ' fields');
        accept.textContent = picked.length ? 'Apply ' + count : 'Apply text';
        status.textContent = issue || '';
        const active = changes?.[inputs.indexOf(document.activeElement)];
        const selected = picked.includes(active) ? active : picked.at(-1);
        const words = proposed ? selected?.value : selected?.previous;
        preview(proposed ? candidate : blocks, focus, proposed, words, visible => {
            if (issue) return;
            if (focus === null) status.textContent = 'Choose the block to update.';
            else if (!picked.length) status.textContent = 'Select the wording you want to bring back.';
            else if (!proposed) status.textContent = 'Choose With edits to review your selection.';
            else {
                status.textContent = visible ? 'Changes stay in the editor. Undo is available.'
                    : 'This block is hidden in the preview. Only the selected text will change.';
                proposal = {candidate, focus};
                accept.disabled = false;
            }
        });
    }

    function selectTarget() {
        const focus = target.value === '' ? null : Number(target.value);
        const changes = targets.get(focus) || [];
        list.replaceChildren(...changes.map((change, i) => fieldRow(change, version, i)));
        const nested = changes.some(change => change.path.some(Number.isInteger));
        const warning = privateSource && focus !== null && !blocks[focus].draft_only;
        guide.textContent = [
            warning ? 'The saved block was draft only. Check these words before publishing.' : '',
            nested ? 'Items are paired by position. Check each pair before applying.' : '',
        ].filter(Boolean).join(' ') || 'Keep your current layout, links and photos.';
        section.querySelector('.history-text-body').scrollTop = 0;
        display(false);
    }

    function clear() {
        section.hidden = compare.hidden = open.hidden = true;
        find('[data-history-block-switch]').hidden = false;
        panel.removeAttribute('data-recovering-text');
        const close = find('[data-design-close]');
        close.setAttribute('aria-label', close.title = 'Back to editor');
        list.replaceChildren();
        target.replaceChildren();
        origin.textContent = fixed.textContent = guide.textContent = '';
        find('[data-text-source]').textContent = status.textContent = '';
        targets = proposal = null;
        accept.disabled = true;
    }

    function offer(source, number, selected) {
        origin.textContent = 'From block ' + (selected + 1) + (source.heading ? ' · ' + source.heading : '');
        privateSource = source.draft_only === true;
        targets = destinations(source, blocks);
        open.hidden = !Array.from(targets.values()).some(changes => changes.length);
        version = 'V' + number;
    }

    open.addEventListener('click', () => {
        if (open.hidden || open.disabled) return;
        panel.setAttribute('data-recovering-text', '');
        const close = find('[data-design-close]');
        close.setAttribute('aria-label', close.title = 'Back to blocks');
        find('[data-history-block-switch]').hidden = true;
        section.hidden = compare.hidden = false;
        find('[data-text-source]').textContent = version;
        if (targets.size > 1) target.add(new Option('Choose a block', ''));
        for (const [index, changes] of targets) {
            const note = !changes.length ? ' · No changes' : blocks[index].draft_only ? ' · Draft only'
                : blocks[index].enabled === false ? ' · Paused' : '';
            const option = new Option(labels[index] + note, String(index));
            option.disabled = !changes.length;
            target.add(option);
        }
        const single = targets.size === 1;
        target.hidden = single;
        find('label[for=history-text-target]').hidden = single;
        find('[data-text-label]').hidden = !single;
        fixed.hidden = !single;
        fixed.textContent = single ? target.selectedOptions[0].textContent : '';
        selectTarget();
        section.parentElement.scrollTop = 0;
        (single ? fields()[0] : target).focus();
    });
    target.addEventListener('change', selectTarget);
    list.addEventListener('change', event => {
        const row = event.target.closest('label');
        if (row.offsetHeight < section.querySelector('.history-text-body').clientHeight) {
            row.scrollIntoView({block: 'nearest'});
        }
        display(true);
    });
    reset.addEventListener('click', () => {
        for (const input of fields()) input.checked = false;
        fields()[0].focus();
        display(false);
    });
    for (const button of views) {
        button.addEventListener('click', () => display(button.dataset.textView === 'proposed'));
    }
    find('[data-text-back]').addEventListener('click', back);
    accept.addEventListener('click', () => {
        if (!proposal || accept.disabled) return;
        accept.disabled = true;
        apply(proposal);
    });
    return {offer, clear, active: () => !section.hidden};
}
