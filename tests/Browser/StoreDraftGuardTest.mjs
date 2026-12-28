import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const code = readFileSync(new URL('../../public/assets/store-draft.js', import.meta.url), 'utf8');
function fixture(unsaved = false, paused = false, inline = false) {
    const handlers = {}, events = {}, status = { textContent: '' };
    const field = { tagName: 'INPUT', value: 'Saved', defaultValue: 'Saved' };
    const root = { dataset: { unsaved: String(unsaved), savePaused: String(paused) },
        querySelector: () => inline ? { dataset: { inlineActive: 'true' } } : null,
        querySelectorAll: () => [field], addEventListener: (name, fn) => { handlers[name] = fn; } };
    vm.runInNewContext(code, { document: { querySelector: () => root, getElementById: () => status },
        window: { addEventListener: (name, fn) => { events[name] = fn; } } });
    return { handlers, events, field, status, blocked() {
        let result = false; events.beforeunload({ preventDefault() { result = true; } }); return result;
    } };
}
test('clean store editors stay unblocked and an ordinary save releases edited fields', () => {
    const f = fixture(); assert.equal(f.blocked(), false); f.field.value = 'Edited'; f.handlers.input();
    assert.equal(f.blocked(), true); assert.match(f.status.textContent, /unsaved/);
    f.handlers.submit(); assert.equal(f.blocked(), false);
});
test('invalid writes retain protection until corrected submission', () => {
    const f = fixture(true); assert.equal(f.blocked(), true);
    f.handlers.change(); assert.equal(f.blocked(), true); f.handlers.submit(); assert.equal(f.blocked(), false);
});
test('stale or unconfirmed recovery cannot release the warning by submission', () => {
    const f = fixture(true, true); assert.equal(f.handlers.submit, undefined); assert.equal(f.blocked(), true);
    f.field.value = 'Edited'; f.handlers.input(); assert.match(f.status.textContent, /compare.*saved/); assert.equal(f.blocked(), true);
});
test('history-restored fields regain protection after the prior submit', () => {
    const f = fixture(); f.field.value = 'Retained'; f.handlers.input(); f.handlers.submit();
    f.events.pageshow(); assert.equal(f.blocked(), true);
});
test('an exact undo clears only fresh edits and restores their initial status', () => {
    const f = fixture(); f.field.value = 'Edited'; f.handlers.input();
    assert.equal(f.blocked(), true);
    f.field.value = 'Saved'; f.handlers.input();
    assert.equal(f.blocked(), false); assert.equal(f.status.textContent, '');
    const retained = fixture(true); retained.field.value = 'Edited'; retained.handlers.input();
    retained.field.value = 'Saved'; retained.handlers.input();
    assert.equal(retained.blocked(), true);
    retained.events.pageshow(); assert.equal(retained.blocked(), true);
});
test('other Store and website pages receive no leave guard', () => {
    vm.runInNewContext(code, { document: { querySelector: () => null },
        window: { addEventListener() { throw Error('Unexpected guard'); } } });
});
test('the native Store guard yields only to an initialized inline settings form', () => {
    const f = fixture(true, false, true);
    assert.deepEqual(f.handlers, {});
    assert.deepEqual(f.events, {});
    assert.equal(f.status.textContent, '');
});
