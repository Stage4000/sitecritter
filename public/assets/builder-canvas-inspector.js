import {connectImageChoices} from './builder-canvas-images.js?v=photo-stack-release-composed-20261230';
import {connectPhotoTools} from './builder-canvas-photos.js?v=7';
import {connectItemPicker} from './builder-canvas-items.js?v=3';
import {connectLinkSettings} from './builder-canvas-links.js?v=photo-stack-release-composed-20261230';
import {connectDesign} from './builder-canvas-design.js?v=3';
import {mountContact} from './builder-canvas-contact.js?v=2';
import {connectSettingIndex} from './builder-canvas-setting-index.js?v=2';

// These are the controls bound to the block stack. Leave a marker for each
// moved group so the page form gets its exact nodes, order and state back.
function mount(target, destination) {
    const marker = document.createComment('block setting');
    target.replaceWith(marker);
    destination.append(target);
    return () => marker.replaceWith(target);
}

function choices(field) {
    const select = field.querySelector('select');
    const group = document.createElement('fieldset');
    const legend = document.createElement('legend');
    legend.textContent = field.querySelector('.studio-label').textContent;
    group.className = 'visual-choices';
    group.dataset.kind = field.dataset.designChoices;
    group.append(legend);
    const options = Array.from(select.options, option => {
        const choice = document.createElement('button');
        choice.type = 'button';
        choice.dataset.value = option.value;
        // Authored layouts can use their own light paper color.
        choice.textContent = group.dataset.kind === 'tone' && option.value === 'light' ? 'Light' : option.label;
        choice.setAttribute('aria-pressed', String(option.selected));
        choice.addEventListener('click', () => {
            if (select.value === option.value && !field.hasAttribute('data-custom')) return;
            select.value = option.value;
            select.dispatchEvent(new Event('change', {bubbles: true}));
            for (const button of options) button.setAttribute('aria-pressed', String(button === choice));
        });
        return choice;
    });
    group.append(...options);
    field.hidden = true;
    field.before(group);
    return () => {
        group.remove();
        field.hidden = false;
    };
}

// Keep the settings visible and the preview usable at both extremes. The
// browser clamps the width again when the editor is resized or docked below.
function connectPanelWidth(dialog, signal) {
    const workspace = dialog.querySelector('.visual-workspace');
    const panel = dialog.querySelector('.visual-inspector');
    const divider = dialog.querySelector('.visual-divider');
    const minimum = 292;
    const maximum = () => Math.min(560, Math.floor(workspace.clientWidth * .45));
    const set = value => {
        const width = Math.min(maximum(), Math.max(minimum, Math.round(value)));
        workspace.style.setProperty('--resized-panel', width + 'px');
    };
    const reset = () => workspace.style.removeProperty('--resized-panel');
    const observer = new ResizeObserver(() => {
        if (!divider.offsetWidth) return;
        const width = panel.offsetWidth;
        const range = Math.max(1, maximum() - minimum);
        const position = Math.round(100 * (width - minimum) / range);
        divider.setAttribute('aria-valuenow', String(Math.max(0, Math.min(100, position))));
        divider.setAttribute('aria-valuetext', width + ' pixels');
    });
    observer.observe(panel);
    observer.observe(workspace);
    signal.addEventListener('abort', () => observer.disconnect(), {once: true});

    let drag;
    function toggle() {
        if (panel.offsetWidth < maximum() - 1) return set(maximum());
        reset();
        if (panel.offsetWidth >= maximum() - 1) set(minimum);
    }
    divider.addEventListener('pointerdown', event => {
        if (event.button !== 0 || !event.isPrimary) return;
        drag = {x: event.clientX, width: panel.offsetWidth, moved: false};
        divider.setPointerCapture(event.pointerId);
    });
    divider.addEventListener('pointermove', event => {
        if (!drag || !divider.hasPointerCapture(event.pointerId)) return;
        const distance = drag.x - event.clientX;
        if (!drag.moved && Math.abs(distance) < 3) return;
        drag.moved = true;
        set(drag.width + distance);
    });
    divider.addEventListener('pointerup', event => {
        if (drag && !drag.moved && divider.hasPointerCapture(event.pointerId)) toggle();
    });
    divider.addEventListener('lostpointercapture', () => { drag = null; });
    divider.addEventListener('keydown', event => {
        if (event.key === 'ArrowLeft') set(panel.offsetWidth + 24);
        else if (event.key === 'ArrowRight') set(panel.offsetWidth - 24);
        else if (event.key === 'Home') set(minimum);
        else if (event.key === 'End') set(maximum());
        else if (event.key === 'Enter') toggle();
        else return;
        event.preventDefault();
    });
}

