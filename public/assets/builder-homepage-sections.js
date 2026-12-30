// Each starter keeps its own unsubmitted edits. The server supplies labels,
// initial text and the exact field keys, including repeated section positions.
export function sectionEditor(dialog, {onEdit, navigate, focusPreview}) {
    const find = selector => dialog.querySelector(selector);
    const opening = find('[data-opening]');
    const editor = find('[data-section-editor]');
    const launch = find('[data-edit-sections]');
    const picker = find('[data-section-select]');
    const panels = find('[data-section-fields]');
    const contact = find('[data-contact-fields]');
    const inputs = new Map();
    let sections = [];
    let selected = 0;
    let edits;
    const later = section => edits['s' + section.index + '.later'] === true;

    launch.addEventListener('click', () => navigate(1));
    find('[data-to-opening]').addEventListener('click', () => navigate(0));
    picker.addEventListener('change', () => navigate(Number(picker.value), true));

    function fields(parent, section, edits, changed) {
        let group;
        let container = parent;
        for (const field of section.fields) {
            if (field.group && group !== field.group) {
                group = field.group;
                container = document.createElement('fieldset');
                const legend = document.createElement('legend');
                legend.textContent = group;
                container.append(legend);
                parent.append(container);
            }
            const row = document.createElement('div');
            row.className = 'hg-copy';
            const label = document.createElement('label');
            label.textContent = field.label;
            const input = document.createElement(field.rows > 1 ? 'textarea' : 'input');
            if (field.rows > 1) input.rows = field.rows;
            input.dataset.copy = field.key;
            input.autocomplete = 'off';
            input.dir = 'auto';
            input.required = true;
            input.value = edits[field.key] ?? field.value;
            inputs.set(field.key, input);
            input.addEventListener('focus', focusPreview);
            input.id = 'hg-' + field.key.replaceAll('.', '-');
            label.htmlFor = input.id;

            const restore = document.createElement('button');
            restore.type = 'button';
            restore.textContent = 'Restore';
            restore.title = 'Restore the example';
            restore.setAttribute('aria-label', 'Restore example for ' + field.label);
            restore.hidden = !Object.hasOwn(edits, field.key);
            function save() {
                if (input.value === field.value) delete edits[field.key];
                else edits[field.key] = input.value;
                restore.hidden = !Object.hasOwn(edits, field.key);
                changed();
                onEdit();
            }
            input.addEventListener('input', save);
            restore.addEventListener('click', () => {
                input.value = field.value;
                input.focus();
                input.dispatchEvent(new Event('input', {bubbles: true}));
            });
            row.append(label, input, restore);
            container.append(row);
        }
    }

    // A package or section name may also be a contact answer. Offer a
    // deliberate copy only for a unique original match and an untouched answer.
    function linkAnswers(question) {
        const headings = sections.flatMap(section => section.fields.filter(field => field.key.endsWith('.heading')));
        for (const answer of question.fields.filter(field => field.key.includes('.choice.options.'))) {
            const matches = headings.filter(field => field.value === answer.value);
            if (matches.length !== 1) continue;
            const source = inputs.get(matches[0].key);
            const target = inputs.get(answer.key);
            const hold = source.closest('[data-section]').querySelector('[type=checkbox]');
            const use = document.createElement('button');
            use.type = 'button';
            use.className = 'hg-use-name';
            function offer() {
                const name = source.value.trim();
                use.hidden = target.value !== answer.value || !name || name === answer.value
                    || [...name].length > 60 || hold.checked;
                use.textContent = use.hidden ? '' : 'Use “' + name + '” from the page';
            }
            use.addEventListener('click', () => {
                target.value = source.value.trim();
                target.focus();
                target.dispatchEvent(new Event('input', {bubbles: true}));
            });
            source.addEventListener('input', offer);
            hold.addEventListener('change', offer);
            target.addEventListener('input', offer);
            target.closest('.hg-copy').after(use);
            offer();
        }
    }

    function bind(draft) {
        inputs.clear();
        panels.replaceChildren();
        contact.replaceChildren();
        picker.replaceChildren();
        selected = 0;
        edits = draft.copy;
        sections = draft.sections.filter(section => section.type !== 'form');
        launch.hidden = sections.length === 0;
        const summary = find('[data-section-summary]');
        const names = sections.map(section => section.name);
        const types = [...new Set(names)].map(name => {
            const count = names.filter(label => label === name).length;
            return count === 1 ? name : name + ' × ' + count;
        });
        function describeSections() {
            const hidden = sections.filter(later).length;
            summary.textContent = types.join(' · ') + (hidden ? ' · ' + hidden + ' draft only' : '');
        }
        describeSections();
        const question = draft.sections.find(section => section.type === 'form');
        if (question) fields(contact, question, draft.copy, () => {});
        for (const [position, section] of sections.entries()) {
            const panel = document.createElement('div');
            panel.hidden = true;
            panel.dataset.section = position + 1;
            const option = document.createElement('option');
            option.value = position + 1;
            function describe() {
                const {key, value} = section.fields[0];
                const title = draft.copy[key]?.trim() || value;
                const count = section.fields.filter(field => Object.hasOwn(draft.copy, field.key)).length;
                option.textContent = (position + 1) + ' · ' + (later(section) ? 'Draft only · ' : '') + section.name + ' — ' + title;
                const description = count ? count + (count === 1 ? ' edit' : ' edits') : 'Example';
                if (status.textContent !== description) status.textContent = description;
            }
            const status = document.createElement('output');
            const label = document.createElement('label');
            label.className = 'hg-check';
            const hold = document.createElement('input');
            hold.type = 'checkbox';
            hold.checked = later(section);
            const note = document.createElement('p');
            note.textContent = 'Hidden from the preview and visitors. Uncheck here or include this section later in Builder.';
            note.hidden = !hold.checked;
            hold.addEventListener('change', () => {
                const key = 's' + section.index + '.later';
                if (hold.checked) edits[key] = true;
                else delete edits[key];
                note.hidden = !hold.checked;
                describe();
                describeSections();
                onEdit();
            });
            label.append(hold, 'Keep in draft only');
            const bar = document.createElement('div');
            bar.className = 'hg-visibility';
            bar.append(label, status);
            panel.append(bar, note);
            fields(panel, section, edits, describe);
            describe();
            panels.append(panel);
            picker.append(option);
        }
        if (question) linkAnswers(question);
    }

    function show(index) {
        selected = index;
        opening.hidden = index !== 0;
        editor.hidden = !opening.hidden;
        if (index) {
            picker.value = index;
            for (const panel of panels.children) panel.hidden = Number(panel.dataset.section) !== index;
        }
    }

    return {
        bind, show, inputs,
        get selected() { return selected; },
        get hiddenCount() { return sections.filter(later).length; },
        get previewIndex() {
            const section = sections[selected - 1];
            if (!section || later(section)) return null;
            return section.index - sections.slice(0, selected - 1).filter(later).length;
        },
        get more() { return selected > 0 && selected < sections.length; },
        focus() { (selected ? editor : opening).querySelector('h3').focus({preventScroll: true}); },
    };
}
