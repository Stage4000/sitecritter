import assert from 'node:assert/strict';
import {test} from 'node:test';

// Registered by the existing routed library suite so both CI profiles run the
// same real editor, owned SQLite fixture and strict off-network asset loader.
export function registerBuilderHistoryTests({environment, origin, builder, base, keyboard, capture, openLibraryPicker, shot}) {
    const read = e => e.page.locator('[data-stack-input]').inputValue().then(JSON.parse);
    const undoButton = e => e.page.getByRole('button', {name: 'Undo block change', exact: true});
    const redoButton = e => e.page.getByRole('button', {name: 'Redo block change', exact: true});
    const undo = e => undoButton(e).click();
    const redo = e => redoButton(e).click();
    async function open(e, home = false) {
        await e.page.goto(origin + builder + '/pages/' + (home ? e.ready.home : e.ready.contact));
        await e.page.locator('#block-studio').waitFor({state: 'visible'});
        assert.equal(await undoButton(e).count(), 1);
        assert.equal(await redoButton(e).count(), 1);
    }
    async function saved(e) {
        const revision = await e.page.locator('[name="access_revision"]').inputValue();
        const response = e.page.waitForResponse(r => r.request().method() === 'POST'
            && r.url() === origin + builder + '/pages/' + e.ready.contact);
        await e.page.locator('#builder-save-button').click();
        assert.equal((await response).status(), 200);
        await e.page.waitForFunction(prior => document.querySelector('[name="access_revision"]').value !== prior, revision);
        return e.page.locator('[name="access_revision"]').inputValue();
    }

    for (const [width, theme] of [[390, 'light'], [1440, 'dark']]) {
        test(`Builder block history restores copy and branches without reverting page setup ${width} ${theme}`, async t => {
            const e = await environment(t, width, theme, true);
            await open(e);
            const initial = await read(e), state = (await e.fixture({path: base})).state;
            assert.equal(await undoButton(e).isDisabled(), true);
            assert.equal(await redoButton(e).isDisabled(), true);
            await e.page.getByLabel('Title', {exact: true}).fill('Keep this page title');
            await e.page.getByLabel('Heading', {exact: true}).fill('New introduction 界');
            await e.page.getByLabel('Body text', {exact: true}).fill('New unsaved body.');
            await undo(e);
            assert.equal((await read(e))[0].heading, 'New introduction 界');
            assert.equal((await read(e))[0].body, initial[0].body);
            assert.equal(await e.page.getByLabel('Title', {exact: true}).inputValue(), 'Keep this page title');
            await redo(e);
            assert.equal((await read(e))[0].body, 'New unsaved body.');
            await undo(e);
            await e.page.getByLabel('Heading', {exact: true}).fill('A different direction');
            assert.equal(await redoButton(e).isDisabled(), true, 'an actual new edit replaces the future branch');
            for (let i = 0; i < 5 && await undoButton(e).isEnabled(); i++) await undo(e);
            assert.deepEqual(await read(e), initial);
            assert.equal(await e.page.getByLabel('Title', {exact: true}).inputValue(), 'Keep this page title');
            assert.deepEqual((await e.fixture({path: base})).state, state, 'history performs no save, publish or library write');
            assert.equal(e.posts.length, 0);
            await shot(e, 'history-copy');
        });
    }

    test('Builder block history coalesces typing while retaining native input undo and IME keys', async t => {
        const e = await environment(t, 390, 'light', true);
        await open(e);
        const initial = await read(e);
        const heading = e.page.getByLabel('Heading', {exact: true});
        await heading.press('End');
        await heading.pressSequentially(' draft');
        await undo(e);
        assert.deepEqual(await read(e), initial, 'one Undo reverses a typing burst');
        await redo(e);
        assert.equal((await read(e))[0].heading, initial[0].heading + ' draft');
        await heading.focus();
        const native = await heading.evaluate(el => {
            const event = new KeyboardEvent('keydown', {key: 'z', ctrlKey: true, bubbles: true, cancelable: true});
            el.dispatchEvent(event);
            return event.defaultPrevented;
        });
        assert.equal(native, false, 'the browser owns undo inside a text field');
        const before = await read(e);
        const composing = await e.page.locator('.studio-card > summary').evaluate(el => {
            const event = new KeyboardEvent('keydown', {key: 'z', ctrlKey: true, isComposing: true, bubbles: true, cancelable: true});
            el.dispatchEvent(event);
            return event.defaultPrevented;
        });
        assert.equal(composing, false);
        assert.deepEqual(await read(e), before, 'IME composition never invokes a structural shortcut');
        await e.page.locator('.studio-card > summary').focus();
        await e.page.keyboard.press('Control+z');
        assert.deepEqual(await read(e), initial);
        await e.page.keyboard.press('Control+Shift+z');
        assert.deepEqual(await read(e), before);
        await e.page.getByLabel('Title', {exact: true}).focus();
        await e.page.keyboard.press('Control+z');
        assert.deepEqual(await read(e), before, 'page metadata uses its own native edit history');
        assert.equal(e.posts.length, 0);
    });

    test('Builder block history reverses duplicate move remove and the legacy removal shortcut coherently', async t => {
        const e = await environment(t, 390, 'light', true);
        await open(e, true);
        const initial = await read(e);
        await e.page.locator('.studio-card').first().getByRole('button', {name: 'Duplicate', exact: true}).click();
        const duplicated = await read(e);
        await e.page.getByRole('button', {name: 'Move block 2 down', exact: true}).click();
        const moved = await read(e);
        await e.page.locator('.studio-card').nth(2).locator(':scope > .studio-toolbar').getByRole('button', {name: 'Remove', exact: true}).click();
        const removed = await read(e);
        await undo(e); assert.deepEqual(await read(e), moved);
        await undo(e); assert.deepEqual(await read(e), duplicated);
        await undo(e); assert.deepEqual(await read(e), initial);
        assert.equal(await e.page.getByRole('button', {name: 'Undo remove', exact: true}).isVisible(), false,
            'restoring an earlier timeline also restores its private removal queue');
        await redo(e); await redo(e); await redo(e);
        assert.deepEqual(await read(e), removed);
        await e.page.getByRole('button', {name: 'Undo remove', exact: true}).click();
        assert.deepEqual(await read(e), moved);
        await undo(e);
        assert.deepEqual(await read(e), removed, 'general Undo can reverse the removal shortcut itself');
        await e.page.getByRole('button', {name: 'Undo remove', exact: true}).click();
        assert.deepEqual(await read(e), moved);
        assert.equal((await read(e)).filter(b => b.type === 'form').length, 1);
        assert.equal(e.posts.length, 0);
    });

    test('Builder block history preserves nested authored values and layout settings', async t => {
        const e = await environment(t, 1440, 'dark', true);
        await open(e, true);
        const initial = await read(e), card = e.page.locator('.studio-card').first();
        await card.getByLabel('Card 1 description', {exact: true}).fill('Retained nested description 界');
        await card.locator('.studio-settings > summary').press('Enter');
        await card.locator('.studio-settings label').filter({has: e.page.getByText('Spacing', {exact: true})}).locator('select').selectOption('compact');
        await card.getByRole('button', {name: 'Add card', exact: true}).click();
        await card.getByLabel('Card 2 description', {exact: true}).fill('A second card');
        const final = await read(e);
        for (let i = 0; i < 4; i++) await undo(e);
        assert.deepEqual(await read(e), initial);
        for (let i = 0; i < 4; i++) await redo(e);
        assert.deepEqual(await read(e), final);
        assert.equal(final[0].items[0].image_alt, initial[0].items[0].image_alt);
        assert.equal(final[0].items[0].image_url, initial[0].items[0].image_url);
        assert.equal(e.posts.length, 0);
    });

    test('Builder block history keeps the thirty-block limit consistent through removal and redo', async t => {
        const e = await environment(t, 390, 'light', true);
        await e.fixture({path: base, control: 'fill_stack'});
        await open(e);
        const initial = await read(e); assert.equal(initial.length, 30);
        await e.page.locator('.studio-card').first().locator(':scope > .studio-toolbar').getByRole('button', {name: 'Remove', exact: true}).click();
        assert.equal((await read(e)).length, 29);
        await undo(e); assert.deepEqual(await read(e), initial);
        assert.equal(await e.page.locator('.studio-card').first().getByRole('button', {name: 'Duplicate', exact: true}).isDisabled(), true);
        await redo(e); assert.equal((await read(e)).length, 29);
        await e.page.getByRole('button', {name: 'Undo remove', exact: true}).click();
        assert.deepEqual(await read(e), initial);
        assert.equal(e.posts.length, 0);
    });

    test('Builder block history reverses My sections insertion and saves against the acknowledged revision', async t => {
        const e = await environment(t, 390, 'light', true);
        await capture(e);
        await open(e);
        const initial = await read(e), state = (await e.fixture({path: base})).state;
        await e.page.getByLabel('Title', {exact: true}).fill('Keep the acknowledged title');
        await openLibraryPicker(e);
        await keyboard(e.page, e.page.getByRole('button', {name: 'Insert section into draft', exact: true}));
        const inserted = await read(e); assert.equal(inserted.length, initial.length + 1);
        await undo(e); assert.deepEqual(await read(e), initial);
        await redo(e); assert.deepEqual(await read(e), inserted);
        assert.deepEqual((await e.fixture({path: base})).state, state);
        const revision = await saved(e);
        const csrf = await e.page.locator('[name="_csrf"]').first().inputValue();
        await undo(e); assert.deepEqual(await read(e), initial);
        assert.equal(await e.page.locator('[name="access_revision"]').inputValue(), revision);
        assert.equal(await e.page.locator('[name="_csrf"]').first().inputValue(), csrf);
        assert.equal(await e.page.getByLabel('Title', {exact: true}).inputValue(), 'Keep the acknowledged title');
        assert.match(await e.page.locator('#builder-save-status').innerText(), /Unsaved/i);
        assert.notEqual(await saved(e), revision, 'the restored content is a new explicit draft save');
        const after = (await e.fixture({path: base})).state;
        assert.equal(after.revisions, state.revisions + 2);
        assert.equal(after.sections, state.sections);
        assert.equal(after.operations, state.operations);
        assert.equal(after.releases, 0);
    });

    test('Builder block history rejects a stale media-picker callback after restoring block identity', async t => {
        const e = await environment(t, 390, 'light', true);
        await open(e);
        const initial = await read(e);
        await e.page.evaluate(() => { window.SiteCritterMediaPicker = {open: (_service, callback) => {
            window.historyTestPicker = callback; return true;
        }}; });
        await e.page.locator('.studio-media-controls > summary').press('Enter');
        await e.page.getByRole('link', {name: 'Choose or upload an image (new tab)', exact: true}).click();
        await e.page.getByLabel('Body text', {exact: true}).fill('An edit while the picker is open');
        await undo(e); assert.deepEqual(await read(e), initial);
        const accepted = await e.page.evaluate(path => window.historyTestPicker({public_path: path,
            original_name: 'Synthetic owned photo.png', alt_text: 'Synthetic description'}), e.ready.photo);
        assert.equal(accepted, false, 'the old callback cannot edit a replacement block object');
        assert.deepEqual(await read(e), initial);
        assert.equal(e.posts.length, 0);
    });

    test('Builder block history ignores a late My sections response after Undo closes its picker', async t => {
        const e = await environment(t, 390, 'light', true);
        await capture(e);
        await open(e);
        const initial = await read(e), state = (await e.fixture({path: base})).state;
        await e.page.getByLabel('Body text', {exact: true}).fill('A pending change');
        let release, arrived;
        const gate = new Promise(resolve => { release = resolve; });
        const requested = new Promise(resolve => { arrived = resolve; });
        const pattern = /\/builder\/sections\/[1-9][0-9]*\?format=json/;
        await e.page.route(pattern, async route => { arrived(); await gate; await route.fallback(); });
        try {
            await keyboard(e.page, e.page.getByRole('button', {name: 'Add block', exact: true}));
            await keyboard(e.page, e.page.getByRole('button', {name: 'My sections', exact: true}));
            await keyboard(e.page, e.page.getByRole('button', {name: /Our reusable services/}));
            await requested;
            await undo(e); assert.deepEqual(await read(e), initial);
            const completed = e.page.waitForResponse(r => pattern.test(r.url()));
            release();
            await (await completed).finished();
            await e.page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
            assert.equal(await e.page.locator('[data-palette]').isVisible(), false);
            assert.equal(await e.page.getByRole('button', {name: 'Insert section into draft', exact: true}).count(), 0);
            assert.deepEqual(await read(e), initial);
            assert.deepEqual((await e.fixture({path: base})).state, state);
        } finally { release(); }
    });

    test('Builder block history keyboard controls fit at 320px with enlarged dark text', async t => {
        const e = await environment(t, 320, 'dark', true);
        await e.page.emulateMedia({reducedMotion: 'reduce'});
        await open(e);
        await e.page.evaluate(() => document.documentElement.style.fontSize = '200%');
        const initial = await read(e);
        await e.page.getByLabel('Heading', {exact: true}).fill('A reversible edit');
        await keyboard(e.page, undoButton(e)); assert.deepEqual(await read(e), initial);
        await keyboard(e.page, redoButton(e)); assert.equal((await read(e))[0].heading, 'A reversible edit');
        for (const control of [undoButton(e), redoButton(e)]) {
            const box = await control.boundingBox();
            assert.ok(box.height >= 44 && box.width >= 44);
            assert.ok(box.x >= 0 && box.x + box.width <= 321);
        }
        assert.equal(await e.page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await shot(e, 'history-phone-200');
        assert.equal(e.posts.length, 0);
    });

    test('Builder block history retains a bounded recent timeline instead of unbounded authored copies', {timeout: 90000}, async t => {
        const e = await environment(t, 1440, 'light', true);
        await open(e);
        for (let i = 0; i < 30; i++) {
            await e.page.getByLabel('Heading', {exact: true}).fill('Heading ' + i);
            await e.page.getByLabel('Body text', {exact: true}).fill('Body ' + i);
        }
        const final = await read(e);
        let count = 0;
        while (await undoButton(e).isEnabled() && count < 61) { await undo(e); count++; }
        assert.ok(count > 0 && count <= 50, 'at most fifty recent changes can be undone');
        assert.equal(await undoButton(e).isDisabled(), true);
        let redone = 0;
        while (await redoButton(e).isEnabled() && redone <= count) { await redo(e); redone++; }
        assert.equal(redone, count);
        assert.deepEqual(await read(e), final);
        assert.equal(e.posts.length, 0);
    });
}
