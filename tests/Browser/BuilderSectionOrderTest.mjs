import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const template = readFileSync(new URL('../../views/customer/builder-page-form.php', import.meta.url), 'utf8');
// The source is our checked-in template, not user-supplied HTML.
function inlineEditorScript(source) {
    const scripts = [...source.matchAll(/<script>([\s\S]*?)<\/script\s*>/gi)];
    assert.equal(scripts.length, 1, 'expected exactly one inline Builder editor script');
    return scripts[0][1];
}

const script = inlineEditorScript(template);

test('inline editor script lookup accepts mixed-case tags and rejects ambiguous sources', () => {
    assert.equal(inlineEditorScript('<ScRiPt>const fixture = true;</ScRiPt>'), 'const fixture = true;');
    assert.throws(() => inlineEditorScript('<script src="/external.js"></script>'), /expected exactly one/);
    assert.throws(() => inlineEditorScript('<script>one</script><SCRIPT>two</SCRIPT>'), /expected exactly one/);
});

function editor() {
    const types = ['hero', 'content', 'features', 'gallery', 'form'];
    const events = [];
    const inputListeners = {};
    const input = {
        value: types.join(','),
        addEventListener: (name, handler) => { inputListeners[name] = handler; },
        dispatchEvent(event) { events.push(event); inputListeners[event.type]?.(event); },
    };
    const announcement = { textContent: '' };
    const saveStatus = { textContent: 'All changes saved', dataset: { savingLabel: 'Saving draft…' } };
    const windowListeners = {};
    const formListeners = {};
    const previewWarning = { hidden: true };
    const previewReview = { hidden: false };
    const previewControls = { '[data-preview-warning]': previewWarning, '[data-preview-review]': previewReview };
    const form = {
        querySelector: selector => previewControls[selector] ?? null,
        querySelectorAll: () => [],
        addEventListener: (name, handler) => { formListeners[name] = handler; },
    };
    const listeners = {};
    const list = {
        items: [],
        querySelectorAll: () => list.items,
        addEventListener: (name, handler) => { listeners[name] = handler; },
        insertBefore(item, target) {
            list.items.splice(list.items.indexOf(item), 1);
            list.items.splice(list.items.indexOf(target), 0, item);
        },
        appendChild(item) {
            list.items.splice(list.items.indexOf(item), 1);
            list.items.push(item);
        },
    };
    for (const type of types) {
        const handlers = {};
        const buttons = ['up', 'down'].map(direction => ({
            disabled: false,
            getAttribute: () => direction,
            addEventListener: (name, handler) => { handlers[direction + ':' + name] = handler; },
            focus() { this.focused = true; },
        }));
        list.items.push({
            type, buttons, handlers,
            classList: { add() {}, remove() {} },
            getAttribute: name => name === 'data-section-label' ? type : type,
            querySelectorAll: () => buttons,
            addEventListener: (name, handler) => { handlers[name] = handler; },
            getBoundingClientRect: () => ({ top: 0, height: 10 }),
        });
    }
    const document = {
        getElementById: id => ({ 'section-layout-list': list, section_order: input, 'section-order-status': announcement, 'builder-save-status': saveStatus, 'builder-editor-form': form })[id],
        querySelectorAll: () => [],
        querySelector: () => null,
        addEventListener() {},
    };
    runInNewContext(script, {
        document,
        window: { addEventListener: (name, handler) => { windowListeners[name] = handler; } },
        HTMLInputElement: class {}, HTMLTextAreaElement: class {}, HTMLSelectElement: class {}, HTMLIFrameElement: class {}, HTMLElement: class {},
        Event: class { constructor(type, options) { this.type = type; Object.assign(this, options); } },
    });
    return { list, input, events, announcement, listeners, saveStatus, windowListeners, formListeners, previewWarning, previewReview };
}

test('initial order is preserved without reporting an unsaved edit', () => {
    const { list, input, events } = editor();
    assert.equal(input.value, 'hero,content,features,gallery,form');
    assert.equal(events.length, 0);
    assert.equal(list.items[0].buttons[0].disabled, true);
    assert.equal(list.items[4].buttons[1].disabled, true);
});

test('move controls persist order, announce position and trigger unsaved tracking', () => {
    const { list, input, events, announcement, previewWarning, previewReview } = editor();
    const content = list.items[1];
    content.handlers['up:click']();
    assert.equal(input.value, 'content,hero,features,gallery,form');
    assert.equal(events.length, 1);
    assert.equal(events[0].type, 'input');
    assert.equal(events[0].bubbles, true);
    assert.equal(announcement.textContent, 'content moved to position 1 of 5.');
    assert.equal(previewWarning.hidden, false);
    assert.equal(previewReview.hidden, true);
    assert.equal(content.buttons[0].disabled, true);
    assert.equal(content.buttons[1].focused, true, 'focus stays on an available control at the boundary');
    content.handlers['down:click']();
    assert.equal(input.value, 'hero,content,features,gallery,form');
    assert.equal(events.length, 2);
});

test('boundary move attempts leave the order and dirty state unchanged', () => {
    const { list, events, input } = editor();
    list.items[0].handlers['up:click']();
    list.items[4].handlers['down:click']();
    assert.equal(input.value, 'hero,content,features,gallery,form');
    assert.equal(events.length, 0);
});

test('drag reorder triggers dirty tracking once, while a stationary drag does not', () => {
    const { list, input, events, listeners } = editor();
    const hero = list.items[0];
    hero.handlers.dragstart();
    hero.handlers.dragend();
    assert.equal(events.length, 0);
    hero.handlers.dragstart();
    listeners.dragover({ preventDefault() {}, clientY: 100 });
    hero.handlers.dragend();
    assert.equal(input.value, 'content,features,gallery,form,hero');
    assert.equal(events.length, 1);
    assert.equal(hero.buttons[1].disabled, true);
});

test('reorder activates leave protection and submitting the draft clears it', () => {
    const { list, saveStatus, windowListeners, formListeners } = editor();
    const event = () => ({ prevented: false, preventDefault() { this.prevented = true; } });
    const initial = event();
    windowListeners.beforeunload(initial);
    assert.equal(initial.prevented, false);
    list.items[1].handlers['up:click']();
    assert.equal(saveStatus.textContent, 'Unsaved changes');
    const changed = event();
    windowListeners.beforeunload(changed);
    assert.equal(changed.prevented, true);
    assert.equal(changed.returnValue, '');
    formListeners.submit();
    assert.equal(saveStatus.textContent, 'Saving draft…');
    const submitting = event();
    windowListeners.beforeunload(submitting);
    assert.equal(submitting.prevented, false);
});

test('editor connects order events to unsaved protection and exposes accessible controls', () => {
    assert.match(template, /sectionOrderInput\.addEventListener\('input', markDirty\)/);
    assert.match(template, /data-section-move="up"[\s\S]*?aria-label="Move/);
    assert.match(template, /data-section-move="down"[\s\S]*?aria-label="Move/);
    assert.match(template, /id="section-order-status"[^>]*role="status"/);
});