export function createInspector(dialog, signal, form, mediaBindings, sections, designOptions, formatting) {
    const appearance = connectDesign(dialog, designOptions);
    const images = connectImageChoices(dialog, signal, form, mediaBindings);
    const photos = connectPhotoTools(dialog, mediaBindings);
    connectPanelWidth(dialog, signal);
    const fields = dialog.querySelector('.visual-fields');
    const items = connectItemPicker(fields);
    const tabs = dialog.querySelectorAll('[data-panel]');
    const content = fields.querySelector('[data-panel-body="content"]');
    const links = connectLinkSettings(dialog, content, signal, sections, formatting);
    const design = fields.querySelector('[data-panel-body="design"]');
    const browse = fields.querySelector('[data-browse-layouts]');
    const empty = fields.querySelector('.visual-empty-settings');
    const restore = [];
    const index = connectSettingIndex(dialog, fields, reveal, signal);

    function show(view) {
        for (const button of tabs) button.setAttribute('aria-pressed', String(button.dataset.panel === view));
        content.hidden = view !== 'content';
        design.hidden = view !== 'design';
        fields.scrollTop = 0;
    }
    for (const button of tabs) button.addEventListener('click', () => show(button.dataset.panel));

    function release() {
        index.close();
        links.release();
        items.release();
        photos.release();
        images.release();
        while (restore.length) restore.pop()();
    }

    function display(card) {
        empty.hidden = Boolean(card);
        index.trigger.hidden = !card;
        browse.hidden = !card;
        for (const button of tabs) button.disabled = !card;
        if (!card) return;

        const editor = card.querySelector('.studio-canvas');
        const settings = card.querySelector('.studio-settings-grid');
        restore.push(mount(editor, content), mount(settings, design));
        for (const control of settings.querySelectorAll('[data-content-setting]')) {
            restore.push(mount(control, content));
        }
        restore.push(mount(editor.querySelector('[data-design-type]'), design));
        for (const field of settings.querySelectorAll('[data-design-choices]')) {
            restore.push(choices(field));
        }
        restore.push(appearance.mount(settings));
        const layout = settings.querySelector('[data-layout-options]');
        restore.push(mount(browse, settings));
        layout.after(browse);
        if (content.querySelector('[data-contact-setting]')) {
            restore.push(mountContact({dialog, content, settings, layout, mount}));
        }
        fields.scrollTop = 0;
    }

    function reveal(control, {view = 'content', align = 'nearest'} = {}) {
        show(view);
        if (!control) return;
        items.reveal(control);
        for (let node = control.parentElement; node && node !== fields; node = node.parentElement) {
            if (node.tagName === 'DETAILS') node.open = true;
        }
        control.focus({preventScroll: true});
        control.scrollIntoView({block: align});
    }

    function startBlock(block) {
        const targets = {
            gallery: '.studio-media-controls summary',
            features: 'textarea',
            form: '[data-content-setting] input[type=checkbox]',
        };
        const entries = [...content.querySelectorAll('[data-entry-property]')];
        const field = entries.find(control => !control.value.trim()) || entries[0];
        const first = content.querySelector(targets[block.kind] || '.studio-heading-field input');
        reveal(field || first || content.querySelector('button, input, textarea'));
    }

    function syncFields() {
        items.sync();
        links.sync();
        photos.sync();
        images.sync();
    }
    return {
        display, release, reveal, show, startBlock, syncFields, focusItem: items.focus,
        drop: images.drop, paintSelection: appearance.paintSelection,
        canPickText: index.canPickText, pickText: index.pickText,
    };
}
