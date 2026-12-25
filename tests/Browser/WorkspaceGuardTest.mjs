import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const source = readFileSync(new URL('../../views/customer/partials/site-navigation.php', import.meta.url), 'utf8')
    .match(/<script data-workspace-navigation>([\s\S]*?)<\/script>/)[1];
function environment(fields, { retained = false, guarded = false, orphaned = false } = {}) {
    const events = {}, handlers = {};
    const form = { method: 'post', id: '', elements: fields,
        closest: selector => selector.includes('data-workspace-unsaved') ? retained : selector.includes('data-article-draft') ? guarded : true,
        addEventListener: (name, fn) => { handlers[name] = fn; } };
    const window = { addEventListener: (name, fn) => { events[name] = fn; } };
    const document = { forms: [form], readyState: 'complete', querySelectorAll: selector => selector !== '[data-workspace-unsaved="true"]' ? [] : orphaned ? [{ contains: () => false }] : retained ? [{ contains: candidate => candidate === form }] : [] };
    vm.runInNewContext(source, { window, document });
    const leave = () => { let prevented = false; events.beforeunload({ preventDefault: () => { prevented = true; } }); return prevented; };
    return { form, events, handlers, leave };
}
const field = (values = {}) => ({ name: 'title', tagName: 'INPUT', type: 'text', value: 'Saved', defaultValue: 'Saved', ...values });
test('fallback preserves every control through repeated canceled navigation and resets on restored pages', () => {
    const fields = [field(), field({ type: 'checkbox', checked: false, defaultChecked: false }),
        field({ tagName: 'TEXTAREA' }), field({ tagName: 'SELECT', type: 'select-one', options: [
            { selected: true, defaultSelected: false }, { selected: false, defaultSelected: false }] })];
    const e = environment(fields);
    assert.equal(e.leave(), false);
    fields[0].value = 'Keep my text'; fields[1].checked = true; fields[2].value = 'Keep my body';
    fields[3].options[0].selected = false; fields[3].options[1].selected = true;
    const snapshot = structuredClone(fields);
    for (let i = 0; i < 3; i++) assert.equal(e.leave(), true);
    assert.deepEqual(fields, snapshot);
    e.handlers.submit({ defaultPrevented: false }); assert.equal(e.leave(), false);
    assert.equal(e.leave(), true, 'An interrupted navigation releases no future warning');
    e.events.pageshow(); assert.equal(e.leave(), true);
});
test('retained failed-save data and later-canceled submits remain protected', () => {
    const e = environment([field()], { retained: true });
    assert.equal(e.leave(), true);
    const event = { defaultPrevented: false }; e.handlers.submit(event); event.defaultPrevented = true;
    assert.equal(e.leave(), true);
    e.handlers.submit({ defaultPrevented: false }); e.handlers.input(); assert.equal(e.leave(), true);
});
test('file choices and secondary form edits warn; readonly/disabled values and specialized guards are untouched', () => {
    assert.equal(environment([field({ type: 'file', value: 'synthetic.pdf', defaultValue: '' })]).leave(), true);
    assert.equal(environment([field({ value: 'Other', readOnly: true }), field({ disabled: true, value: 'Other' })]).leave(), false);
    const e = environment([field({ value: 'Other' })], { guarded: true });
    assert.equal(e.leave(), false); assert.deepEqual(e.handlers, {});
});

test('paused recovery views outside a form remain protected', () => { assert.equal(environment([], { orphaned: true }).leave(), true); });

test('saving retained edits does not mistake a sibling confirmation form for another retained draft', () => {
    const events = {}, handlers = [];
    const forms = [0, 1].map(index => ({ method: 'post', id: '', elements: [field()],
        closest: selector => selector.includes('data-article-draft') ? false : true,
        addEventListener: (name, fn) => { (handlers[index] ??= {})[name] = fn; } }));
    vm.runInNewContext(source, {
        window: { addEventListener: (name, fn) => { events[name] = fn; } },
        document: { forms, readyState: 'complete', querySelectorAll: selector => selector === '[data-workspace-unsaved="true"]' ? [{ contains: form => forms.includes(form) }] : [] },
    });
    handlers[0].submit({ defaultPrevented: false });
    let warned = false; events.beforeunload({ preventDefault: () => { warned = true; } });
    assert.equal(warned, false);
    forms[1].elements[0].value = 'Independent edit'; handlers[0].submit({ defaultPrevented: false });
    events.beforeunload({ preventDefault: () => { warned = true; } }); assert.equal(warned, true);
});
