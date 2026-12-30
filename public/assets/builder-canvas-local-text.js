import {textFields} from './builder-canvas-find-text.js?v=6';

// Read only the copy already in this editor. Never fetch the saved revision,
// generate a share link, or export form data, destinations or raw block JSON.
export function openLocalText({dialog, payload, read, signal}) {
    const {index, blocks} = read();
    const groups = new Map();
    for (const field of textFields(JSON.parse(payload.value))) {
        if (!groups.has(field.index)) groups.set(field.index, []);
        groups.get(field.index).push(field);
    }
    const panel = dialog.querySelector('[data-local-text-template]').content.firstElementChild.cloneNode(true);
    const find = selector => panel.querySelector(selector);
    const section = find('[data-text-section]');
    const passage = find('[data-text-passage]');
    const text = find('textarea');
    const copy = find('[data-text-copy]');
    const status = find('[role="status"]');
    let generation = 0;

    for (const key of groups.keys()) {
        const block = blocks[key];
        const label = (key + 1) + '. ' + block.type + (block.draft ? ' (draft)' : '');
        section.add(new Option(label, String(key)));
    }
    if (groups.has(index)) section.value = String(index);

    function showText() {
        ++generation;
        const field = groups.get(Number(section.value))[passage.selectedIndex];
        text.value = field.value;
        text.scrollTop = 0;
        status.textContent = '';
    }
    function showBlock() {
        passage.replaceChildren();
        for (const field of groups.get(Number(section.value))) passage.add(new Option(field.label));
        showText();
    }
    function selectText() {
        text.focus();
        text.select();
        status.textContent = 'Text selected. Use Copy on your device.';
    }
    find('[data-text-select]').addEventListener('click', selectText);
    copy.hidden = !navigator.clipboard?.writeText;
    copy.addEventListener('click', async () => {
        if (copy.hasAttribute('aria-disabled')) return;
        const current = generation;
        copy.setAttribute('aria-disabled', 'true');
        status.textContent = 'Copying…';
        try {
            await navigator.clipboard.writeText(text.value);
            if (panel.open && current === generation) status.textContent = 'Text copied. Nothing was saved or sent.';
        } catch {
            if (!panel.open || current !== generation) return;
            if (document.activeElement === copy) selectText();
            else status.textContent = 'Copy unavailable. Select the text to copy it manually.';
        } finally {
            copy.removeAttribute('aria-disabled');
        }
    });
    if (groups.size) {
        section.addEventListener('change', showBlock);
        passage.addEventListener('change', showText);
        showBlock();
    } else {
        find('[data-text-fields]').hidden = true;
        status.textContent = 'No block text to copy. Your settings are still in this tab.';
    }
    const close = () => panel.close();
    find('[data-text-close]').addEventListener('click', close);
    signal.addEventListener('abort', close, {once: true});
    window.addEventListener('pagehide', close, {once: true});
    panel.addEventListener('close', () => {
        signal.removeEventListener('abort', close);
        window.removeEventListener('pagehide', close);
        panel.remove();
    }, {once: true});
    dialog.after(panel);
    panel.showModal();
}
